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
 * English strings for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['cachedef_graph'] = 'Skill tree nodes and links of each course';
$string['defaultview'] = 'Starting view for students';
$string['defaultview_help'] = 'What students see first when they open the course. Each student can switch between the map and the list at any time, and the course remembers their choice.

* **Skill map**: the interactive map of skills and their prerequisites.
* **Structured list**: the same skills as a nested outline, easiest to use with a screen reader or on a small screen.';
$string['error:cycle'] = 'These prerequisite links form a loop, so none of the skills in it could ever unlock (sections {$a}). Remove one of the links.';
$string['error:duplicate'] = 'The same prerequisite link was added twice (sections {$a}).';
$string['error:selfloop'] = 'A skill cannot be its own prerequisite (section {$a}).';
$string['error:unknown'] = 'A prerequisite link points to a section that is not in this course (sections {$a}).';
$string['error:unknownsection'] = 'Section {$a} is not in this course.';
$string['eventgraphupdated'] = 'Skill tree updated';
$string['newsection'] = 'New skill';
$string['page-course-view-skilltree'] = 'Any course main page in Skill tree format';
$string['page-course-view-skilltree-x'] = 'Any course page in Skill tree format';
$string['pinhub'] = 'Pin the course hub';
$string['pinhub_help'] = 'When on, the first section (announcements and general resources) is shown as a banner above the map instead of as a skill node.';
$string['plugin_description'] = 'Shows course sections as skills on an interactive map. Skills unlock when their prerequisites are mastered, using Moodle activity completion and access restrictions.';
$string['pluginname'] = 'Skill tree';
$string['privacy:metadata:preference:view'] = 'Whether the user prefers the skill map or the structured list.';
$string['privacy:preference:view'] = 'Preferred skill tree view: {$a}';
$string['section0name'] = 'Course hub';
$string['settings:defaults'] = 'Defaults for new courses';
$string['settings:defaults_desc'] = 'Teachers can change each of these in the course settings.';
$string['settings:defaultview_desc'] = 'What students see first when they open a skill tree course.';
$string['settings:pinhub_desc'] = 'Show the first section as a banner above the map instead of as a skill node.';
$string['settings:syncavailability_desc'] = 'Copy each prerequisite link into the section access restrictions, so Moodle enforces the lock everywhere.';
$string['settings:treemode_desc'] = 'The layout new skill tree courses start with.';
$string['skillname'] = 'Skill {$a}';
$string['skilloutline'] = 'Skill outline';
$string['skilltree:managegraph'] = 'Arrange the skill tree and its prerequisite links';
$string['syncavailability'] = 'Enforce prerequisites as access restrictions';
$string['syncavailability_help'] = 'When on, every prerequisite link you draw on the map is also added to the section access restrictions. Moodle then locks the skill everywhere: in the course index, the Moodle app and direct links to its activities.

When off, links only guide students on the map and nothing is locked. You can still change this for each link.';
$string['treemode'] = 'Map layout';
$string['treemode_dag'] = 'Prerequisite graph';
$string['treemode_help'] = 'How skills are arranged on the map.

* **Prerequisite graph**: skills flow from top to bottom; a skill unlocks when its prerequisites are mastered.
* **Specialisation tracks**: a shared trunk, then parallel coloured tracks that meet at a capstone.
* **Constellation**: a central foundation skill with rings of skills around it, for open exploration.
* **Milestone path**: one winding path with checkpoints, for step-by-step courses.';
$string['treemode_pathway'] = 'Milestone path';
$string['treemode_radial'] = 'Constellation';
$string['treemode_tracks'] = 'Specialisation tracks';
$string['view_list'] = 'Structured list';
$string['view_map'] = 'Skill map';
