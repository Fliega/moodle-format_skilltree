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
 * Web service returning the skill tree of a course for the current user.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\external;

use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use format_skilltree\graph\advisor;
use format_skilltree\graph\progress;
use format_skilltree\manager;
use format_skilltree\privacy\provider;

/**
 * Web service: nodes, links and the current user's state of every skill.
 *
 * Learners get the sections they can see or that are shown with restrictions. Users who can arrange the
 * map get every section and the linter's findings.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_graph extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
        ]);
    }

    /**
     * Returns the graph.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function execute(int $courseid): array {
        global $USER;
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $context = context_course::instance($courseid);
        self::validate_context($context);
        $course = get_course($courseid);
        $format = course_get_format($course);
        $canedit = has_capability('format/skilltree:managegraph', $context);

        manager::require_skilltree_course($courseid);
        $graph = manager::get_graph($courseid);
        $states = progress::get_states($course, (int) $USER->id, $graph['nodes'], $graph['edges']);
        $nodes = [];
        foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
            $node = $graph['nodes'][(int) $section->id] ?? null;
            if ($node === null || !self::is_listed($section, $canedit)) {
                continue;
            }
            $nodes[(int) $section->id] = self::export_node($node, $section, $format, $states[(int) $section->id]);
        }
        $edges = [];
        foreach ($graph['edges'] as $edge) {
            if (isset($nodes[(int) $edge->fromsectionid], $nodes[(int) $edge->tosectionid])) {
                $edges[] = [
                    'fromsectionid' => (int) $edge->fromsectionid,
                    'tosectionid' => (int) $edge->tosectionid,
                    'edgetype' => $edge->edgetype,
                    'syncavailability' => (bool) $edge->syncavailability,
                ];
            }
        }
        $options = $format->get_format_options();
        return [
            'treemode' => (string) $options['treemode'],
            'view' => (string) get_user_preferences(provider::PREFERENCE_VIEW, $options['defaultview']),
            'pinhub' => (bool) $options['pinhub'],
            'syncavailability' => (bool) $options['syncavailability'],
            'canedit' => $canedit,
            'nodes' => array_values($nodes),
            'edges' => $edges,
            'issues' => $canedit ? advisor::issues($course) : [],
        ];
    }

    /**
     * Whether a section is listed for the user.
     *
     * @param \section_info $section Section.
     * @param bool $canedit Whether the user arranges the map.
     * @return bool
     */
    protected static function is_listed(\section_info $section, bool $canedit): bool {
        return $canedit || $section->uservisible || ($section->visible && !empty($section->availableinfo));
    }

    /**
     * One node for the response.
     *
     * @param \stdClass $node Node record.
     * @param \section_info $section Section.
     * @param \core_courseformat\base $format Course format.
     * @param array $state Learner state from progress::get_states().
     * @return array
     */
    protected static function export_node(
        \stdClass $node,
        \section_info $section,
        \core_courseformat\base $format,
        array $state
    ): array {
        return [
            'sectionid' => (int) $section->id,
            'sectionnum' => (int) $section->section,
            'name' => $format->get_section_name($section),
            'visible' => (bool) $section->visible,
            'uservisible' => (bool) $section->uservisible,
            'posx' => (int) $node->posx,
            'posy' => (int) $node->posy,
            'nodetier' => (string) $node->nodetier,
            'icon' => (string) ($node->icon ?? ''),
            'colorhex' => (string) ($node->colorhex ?? ''),
            'xppoints' => (int) $node->xppoints,
            'masteryrule' => (string) ($node->masteryrule ?? ''),
            'issidequest' => !empty($node->issidequest),
            'testoutcmid' => (int) ($node->testoutcmid ?? 0),
            'testoutmingrade' => (float) ($node->testoutmingrade ?? 0),
            'testedout' => $state['testedout'],
            'state' => $state['state'],
            'done' => $state['done'],
            'total' => $state['total'],
            'percent' => $state['percent'],
            'xp' => $state['xp'],
            'missing' => $state['missing'],
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'treemode' => new external_value(PARAM_ALPHA, 'Layout mode: dag, tracks, radial or pathway'),
            'view' => new external_value(PARAM_ALPHA, 'Starting view for this user: map or list'),
            'pinhub' => new external_value(PARAM_BOOL, 'Whether section 0 is shown as a banner'),
            'syncavailability' => new external_value(PARAM_BOOL, 'Default sync setting for new links'),
            'canedit' => new external_value(PARAM_BOOL, 'Whether the user may arrange the map'),
            'nodes' => new external_multiple_structure(new external_single_structure([
                'sectionid' => new external_value(PARAM_INT, 'Section id'),
                'sectionnum' => new external_value(PARAM_INT, 'Section number'),
                'name' => new external_value(PARAM_RAW, 'Section name, formatted'),
                'visible' => new external_value(PARAM_BOOL, 'Whether the section is visible to learners'),
                'uservisible' => new external_value(PARAM_BOOL, 'Whether the user can open the section'),
                'posx' => new external_value(PARAM_INT, 'Horizontal position in pixels'),
                'posy' => new external_value(PARAM_INT, 'Vertical position in pixels'),
                'nodetier' => new external_value(PARAM_ALPHA, 'foundation, core, elective or capstone'),
                'icon' => new external_value(PARAM_ALPHANUMEXT, 'Icon identifier, empty for the default'),
                'colorhex' => new external_value(PARAM_RAW, 'Accent colour #rrggbb, empty for the theme colour'),
                'xppoints' => new external_value(PARAM_INT, 'XP for mastering the skill'),
                'masteryrule' => new external_value(PARAM_RAW, 'Mastery rule JSON, empty for all activities complete'),
                'issidequest' => new external_value(PARAM_BOOL, 'Whether the skill is an optional side-quest'),
                'testoutcmid' => new external_value(PARAM_INT, 'Activity that masters the whole skill, 0 for none'),
                'testoutmingrade' => new external_value(PARAM_FLOAT, 'Lowest test-out grade in percent, 0 when completion decides'),
                'testedout' => new external_value(PARAM_BOOL, 'Whether the user has passed the test-out activity'),
                'state' => new external_value(PARAM_ALPHAEXT, 'locked, available, in_progress or mastered'),
                'done' => new external_value(PARAM_INT, 'Tracked activities completed'),
                'total' => new external_value(PARAM_INT, 'Tracked activities'),
                'percent' => new external_value(PARAM_INT, 'Completion percentage'),
                'xp' => new external_value(PARAM_INT, 'XP earned'),
                'missing' => new external_multiple_structure(
                    new external_value(PARAM_INT, 'Section id of a prerequisite still to master')
                ),
            ])),
            'edges' => new external_multiple_structure(self::edge_structure()),
            'issues' => new external_multiple_structure(self::issue_structure()),
        ]);
    }

    /**
     * Structure of one link.
     *
     * @return external_single_structure
     */
    public static function edge_structure(): external_single_structure {
        return new external_single_structure([
            'fromsectionid' => new external_value(PARAM_INT, 'Prerequisite section id'),
            'tosectionid' => new external_value(PARAM_INT, 'Section id that the link unlocks'),
            'edgetype' => new external_value(PARAM_ALPHA, 'and, or or recommended'),
            'syncavailability' => new external_value(PARAM_BOOL, 'Whether the link is copied into access restrictions'),
        ]);
    }

    /**
     * Structure of one linter finding.
     *
     * @return external_single_structure
     */
    public static function issue_structure(): external_single_structure {
        return new external_single_structure([
            'type' => new external_value(PARAM_ALPHA, 'Finding, for example cycle, orphan, untracked or empty'),
            'blocking' => new external_value(PARAM_BOOL, 'Whether the issue stops saving'),
            'ids' => new external_multiple_structure(new external_value(PARAM_INT, 'Section id')),
            'action' => new external_value(PARAM_ALPHA, 'What helps: autobuild, completion, bulkcompletion, importxp or empty'),
            'url' => new external_value(PARAM_URL, 'Page of the action, empty for none'),
        ]);
    }
}
