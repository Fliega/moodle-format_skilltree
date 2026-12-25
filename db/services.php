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
 * Web services of the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'format_skilltree_get_graph' => [
        'classname' => \format_skilltree\external\get_graph::class,
        'description' => 'Returns the skills, links and the current user\'s progress for a skill tree course.',
        'type' => 'read',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'format_skilltree_save_graph' => [
        'classname' => \format_skilltree\external\save_graph::class,
        'description' => 'Saves skill positions and styles and replaces the prerequisite links of a course.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'format/skilltree:managegraph',
    ],
    'format_skilltree_auto_layout' => [
        'classname' => \format_skilltree\external\auto_layout::class,
        'description' => 'Proposes positions for every skill in a layout mode, without saving them.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'format/skilltree:managegraph',
    ],
    'format_skilltree_autobuild_graph' => [
        'classname' => \format_skilltree\external\autobuild_graph::class,
        'description' => 'Proposes tiers, links and positions from the sections and restrictions of a course.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'format/skilltree:managegraph',
    ],
    'format_skilltree_ai_generate_graph' => [
        'classname' => \format_skilltree\external\ai_generate_graph::class,
        'description' => 'Proposes a skill map from a syllabus through the AI providers of the site.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'format/skilltree:managegraph',
    ],
    'format_skilltree_create_skills' => [
        'classname' => \format_skilltree\external\create_skills::class,
        'description' => 'Adds new skills, each with its own section, at the end of a course.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'format/skilltree:managegraph, moodle/course:update',
    ],
];
