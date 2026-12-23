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
     * prerequisite), missing (section ids of unmet prerequisites) and xp (points earned).
     *
     * @param stdClass $course Course record.
     * @param int $userid Learner id.
     * @param stdClass[] $nodes Node records keyed by section id.
     * @param stdClass[] $edges Edge records.
     * @return array<int, array>
     */
    public static function get_states(stdClass $course, int $userid, array $nodes, array $edges): array {
        $modinfo = get_fast_modinfo($course, $userid);
        $completion = new completion_info($course);
        $result = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $rule = self::decode_rule($nodes[$sectionid]->masteryrule ?? null);
            $result[$sectionid] = self::measure($course, $modinfo, $completion, $sectionid, $rule, $userid);
            $result[$sectionid]['xp'] = $result[$sectionid]['mastered'] ? (int) ($nodes[$sectionid]->xppoints ?? 0) : 0;
            $result[$sectionid]['open'] = $section->uservisible || $section->available;
        }
        foreach ($result as $sectionid => $info) {
            $missing = self::missing_prerequisites($sectionid, $edges, $result);
            $result[$sectionid]['missing'] = $missing;
            $result[$sectionid]['state'] = self::state($info, $missing);
            unset($result[$sectionid]['open']);
        }
        return $result;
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
     * Completion counts and mastery of one section.
     *
     * @param stdClass $course Course record.
     * @param course_modinfo $modinfo Course module info for the learner.
     * @param completion_info $completion Completion info.
     * @param int $sectionid Section id.
     * @param array $rule Decoded mastery rule.
     * @param int $userid Learner id.
     * @return array
     */
    protected static function measure(
        stdClass $course,
        course_modinfo $modinfo,
        completion_info $completion,
        int $sectionid,
        array $rule,
        int $userid
    ): array {
        $cms = $completion->is_enabled() ? availability_sync::tracked_cms($modinfo, $sectionid) : [];
        $done = 0;
        foreach ($cms as $cm) {
            $state = (int) $completion->get_data($cm, false, $userid)->completionstate;
            if ($state === COMPLETION_COMPLETE || $state === COMPLETION_COMPLETE_PASS) {
                $done++;
            }
        }
        $total = count($cms);
        $percent = $total ? (int) floor(100 * $done / $total) : 0;
        if ($rule['type'] === 'grade') {
            $grade = self::grade_percent($course, $modinfo, $sectionid, $userid);
            $mastered = $grade !== null && $grade >= $rule['min'];
        } else {
            $mastered = $total > 0 && $done === $total;
        }
        return [
            'done' => $done,
            'total' => $total,
            'percent' => $percent,
            'mastered' => $mastered,
            'met' => $mastered || ($rule['type'] === 'completion' && $total === 0),
        ];
    }

    /**
     * Average grade of the graded activities in a section, as a percentage.
     *
     * Hidden grades do not count until they are released, because the state of the skill would give them away.
     *
     * @param stdClass $course Course record.
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @param int $userid Learner id.
     * @return float|null Null when nothing in the section is graded for the learner.
     */
    public static function grade_percent(stdClass $course, course_modinfo $modinfo, int $sectionid, int $userid): ?float {
        $percents = [];
        foreach (self::section_cms($modinfo, $sectionid) as $cm) {
            $grades = grade_get_grades($course->id, 'mod', $cm->modname, $cm->instance, $userid);
            foreach ($grades->items ?? [] as $item) {
                $entry = $item->grades[$userid] ?? null;
                $grade = $entry && empty($entry->hidden) && empty($item->hidden) ? $entry->grade : null;
                $range = (float) $item->grademax - (float) $item->grademin;
                if ($grade !== null && $range > 0) {
                    $percents[] = 100 * ((float) $grade - (float) $item->grademin) / $range;
                }
            }
        }
        return $percents ? array_sum($percents) / count($percents) : null;
    }

    /**
     * Course modules of a section that are not being deleted.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @return \cm_info[]
     */
    protected static function section_cms(course_modinfo $modinfo, int $sectionid): array {
        $section = $modinfo->get_section_info_by_id($sectionid, IGNORE_MISSING);
        $result = [];
        foreach ($section ? ($modinfo->get_sections()[$section->section] ?? []) : [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            if (empty($cm->deletioninprogress)) {
                $result[] = $cm;
            }
        }
        return $result;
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
        $completion = new completion_info($course);
        $sections = [];
        $cmids = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $cms = $completion->is_enabled() ? availability_sync::tracked_cms($modinfo, $sectionid) : [];
            $sections[$sectionid] = [
                'cms' => array_map(fn($cm): int => (int) $cm->id, $cms),
                'rule' => self::decode_rule($nodes[$sectionid]->masteryrule ?? null),
                'xp' => (int) ($nodes[$sectionid]->xppoints ?? 0),
                'open' => (bool) $section->visible,
            ];
            $cmids = array_merge($cmids, $sections[$sectionid]['cms']);
        }
        $completed = self::bulk_completions($cmids, $userids);
        $grades = self::bulk_grades($course, $modinfo, $sections, $userids);
        $result = [];
        foreach ($userids as $userid) {
            $info = [];
            foreach ($sections as $sectionid => $section) {
                $info[$sectionid] = self::measure_bulk($section, $completed[$userid] ?? [], $grades[$userid][$sectionid] ?? null);
            }
            foreach ($info as $sectionid => $item) {
                $missing = self::missing_prerequisites($sectionid, $edges, $info);
                $info[$sectionid]['missing'] = $missing;
                $info[$sectionid]['state'] = self::state($item, $missing);
                unset($info[$sectionid]['open']);
            }
            $result[(int) $userid] = $info;
        }
        return $result;
    }

    /**
     * Measures one section for one learner from bulk data.
     *
     * @param array $section Section data: cms, rule, xp and open.
     * @param array $completed Completed course module ids of the learner, as keys.
     * @param float|null $grade Average grade percentage in the section, null when ungraded.
     * @return array
     */
    protected static function measure_bulk(array $section, array $completed, ?float $grade): array {
        $total = count($section['cms']);
        $done = count(array_filter($section['cms'], fn(int $cmid): bool => isset($completed[$cmid])));
        if ($section['rule']['type'] === 'grade') {
            $mastered = $grade !== null && $grade >= $section['rule']['min'];
        } else {
            $mastered = $total > 0 && $done === $total;
        }
        return [
            'done' => $done,
            'total' => $total,
            'percent' => $total ? (int) floor(100 * $done / $total) : 0,
            'mastered' => $mastered,
            'met' => $mastered || ($section['rule']['type'] === 'completion' && $total === 0),
            'xp' => $mastered ? $section['xp'] : 0,
            'open' => $section['open'],
        ];
    }

    /**
     * Completed course modules per learner.
     *
     * @param int[] $cmids Course module ids.
     * @param int[] $userids Learner ids.
     * @return array<int, array<int, bool>> Per user id, completed course module ids as keys.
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
                'id, userid, coursemoduleid'
            );
            foreach ($rs as $row) {
                $result[(int) $row->userid][(int) $row->coursemoduleid] = true;
            }
            $rs->close();
        }
        return $result;
    }

    /**
     * Average grade percentage per learner and section, for sections with a grade mastery rule. Hidden grades do not count.
     *
     * @param stdClass $course Course record.
     * @param course_modinfo $modinfo Course module info.
     * @param array $sections Section data keyed by section id.
     * @param int[] $userids Learner ids.
     * @return array<int, array<int, float>> Per user id and section id.
     */
    protected static function bulk_grades(stdClass $course, course_modinfo $modinfo, array $sections, array $userids): array {
        global $DB;
        $items = self::grade_items_by_section($course, $modinfo, $sections);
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
                [$sectionid, $min, $range] = $items[(int) $row->itemid];
                $percents[(int) $row->userid][$sectionid][] = 100 * ((float) $row->finalgrade - $min) / $range;
            }
            $rs->close();
        }
        return array_map(
            fn(array $persection): array => array_map(fn(array $list): float => array_sum($list) / count($list), $persection),
            $percents
        );
    }

    /**
     * Grade items of the activities in sections with a grade mastery rule, without hidden ones.
     *
     * @param stdClass $course Course record.
     * @param course_modinfo $modinfo Course module info.
     * @param array $sections Section data keyed by section id.
     * @return array<int, array> Per grade item id: section id, minimum grade and grade range.
     */
    protected static function grade_items_by_section(stdClass $course, course_modinfo $modinfo, array $sections): array {
        global $DB;
        $instances = [];
        foreach ($sections as $sectionid => $section) {
            if ($section['rule']['type'] !== 'grade') {
                continue;
            }
            foreach (self::section_cms($modinfo, $sectionid) as $cm) {
                $instances[$cm->modname . ':' . $cm->instance] = $sectionid;
            }
        }
        if (!$instances) {
            return [];
        }
        $items = [];
        $rs = $DB->get_recordset_select(
            'grade_items',
            'courseid = :courseid AND itemtype = :itemtype AND hidden <> 1 AND hidden <= :now',
            ['courseid' => $course->id, 'itemtype' => 'mod', 'now' => time()],
            '',
            'id, itemmodule, iteminstance, grademin, grademax'
        );
        foreach ($rs as $item) {
            $key = $item->itemmodule . ':' . $item->iteminstance;
            $range = (float) $item->grademax - (float) $item->grademin;
            if (isset($instances[$key]) && $range > 0) {
                $items[(int) $item->id] = [$instances[$key], (float) $item->grademin, $range];
            }
        }
        $rs->close();
        return $items;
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
