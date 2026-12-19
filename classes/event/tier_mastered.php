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
 * Event fired when a learner masters every skill of a tier.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\event;

/**
 * A learner mastered every skill of a tier.
 *
 * Other data: tier (foundation, core, elective or capstone).
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tier_mastered extends \core\event\base {
    /**
     * Sets the basic event properties.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'format_skilltree_awards';
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventtiermastered', 'format_skilltree');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->relateduserid}' mastered every skill of the tier '{$this->other['tier']}' " .
            "in the course with id '{$this->courseid}'.";
    }

    /**
     * Link to the course page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * Checks the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel !== CONTEXT_COURSE) {
            throw new \coding_exception('The context must be a course context.');
        }
        if (empty($this->relateduserid)) {
            throw new \coding_exception('The relateduserid must be set.');
        }
        if (!isset($this->other['tier'])) {
            throw new \coding_exception("The 'tier' value must be set in other.");
        }
    }

    /**
     * Awards are not restored, so the object is not mapped.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'format_skilltree_awards', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Other data holds a tier name only.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
