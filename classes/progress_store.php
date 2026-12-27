<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Stored skill progress, kept for reports such as the custom report source.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use context_course;
use format_skilltree\graph\progress;
use format_skilltree\task\refresh_progress;
use stdClass;

/**
 * Keeps one row per learner and skill with the current state, activity counts and XP.
 *
 * Rows are refreshed for one learner when their completion or grades change, and for the whole
 * course by an ad hoc task when the map, the activities or the enrolments change.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_store {
    /** @var string Table holding the stored progress. */
    public const TABLE = 'format_skilltree_progress';

    /** @var int Learners measured together by a course refresh. */
    protected const CHUNK = 200;

    /**
     * Section ids that count as skills: visible, not the pinned hub and not delegated.
     *
     * @param stdClass $course Course record.
     * @param array $graph Graph from manager::get_graph().
     * @return int[]
     */
    public static function skill_sections(stdClass $course, array $graph): array {
        $result = [];
        foreach (awards::tier_sections($course, $graph, true) as $sectionids) {
            $result = array_merge($result, $sectionids);
        }
        sort($result);
        return $result;
    }

    /**
     * Whether a user is a learner whose progress is tracked in the course.
     *
     * @param stdClass $course Course record.
     * @param int $userid User id.
     * @return bool
     */
    public static function is_learner(stdClass $course, int $userid): bool {
        return is_enrolled(context_course::instance($course->id), $userid, 'moodle/course:isincompletionreports', true);
    }

    /**
     * Measures one learner and stores the result.
     *
     * @param stdClass $course Course record.
     * @param int $userid Learner id.
     * @return array States per section id, as progress::get_states() returns them.
     */
    public static function refresh_user(stdClass $course, int $userid): array {
        $graph = manager::get_graph((int) $course->id);
        $states = progress::get_states($course, $userid, $graph['nodes'], $graph['edges']);
        if (testout::complete_skills($course, $userid, $states)) {
            $states = progress::get_states($course, $userid, $graph['nodes'], $graph['edges']);
        }
        if (self::is_learner($course, $userid)) {
            self::save_locked((int) $course->id, $userid, self::skill_sections($course, $graph), $states);
        } else {
            self::delete_user((int) $course->id, $userid);
        }
        return $states;
    }

    /**
     * Measures every learner of a course and stores the result.
     *
     * Rows of users who are no longer active learners are removed.
     *
     * @param stdClass $course Course record.
     * @return int Number of learners measured.
     */
    public static function refresh_course(stdClass $course): int {
        global $DB;
        $courseid = (int) $course->id;
        $context = context_course::instance($courseid);
        $learners = get_enrolled_users($context, 'moodle/course:isincompletionreports', 0, 'u.id', null, 0, 0, true);
        $userids = array_map('intval', array_keys($learners));
        $graph = manager::get_graph($courseid);
        $sectionids = self::skill_sections($course, $graph);

        $stored = array_map('intval', $DB->get_fieldset_select(self::TABLE, 'DISTINCT userid', 'courseid = ?', [$courseid]));
        foreach (array_diff($stored, $userids) as $userid) {
            self::delete_user($courseid, $userid);
        }
        if (!$sectionids) {
            self::delete_course($courseid);
            return 0;
        }
        foreach (array_chunk($userids, self::CHUNK) as $chunk) {
            $states = progress::get_states_for_users($course, $chunk, $graph['nodes'], $graph['edges']);
            $existing = self::existing_rows($courseid, $chunk);
            foreach ($chunk as $userid) {
                if (testout::complete_skills($course, $userid, $states[$userid] ?? [])) {
                    $states[$userid] = progress::get_states($course, $userid, $graph['nodes'], $graph['edges']);
                }
                $rows = $existing[$userid] ?? [];
                if (array_diff($sectionids, array_keys($rows))) {
                    self::save_locked($courseid, $userid, $sectionids, $states[$userid] ?? []);
                } else {
                    self::save($courseid, $userid, $sectionids, $states[$userid] ?? [], $rows);
                }
            }
        }
        return count($userids);
    }

    /**
     * Stored rows of some learners, per user id and section id.
     *
     * @param int $courseid Course id.
     * @param int[] $userids Learner ids.
     * @return array<int, array<int, stdClass>>
     */
    protected static function existing_rows(int $courseid, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['courseid'] = $courseid;
        $rs = $DB->get_recordset_select(
            self::TABLE,
            "courseid = :courseid AND userid {$usql}",
            $params,
            '',
            'id, userid, sectionid, state, done, total, xp'
        );
        $result = [];
        foreach ($rs as $row) {
            $result[(int) $row->userid][(int) $row->sectionid] = $row;
        }
        $rs->close();
        return $result;
    }

    /**
     * Writes the rows of one learner while no other request inserts rows of the same learner.
     *
     * @param int $courseid Course id.
     * @param int $userid Learner id.
     * @param int[] $sectionids Skill section ids.
     * @param array $states States per section id.
     */
    protected static function save_locked(int $courseid, int $userid, array $sectionids, array $states): void {
        manager::with_lock("learner_{$courseid}_{$userid}", function () use ($courseid, $userid, $sectionids, $states): void {
            self::save($courseid, $userid, $sectionids, $states, self::existing_rows($courseid, [$userid])[$userid] ?? []);
        });
    }

    /**
     * Writes the rows of one learner, changing only what differs from the stored rows.
     *
     * @param int $courseid Course id.
     * @param int $userid Learner id.
     * @param int[] $sectionids Skill section ids.
     * @param array $states States per section id.
     * @param stdClass[] $existing Stored rows of the learner keyed by section id.
     */
    protected static function save(int $courseid, int $userid, array $sectionids, array $states, array $existing): void {
        global $DB;
        $now = time();
        foreach ($sectionids as $sectionid) {
            if (!isset($states[$sectionid])) {
                continue;
            }
            $values = [
                'state' => (string) $states[$sectionid]['state'],
                'done' => (int) $states[$sectionid]['done'],
                'total' => (int) $states[$sectionid]['total'],
                'xp' => (int) $states[$sectionid]['xp'],
            ];
            $row = $existing[$sectionid] ?? null;
            unset($existing[$sectionid]);
            if (!$row) {
                $DB->insert_record(self::TABLE, (object) ($values + [
                    'courseid' => $courseid,
                    'userid' => $userid,
                    'sectionid' => $sectionid,
                    'timemodified' => $now,
                ]));
            } else if (!self::same($row, $values)) {
                $DB->update_record(self::TABLE, (object) ($values + ['id' => (int) $row->id, 'timemodified' => $now]));
            }
        }
        if ($existing) {
            $DB->delete_records_list(self::TABLE, 'id', array_map(fn(stdClass $row): int => (int) $row->id, $existing));
        }
    }

    /**
     * Whether a stored row already holds the given values.
     *
     * @param stdClass $row Stored row.
     * @param array $values New values.
     * @return bool
     */
    protected static function same(stdClass $row, array $values): bool {
        return (string) $row->state === $values['state'] && (int) $row->done === $values['done']
            && (int) $row->total === $values['total'] && (int) $row->xp === $values['xp'];
    }

    /**
     * Queues a refresh of the whole course; a refresh already waiting is reused.
     *
     * @param int $courseid Course id.
     */
    public static function queue_course_refresh(int $courseid): void {
        $task = new refresh_progress();
        $task->set_component('format_skilltree');
        $task->set_custom_data(['courseid' => $courseid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Removes the stored progress of a learner in a course.
     *
     * @param int $courseid Course id.
     * @param int $userid Learner id.
     */
    public static function delete_user(int $courseid, int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid, 'userid' => $userid]);
    }

    /**
     * Removes the stored progress of a skill.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     */
    public static function delete_section(int $courseid, int $sectionid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid, 'sectionid' => $sectionid]);
    }

    /**
     * Removes all stored progress of a course.
     *
     * @param int $courseid Course id.
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }
}
