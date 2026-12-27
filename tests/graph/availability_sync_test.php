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
 * Tests for mirroring prerequisites into section restrictions.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

use core_availability\tree;
use format_skilltree\manager;

/**
 * Tests for mirroring prerequisites into section restrictions.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\graph\availability_sync
 * @covers     \format_skilltree\manager
 * @covers     \format_skilltree\observer
 * @covers     \format_skilltree::update_course_format_options
 */
final class availability_sync_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by section number. */
    private array $sections;

    /** @var int[] Course module ids: two in section 1, one in section 2. */
    private array $cmids;

    /**
     * Creates a skill tree course with three sections and three tracked pages.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'skilltree', 'numsections' => 3, 'enablecompletion' => 1]);
        $this->cmids = [];
        foreach ([1, 1, 2] as $sectionnum) {
            $page = $generator->create_module('page', [
                'course' => $this->course->id,
                'section' => $sectionnum,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
            $this->cmids[] = (int) $page->cmid;
        }
        $this->sections = [];
        foreach (get_fast_modinfo($this->course->id)->get_section_info_all() as $section) {
            $this->sections[$section->section] = (int) $section->id;
        }
    }

    /**
     * Availability JSON of a section, decoded.
     *
     * @param int $sectionnum Section number.
     * @return \stdClass|null
     */
    private function availability(int $sectionnum): ?\stdClass {
        $json = get_fast_modinfo($this->course->id)->get_section_info($sectionnum)->availability;
        return $json ? json_decode($json) : null;
    }

    /**
     * Saves edges with every node left as it is.
     *
     * @param array $edges Edge data.
     */
    private function save(array $edges): void {
        manager::save_graph((int) $this->course->id, [], $edges);
    }

    /**
     * Edge data between two section numbers.
     *
     * @param int $from Prerequisite section number.
     * @param int $to Target section number.
     * @param string $type Edge type.
     * @param int $sync Whether to sync the edge.
     * @return array
     */
    private function edge(int $from, int $to, string $type, int $sync): array {
        return ['fromsectionid' => $this->sections[$from], 'tosectionid' => $this->sections[$to], 'edgetype' => $type,
            'syncavailability' => $sync];
    }

    /**
     * Completion condition JSON for an activity.
     *
     * @param int $cmid Course module id.
     * @return \stdClass
     */
    private static function done(int $cmid): \stdClass {
        return (object) ['type' => 'completion', 'cm' => $cmid, 'e' => COMPLETION_COMPLETE];
    }

    /**
     * An "and" link requires every tracked activity of the prerequisite section.
     */
    public function test_and_link(): void {
        $this->save([$this->edge(1, 3, 'and', 1)]);
        $root = $this->availability(3);
        $this->assertSame(tree::OP_AND, $root->op);
        $section1 = (object) ['op' => '&', 'c' => [self::done($this->cmids[0]), self::done($this->cmids[1])]];
        $block = (object) ['op' => '&', 'c' => [$section1]];
        $this->assertEquals([$block], $root->c);
        $this->assertSame([true], $root->showc);
        new tree($root);
        $section = get_fast_modinfo($this->course->id)->get_section_info(3);
        $options = course_get_format($this->course)->get_format_options($section);
        $this->assertSame(json_encode($block), $options[availability_sync::OPTION]);
        $this->assertNull($this->availability(2));
    }

    /**
     * Of several "or" links one is enough.
     */
    public function test_or_links(): void {
        $this->save([
            $this->edge(1, 3, 'or', 1),
            $this->edge(2, 3, 'or', 1),
        ]);
        $block = $this->availability(3)->c[0];
        $this->assertSame('|', $block->c[0]->op);
        $this->assertEquals(self::done($this->cmids[2]), $block->c[0]->c[1]);
    }

    /**
     * Recommended links and links with sync off add no restriction.
     */
    public function test_recommended_and_unsynced_links(): void {
        $this->save([
            $this->edge(1, 2, 'recommended', 1),
            $this->edge(1, 3, 'and', 0),
        ]);
        $this->assertNull($this->availability(2));
        $this->assertNull($this->availability(3));
    }

    /**
     * The teacher's own restrictions survive adding and removing links.
     */
    public function test_teacher_restrictions_are_kept(): void {
        $own = tree::get_root_json([\availability_date\condition::get_json('>=', 1700000000)], tree::OP_OR, false);
        $section = get_fast_modinfo($this->course->id)->get_section_info(3);
        course_update_section($this->course, $section, ['availability' => json_encode($own)]);

        $this->save([$this->edge(2, 3, 'and', 1)]);
        $root = $this->availability(3);
        $this->assertSame('&', $root->op);
        $this->assertSame([false, true], $root->showc);
        $this->assertSame('|', $root->c[0]->op);

        $this->save([]);
        $root = $this->availability(3);
        $this->assertSame('&', $root->op);
        $this->assertCount(1, $root->c);
        $this->assertSame('|', $root->c[0]->op);
        $section = get_fast_modinfo($this->course->id)->get_section_info(3);
        $this->assertSame('', course_get_format($this->course)->get_format_options($section)[availability_sync::OPTION]);
    }

    /**
     * A new tracked activity in a prerequisite section is added to the restriction.
     */
    public function test_new_activity_resyncs(): void {
        $this->save([$this->edge(2, 3, 'and', 1)]);
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id,
            'section' => 2,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $block = $this->availability(3)->c[0];
        $this->assertEquals([self::done($this->cmids[2]), self::done((int) $page->cmid)], $block->c[0]->c);
    }

    /**
     * Switching a course to this format turns its completion restrictions into links.
     */
    public function test_import_on_format_switch(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'topics', 'numsections' => 2, 'enablecompletion' => 1]);
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'section' => 1,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $section = get_fast_modinfo($course->id)->get_section_info(2);
        $condition = \availability_completion\condition::get_json((int) $page->cmid, COMPLETION_COMPLETE);
        $json = json_encode(tree::get_root_json([$condition]));
        course_update_section($course, $section, ['availability' => $json]);

        update_course((object) ['id' => $course->id, 'format' => 'skilltree']);

        $edges = array_values($DB->get_records('format_skilltree_edges', ['courseid' => $course->id]));
        $this->assertCount(1, $edges);
        $this->assertSame((int) get_fast_modinfo($course->id)->get_section_info(1)->id, (int) $edges[0]->fromsectionid);
        $this->assertSame((int) $section->id, (int) $edges[0]->tosectionid);
        $this->assertSame(0, (int) $edges[0]->syncavailability);
        $this->assertSame(3, $DB->count_records('format_skilltree_nodes', ['courseid' => $course->id]));
        $this->assertSame($json, get_fast_modinfo($course->id)->get_section_info(2)->availability);
    }

    /**
     * Trying another format and coming back keeps the map, and new sections get a place on it.
     */
    public function test_map_survives_other_format(): void {
        global $DB;
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[1], 'posx' => 500, 'posy' => 40, 'nodetier' => 'foundation', 'xppoints' => 50],
        ], [$this->edge(1, 2, 'and', 1), $this->edge(1, 3, 'recommended', 0)]);
        $before = $DB->get_records('format_skilltree_nodes', ['courseid' => $this->course->id], 'id');
        $edges = $DB->get_records('format_skilltree_edges', ['courseid' => $this->course->id], 'id');
        $restriction = $this->availability(2);

        $this->switch_format('topics');
        course_create_section($this->course->id);
        $this->switch_format('skilltree');

        $after = $DB->get_records('format_skilltree_nodes', ['courseid' => $this->course->id], 'id');
        $this->assertCount(count($before) + 1, $after);
        $this->assertEquals($before, array_intersect_key($after, $before));
        $this->assertEquals($edges, $DB->get_records('format_skilltree_edges', ['courseid' => $this->course->id], 'id'));
        $this->assertEquals($restriction, $this->availability(2));
        ob_start();
        $this->runAdhocTasks(\format_skilltree\task\refresh_progress::class);
        ob_end_clean();
        $this->assertEquals($restriction, $this->availability(2));

        // The link and its restriction can still be removed.
        $this->save([]);
        $this->assertNull($this->availability(2));
    }

    /**
     * Changes the format as the settings page does, where the global course is still the one from before.
     *
     * @param string $format New format.
     */
    private function switch_format(string $format): void {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_course(get_course($this->course->id));
        update_course((object) ['id' => $this->course->id, 'format' => $format]);
        $PAGE = new \moodle_page();
        $PAGE->set_course(get_site());
        $this->course = get_course($this->course->id);
    }

    /**
     * The restriction is found again after activities have changed in the other format, and those of the teacher stay.
     */
    public function test_restriction_recognised_after_changes(): void {
        $own = tree::get_root_json([\availability_date\condition::get_json('>=', 1000)]);
        $this->save([$this->edge(1, 2, 'and', 1)]);
        $section = get_fast_modinfo($this->course->id)->get_section_info(2);
        $json = $this->availability(2);
        $json->c = array_merge($own->c, $json->c);
        $json->showc[] = true;
        course_update_section($this->course, $section, ['availability' => json_encode($json)]);

        $this->switch_format('topics');
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        // Moodle 5.2 replaced course_delete_module().
        $actions = \core_courseformat\formatactions::cm($this->course->id);
        method_exists($actions, 'delete') ? $actions->delete($this->cmids[0]) : course_delete_module($this->cmids[0]);
        $this->switch_format('skilltree');

        $after = $this->availability(2);
        $this->assertCount(2, $after->c);
        $this->assertEquals($own->c[0], $after->c[0]);
        $this->assertEquals([self::done($this->cmids[1]), self::done((int) $page->cmid)], $after->c[1]->c[0]->c);

        // A block that the teacher has edited belongs to the teacher.
        $this->switch_format('topics');
        $section = get_fast_modinfo($this->course->id)->get_section_info(2);
        $edited = (object) ['op' => '&', 'c' => [self::done($this->cmids[1])], 'showc' => [false]];
        course_update_section($this->course, $section, ['availability' => json_encode($edited)]);
        $this->switch_format('skilltree');
        $this->assertEquals($edited->c[0], $this->availability(2)->c[0]);
        $this->save([]);
        $this->assertEquals($edited, $this->availability(2));
    }

    /**
     * Nothing is left of a deleted course or section, whatever the format was in the end.
     */
    public function test_no_orphans(): void {
        global $DB;
        $this->save([$this->edge(1, 2, 'and', 1), $this->edge(2, 3, 'and', 1)]);
        $this->switch_format('topics');
        // A restore that empties a course deletes the sections without events.
        $DB->delete_records('course_sections', ['id' => $this->sections[1]]);
        rebuild_course_cache($this->course->id, true);
        $this->switch_format('skilltree');
        $graph = manager::get_graph((int) $this->course->id);
        $this->assertArrayNotHasKey($this->sections[1], $graph['nodes']);
        $this->assertSame([[$this->sections[2], $this->sections[3]]], manager::links($graph['edges']));

        $this->switch_format('topics');
        delete_course($this->course, false);
        $this->assertFalse($DB->record_exists('format_skilltree_nodes', ['courseid' => $this->course->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_edges', ['courseid' => $this->course->id]));
    }

    /**
     * The merge helper wraps a non-"and" root and removes only its own block.
     */
    public function test_merge(): void {
        $block = (object) ['op' => '&', 'c' => [self::done(5)]];
        $this->assertNull(availability_sync::merge(null, null, null));
        $added = availability_sync::merge(null, null, $block);
        $this->assertSame('{"op":"&","c":[{"op":"&","c":[{"type":"completion","cm":5,"e":1}]}],"showc":[true]}', $added);
        $this->assertNull(availability_sync::merge($added, $block, null));
    }
}
