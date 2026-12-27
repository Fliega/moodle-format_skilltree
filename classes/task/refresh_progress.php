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
 * Refreshes the stored skill progress of a course.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\task;

use format_skilltree\manager;
use format_skilltree\progress_store;

/**
 * Ad hoc task queued when the map, the activities or the enrolments of a course change.
 *
 * Custom data: courseid.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_progress extends \core\task\adhoc_task {
    /**
     * Brings the restrictions in line with the map and measures every learner of the course.
     *
     * Clears the rows when the course left the format.
     */
    public function execute() {
        global $DB;
        $courseid = (int) ($this->get_custom_data()->courseid ?? 0);
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course || $course->format !== 'skilltree') {
            progress_store::delete_course($courseid);
            return;
        }
        manager::resync($courseid);
        $count = progress_store::refresh_course($course);
        // Restrictions depend on whether somebody has mastered a hidden skill, which may be known only now.
        if (manager::resync($courseid)) {
            progress_store::refresh_course($course);
        }
        mtrace("Refreshed the skill progress of {$count} learners in course {$courseid}.");
    }
}
