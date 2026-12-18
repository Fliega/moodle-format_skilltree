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
 * Tests for the web services.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\external;

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the web services.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\external\get_graph
 * @covers     \format_skilltree\external\save_graph
 * @covers     \format_skilltree\external\auto_layout
 */
final class external_test extends \externallib_advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by number. */
    private array $sections;

    /** @var \stdClass Editing teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /**
     * Creates a course with three sections, a hidden fourth section, tracked pages and two users.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'skilltree', 'numsections' => 4, 'enablecompletion' => 1]);
        foreach ([1, 2] as $sectionnum) {
            $generator->create_module('page', [
                'course' => $this->course->id,
                'section' => $sectionnum,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        set_section_visible($this->course->id, 4, 0);
        $this->sections = [];
        foreach (get_fast_modinfo($this->course->id)->get_section_info_all() as $section) {
            $this->sections[$section->section] = (int) $section->id;
        }
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Calls save_graph through the external API layer.
     *
     * @param array $nodes Nodes.
     * @param array $edges Edges.
     * @return array Cleaned result.
     */
    private function save(array $nodes, array $edges): array {
        $result = save_graph::execute((int) $this->course->id, $nodes, $edges);
        return external_api::clean_returnvalue(save_graph::execute_returns(), $result);
    }

    /**
     * Teachers save the graph; learners then see their state and only the sections open to them.
     */
    public function test_save_and_get_graph(): void {
        $this->setUser($this->teacher);
        $result = $this->save(
            [['sectionid' => $this->sections[1], 'posx' => 100, 'posy' => 80, 'nodetier' => 'foundation', 'xppoints' => 20]],
            [['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => true]]
        );
        $this->assertTrue($result['saved']);

        $graph = external_api::clean_returnvalue(get_graph::execute_returns(), get_graph::execute((int) $this->course->id));
        $this->assertTrue($graph['canedit']);
        $this->assertCount(5, $graph['nodes']);
        $this->assertNotEmpty($graph['issues']);

        $this->setUser($this->student);
        $graph = external_api::clean_returnvalue(get_graph::execute_returns(), get_graph::execute((int) $this->course->id));
        $this->assertFalse($graph['canedit']);
        $this->assertSame([], $graph['issues']);
        $this->assertSame('map', $graph['view']);
        $nodes = array_column($graph['nodes'], null, 'sectionid');
        $this->assertArrayNotHasKey($this->sections[4], $nodes);
        $this->assertSame('foundation', $nodes[$this->sections[1]]['nodetier']);
        $this->assertSame(100, $nodes[$this->sections[1]]['posx']);
        $this->assertSame('available', $nodes[$this->sections[1]]['state']);
        $this->assertSame('locked', $nodes[$this->sections[2]]['state']);
        $this->assertSame([$this->sections[1]], $nodes[$this->sections[2]]['missing']);
        $this->assertCount(1, $graph['edges']);
    }

    /**
     * Null node fields keep their value; an empty icon clears it.
     */
    public function test_save_keeps_unsent_fields(): void {
        $this->setUser($this->teacher);
        $this->save([['sectionid' => $this->sections[1], 'posx' => 10, 'posy' => 10, 'icon' => 'flask', 'xppoints' => 40]], []);
        $this->save([['sectionid' => $this->sections[1], 'posx' => 50, 'posy' => 60, 'icon' => '']], []);
        $node = \format_skilltree\manager::get_graph((int) $this->course->id)['nodes'][$this->sections[1]];
        $this->assertSame(50, (int) $node->posx);
        $this->assertNull($node->icon);
        $this->assertSame(40, (int) $node->xppoints);
    }

    /**
     * Learners cannot save or lay out the graph.
     */
    public function test_student_cannot_edit(): void {
        $this->setUser($this->student);
        try {
            save_graph::execute((int) $this->course->id, [], []);
            $this->fail('Learners must not save the graph.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->expectException(\required_capability_exception::class);
        auto_layout::execute((int) $this->course->id, 'dag');
    }

    /**
     * Auto-layout proposes a position for every section without saving it.
     */
    public function test_auto_layout(): void {
        $this->setUser($this->teacher);
        $before = \format_skilltree\manager::get_graph((int) $this->course->id)['nodes'];
        $result = external_api::clean_returnvalue(
            auto_layout::execute_returns(),
            auto_layout::execute((int) $this->course->id, 'pathway')
        );
        $this->assertSame('pathway', $result['treemode']);
        $this->assertCount(5, $result['positions']);
        $this->assertEquals($before, \format_skilltree\manager::get_graph((int) $this->course->id)['nodes']);

        $result = auto_layout::execute((int) $this->course->id, 'nonsense');
        $this->assertSame('dag', $result['treemode']);
    }
}
