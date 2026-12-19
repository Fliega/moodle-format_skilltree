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
 * Issues a newly linked tier badge to learners who earned the tier earlier.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\task;

use format_skilltree\awards;

/**
 * Ad hoc task queued when a teacher links a badge to a tier.
 *
 * Custom data: courseid and tier.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_tier_badges extends \core\task\adhoc_task {
    /**
     * Issues the badge to every learner holding the tier.
     */
    public function execute() {
        global $DB;
        $data = $this->get_custom_data();
        $course = $DB->get_record('course', ['id' => (int) ($data->courseid ?? 0)]);
        $tier = (string) ($data->tier ?? '');
        if (!$course || $course->format !== 'skilltree' || !awards::linked_badge($course, $tier)) {
            return;
        }
        $userids = $DB->get_fieldset_select(
            'format_skilltree_awards',
            'userid',
            'courseid = ? AND tier = ?',
            [$course->id, $tier]
        );
        $issued = 0;
        foreach ($userids as $userid) {
            $issued += awards::issue_badge($course, $tier, (int) $userid) ? 1 : 0;
        }
        mtrace("Issued the {$tier} tier badge to {$issued} learners in course {$course->id}.");
    }
}
