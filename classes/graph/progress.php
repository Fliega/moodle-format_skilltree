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
 * Per-learner state of each skill node.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

use completion_info;
use course_modinfo;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Works out whether each node is locked, available, in progress or mastered for one learner.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var string Prerequisites not met yet. */
    public const STATE_LOCKED = 'locked';

    /** @var string Open, nothing done yet. */
    public const STATE_AVAILABLE = 'available';

    /** @var string Open, some activities done. */
    public const STATE_IN_PROGRESS = 'in_progress';

    /** @var string Mastery rule met. */
    public const STATE_MASTERED = 'mastered';

    /**
     * States of all nodes for a learner.
     *
     * Each entry holds: state, done, total, percent (0-100), mastered (bool), met (bool, counts as a met
     * prerequisite), waived (bool, not mastered and not needed for a tier), testedout (bool), missing (section ids of
     * unmet prerequisites) and xp (points earned).
     *
     * @param stdClass $course Course record.
     * @param int $userid Learner id.
     * @param stdClass[] $nodes Node records keyed by section id.
     * @param stdClass[] $edges Edge records.
     * @return array<int, array>
     */
    public static function get_states(stdClass $course, int $userid, array $nodes, array $edges): array {
        $modinfo = get_fast_modinfo($course, $userid);
        $requirements = self::requirements($course, $modinfo, $nodes);
        $sections = [];
        $cmids = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $sections[$sectionid] = self::describe($requirements[$sectionid], $nodes[$sectionid] ?? null);
            $sections[$sectionid]['open'] = $section->uservisible || $section->available;
            $cmids = array_merge(
                $cmids,
                $sections[$sectionid]['cms'],
                $sections[$sectionid]['hidden'],
                (array) ($sections[$sectionid]['testout']['cmid'] ?? [])
            );
        }
        $completed = self::bulk_completions($cmids, [$userid]);
        $grades = self::bulk_grades($sections, [$userid]);
        $stored = self::stored_mastery($sections, [$userid]);
        return self::evaluate($sections, $edges, $completed[$userid] ?? [], $grades[$userid] ?? [], $stored[$userid] ?? []);
    }

    /**
     * Decodes and validates a stored mastery rule.
     *
     * @param string|null $json Stored JSON.
     * @return array Rule with 'type' completion or grade, and 'min' for grade.
     */
    public static function decode_rule(?string $json): array {
        $rule = $json ? json_decode($json, true) : null;
        if (is_array($rule) && ($rule['type'] ?? '') === 'grade') {
            return ['type' => 'grade', 'min' => max(0, min(100, (int) ($rule['min'] ?? 80)))];
        }
        return ['type' => 'completion'];
    }

    /**
     * Requirements of all sections; activities count only while completion tracking is on in the course.
     *
     * @param stdClass $course Course record.
     * @param course_modinfo $modinfo Course module info.
     * @param stdClass[] $nodes Node records keyed by section id.
     * @return array<int, array>
     */
    protected static function requirements(stdClass $course, course_modinfo $modinfo, array $nodes): array {
        $requirements = mastery::requirements($modinfo, $nodes);
        if (!(new completion_info($course))->is_enabled()) {
            foreach ($requirements as $sectionid => $requirement) {
                $requirements[$sectionid]['cms'] = [];
                $requirements[$sectionid]['hidden'] = [];
            }
        }
        return $requirements;
    }

    /**
     * What decides about the mastery of a section, before the results of a learner are known.
     *
     * @param array $requirement Entry of mastery::requirements().
     * @param stdClass|null $node Node record of the section.
     * @return array The requirement and the xp.
     */
    protected static function describe(array $requirement, ?stdClass $node): array {
        return $requirement + ['xp' => (int) ($node->xppoints ?? 0)];
    }

    /**
     * States of all sections for one learner.
     *
     * @param array $sections Section data from describe(), with the open flag, keyed by section id.
     * @param stdClass[] $edges Edge records.
     * @param int[] $completed Completion states of completed activities of the learner, keyed by course module id.
     * @param float[] $grades Grades of the learner in percent, keyed by grade item id.
     * @param bool[] $stored Entry of stored_mastery() for the learner.
     * @return array<int, array>
     */
    protected static function evaluate(array $sections, array $edges, array $completed, array $grades, array $stored): array {
        $info = [];
        foreach ($sections as $sectionid => $section) {
            $info[$sectionid] = self::measure($section, $completed, $grades, isset($stored[$sectionid]));
        }
        foreach ($info as $sectionid => $item) {
            $missing = self::missing_prerequisites($sectionid, $edges, $info);
            $info[$sectionid]['missing'] = $missing;
            $info[$sectionid]['state'] = self::state($item, $missing);
            unset($info[$sectionid]['open']);
        }
        return $info;
    }

    /**
     * States of all nodes for many learners at once, for the teacher overview.
     *
     * Completion and grades are read in bulk. A section counts as open when it is visible and its
     * prerequisites are met; other access restrictions set by teachers are not evaluated here.
     *
     * @param stdClass $course Course record.
     * @param int[] $userids Learner ids.
     * @param stdClass[] $nodes Node records keyed by section id.
     * @param stdClass[] $edges Edge records.
     * @return array<int, array<int, array>> Per user id, the same entries as get_states().
     */
    public static function get_states_for_users(stdClass $course, array $userids, array $nodes, array $edges): array {
        $modinfo = get_fast_modinfo($course);
        $requirements = self::requirements($course, $modinfo, $nodes);
        $sections = [];
        $cmids = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $sections[$sectionid] = self::describe($requirements[$sectionid], $nodes[$sectionid] ?? null);
            $sections[$sectionid]['open'] = (bool) $section->visible;
            $cmids = array_merge(
                $cmids,
                $sections[$sectionid]['cms'],
                $sections[$sectionid]['hidden'],
                (array) ($sections[$sectionid]['testout']['cmid'] ?? [])
            );
        }
        $completed = self::bulk_completions($cmids, $userids);
        $grades = self::bulk_grades($sections, $userids);
        $stored = self::stored_mastery($sections, $userids);
        $result = [];
        foreach ($userids as $userid) {
            $result[(int) $userid] = self::evaluate(
                $sections,
                $edges,
                $completed[$userid] ?? [],
                $grades[$userid] ?? [],
                $stored[$userid] ?? []
            );
        }
        return $result;
    }

    /**
     * Measures one section for one learner from bulk data.
     *
     * @param array $section Section data: requirement, xp and open.
     * @param int[] $completed Completion states of the learner by course module id.
     * @param float[] $grades Grades of the learner in percent by grade item id.
     * @param bool $stored Whether the learner had mastered the section before its graded activities were hidden.
     * @return array
     */
    protected static function measure(array $section, array $completed, array $grades, bool $stored): array {
        $cmids = $section['cms'];
        if ($section['hidden'] && !array_diff_key(array_flip($section['hidden']), $completed)) {
            $cmids = $section['hidden'];
        }
        $total = count($cmids);
        $done = count(array_filter($cmids, fn(int $cmid): bool => isset($completed[$cmid])));
        $testedout = $section['testout'] && mastery::passed_testout($section['testout'], $completed, $grades);
        if ($section['min'] !== null) {
            $reached = array_filter(
                $section['items'],
                fn(array $item): bool => isset($grades[$item['id']]) && $grades[$item['id']] >= $section['min']
            );
            $mastered = count($reached) === count($section['items']);
        } else {
            $mastered = $total > 0 && $done === $total;
        }
        $mastered = $mastered || $testedout || $stored;
        return [
            'done' => $done,
            'total' => $total,
            'percent' => $total ? (int) floor(100 * $done / $total) : 0,
            'mastered' => $mastered,
            'testedout' => (bool) $testedout,
            'met' => $mastered || $section['waived'] || ($section['min'] === null && $total === 0),
            'waived' => !$mastered && $section['waived'],
            'xp' => $mastered ? $section['xp'] : 0,
            'open' => $section['open'],
        ];
    }

    /**
     * Skills that learners had mastered before the activities that decide about them were hidden.
     *
     * @param array $sections Section data keyed by section id.
     * @param int[] $userids Learner ids.
     * @return array<int, array<int, bool>> Per user id, true by section id.
     */
    protected static function stored_mastery(array $sections, array $userids): array {
        global $DB;
        $sectionids = array_keys(array_filter($sections, fn(array $section): bool => $section['stored']));
        $result = [];
        if (!$sectionids) {
            return $result;
        }
        [$ssql, $sparams] = $DB->get_in_or_equal($sectionids, SQL_PARAMS_NAMED, 's');
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $rows = $DB->get_records_select(
                'format_skilltree_progress',
                "sectionid {$ssql} AND userid {$usql} AND state = :state",
                $sparams + $uparams + ['state' => self::STATE_MASTERED],
                '',
                'id, userid, sectionid'
            );
            foreach ($rows as $row) {
                $result[(int) $row->userid][(int) $row->sectionid] = true;
            }
        }
        return $result;
    }

    /**
     * Completed course modules per learner.
     *
     * @param int[] $cmids Course module ids.
     * @param int[] $userids Learner ids.
     * @return array<int, array<int, int>> Per user id, completion states by course module id.
     */
    protected static function bulk_completions(array $cmids, array $userids): array {
        global $DB;
        $result = [];
        if (!$cmids || !$userids) {
            return $result;
        }
        [$cmsql, $cmparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $params = $cmparams + $uparams + ['complete' => COMPLETION_COMPLETE, 'pass' => COMPLETION_COMPLETE_PASS];
            $rs = $DB->get_recordset_select(
                'course_modules_completion',
                "coursemoduleid {$cmsql} AND userid {$usql} AND completionstate IN (:complete, :pass)",
                $params,
                '',
                'id, userid, coursemoduleid, completionstate'
            );
            foreach ($rs as $row) {
                $result[(int) $row->userid][(int) $row->coursemoduleid] = (int) $row->completionstate;
            }
            $rs->close();
        }
        return $result;
    }

    /**
     * Grades that decide about mastery, in percent. Hidden grades do not count.
     *
     * @param array $sections Section data keyed by section id.
     * @param int[] $userids Learner ids.
     * @return array<int, array<int, float>> Per user id and grade item id.
     */
    protected static function bulk_grades(array $sections, array $userids): array {
        global $DB;
        $items = [];
        foreach ($sections as $section) {
            $used = $section['items'];
            if (!empty($section['testout']['item'])) {
                $used[] = $section['testout']['item'];
            }
            $items += array_column($used, null, 'id');
        }
        if (!$items || !$userids) {
            return [];
        }
        $percents = [];
        [$isql, $iparams] = $DB->get_in_or_equal(array_keys($items), SQL_PARAMS_NAMED, 'gi');
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $rs = $DB->get_recordset_select(
                'grade_grades',
                "itemid {$isql} AND userid {$usql} AND finalgrade IS NOT NULL AND hidden <> 1 AND hidden <= :now",
                $iparams + $uparams + ['now' => time()],
                '',
                'id, itemid, userid, finalgrade'
            );
            foreach ($rs as $row) {
                $item = $items[(int) $row->itemid];
                $percents[(int) $row->userid][(int) $row->itemid] =
                    100 * ((float) $row->finalgrade - $item['grademin']) / $item['range'];
            }
            $rs->close();
        }
        return $percents;
    }

    /**
     * Prerequisites of a node that block it.
     *
     * All "and" prerequisites must be met and, if there are "or" prerequisites, at least one of them.
     * Recommended links never block.
     *
     * @param int $sectionid Section id.
     * @param stdClass[] $edges Edge records.
     * @param array $info Measured sections.
     * @return int[] Section ids of the prerequisites still to master.
     */
    protected static function missing_prerequisites(int $sectionid, array $edges, array $info): array {
        $missing = [];
        $any = [];
        $anymet = false;
        foreach ($edges as $edge) {
            $from = (int) $edge->fromsectionid;
            if ((int) $edge->tosectionid !== $sectionid || $edge->edgetype === 'recommended' || !isset($info[$from])) {
                continue;
            }
            if ($edge->edgetype === 'or') {
                $any[] = $from;
                $anymet = $anymet || $info[$from]['met'];
            } else if (!$info[$from]['met']) {
                $missing[] = $from;
            }
        }
        if ($any && !$anymet) {
            $missing = array_merge($missing, $any);
        }
        return $missing;
    }

    /**
     * Final state from measured progress and missing prerequisites.
     *
     * @param array $info Measured section.
     * @param int[] $missing Missing prerequisites.
     * @return string One of the STATE_* constants.
     */
    protected static function state(array $info, array $missing): string {
        if ($info['mastered']) {
            return self::STATE_MASTERED;
        }
        if ($missing || !$info['open']) {
            return self::STATE_LOCKED;
        }
        return $info['done'] > 0 ? self::STATE_IN_PROGRESS : self::STATE_AVAILABLE;
    }
}
