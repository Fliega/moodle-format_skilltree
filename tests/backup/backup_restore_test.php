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
 * Backup and restore tests for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\backup;

use format_skilltree\graph\availability_sync;
use format_skilltree\manager;

/**
 * Backup and restore tests for the Skill tree course format.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_format_skilltree_plugin
 * @covers     \restore_format_skilltree_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Loads the backup and restore libraries.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
    }

    /**
     * Backs up a course and restores it into a new course.
     *
     * @param \stdClass $course Course to back up.
     * @return int The new course id.
     */
    private function backup_and_restore(\stdClass $course): int {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $backupid = 'format_skilltree_' . $course->id;
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course($course->fullname, $course->shortname . '_r', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int) $newcourseid;
    }

    /**
     * Nodes, links and synced restrictions follow the restored sections and activities.
     */
    public function test_backup_and_restore(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 3, 'enablecompletion' => 1]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $sections = [];
        foreach (get_fast_modinfo($course->id)->get_section_info_all() as $section) {
            $sections[$section->section] = (int) $section->id;
        }
        manager::save_graph((int) $course->id, [
            ['sectionid' => $sections[1], 'posx' => 111, 'posy' => 222, 'nodetier' => 'capstone', 'colorhex' => '#123abc',
                'xppoints' => 75, 'masteryrule' => ['type' => 'grade', 'min' => 60]],
        ], [
            ['fromsectionid' => $sections[1], 'tosectionid' => $sections[2], 'edgetype' => 'and', 'syncavailability' => 1],
            ['fromsectionid' => $sections[2], 'tosectionid' => $sections[3], 'edgetype' => 'recommended', 'syncavailability' => 0],
        ]);

        $newcourseid = $this->backup_and_restore(get_course($course->id));

        $newsections = [];
        $modinfo = get_fast_modinfo($newcourseid);
        foreach ($modinfo->get_section_info_all() as $section) {
            $newsections[$section->section] = (int) $section->id;
        }
        $graph = manager::get_graph($newcourseid);
        $this->assertCount(4, $graph['nodes']);
        $node = $graph['nodes'][$newsections[1]];
        $this->assertSame(111, (int) $node->posx);
        $this->assertSame('capstone', $node->nodetier);
        $this->assertSame('#123abc', $node->colorhex);
        $this->assertSame(75, (int) $node->xppoints);
        $this->assertSame('{"type":"grade","min":60}', $node->masteryrule);

        $links = manager::links($graph['edges']);
        sort($links);
        $this->assertSame([[$newsections[1], $newsections[2]], [$newsections[2], $newsections[3]]], $links);

        // The restored restriction points at the restored page, and the stored block matches it.
        $newcmid = (int) array_values($modinfo->get_instances_of('page'))[0]->id;
        $section2 = $modinfo->get_section_info(2);
        $this->assertStringContainsString('"cm":' . $newcmid, $section2->availability);
        $block = course_get_format($newcourseid)->get_format_options($section2)[availability_sync::OPTION];
        $this->assertStringContainsString('"cm":' . $newcmid, $block);

        // Removing the links in the restored course removes the restriction again.
        manager::save_graph($newcourseid, [], []);
        $this->assertNull(get_fast_modinfo($newcourseid)->get_section_info(2)->availability);
        $this->assertSame(4, $DB->count_records('format_skilltree_nodes', ['courseid' => $course->id]));
    }

    /**
     * A course in another format is restored without skill map data.
     */
    public function test_restore_of_another_format(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 3]);

        $newcourseid = $this->backup_and_restore(get_course($course->id));

        $this->assertSame('topics', get_course($newcourseid)->format);
        $this->assertCount(4, get_fast_modinfo($newcourseid)->get_section_info_all());
        $this->assertFalse($DB->record_exists('format_skilltree_nodes', ['courseid' => $newcourseid]));
    }
}
