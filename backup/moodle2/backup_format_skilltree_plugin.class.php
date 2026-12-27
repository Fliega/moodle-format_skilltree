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
 * Backup support for the Skill tree course format.
 *
 * @package    format_skilltree
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds skill tree links (course level) and each skill's node (section level) to course backups.
 *
 * The graph describes the course, not learners, so it is included with or without user data.
 *
 * @package    format_skilltree
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_format_skilltree_plugin extends backup_format_plugin {
    /**
     * Course level: the prerequisite links and, with user data, the points earned before.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element(null, $this->get_format_condition(), 'skilltree');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $edges = new backup_nested_element('skilltree_edges');
        $edge = new backup_nested_element(
            'skilltree_edge',
            ['id'],
            ['fromsectionid', 'tosectionid', 'edgetype', 'syncavailability', 'timecreated', 'timemodified']
        );
        $wrapper->add_child($edges);
        $edges->add_child($edge);
        $edge->set_source_table('format_skilltree_edges', ['courseid' => backup::VAR_COURSEID], 'id ASC');

        $points = new backup_nested_element('skilltree_points');
        $point = new backup_nested_element('skilltree_point', ['id'], ['userid', 'xp', 'timecreated']);
        $wrapper->add_child($points);
        $points->add_child($point);
        if ($this->get_setting_value('users')) {
            $point->set_source_table('format_skilltree_xpimport', ['courseid' => backup::VAR_COURSEID], 'id ASC');
            $point->annotate_ids('user', 'userid');
        }
        return $plugin;
    }

    /**
     * Section level: the node of the section.
     *
     * @return backup_plugin_element
     */
    protected function define_section_plugin_structure() {
        $plugin = $this->get_plugin_element(null, $this->get_format_condition(), 'skilltree');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $node = new backup_nested_element(
            'skilltree_node',
            ['id'],
            [
                'posx', 'posy', 'nodetier', 'icon', 'colorhex', 'xppoints', 'masteryrule', 'issidequest', 'testoutcmid',
                'testoutmingrade', 'countsubsections', 'timecreated', 'timemodified',
            ]
        );
        $wrapper->add_child($node);
        $node->set_source_table('format_skilltree_nodes', ['sectionid' => backup::VAR_SECTIONID]);
        return $plugin;
    }
}
