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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\backup;

use format_skilltree\awards;
use format_skilltree\graph\availability_sync;
use format_skilltree\manager;
use format_skilltree\xp_import;

/**
 * Backup and restore tests for the Skill tree course format.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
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
     * @param bool $users Whether user data is included.
     * @param string[] $changes Texts to replace in the files of the backup, keyed by the old text.
     * @return int The new course id.
     */
    private function backup_and_restore(\stdClass $course, bool $users = false, array $changes = []): int {
        global $CFG, $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $backupid = 'format_skilltree_' . $course->id;
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $bc->destroy();
        $found = '';
        foreach ($changes ? glob("$CFG->tempdir/backup/$backupid/{course,sections/*}/*.xml", GLOB_BRACE) : [] as $path) {
            $found .= $xml = file_get_contents($path);
            file_put_contents($path, strtr($xml, $changes));
        }
        foreach (array_keys($changes) as $old) {
            $this->assertStringContainsString($old, $found);
        }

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
     * Test-out activities, side-quests, grade restrictions, the look and earlier points arrive in the copy.
     */
    public function test_restore_of_new_settings(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course([
            'format' => 'skilltree', 'numsections' => 3, 'enablecompletion' => 1, 'mapskin' => 'metro',
        ]);
        $assign = $generator->create_module('assign', ['course' => $course->id, 'section' => 1, 'completion' => 1]);
        $sections = [];
        foreach (get_fast_modinfo($course->id)->get_section_info_all() as $section) {
            $sections[$section->section] = (int) $section->id;
        }
        manager::save_graph((int) $course->id, [
            ['sectionid' => $sections[1], 'posx' => 0, 'posy' => 0, 'testoutcmid' => (int) $assign->cmid, 'testoutmingrade' => 75],
            ['sectionid' => $sections[3], 'posx' => 300, 'posy' => 0, 'issidequest' => 1],
        ], [['fromsectionid' => $sections[1], 'tosectionid' => $sections[2], 'edgetype' => 'and', 'syncavailability' => 1]]);
        $student = $generator->create_and_enrol($course, 'student');
        $DB->insert_record('format_skilltree_xpimport', [
            'courseid' => $course->id, 'userid' => $student->id, 'xp' => 70, 'timecreated' => time(),
        ]);

        $newcourseid = $this->backup_and_restore(get_course($course->id), true);
        $modinfo = get_fast_modinfo($newcourseid);
        $cm = array_values($modinfo->get_instances_of('assign'))[0];
        $itemid = $DB->get_field('grade_items', 'id', ['itemmodule' => 'assign', 'iteminstance' => $cm->instance]);
        $nodes = manager::get_graph($newcourseid)['nodes'];
        $first = $nodes[$modinfo->get_section_info(1)->id];
        $this->assertSame((int) $cm->id, (int) $first->testoutcmid);
        $this->assertEquals(75, $first->testoutmingrade);
        $this->assertSame(1, (int) $nodes[$modinfo->get_section_info(3)->id]->issidequest);
        $this->assertSame('metro', course_get_format($newcourseid)->get_format_options()['mapskin']);
        $availability = $modinfo->get_section_info(2)->availability;
        $this->assertStringContainsString('"cm":' . $cm->id, $availability);
        $this->assertMatchesRegularExpression('/"id":' . $itemid . '\b/', $availability);
        $this->assertSame([(int) $student->id => 70], xp_import::points($newcourseid));

        // Saving the unchanged map in the copy must not write a second block of restrictions.
        manager::resync($newcourseid);
        $after = get_fast_modinfo($newcourseid)->get_section_info(2)->availability;
        $this->assertJsonStringEqualsJsonString($availability, $after);

        $without = $this->backup_and_restore(get_course($newcourseid));
        $this->assertSame([], xp_import::points($without));
    }

    /**
     * The setting for subsections arrives in the copy, and a backup from before it leaves subsections out.
     */
    public function test_restore_of_subsection_setting(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 2, 'enablecompletion' => 1]);
        $subsection = $generator->create_module('subsection', ['course' => $course->id, 'section' => 1]);
        $inner = $DB->get_record('course_sections', ['component' => 'mod_subsection', 'itemid' => $subsection->id]);
        $generator->create_module('page', ['course' => $course->id, 'section' => $inner->section, 'completion' => 1]);
        $this->assertTrue(manager::counts_subsections($this->backup_and_restore($course)));

        update_course((object) ['id' => $course->id, 'countsubsections' => 0]);
        $DB->set_field('course', 'shortname', 'second', ['id' => $course->id]);
        $this->assertFalse(manager::counts_subsections($this->backup_and_restore(get_course($course->id))));

        // An older version has neither the setting nor the field.
        $DB->delete_records('course_format_options', ['courseid' => $course->id, 'name' => 'countsubsections']);
        $DB->set_field('course', 'shortname', 'third', ['id' => $course->id]);
        $this->assertFalse(manager::counts_subsections($this->backup_and_restore(get_course($course->id))));
    }

    /**
     * A restore into an existing course changes the badges of the tiers only for people who may award badges.
     *
     * @dataProvider badge_permission_provider
     * @param bool $allowed Whether the teacher may award badges.
     */
    public function test_restore_keeps_linked_badges(bool $allowed): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 1]);
        $badges = [];
        foreach (['linked', 'wanted'] as $name) {
            $badges[$name] = (int) $generator->get_plugin_generator('core_badges')->create_badge([
                'name' => $name, 'type' => BADGE_TYPE_COURSE, 'courseid' => $course->id, 'status' => BADGE_STATUS_ACTIVE,
                'image' => 'badges/tests/behat/badge.png',
            ])->id;
        }
        $option = awards::badge_option('foundation');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        if (!$allowed) {
            $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
            assign_capability('moodle/badges:awardbadge', CAP_PROHIBIT, $role, \context_course::instance($course->id)->id);
        }

        course_get_format($course->id)->update_course_format_options([$option => $badges['wanted']]);
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            get_admin()->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        course_get_format($course->id)->update_course_format_options([$option => $badges['linked']]);

        $this->setUser($teacher);
        $rc = new \restore_controller(
            $backupid,
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $teacher->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $setting = $rc->get_plan()->get_setting('overwrite_conf');
        $setting->set_status(\backup_setting::NOT_LOCKED);
        $setting->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        \core_courseformat\base::reset_course_cache($course->id);
        $expected = $badges[$allowed ? 'wanted' : 'linked'];
        $this->assertEquals($expected, course_get_format($course->id)->get_format_options()[$option]);
    }

    /**
     * With and without the permission.
     *
     * @return array
     */
    public static function badge_permission_provider(): array {
        return ['may award badges' => [true], 'may not award badges' => [false]];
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

    /**
     * A backup file that was changed by hand brings in no card outside of the map and does not stop the restore.
     */
    public function test_restore_of_impossible_values(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 2, 'enablecompletion' => 1]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $ids = $DB->get_fieldset_select('course_sections', 'id', 'course = ? ORDER BY section', [$course->id]);
        manager::save_graph((int) $course->id, [
            ['sectionid' => $ids[1], 'posx' => 111, 'posy' => 222, 'icon' => 'fa-star', 'xppoints' => 75],
        ], [
            ['fromsectionid' => $ids[1], 'tosectionid' => $ids[2], 'edgetype' => 'and', 'syncavailability' => 1],
        ]);
        $newcourseid = $this->backup_and_restore(get_course($course->id), false, [
            '<posx>111</posx>' => '<posx>2000000000</posx>',
            '<posy>222</posy>' => '<posy>-5000</posy>',
            '<xppoints>75</xppoints>' => '<xppoints>-75</xppoints>',
            '<icon>fa-star</icon>' => '<icon>' . str_repeat('x', 300) . '</icon>',
            '<value>{"op":"&amp;","c":[' => '<value>{"op":"&amp;","c":["x",',
        ]);
        $newid = $DB->get_field('course_sections', 'id', ['course' => $newcourseid, 'section' => 1]);
        $node = manager::get_graph($newcourseid)['nodes'][$newid];
        $this->assertSame([manager::MAX_COORDINATE, 0, 0], [(int) $node->posx, (int) $node->posy, (int) $node->xppoints]);
        $this->assertSame(100, strlen($node->icon));
        $this->assertCount(1, manager::get_graph($newcourseid)['edges']);
    }
}
