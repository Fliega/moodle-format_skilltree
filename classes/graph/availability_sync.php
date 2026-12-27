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
 * Mirrors skill tree prerequisites into Moodle section access restrictions.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

use cm_info;
use core_availability\tree;
use course_modinfo;
use format_skilltree\manager;
use section_info;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Two-way bridge between prerequisite links and the section "availability" JSON.
 *
 * For a link A to B, section B gets the conditions that mean "A is mastered": a completion condition for every tracked
 * activity in A, or a grade condition for every graded one when A is mastered by grade. A test-out activity is an
 * alternative to all of them.
 * The conditions the format adds are kept as one nested block, and a copy of that block is stored in the
 * hidden section option 'skilltreesync'. On the next sync only that block is replaced, so restrictions
 * added by the teacher stay untouched.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class availability_sync {
    /** @var string Section format option holding the block this format last wrote. */
    public const OPTION = 'skilltreesync';

    /**
     * Activities of a section that learners can be asked for, in course order, with those of its subsections.
     *
     * Hidden activities are left out, unless the whole section is hidden: that says nothing about the single activity.
     * The course decides whether subsections count.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param section_info $section Section.
     * @param bool $hidden Whether to list hidden activities as well.
     * @return \cm_info[]
     */
    public static function section_cms(course_modinfo $modinfo, section_info $section, bool $hidden = false): array {
        $subsections = manager::counts_subsections((int) $modinfo->get_course_id());
        $result = [];
        foreach ($modinfo->get_sections()[$section->section] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            if (!empty($cm->deletioninprogress) || (!$hidden && !$cm->visible && $section->visible)) {
                continue;
            }
            $inner = $cm->modname === 'subsection' ? $cm->get_delegated_section_info() : null;
            if ($inner) {
                $result = $subsections ? array_merge($result, self::section_cms($modinfo, $inner, $hidden)) : $result;
            } else {
                $result[] = $cm;
            }
        }
        return $result;
    }

    /**
     * Activities of a section that track completion and that learners can be asked for.
     *
     * @param course_modinfo $modinfo Course module info.
     * @param int $sectionid Section id.
     * @param bool $hidden Whether to list hidden activities as well.
     * @return \cm_info[]
     */
    public static function tracked_cms(course_modinfo $modinfo, int $sectionid, bool $hidden = false): array {
        $section = $modinfo->get_section_info_by_id($sectionid, IGNORE_MISSING);
        if (!$section) {
            return [];
        }
        return array_values(array_filter(
            self::section_cms($modinfo, $section, $hidden),
            fn(cm_info $cm): bool => $cm->completion != COMPLETION_TRACKING_NONE
        ));
    }

    /**
     * The block of conditions that the format should own on a section.
     *
     * "and" links must all be met; of the "or" links one is enough. "recommended" links and links with
     * syncavailability off add nothing. A prerequisite section without tracked activities is always met.
     *
     * @param array $requirements Requirements per section id from {@see mastery::requirements()}.
     * @param int $sectionid Target section id.
     * @param stdClass[] $edges All edges of the course.
     * @return stdClass|null
     */
    public static function build_block(array $requirements, int $sectionid, array $edges): ?stdClass {
        $all = [];
        $any = [];
        $anymet = false;
        foreach ($edges as $edge) {
            if ((int) $edge->tosectionid !== $sectionid || empty($edge->syncavailability) || $edge->edgetype === 'recommended') {
                continue;
            }
            $requirement = $requirements[(int) $edge->fromsectionid] ?? null;
            $condition = $requirement ? mastery::condition($requirement) : null;
            if ($edge->edgetype === 'or') {
                $anymet = $anymet || $condition === null;
                $any[] = $condition;
            } else if ($condition !== null) {
                $all[] = $condition;
            }
        }
        $any = array_values(array_filter($any));
        if (!$anymet && count($any) === 1) {
            $all[] = $any[0];
        } else if (!$anymet && $any) {
            $all[] = (object) ['op' => tree::OP_OR, 'c' => $any];
        }
        return $all ? (object) ['op' => tree::OP_AND, 'c' => $all] : null;
    }

    /**
     * Replaces the format's block in one section's availability, keeping everything else.
     *
     * @param stdClass $course Course record.
     * @param section_info $section Section.
     * @param stdClass|null $block New block, or null to remove it.
     * @return bool Whether the section changed.
     */
    public static function apply(stdClass $course, section_info $section, ?stdClass $block): bool {
        $format = course_get_format($course);
        $options = $format->get_format_options($section);
        $previous = (string) ($options[self::OPTION] ?? '');
        $newblock = $block === null ? '' : json_encode($block);
        $current = $section->availability === null ? null : (string) $section->availability;
        $updated = self::merge($current, $previous === '' ? null : json_decode($previous), $block);
        if ($updated === $current && $newblock === $previous) {
            return false;
        }
        if ($updated !== $current) {
            if ($updated !== null) {
                // Throws if the result is not a valid tree, so nothing invalid is stored.
                new tree(json_decode($updated));
            }
            course_update_section($course, $section, ['availability' => $updated]);
        }
        self::store_block($format, (int) $section->id, $newblock);
        return true;
    }

    /**
     * Notes the block that the format has written into a section.
     *
     * Moodle deletes the section options of a format when a course leaves it, so the node keeps a copy.
     *
     * @param \core_courseformat\base $format Course format.
     * @param int $sectionid Section id.
     * @param string $block Block as JSON, empty for none.
     */
    protected static function store_block(\core_courseformat\base $format, int $sectionid, string $block): void {
        global $DB;
        $format->update_section_format_options(['id' => $sectionid, self::OPTION => $block]);
        $DB->set_field('format_skilltree_nodes', 'syncblock', $block === '' ? null : $block, ['sectionid' => $sectionid]);
    }

    /**
     * Removes the previous block from an availability JSON string and adds the new one.
     *
     * The string is returned unchanged when there is nothing to remove or add.
     *
     * @param string|null $json Current availability JSON.
     * @param stdClass|null $previous Block the format wrote last time.
     * @param stdClass|null $block Block to add.
     * @return string|null New availability JSON, null for no restriction.
     */
    public static function merge(?string $json, ?stdClass $previous, ?stdClass $block): ?string {
        $json = ($json === null || $json === '') ? null : $json;
        $root = $json === null ? null : json_decode($json);
        $removed = $previous !== null && self::remove_block($root, $previous);
        if (!$removed && $block === null) {
            return $json;
        }
        if ($block !== null) {
            $root = self::add_block($root, $block);
        }
        return $root === null ? null : json_encode($root);
    }

    /**
     * Removes a block from the top level of an "and" root.
     *
     * @param stdClass|null $root Decoded root, set to null when it ends up empty.
     * @param stdClass $block Block to remove.
     * @return bool Whether the block was found.
     */
    protected static function remove_block(?stdClass &$root, stdClass $block): bool {
        if ($root === null || $root->op !== tree::OP_AND) {
            return false;
        }
        $needle = json_encode($block);
        foreach ($root->c as $i => $child) {
            if (json_encode($child) === $needle) {
                array_splice($root->c, $i, 1);
                array_splice($root->showc, $i, 1);
                if (!$root->c) {
                    $root = null;
                }
                return true;
            }
        }
        return false;
    }

    /**
     * Adds a block to a root, wrapping the root in an "and" when it is not one.
     *
     * @param stdClass|null $root Decoded root.
     * @param stdClass $block Block to add.
     * @return stdClass New root.
     */
    protected static function add_block(?stdClass $root, stdClass $block): stdClass {
        if ($root === null) {
            $root = (object) ['op' => tree::OP_AND, 'c' => [], 'showc' => []];
        } else if ($root->op !== tree::OP_AND) {
            $show = $root->show ?? true;
            unset($root->show);
            $root = (object) ['op' => tree::OP_AND, 'c' => [$root], 'showc' => [$show]];
        }
        $root->c[] = $block;
        $root->showc[] = true;
        return $root;
    }

    /**
     * Updates every section of a course to match its edges.
     *
     * @param stdClass $course Course record.
     * @param stdClass[] $edges All edges of the course.
     * @return int Number of sections changed.
     */
    public static function sync_course(stdClass $course, array $edges): int {
        $changed = 0;
        $modinfo = get_fast_modinfo($course);
        $requirements = self::requirements($course);
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!$section->section) {
                continue;
            }
            $block = self::build_block($requirements, (int) $section->id, $edges);
            if (self::apply($course, $section, $block)) {
                $changed++;
            }
        }
        return $changed;
    }

    /**
     * Reads prerequisite links from existing section restrictions.
     *
     * A completion or minimum grade condition on section B for an activity in another section A becomes a link A to B.
     *
     * @param stdClass $course Course record.
     * @return array List of [fromsectionid, tosectionid, edgetype], where edgetype is "and" or "or".
     */
    public static function read_links(stdClass $course): array {
        global $DB;
        $modinfo = get_fast_modinfo($course);
        $sectionofitem = null;
        $parents = self::subsection_parents($modinfo);
        $links = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!$section->section || empty($section->availability)) {
                continue;
            }
            foreach (self::required_activities(json_decode($section->availability)) as [$type, $id, $edgetype]) {
                if ($type === 'grade' && $sectionofitem === null) {
                    $sectionofitem = $DB->get_records_sql_menu(
                        "SELECT gi.id, cm.section
                           FROM {grade_items} gi
                           JOIN {modules} m ON m.name = gi.itemmodule
                           JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = gi.iteminstance
                          WHERE gi.courseid = ? AND gi.itemtype = 'mod' AND cm.course = gi.courseid",
                        [$course->id]
                    );
                }
                $from = $type === 'grade' ? (int) ($sectionofitem[$id] ?? 0) : (int) ($modinfo->get_cms()[$id]->section ?? 0);
                $from = $parents[$from] ?? $from;
                $key = $from . '-' . $section->id;
                if ($from && $from !== (int) $section->id && ($links[$key][2] ?? '') !== 'and') {
                    $links[$key] = [$from, (int) $section->id, $edgetype];
                }
            }
        }
        return array_values($links);
    }

    /**
     * What it takes to master each skill of a course.
     *
     * @param stdClass $course Course record.
     * @return array<int, array> Requirements by section id.
     */
    protected static function requirements(stdClass $course): array {
        global $DB;
        $fields = 'sectionid, masteryrule, testoutcmid, testoutmingrade';
        $nodes = $DB->get_records('format_skilltree_nodes', ['courseid' => $course->id], '', $fields);
        return mastery::requirements(get_fast_modinfo($course), $nodes);
    }

    /**
     * Finds the blocks of this format again in a course that had another format meanwhile.
     *
     * Without the section option, the next sync would take the block for a restriction of the teacher and add a second one.
     * Only an unchanged block is recognised: the copy kept in the node or, for courses that left the format before there was
     * a copy, the block that today's links and activities lead to. Everything else belongs to the teacher.
     *
     * @param stdClass $course Course record.
     * @param stdClass[] $edges Edge records.
     */
    public static function recognise_blocks(stdClass $course, array $edges): void {
        global $DB;
        $format = course_get_format($course);
        $requirements = self::requirements($course);
        $stored = $DB->get_records_menu('format_skilltree_nodes', ['courseid' => $course->id], '', 'sectionid, syncblock');
        foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $block = json_decode((string) ($stored[$sectionid] ?? '')) ?? self::build_block($requirements, $sectionid, $edges);
            $root = $section->availability ? json_decode($section->availability) : null;
            $found = is_object($block) && self::remove_block($root, $block);
            self::store_block($format, $sectionid, $found ? json_encode($block) : '');
        }
    }

    /**
     * Sections that hold a subsection, keyed by the section id of the subsection.
     *
     * @param course_modinfo $modinfo Course module info.
     * @return int[]
     */
    protected static function subsection_parents(course_modinfo $modinfo): array {
        $parents = [];
        foreach ($modinfo->get_instances_of('subsection') as $cm) {
            $inner = $cm->get_delegated_section_info();
            if ($inner) {
                $parents[(int) $inner->id] = (int) $cm->section;
            }
        }
        return $parents;
    }

    /**
     * Activities that must be completed or graded, anywhere in a tree outside negated branches.
     *
     * @param mixed $node Decoded availability tree or condition.
     * @param string $edgetype "or" inside of a branch with alternatives.
     * @return array List of [condition type, course module or grade item id, edgetype].
     */
    protected static function required_activities($node, string $edgetype = 'and'): array {
        if (!is_object($node)) {
            return [];
        }
        if (isset($node->c) && is_array($node->c)) {
            if (in_array($node->op ?? '', [tree::OP_NOT_AND, tree::OP_NOT_OR], true)) {
                return [];
            }
            $edgetype = ($node->op ?? '') === tree::OP_OR && count($node->c) > 1 ? 'or' : $edgetype;
            return array_merge([], ...array_map(fn($child): array => self::required_activities($child, $edgetype), $node->c));
        }
        $complete = in_array((int) ($node->e ?? -1), [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
        if (($node->type ?? '') === 'completion' && $complete && (int) ($node->cm ?? 0) > 0) {
            return [['completion', (int) $node->cm, $edgetype]];
        }
        if (($node->type ?? '') === 'grade' && isset($node->min) && (int) ($node->id ?? 0) > 0) {
            return [['grade', (int) $node->id, $edgetype]];
        }
        return [];
    }
}
