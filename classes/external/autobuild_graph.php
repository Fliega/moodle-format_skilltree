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

namespace format_skilltree\external;

use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use format_skilltree\graph\autobuilder;
use format_skilltree\manager;

/**
 * Web service: proposes a map from the sections and access restrictions of a course, without saving it.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class autobuild_graph extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'includeempty' => new external_value(PARAM_BOOL, 'Include sections without activities', VALUE_DEFAULT, false),
            'enforce' => new external_value(PARAM_BOOL, 'New links lock the next skill', VALUE_DEFAULT, false),
            'treemode' => new external_value(PARAM_ALPHA, 'Layout mode, empty for the one of the course', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Returns the proposal.
     *
     * @param int $courseid Course id.
     * @param bool $includeempty Include sections without activities.
     * @param bool $enforce New links lock the next skill.
     * @param string $treemode Layout mode.
     * @return array
     */
    public static function execute(
        int $courseid,
        bool $includeempty = false,
        bool $enforce = false,
        string $treemode = ''
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'includeempty' => $includeempty,
            'enforce' => $enforce,
            'treemode' => $treemode,
        ]);
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('format/skilltree:managegraph', $context);
        manager::require_skilltree_course($params['courseid']);

        $modes = \format_skilltree::get_tree_mode_options();
        $mode = isset($modes[$params['treemode']]) ? $params['treemode'] : manager::tree_mode($params['courseid']);
        return autobuilder::propose(get_course($params['courseid']), $params['includeempty'], $params['enforce'], $mode);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'nodes' => new external_multiple_structure(new external_single_structure([
                'sectionid' => new external_value(PARAM_INT, 'Section id'),
                'posx' => new external_value(PARAM_INT, 'Horizontal position in pixels'),
                'posy' => new external_value(PARAM_INT, 'Vertical position in pixels'),
                'nodetier' => new external_value(PARAM_ALPHA, 'Proposed tier, missing when left out', VALUE_OPTIONAL),
                'issidequest' => new external_value(PARAM_BOOL, 'Proposed as side-quest', VALUE_OPTIONAL),
            ])),
            'edges' => new external_multiple_structure(get_graph::edge_structure()),
            'used' => new external_value(PARAM_INT, 'Number of skills that are part of the path'),
            'leftout' => new external_multiple_structure(new external_value(PARAM_INT, 'Section id of a skill left out')),
        ]);
    }
}
