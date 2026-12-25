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
 * Site-wide defaults for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/lib.php');

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'format_skilltree/defaultsheading',
        new lang_string('settings:defaults', 'format_skilltree'),
        new lang_string('settings:defaults_desc', 'format_skilltree')
    ));

    $settings->add(new admin_setting_configselect(
        'format_skilltree/treemode',
        new lang_string('treemode', 'format_skilltree'),
        new lang_string('settings:treemode_desc', 'format_skilltree'),
        format_skilltree::TREEMODE_DAG,
        format_skilltree::get_tree_mode_options()
    ));

    $settings->add(new admin_setting_configselect(
        'format_skilltree/defaultview',
        new lang_string('defaultview', 'format_skilltree'),
        new lang_string('settings:defaultview_desc', 'format_skilltree'),
        format_skilltree::VIEW_MAP,
        format_skilltree::get_view_options()
    ));

    $settings->add(new admin_setting_configselect(
        'format_skilltree/mapskin',
        new lang_string('mapskin', 'format_skilltree'),
        new lang_string('settings:mapskin_desc', 'format_skilltree'),
        format_skilltree::SKIN_ACADEMIC,
        format_skilltree::get_skin_options()
    ));

    $settings->add(new admin_setting_configcheckbox(
        'format_skilltree/pinhub',
        new lang_string('pinhub', 'format_skilltree'),
        new lang_string('settings:pinhub_desc', 'format_skilltree'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'format_skilltree/syncavailability',
        new lang_string('syncavailability', 'format_skilltree'),
        new lang_string('settings:syncavailability_desc', 'format_skilltree'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'format_skilltree/stuckdays',
        new lang_string('stuckdays', 'format_skilltree'),
        new lang_string('stuckdays_desc', 'format_skilltree'),
        14,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configcheckbox(
        'format_skilltree/syllabushelper',
        new lang_string('syllabushelper', 'format_skilltree'),
        new lang_string('syllabushelper_desc', 'format_skilltree'),
        1
    ));
}
