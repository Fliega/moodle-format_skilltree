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
 * Web service saving the skill tree of a course.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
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
use format_skilltree\manager;

/**
 * Web service: saves node positions and styles and replaces the links of a course.
 *
 * Node fields left null keep their stored value. An empty icon or colour clears it.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_graph extends external_api {
    /** @var string[] Optional node fields. */
    protected const OPTIONAL_FIELDS = ['nodetier', 'icon', 'colorhex', 'xppoints', 'masteryrule', 'issidequest', 'testoutcmid'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'nodes' => new external_multiple_structure(new external_single_structure([
                'sectionid' => new external_value(PARAM_INT, 'Section id'),
                'posx' => new external_value(PARAM_INT, 'Horizontal position in pixels'),
                'posy' => new external_value(PARAM_INT, 'Vertical position in pixels'),
                'nodetier' => new external_value(
                    PARAM_ALPHA,
                    'foundation, core, elective or capstone',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'icon' => new external_value(
                    PARAM_ALPHANUMEXT,
                    'Icon identifier, empty to clear',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'colorhex' => new external_value(
                    PARAM_RAW,
                    'Colour #rrggbb, empty to clear',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'xppoints' => new external_value(
                    PARAM_INT,
                    'XP for mastering the skill',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'masteryrule' => new external_value(
                    PARAM_RAW,
                    'Mastery rule JSON, empty for the default',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'issidequest' => new external_value(
                    PARAM_BOOL,
                    'Whether the skill is an optional side-quest',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'testoutcmid' => new external_value(
                    PARAM_INT,
                    'Activity of the section that masters the whole skill, 0 for none',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
                'testoutmingrade' => new external_value(
                    PARAM_FLOAT,
                    'Lowest test-out grade in percent, 0 when completion decides',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
            ]), 'Nodes to update; nodes not listed stay as they are', VALUE_DEFAULT, []),
            'edges' => new external_multiple_structure(
                get_graph::edge_structure(),
                'Every link of the course; links not listed are removed'
            ),
            'revision' => new external_value(
                PARAM_INT,
                'Revision of the map these changes are based on; saving is refused when there is a newer one. Null to replace it',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
        ]);
    }

    /**
     * Saves the graph.
     *
     * @param int $courseid Course id.
     * @param array $nodes Nodes.
     * @param array $edges Edges.
     * @param int|null $revision Revision the changes are based on, null to replace a newer one.
     * @return array
     */
    public static function execute(int $courseid, array $nodes, array $edges, ?int $revision = null): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'nodes' => $nodes, 'edges' => $edges, 'revision' => $revision]
        );
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('format/skilltree:managegraph', $context);

        $cleannodes = [];
        foreach ($params['nodes'] as $node) {
            foreach (self::OPTIONAL_FIELDS as $field) {
                if ($node[$field] === null) {
                    unset($node[$field]);
                }
            }
            $cleannodes[] = $node;
        }
        manager::require_skilltree_course($params['courseid']);
        self::check_testouts($params['courseid'], $cleannodes, $context);
        manager::save_graph($params['courseid'], $cleannodes, $params['edges'], 'editor', $params['revision']);
        return [
            'saved' => true,
            'revision' => manager::revision($params['courseid']),
            'issues' => advisor::issues(get_course($params['courseid'])),
        ];
    }

    /**
     * A test-out completes activities for learners, so changing one takes the right to override completion.
     *
     * @param int $courseid Course id.
     * @param array $nodes Nodes to save.
     * @param context_course $context Course context.
     */
    protected static function check_testouts(int $courseid, array $nodes, context_course $context): void {
        if (has_capability('moodle/course:overridecompletion', $context)) {
            return;
        }
        $stored = manager::get_graph($courseid)['nodes'];
        foreach ($nodes as $node) {
            if (!isset($node['testoutcmid'])) {
                continue;
            }
            $old = $stored[$node['sectionid']] ?? null;
            $samecm = (int) ($old->testoutcmid ?? 0) === $node['testoutcmid'];
            $samemin = !$node['testoutcmid'] || (float) ($old->testoutmingrade ?? 0) === (float) $node['testoutmingrade'];
            if (!$samecm || !$samemin) {
                require_capability('moodle/course:overridecompletion', $context);
            }
        }
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'True when the graph was saved'),
            'revision' => new external_value(PARAM_INT, 'Revision of the saved map'),
            'issues' => new external_multiple_structure(get_graph::issue_structure(), 'Findings that did not stop saving'),
        ]);
    }
}
