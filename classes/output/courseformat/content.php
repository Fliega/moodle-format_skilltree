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

namespace format_skilltree\output\courseformat;

use core_courseformat\output\local\content as content_base;
use format_skilltree\output\skillmap;
use renderer_base;

/**
 * Course page: the skill map or list for learners, the map editor above the sections while editing.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content extends content_base {
    /**
     * Template name.
     *
     * @param renderer_base $renderer The renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'format_skilltree/local/content';
    }

    /**
     * Exports the template context.
     *
     * On a single section page the core layout is kept. Otherwise learners get the map and list, with only the
     * pinned course hub rendered by core; editors get the map editor followed by every section.
     *
     * @param renderer_base $output The renderer.
     * @return \stdClass
     */
    public function export_for_template(renderer_base $output) {
        global $PAGE, $USER;
        $data = parent::export_for_template($output);
        if ($this->format->get_sectionid()) {
            return $data;
        }

        $map = new skillmap($this->format, (int) $USER->id);
        $data->skilltree = $map->export($PAGE->user_is_editing());
        return $data;
    }

    /**
     * Exports the sections that are shown below or above the map.
     *
     * Learners get only the pinned course hub. Preparing the other sections as well would cost time in large courses and
     * start scripts for elements that are not on the page.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    protected function export_sections(renderer_base $output): array {
        if ($this->format->get_sectionid() || $this->format->show_editor()) {
            return parent::export_sections($output);
        }
        $hub = $this->format->get_modinfo()->get_section_info(0);
        if (empty($this->format->get_format_options()['pinhub']) || !$hub || !$this->format->is_section_visible($hub)) {
            return [];
        }
        return [(new $this->sectionclass($this->format, $hub))->export_for_template($output)];
    }
}
