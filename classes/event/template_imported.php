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
 * Event fired when a skill map template is imported from a file.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\event;

/**
 * A teacher imported a template file into the template library.
 *
 * Other data: skills (number of skills in the template).
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_imported extends \core\event\base {
    /**
     * Sets the basic event properties.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'format_skilltree_templates';
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventtemplateimported', 'format_skilltree');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' " .
            "imported the template with id '{$this->objectid}' ({$this->other['skills']} skills) " .
            "from a file in the course with id '{$this->courseid}'.";
    }

    /**
     * Link to the template library of the course.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/course/format/skilltree/templates.php', ['id' => $this->courseid]);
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
        if (!isset($this->other['skills'])) {
            throw new \coding_exception("The 'skills' value must be set in other.");
        }
    }

    /**
     * Templates are site-wide and not part of course backups, so the object is not mapped.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'format_skilltree_templates', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Other data holds a count only.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
