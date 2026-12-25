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
use core_ai\manager as ai_manager;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use format_skilltree\ai\map_generator;
use format_skilltree\graph\layout_engine;
use format_skilltree\manager;
use moodle_exception;

/**
 * Web service: proposes a map from a pasted syllabus through the AI providers of the site, without saving it.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_generate_graph extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'syllabustext' => new external_value(PARAM_RAW, 'Syllabus, at most 8000 characters'),
            'mode' => new external_value(PARAM_ALPHAEXT, 'new_sections or map_existing_sections'),
        ]);
    }

    /**
     * Returns the proposal.
     *
     * @param int $courseid Course id.
     * @param string $syllabustext Syllabus.
     * @param string $mode What to propose.
     * @return array
     * @throws moodle_exception When the helper is off, the policy is not accepted or no usable answer came back.
     */
    public static function execute(int $courseid, string $syllabustext, string $mode): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'syllabustext' => $syllabustext, 'mode' => $mode]
        );
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('format/skilltree:managegraph', $context);
        manager::require_skilltree_course($params['courseid']);
        if (!map_generator::is_available($context)) {
            throw new moodle_exception('aiunavailable', 'format_skilltree');
        }
        if (!ai_manager::get_user_policy_status((int) $USER->id)) {
            throw new moodle_exception('aipolicyneeded', 'format_skilltree');
        }
        $text = trim($params['syllabustext']);
        if ($text === '' || \core_text::strlen($text) > map_generator::MAX_TEXT) {
            throw new moodle_exception('aisyllabuslength', 'format_skilltree', '', map_generator::MAX_TEXT);
        }
        $mode = $params['mode'] === map_generator::MODE_NEW ? map_generator::MODE_NEW : map_generator::MODE_EXISTING;

        // A model may need a minute; other pages of the teacher must not wait for it.
        \core\session\manager::write_close();
        \core_php_time_limit::raise(300);
        $proposal = map_generator::generate(get_course($params['courseid']), $text, $mode);

        $links = array_map(fn(array $link): array => [$link['from'], $link['to']], $proposal['links']);
        $positions = layout_engine::auto_layout(array_keys($proposal['skills']), $links, manager::tree_mode($params['courseid']));
        foreach ($positions as $i => [$x, $y]) {
            $proposal['positions'][] = ['index' => $i, 'posx' => $x, 'posy' => $y];
        }
        return $proposal;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'skills' => new external_multiple_structure(new external_single_structure([
                'sectionid' => new external_value(PARAM_INT, 'Section id, 0 for a new skill'),
                'name' => new external_value(PARAM_RAW, 'Name as plain text'),
                'summary' => new external_value(PARAM_RAW, 'One sentence as plain text'),
                'nodetier' => new external_value(PARAM_ALPHA, 'Tier'),
                'issidequest' => new external_value(PARAM_BOOL, 'Whether the skill is optional'),
            ])),
            'links' => new external_multiple_structure(new external_single_structure([
                'from' => new external_value(PARAM_INT, 'Index of the prerequisite in the list of skills'),
                'to' => new external_value(PARAM_INT, 'Index of the skill it unlocks'),
                'edgetype' => new external_value(PARAM_ALPHA, 'and, or or recommended'),
            ])),
            'positions' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Index of the skill'),
                'posx' => new external_value(PARAM_INT, 'Horizontal position in pixels'),
                'posy' => new external_value(PARAM_INT, 'Vertical position in pixels'),
            ])),
        ]);
    }
}
