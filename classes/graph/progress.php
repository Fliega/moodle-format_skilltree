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
     * @param stdClass $course Course record.
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @param int $userid Learner id.
     * @return float|null Null when nothing in the section is graded for the learner.
     */
    public static function grade_percent(stdClass $course, course_modinfo $modinfo, int $sectionid, int $userid): ?float {
        $section = $modinfo->get_section_info_by_id($sectionid, IGNORE_MISSING);
        $percents = [];
        foreach ($section ? ($modinfo->get_sections()[$section->section] ?? []) : [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            if (!empty($cm->deletioninprogress)) {
                continue;
            }
            $grades = grade_get_grades($course->id, 'mod', $cm->modname, $cm->instance, $userid);
            foreach ($grades->items ?? [] as $item) {
                $grade = $item->grades[$userid]->grade ?? null;
                $range = (float) $item->grademax - (float) $item->grademin;
                if ($grade !== null && $range > 0) {
                    $percents[] = 100 * ((float) $grade - (float) $item->grademin) / $range;
                }
            }
        }
        return $percents ? array_sum($percents) / count($percents) : null;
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
