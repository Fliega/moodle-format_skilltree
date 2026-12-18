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

namespace format_skilltree\output;

use context_course;
use core_external\external_api;

/**
 * Skills tab of skill tree courses in the Moodle App.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /**
     * Limits the tab to the user's courses that use the skill tree format.
     *
     * @param array $args Arguments from the app.
     * @return array
     */
    public static function mobile_init(array $args): array {
        global $USER;
        $courses = enrol_get_users_courses((int) $USER->id, true, 'id, format');
        $ids = [];
        foreach ($courses as $course) {
            if ($course->format === 'skilltree') {
                $ids[] = (int) $course->id;
            }
        }
        return [
            'templates' => [],
            'javascript' => '',
            'restrict' => ['courses' => $ids],
        ];
    }

    /**
     * Skills tab: the skills in prerequisite order with their state and what they still need.
     *
     * @param array $args Arguments from the app, including courseid.
     * @return array Template definition for the app.
     */
    public static function mobile_course_skills(array $args): array {
        global $OUTPUT, $USER;

        $courseid = (int) $args['courseid'];
        $course = get_course($courseid);
        external_api::validate_context(context_course::instance($courseid));

        $data = ['isskilltree' => $course->format === 'skilltree'];
        if ($data['isskilltree']) {
            $map = (new skillmap(course_get_format($course), (int) $USER->id))->export(false);
            $data += [
                'nodes' => $map['nodes'],
                'summary' => $map['summary'],
                'hasnodes' => $map['hasnodes'],
            ];
        }

        return [
            'templates' => [
                ['id' => 'main', 'html' => $OUTPUT->render_from_template('format_skilltree/mobile_skills', $data)],
            ],
            'javascript' => '',
            'otherdata' => '',
            'files' => [],
        ];
    }
}
