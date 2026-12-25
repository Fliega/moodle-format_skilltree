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

namespace format_skilltree;

use cm_info;
use completion_info;
use core_courseformat\base;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Completes the other activities of a skill once a learner has passed its test-out activity.
 *
 * The skill itself counts as mastered as soon as the test-out is passed; this class keeps activity completion, and with it
 * course completion, in line with that.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testout {
    /** @var bool Whether activities are being completed right now; the events of that need no answer. */
    protected static bool $running = false;

    /**
     * Whether completion changes come from this class.
     *
     * @return bool
     */
    public static function is_running(): bool {
        return self::$running;
    }

    /**
     * Completes what is left of every skill the learner has tested out of.
     *
     * @param stdClass $course Course record.
     * @param int $userid Learner id.
     * @param array $states States per section id from the progress class.
     * @return bool Whether an activity was completed.
     */
    public static function complete_skills(stdClass $course, int $userid, array $states): bool {
        $open = array_keys(array_filter(
            $states,
            fn(array $state): bool => !empty($state['testedout']) && $state['done'] < $state['total']
        ));
        if (!$open || self::$running || !progress_store::is_learner($course, $userid)) {
            return false;
        }
        $modinfo = get_fast_modinfo($course);
        $graph = manager::get_graph((int) $course->id);
        $completion = new completion_info($course);
        $changed = false;
        self::$running = true;
        try {
            foreach ($open as $sectionid) {
                $testoutcmid = (int) ($graph['nodes'][$sectionid]->testoutcmid ?? 0);
                foreach (graph\availability_sync::tracked_cms($modinfo, (int) $sectionid) as $cm) {
                    if ((int) $cm->id !== $testoutcmid) {
                        $changed = self::complete($completion, $cm, $userid) || $changed;
                    }
                }
            }
        } finally {
            self::$running = false;
        }
        if ($changed) {
            base::session_cache_reset($course);
        }
        return $changed;
    }

    /**
     * Marks one activity complete.
     *
     * Automatic completion would be worked out again at the next visit, so it is stored as an override.
     *
     * @param completion_info $completion Completion of the course.
     * @param cm_info $cm Activity.
     * @param int $userid Learner id.
     * @return bool Whether the activity was not complete before.
     */
    protected static function complete(completion_info $completion, cm_info $cm, int $userid): bool {
        $data = $completion->get_data($cm, false, $userid);
        if (in_array((int) $data->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)) {
            return false;
        }
        if ($cm->completion == COMPLETION_TRACKING_MANUAL) {
            $completion->update_state($cm, COMPLETION_COMPLETE, $userid);
            return true;
        }
        $data->completionstate = COMPLETION_COMPLETE;
        $data->timemodified = time();
        $data->overrideby = self::overrider($completion);
        $completion->internal_set_data($cm, $data);
        return true;
    }

    /**
     * Who the override is recorded for: the grader when they may override completion, else the primary administrator.
     *
     * @param completion_info $completion Completion of the course.
     * @return int User id.
     */
    protected static function overrider(completion_info $completion): int {
        global $USER;
        return !empty($USER->id) && $completion->user_can_override_completion($USER) ? (int) $USER->id : (int) get_admin()->id;
    }
}
