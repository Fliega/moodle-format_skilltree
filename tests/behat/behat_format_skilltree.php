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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
}
