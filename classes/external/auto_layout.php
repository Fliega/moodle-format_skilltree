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
 * Web service proposing an automatic layout for a skill tree.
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
use format_skilltree\graph\layout_engine;
use format_skilltree\manager;

/**
 * Web service: positions for every node in the given layout mode, without saving them.
 *
 * The editor shows the result as a preview and saves it with save_graph when the teacher accepts.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auto_layout extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'treemode' => new external_value(PARAM_ALPHA, 'Layout mode, empty for the course setting', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Computes the layout.
     *
     * @param int $courseid Course id.
     * @param string $treemode Layout mode.
     * @return array
     */
    public static function execute(int $courseid, string $treemode = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'treemode' => $treemode]);
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('format/skilltree:managegraph', $context);

        $mode = $params['treemode'];
        if (!array_key_exists($mode, \format_skilltree::get_tree_mode_options())) {
            $mode = manager::tree_mode($params['courseid']);
        }
        $graph = manager::get_graph($params['courseid']);
        $points = layout_engine::auto_layout(array_keys($graph['nodes']), manager::links($graph['edges']), $mode);
        $positions = [];
        foreach ($points as $sectionid => [$x, $y]) {
            $positions[] = ['sectionid' => $sectionid, 'posx' => $x, 'posy' => $y];
        }
        return ['treemode' => $mode, 'positions' => $positions];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'treemode' => new external_value(PARAM_ALPHA, 'Layout mode used'),
            'positions' => new external_multiple_structure(new external_single_structure([
                'sectionid' => new external_value(PARAM_INT, 'Section id'),
                'posx' => new external_value(PARAM_INT, 'Horizontal position in pixels'),
                'posy' => new external_value(PARAM_INT, 'Vertical position in pixels'),
            ])),
        ]);
    }
}
