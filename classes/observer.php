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
 * Event observers for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use core\event\base;
use core\event\course_deleted;
use core\event\course_reset_ended;
use core\event\course_section_deleted;

/**
 * Keeps skill tree data in step with sections and activities.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /** @var array Options of a course reset that remove what learners have reached. */
    private const RESET_OPTIONS = ['reset_completion' => 1, 'reset_gradebook_grades' => 1, 'reset_gradebook_items' => 1];

    /**
     * Removes the node and links of a deleted section.
     *
     * @param course_section_deleted $event The event.
     */
    public static function section_deleted(course_section_deleted $event): void {
        manager::delete_section_data((int) $event->courseid, (int) $event->objectid);
        if (manager::is_skilltree_course((int) $event->courseid)) {
            progress_store::queue_course_refresh((int) $event->courseid);
        }
    }

    /**
     * Hidden or shown sections: measures the learners again.
     *
     * @param base $event The event.
     */
    public static function section_updated(base $event): void {
        if (manager::is_skilltree_course((int) $event->courseid)) {
            progress_store::queue_course_refresh((int) $event->courseid);
        }
    }

    /**
     * Deletes what is left of a course that had another format in the end.
     *
     * @param course_deleted $event The event.
     */
    public static function course_deleted(course_deleted $event): void {
        manager::delete_course_data((int) $event->objectid);
    }

    /**
     * New section: give it a node. Changed activities: refresh the restrictions built from them.
     *
     * Handles course_section_created, course_module_created, course_module_updated and course_module_deleted.
     *
     * @param base $event The event.
     */
    public static function course_changed(base $event): void {
        $courseid = (int) $event->courseid;
        if (!$courseid || !manager::is_skilltree_course($courseid)) {
            return;
        }
        if ($event instanceof \core\event\course_section_created) {
            manager::ensure_nodes($courseid);
        } else {
            manager::resync($courseid);
        }
        progress_store::queue_course_refresh($courseid);
    }

    /**
     * Stores the new progress of the learner and awards newly mastered tiers after a completion or grade change.
     *
     * Handles course_module_completion_updated and user_graded.
     *
     * @param base $event The event.
     */
    public static function progress_changed(base $event): void {
        global $DB;
        $courseid = (int) $event->courseid;
        $userid = (int) $event->relateduserid;
        if (!$courseid || !$userid || $courseid === SITEID || testout::is_running()) {
            return;
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        if ($course && $course->format === 'skilltree') {
            $states = progress_store::refresh_user($course, $userid);
            awards::check_user($course, $userid, $states);
        }
    }

    /**
     * Refreshes restrictions and progress when a grade item that decides about mastery may have changed.
     *
     * Handles grade_item_updated and grade_item_deleted.
     *
     * @param base $event The event.
     */
    public static function grade_items_changed(base $event): void {
        $courseid = (int) $event->courseid;
        if (!$courseid || $courseid === SITEID || !manager::is_skilltree_course($courseid)) {
            return;
        }
        foreach (manager::get_graph($courseid)['nodes'] as $node) {
            if (!empty($node->masteryrule) || !empty($node->testoutcmid)) {
                progress_store::queue_course_refresh($courseid);
                return;
            }
        }
    }

    /**
     * Refreshes the stored progress of a course when its learners change.
     *
     * Handles user_enrolment_created, user_enrolment_updated, user_enrolment_deleted and course_restored.
     *
     * @param base $event The event.
     */
    public static function learners_changed(base $event): void {
        $courseid = (int) $event->courseid;
        if ($courseid && $courseid !== SITEID && manager::is_skilltree_course($courseid)) {
            progress_store::queue_course_refresh($courseid);
        }
    }

    /**
     * Measures the learners again after a course reset, and lets them earn the tiers again when their completions are gone.
     *
     * The stored progress goes with the completions or grades, because it keeps skills whose activities were hidden.
     *
     * @param course_reset_ended $event The event.
     */
    public static function course_reset(course_reset_ended $event): void {
        $courseid = (int) $event->courseid;
        $options = $event->other['reset_options'] ?? [];
        if (!empty($options['reset_completion'])) {
            awards::delete_course_awards($courseid);
        }
        if (array_filter(array_intersect_key($options, self::RESET_OPTIONS))) {
            progress_store::delete_course($courseid);
        }
        if (manager::is_skilltree_course($courseid)) {
            progress_store::queue_course_refresh($courseid);
        }
    }
}
