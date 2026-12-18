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
 * Tests for the skill tree manager and node states.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use format_skilltree\graph\progress;

/**
 * Tests for the skill tree manager and node states.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\manager
 * @covers     \format_skilltree\graph\progress
 * @covers     \format_skilltree\observer
 * @covers     \format_skilltree\event\graph_updated
 * @covers     \format_skilltree::delete_format_data
 */
final class manager_test extends \advanced_testcase {
    /**
     * Creates a skill tree course with tracked pages in sections 1 and 2.
     *
     * @return array [course, section ids by number, cm ids]
     */
    private function create_course(): array {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 3, 'enablecompletion' => 1]);
        $cmids = [];
        foreach ([1, 1, 2] as $sectionnum) {
            $page = $generator->create_module('page', [
                'course' => $course->id,
                'section' => $sectionnum,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
            $cmids[] = (int) $page->cmid;
        }
        $sections = [];
        foreach (get_fast_modinfo($course->id)->get_section_info_all() as $section) {
            $sections[$section->section] = (int) $section->id;
        }
        return [get_course($course->id), $sections, $cmids];
    }

    /**
     * Every section gets a node, and new sections get one too.
     */
    public function test_get_graph_creates_nodes(): void {
        [$course, $sections] = $this->create_course();
        $graph = manager::get_graph((int) $course->id);
        $this->assertSame(array_values($sections), array_keys($graph['nodes']));
        $this->assertSame([], $graph['edges']);
        foreach ($graph['nodes'] as $node) {
            $this->assertGreaterThanOrEqual(0, (int) $node->posx);
            $this->assertSame('core', $node->nodetier);
        }

        course_create_section($course, 0);
        $this->assertCount(5, manager::get_graph((int) $course->id)['nodes']);
    }

    /**
     * Saving cleans node values, stores the links and fires an event.
     */
    public function test_save_graph(): void {
        [$course, $sections] = $this->create_course();
        $sink = $this->redirectEvents();
        $issues = manager::save_graph((int) $course->id, [[
            'sectionid' => $sections[1],
            'posx' => 300,
            'posy' => -5,
            'nodetier' => 'legendary',
            'icon' => 'flask <b>',
            'colorhex' => '#ABCDEF',
            'xppoints' => 50,
            'masteryrule' => ['type' => 'grade', 'min' => 150],
        ]], [
            ['fromsectionid' => $sections[1], 'tosectionid' => $sections[2], 'edgetype' => 'or', 'syncavailability' => 1],
        ]);
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($event): bool => $event instanceof event\graph_updated
        ));
        $sink->close();

        $node = manager::get_graph((int) $course->id)['nodes'][$sections[1]];
        $this->assertSame(300, (int) $node->posx);
        $this->assertSame(0, (int) $node->posy);
        $this->assertSame('core', $node->nodetier);
        $this->assertSame('flaskb', $node->icon);
        $this->assertSame('#abcdef', $node->colorhex);
        $this->assertSame(50, (int) $node->xppoints);
        $this->assertSame('{"type":"grade","min":100}', $node->masteryrule);
        $this->assertCount(1, manager::get_graph((int) $course->id)['edges']);
        $orphans = array_merge(...array_column($issues, 'ids'));
        sort($orphans);
        $this->assertSame([$sections[0], $sections[3]], $orphans);
        $this->assertCount(1, $events);
        $this->assertSame(['nodes' => 1, 'edges' => 1, 'source' => 'editor'], $events[0]->other);
    }

    /**
     * A loop of prerequisites is refused and nothing is saved.
     */
    public function test_save_graph_rejects_cycle(): void {
        global $DB;
        [$course, $sections] = $this->create_course();
        try {
            manager::save_graph((int) $course->id, [], [
                ['fromsectionid' => $sections[1], 'tosectionid' => $sections[2]],
                ['fromsectionid' => $sections[2], 'tosectionid' => $sections[1]],
            ]);
            $this->fail('A cycle must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:cycle', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('format_skilltree_edges', ['courseid' => $course->id]));
    }

    /**
     * Deleting a section removes its node, its links and the restrictions built from it.
     */
    public function test_section_deleted(): void {
        global $DB;
        [$course, $sections] = $this->create_course();
        manager::save_graph((int) $course->id, [], [
            ['fromsectionid' => $sections[2], 'tosectionid' => $sections[3], 'edgetype' => 'and', 'syncavailability' => 1],
        ]);
        $this->assertNotEmpty(get_fast_modinfo($course->id)->get_section_info(3)->availability);

        course_delete_section($course, 2, true);

        $this->assertFalse($DB->record_exists('format_skilltree_nodes', ['sectionid' => $sections[2]]));
        $this->assertSame(0, $DB->count_records('format_skilltree_edges', ['courseid' => $course->id]));
        $this->assertNull(get_fast_modinfo($course->id)->get_section_info_by_id($sections[3])->availability);
    }

    /**
     * Deleting the course removes all skill tree rows.
     */
    public function test_course_deleted(): void {
        global $DB;
        [$course, $sections] = $this->create_course();
        manager::save_graph((int) $course->id, [], [['fromsectionid' => $sections[1], 'tosectionid' => $sections[2]]]);
        delete_course($course, false);
        $this->assertFalse($DB->record_exists('format_skilltree_nodes', ['courseid' => $course->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_edges', ['courseid' => $course->id]));
    }

    /**
     * Node states follow completion and prerequisites.
     */
    public function test_progress_states(): void {
        [$course, $sections, $cmids] = $this->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        manager::save_graph((int) $course->id, [['sectionid' => $sections[1], 'posx' => 0, 'posy' => 0, 'xppoints' => 30]], [
            ['fromsectionid' => $sections[1], 'tosectionid' => $sections[2], 'edgetype' => 'and', 'syncavailability' => 1],
            ['fromsectionid' => $sections[2], 'tosectionid' => $sections[3], 'edgetype' => 'recommended', 'syncavailability' => 1],
        ]);

        $states = $this->states($course, (int) $student->id);
        $this->assertSame(progress::STATE_AVAILABLE, $states[$sections[1]]['state']);
        $this->assertSame(progress::STATE_LOCKED, $states[$sections[2]]['state']);
        $this->assertSame([$sections[1]], $states[$sections[2]]['missing']);
        $this->assertSame(progress::STATE_AVAILABLE, $states[$sections[3]]['state']);

        $completion = new \completion_info($course);
        $modinfo = get_fast_modinfo($course);
        $completion->update_state($modinfo->get_cm($cmids[0]), COMPLETION_COMPLETE, (int) $student->id);
        $states = $this->states($course, (int) $student->id);
        $this->assertSame(progress::STATE_IN_PROGRESS, $states[$sections[1]]['state']);
        $this->assertSame(50, $states[$sections[1]]['percent']);

        $completion->update_state($modinfo->get_cm($cmids[1]), COMPLETION_COMPLETE, (int) $student->id);
        $states = $this->states($course, (int) $student->id);
        $this->assertSame(progress::STATE_MASTERED, $states[$sections[1]]['state']);
        $this->assertSame(30, $states[$sections[1]]['xp']);
        $this->assertSame(progress::STATE_AVAILABLE, $states[$sections[2]]['state']);
        $this->assertSame([], $states[$sections[2]]['missing']);
    }

    /**
     * Fresh node states for a learner.
     *
     * @param \stdClass $course Course.
     * @param int $userid Learner id.
     * @return array
     */
    private function states(\stdClass $course, int $userid): array {
        get_fast_modinfo(0, 0, true);
        $graph = manager::get_graph((int) $course->id);
        return progress::get_states($course, $userid, $graph['nodes'], $graph['edges']);
    }

    /**
     * Mastery rules are validated and default to completion.
     */
    public function test_rules(): void {
        $this->assertSame(['type' => 'completion'], progress::decode_rule(null));
        $this->assertSame(['type' => 'completion'], progress::decode_rule('{"type":"other"}'));
        $this->assertSame(['type' => 'grade', 'min' => 0], progress::decode_rule('{"type":"grade","min":-4}'));
        $this->assertNull(manager::clean_rule(['type' => 'completion']));
        $this->assertSame('{"type":"grade","min":80}', manager::clean_rule('{"type":"grade"}'));
    }
}
