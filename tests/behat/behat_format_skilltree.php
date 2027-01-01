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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat steps and page names of the Skill tree course format.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_format_skilltree extends behat_base {
    /**
     * Pages of a skill tree course, named by the course short name.
     *
     * Recognised page names are:
     * | Page type | Identifier         | Description                      |
     * | Templates | Course short name  | Skill map template library       |
     * | Progress  | Course short name  | Learner progress overview        |
     * | Importxp  | Course short name  | Import of earlier points         |
     *
     * @param string $type Page type.
     * @param string $identifier Course short name.
     * @return moodle_url
     * @throws ExpectationException When the page type or course is unknown.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $pages = [
            'templates' => '/course/format/skilltree/templates.php',
            'progress' => '/course/format/skilltree/progress.php',
            'importxp' => '/course/format/skilltree/importxp.php',
        ];
        $path = $pages[core_text::strtolower($type)] ?? null;
        if ($path === null) {
            throw new ExpectationException("Unknown page type '{$type}' of format_skilltree.", $this->getSession());
        }
        $courseid = $this->get_course_id($identifier);
        if (!$courseid) {
            throw new ExpectationException("Unknown course '{$identifier}'.", $this->getSession());
        }
        return new moodle_url($path, ['id' => $courseid]);
    }

    /**
     * Ends the session of a person while the map is open in the browser.
     *
     * @Given the session of :username ends beside the skill map
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Another teacher saves the map with one link, one minute from now, so that the order does not depend on the clock.
     *
     * @Given another teacher saves the skill map of :course with a link from section :from to section :to
     * @param string $course Course short name.
     * @param int $from Number of the section that comes first.
     * @param int $to Number of the section that follows.
     */
    public function another_teacher_saves(string $course, int $from, int $to): void {
        global $DB;
        $courseid = (int) $this->get_course_id($course);
        $ids = $DB->get_records_menu('course_sections', ['course' => $courseid], '', 'section, id');
        \format_skilltree\manager::save_graph($courseid, [], [
            ['fromsectionid' => $ids[$from], 'tosectionid' => $ids[$to], 'edgetype' => 'recommended', 'syncavailability' => 0],
        ]);
        $DB->set_field('format_skilltree_edges', 'timemodified', time() + MINSECS, ['courseid' => $courseid]);
    }
}
