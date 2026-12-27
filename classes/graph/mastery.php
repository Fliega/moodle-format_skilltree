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

namespace format_skilltree\graph;

use cm_info;
use core_availability\tree;
use course_modinfo;
use format_skilltree\progress_store;
use section_info;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * What a learner has to do to master a skill, read once and used twice: by the map and by the section restrictions.
 *
 * A requirement holds the tracked activities (cms), the graded activities that count (items), the lowest grade for them
 * (min, null when completion decides) and the test-out activity, if there is a usable one.
 *
 * Hiding activities takes nothing away from learners. Once every tracked activity of a skill is hidden, those are listed
 * (hidden): who has completed them all stays a master, and so does everybody whose stored state says so (stored). Such a
 * skill no longer locks others (waived), and a hidden test-out activity stays an alternative in restrictions (hiddentestout).
 *
 * If nobody has mastered a skill whose activities are all hidden, they are not published yet: they count, and the skill
 * waits for them.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mastery {
    /**
     * Requirements of every section that has a node or an activity.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param stdClass[] $nodes Node records keyed by section id.
     * @return array<int, array> Per section id: cms, items, min, testout, hiddentestout, hidden, stored and waived.
     */
    public static function requirements(course_modinfo $modinfo, array $nodes): array {
        $gradeitems = null;
        $everyitem = null;
        $result = [];
        $closed = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $node = $nodes[$sectionid] ?? null;
            $rule = progress::decode_rule($node->masteryrule ?? null);
            $testoutcmid = (int) ($node->testoutcmid ?? 0);
            if ($gradeitems === null && ($testoutcmid || $rule['type'] === 'grade')) {
                $gradeitems = self::grade_items((int) $modinfo->get_course_id());
            }
            $requirement = [
                'cms' => self::tracked_ids($modinfo, $sectionid),
                'items' => [],
                'min' => null,
                'testout' => $testoutcmid ? self::testout($modinfo, $sectionid, $node, $gradeitems) : null,
                'hiddentestout' => null,
                'hidden' => [],
                'stored' => $testoutcmid && self::is_hidden_activity($modinfo, $testoutcmid, $section),
                'waived' => false,
            ];
            if ($rule['type'] === 'grade') {
                $requirement['items'] = self::section_items($modinfo, $sectionid, $gradeitems);
                // Without a graded activity the grade can never be reached, so completion decides until there is one.
                $requirement['min'] = $requirement['items'] ? $rule['min'] : null;
                if (!$requirement['items'] && self::has_hidden_grades($modinfo, $section)) {
                    $requirement['stored'] = true;
                    $requirement['waived'] = true;
                }
            } else if (!$requirement['cms']) {
                $requirement['hidden'] = self::tracked_ids($modinfo, $sectionid, true);
                $requirement['stored'] = $requirement['stored'] || $requirement['hidden'];
                $requirement['waived'] = (bool) $requirement['hidden'];
            }
            if ($testoutcmid && !$requirement['testout']) {
                $everyitem = $everyitem ?? self::grade_items((int) $modinfo->get_course_id(), true);
                $requirement['hiddentestout'] = self::testout($modinfo, $sectionid, $node, $everyitem, true);
            }
            if ($requirement['waived'] || ($requirement['hiddentestout'] && $section->visible)) {
                $closed[] = $sectionid;
            }
            $result[$sectionid] = $requirement;
        }
        foreach (array_diff($closed, self::mastered_by_somebody($closed)) as $sectionid) {
            $result[$sectionid]['hiddentestout'] = null;
            if ($result[$sectionid]['waived']) {
                $result[$sectionid]['cms'] = self::tracked_ids($modinfo, $sectionid, true);
                $result[$sectionid]['hidden'] = [];
                $result[$sectionid]['waived'] = false;
            }
        }
        return $result;
    }

    /**
     * Sections that at least one learner has mastered, from the stored progress.
     *
     * @param int[] $sectionids Section ids.
     * @return int[] Those of them with a master.
     */
    protected static function mastered_by_somebody(array $sectionids): array {
        global $DB;
        if (!$sectionids) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($sectionids, SQL_PARAMS_NAMED);
        return array_map('intval', $DB->get_fieldset_select(
            progress_store::TABLE,
            'DISTINCT sectionid',
            "sectionid {$sql} AND state = :state",
            $params + ['state' => progress::STATE_MASTERED]
        ));
    }

    /**
     * Ids of the activities of a section that track completion.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @param bool $hidden Whether to list hidden activities as well.
     * @return int[]
     */
    protected static function tracked_ids(course_modinfo $modinfo, int $sectionid, bool $hidden = false): array {
        $cms = availability_sync::tracked_cms($modinfo, $sectionid, $hidden);
        return array_map(fn(cm_info $cm): int => (int) $cm->id, $cms);
    }

    /**
     * Whether an activity of a visible section is hidden.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param int $cmid Course module id.
     * @param section_info $section Section of the skill.
     * @return bool
     */
    protected static function is_hidden_activity(course_modinfo $modinfo, int $cmid, section_info $section): bool {
        $cm = $modinfo->get_cms()[$cmid] ?? null;
        return $cm && $cm->section == $section->id && !$cm->visible && $section->visible && empty($cm->deletioninprogress);
    }

    /**
     * Whether a section has hidden activities with a grade.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param section_info $section Section.
     * @return bool
     */
    protected static function has_hidden_grades(course_modinfo $modinfo, section_info $section): bool {
        global $DB;
        foreach (availability_sync::section_cms($modinfo, $section, true) as $cm) {
            $item = ['itemtype' => 'mod', 'itemmodule' => $cm->modname, 'iteminstance' => $cm->instance];
            if (!$cm->visible && $section->visible && $DB->record_exists('grade_items', $item)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Conditions for core access restrictions that match a requirement.
     *
     * @param array $requirement Entry of requirements().
     * @return stdClass|null A condition or nested tree, or null when nothing has to be done.
     */
    public static function condition(array $requirement): ?stdClass {
        if ($requirement['waived']) {
            return null;
        }
        if ($requirement['min'] !== null) {
            $conditions = array_map(
                fn(array $item): stdClass => self::grade_condition($item['id'], $requirement['min']),
                array_values($requirement['items'])
            );
        } else {
            $conditions = array_map(
                fn(int $cmid): stdClass => (object) ['type' => 'completion', 'cm' => $cmid, 'e' => COMPLETION_COMPLETE],
                $requirement['cms']
            );
        }
        if (!$conditions) {
            return null;
        }
        $condition = count($conditions) === 1 ? $conditions[0] : (object) ['op' => tree::OP_AND, 'c' => $conditions];
        $testout = $requirement['testout'] ?? $requirement['hiddentestout'];
        if (!$testout) {
            return $condition;
        }
        return (object) ['op' => tree::OP_OR, 'c' => [$condition, self::testout_condition($testout)]];
    }

    /**
     * Whether a learner reached the grade or completion that the test-out activity asks for.
     *
     * @param array $testout Test-out part of a requirement.
     * @param array $completed Completion state per course module id.
     * @param float[] $grades Grade percentage per grade item id, without hidden grades.
     * @return bool
     */
    public static function passed_testout(array $testout, array $completed, array $grades): bool {
        if ($testout['item']) {
            return isset($grades[$testout['item']['id']]) && $grades[$testout['item']['id']] >= $testout['min'];
        }
        $state = $completed[$testout['cmid']] ?? COMPLETION_INCOMPLETE;
        return $state === COMPLETION_COMPLETE_PASS
            || ($state === COMPLETION_COMPLETE && $testout['expected'] === COMPLETION_COMPLETE);
    }

    /**
     * Activities of a section that can serve as test-out: graded with a number or tracked for completion.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param array $gradeitems Result of grade_items().
     * @return array<int, array[]> Per section id: cmid, name and graded.
     */
    public static function testout_choices(course_modinfo $modinfo, array $gradeitems): array {
        $result = [];
        foreach ($modinfo->get_cms() as $cm) {
            $graded = isset($gradeitems[$cm->modname . ':' . $cm->instance]);
            if (!empty($cm->deletioninprogress) || (!$graded && $cm->completion == COMPLETION_TRACKING_NONE)) {
                continue;
            }
            $result[(int) $cm->section][] = [
                'cmid' => (int) $cm->id,
                'name' => $cm->get_formatted_name(['escape' => false]),
                'graded' => $graded,
            ];
        }
        return $result;
    }

    /**
     * Usable grade items of the activities of a course: not hidden and with a range of numbers or a scale.
     *
     * @param int $courseid Course id.
     * @param bool $hidden Whether to list hidden grade items as well.
     * @return array<string, array[]> Items by "module:instance", the main grade first.
     */
    public static function grade_items(int $courseid, bool $hidden = false): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        [$typesql, $params] = $DB->get_in_or_equal([GRADE_TYPE_VALUE, GRADE_TYPE_SCALE], SQL_PARAMS_NAMED);
        $shown = '';
        if (!$hidden) {
            $shown = ' AND hidden <> 1 AND hidden <= :now';
            $params['now'] = time();
        }
        $rs = $DB->get_recordset_select(
            'grade_items',
            "courseid = :courseid AND itemtype = :itemtype AND gradetype {$typesql}{$shown}",
            $params + ['courseid' => $courseid, 'itemtype' => 'mod'],
            'itemnumber, id',
            'id, itemmodule, iteminstance, itemnumber, grademin, grademax, gradepass'
        );
        $result = [];
        foreach ($rs as $item) {
            if ((float) $item->grademax > (float) $item->grademin) {
                $result[$item->itemmodule . ':' . $item->iteminstance][] = [
                    'id' => (int) $item->id,
                    'grademin' => (float) $item->grademin,
                    'range' => (float) $item->grademax - (float) $item->grademin,
                    'gradepass' => (float) $item->gradepass,
                ];
            }
        }
        $rs->close();
        return $result;
    }

    /**
     * Graded activities of a section that learners can reach.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @param array $gradeitems Result of grade_items().
     * @return array[] Grade items.
     */
    protected static function section_items(course_modinfo $modinfo, int $sectionid, array $gradeitems): array {
        $section = $modinfo->get_section_info_by_id($sectionid, IGNORE_MISSING);
        $items = [];
        foreach ($section ? availability_sync::section_cms($modinfo, $section) : [] as $cm) {
            $items = array_merge($items, $gradeitems[$cm->modname . ':' . $cm->instance] ?? []);
        }
        return $items;
    }

    /**
     * Test-out settings of a section, or null when the activity is gone, moved, hidden or cannot be passed.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @param stdClass $node Node record.
     * @param array $gradeitems Result of grade_items().
     * @param bool $hidden Whether to look at a hidden activity, and at nothing else.
     * @return array|null cmid, item (null when completion decides), min and expected completion state.
     */
    protected static function testout(
        course_modinfo $modinfo,
        int $sectionid,
        stdClass $node,
        array $gradeitems,
        bool $hidden = false
    ): ?array {
        $cm = $modinfo->get_cms()[(int) $node->testoutcmid] ?? null;
        $section = $modinfo->get_section_info_by_id($sectionid, IGNORE_MISSING);
        if (!$cm || (int) $cm->section !== $sectionid || !empty($cm->deletioninprogress)) {
            return null;
        }
        if ($hidden ? $cm->visible : (!$cm->visible && $section && $section->visible)) {
            return null;
        }
        $item = $gradeitems[$cm->modname . ':' . $cm->instance][0] ?? null;
        $min = (float) ($node->testoutmingrade ?? 0);
        if ($min > 0) {
            return $item ? ['cmid' => (int) $cm->id, 'item' => $item, 'min' => $min, 'expected' => 0] : null;
        }
        if ($cm->completion == COMPLETION_TRACKING_NONE) {
            return null;
        }
        // An activity with a grade to pass can be completed with a fail, and a fail is no test-out.
        $haspass = $item && $item['gradepass'] > 0 && $cm->completiongradeitemnumber !== null;
        return [
            'cmid' => (int) $cm->id,
            'item' => null,
            'min' => 0.0,
            'expected' => $haspass ? COMPLETION_COMPLETE_PASS : COMPLETION_COMPLETE,
        ];
    }

    /**
     * Condition that is met once the test-out activity is passed.
     *
     * @param array $testout Test-out part of a requirement.
     * @return stdClass
     */
    protected static function testout_condition(array $testout): stdClass {
        if ($testout['item']) {
            return self::grade_condition($testout['item']['id'], $testout['min']);
        }
        return (object) ['type' => 'completion', 'cm' => $testout['cmid'], 'e' => $testout['expected']];
    }

    /**
     * Core grade condition.
     *
     * @param int $itemid Grade item id.
     * @param float $min Lowest grade in percent.
     * @return stdClass
     */
    protected static function grade_condition(int $itemid, float $min): stdClass {
        // Whole numbers stay integers, so that the stored block still equals what core writes back after a restore.
        return (object) ['type' => 'grade', 'id' => $itemid, 'min' => floor($min) === $min ? (int) $min : $min];
    }
}
