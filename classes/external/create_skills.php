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
use format_skilltree\manager;
use moodle_exception;

/**
 * Web service: adds sections for proposed skills at the end of a course and places them under the existing map.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_skills extends external_api {
    /** @var int Most skills added in one call. */
    public const MAX_SKILLS = 40;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'skills' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Name as plain text, empty for the default name'),
                'summary' => new external_value(PARAM_RAW, 'Summary as plain text', VALUE_DEFAULT, ''),
                'nodetier' => new external_value(PARAM_ALPHA, 'Tier', VALUE_DEFAULT, 'core'),
                'issidequest' => new external_value(PARAM_BOOL, 'Whether the skill is optional', VALUE_DEFAULT, false),
                'posx' => new external_value(PARAM_INT, 'Horizontal position', VALUE_DEFAULT, 40),
                'posy' => new external_value(PARAM_INT, 'Vertical position', VALUE_DEFAULT, 40),
            ])),
            'links' => new external_multiple_structure(new external_single_structure([
                'from' => new external_value(PARAM_INT, 'Index of the prerequisite in the list of skills'),
                'to' => new external_value(PARAM_INT, 'Index of the skill it unlocks'),
                'edgetype' => new external_value(PARAM_ALPHA, 'and, or or recommended'),
            ]), 'Links between the new skills', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * Adds the skills.
     *
     * @param int $courseid Course id.
     * @param array $skills Skills.
     * @param array $links Links between them.
     * @return array
     */
    public static function execute(int $courseid, array $skills, array $links = []): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'skills' => $skills, 'links' => $links]
        );
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('format/skilltree:managegraph', $context);
        require_capability('moodle/course:update', $context);
        manager::require_skilltree_course($params['courseid']);
        if (!$params['skills'] || count($params['skills']) > self::MAX_SKILLS) {
            throw new moodle_exception('toomanyskills', 'format_skilltree', '', self::MAX_SKILLS);
        }
        return ['sectionids' => manager::add_skills($params['courseid'], $params['skills'], $params['links'])];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sectionids' => new external_multiple_structure(new external_value(PARAM_INT, 'Id of a new section')),
        ]);
    }
}
