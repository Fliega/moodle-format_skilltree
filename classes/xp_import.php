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

namespace format_skilltree;

use context_course;
use stdClass;

/**
 * Takes over the points learners earned with the Level Up XP block before the course became a skill tree.
 *
 * The points are kept apart from the XP of the skills, and the data of the block is only read.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xp_import {
    /** @var string Table holding the points earned before. */
    public const TABLE = 'format_skilltree_xpimport';

    /** @var int Most points taken over per learner. */
    public const MAX_XP = 1000000000;

    /**
     * Whether the block is installed and has points of learners that the current user may see.
     *
     * With site-wide points the block stores nothing per course, so there is nothing to take over.
     *
     * @param stdClass $course Course record.
     * @return bool
     */
    public static function is_available(stdClass $course): bool {
        global $DB;
        if (!\core_component::get_component_directory('block_xp') || !$DB->get_manager()->table_exists('block_xp')) {
            return false;
        }
        if (!has_capability('block/xp:viewreport', context_course::instance($course->id))) {
            return false;
        }
        return self::find($course)['learners'] > 0;
    }

    /**
     * Whether the editor should mention the import: there are points and they were not taken over yet.
     *
     * @param stdClass $course Course record.
     * @return bool
     */
    public static function is_offered(stdClass $course): bool {
        return !self::imported($course)['learners'] && self::is_available($course);
    }

    /**
     * Learners of the course with points in the block, and the sum of their points.
     *
     * @param stdClass $course Course record.
     * @return array learners and points.
     */
    public static function find(stdClass $course): array {
        global $DB;
        [$from, $params] = self::source($course);
        $row = $DB->get_record_sql("SELECT COUNT(x.id) AS learners, SUM(x.xp) AS points {$from}", $params);
        return ['learners' => (int) $row->learners, 'points' => (int) $row->points];
    }

    /**
     * Copies the points of the learners the current user may see, replacing an earlier import of the same learners.
     *
     * @param stdClass $course Course record.
     * @return int Number of learners.
     */
    public static function run(stdClass $course): int {
        global $DB;
        [$from, $params] = self::source($course);
        $transaction = $DB->start_delegated_transaction();
        self::undo($course);
        $rows = [];
        $rs = $DB->get_recordset_sql("SELECT x.userid, x.xp {$from} ORDER BY x.userid", $params);
        foreach ($rs as $row) {
            $rows[] = (object) [
                'courseid' => (int) $course->id,
                'userid' => (int) $row->userid,
                'xp' => min(self::MAX_XP, (int) $row->xp),
                'timecreated' => time(),
            ];
        }
        $rs->close();
        $DB->insert_records(self::TABLE, $rows);
        $transaction->allow_commit();
        return count($rows);
    }

    /**
     * Learners with points taken over, and the sum, as far as the current user may see them.
     *
     * @param stdClass $course Course record.
     * @return array learners and points.
     */
    public static function imported(stdClass $course): array {
        global $DB;
        [$where, $params] = self::visible_learners($course, 'i.userid');
        $sql = "SELECT COUNT(i.id) AS learners, SUM(i.xp) AS points
                  FROM {" . self::TABLE . "} i
                 WHERE i.courseid = :courseid AND {$where}";
        $row = $DB->get_record_sql($sql, $params + ['courseid' => $course->id]);
        return ['learners' => (int) $row->learners, 'points' => (int) $row->points];
    }

    /**
     * Removes the points taken over, for the learners the current user may see.
     *
     * @param stdClass $course Course record.
     */
    public static function undo(stdClass $course): void {
        global $DB;
        [$where, $params] = self::visible_learners($course, 'userid');
        $DB->delete_records_select(self::TABLE, "courseid = :courseid AND {$where}", $params + ['courseid' => $course->id]);
    }

    /**
     * Removes all points taken over in a course that is deleted or leaves the format.
     *
     * @param int $courseid Course id.
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Points earned before, per learner.
     *
     * @param int $courseid Course id.
     * @param int $userid One learner, 0 for everybody.
     * @return array<int, int>
     */
    public static function points(int $courseid, int $userid = 0): array {
        global $DB;
        $conditions = ['courseid' => $courseid] + ($userid ? ['userid' => $userid] : []);
        return array_map('intval', $DB->get_records_menu(self::TABLE, $conditions, '', 'userid, xp'));
    }

    /**
     * SQL for the points of enrolled learners in the block.
     *
     * @param stdClass $course Course record.
     * @return array FROM and WHERE clause, and parameters.
     */
    protected static function source(stdClass $course): array {
        [$esql, $params] = get_enrolled_sql(context_course::instance($course->id), 'moodle/course:isincompletionreports');
        [$where, $whereparams] = self::visible_learners($course, 'x.userid');
        return [
            "FROM {block_xp} x JOIN ({$esql}) je ON je.id = x.userid WHERE x.courseid = :xpcourseid AND x.xp > 0 AND {$where}",
            $params + $whereparams + ['xpcourseid' => $course->id],
        ];
    }

    /**
     * Condition that keeps a teacher in a course with separate groups to the learners of the own groups.
     *
     * @param stdClass $course Course record.
     * @param string $field SQL field with the user id.
     * @return array SQL and parameters.
     */
    protected static function visible_learners(stdClass $course, string $field): array {
        global $DB, $USER;
        $isseparate = (int) groups_get_course_groupmode($course) === SEPARATEGROUPS;
        if (!$isseparate || has_capability('moodle/site:accessallgroups', context_course::instance($course->id))) {
            return ['1 = 1', []];
        }
        $groups = array_keys(groups_get_all_groups($course->id, $USER->id, $course->defaultgroupingid, 'g.*', false, true));
        if (!$groups) {
            return ['1 = 0', []];
        }
        [$gsql, $params] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, 'xpgroup');
        return ["{$field} IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid {$gsql})", $params];
    }
}
