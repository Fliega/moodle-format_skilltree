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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\external;

use core_external\external_api;
use format_skilltree\manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the web services.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\external\get_graph
 * @covers     \format_skilltree\external\save_graph
 * @covers     \format_skilltree\external\auto_layout
 * @covers     \format_skilltree\external\autobuild_graph
 * @covers     \format_skilltree\external\ai_generate_graph
 * @covers     \format_skilltree\external\create_skills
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
        global $CFG, $DB;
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
        $DB->set_field('course_sections', 'visible', 0, ['course' => $this->course->id, 'section' => 4]);
        rebuild_course_cache((int) $this->course->id, true);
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
     * The map can be read when the name of a section has tags and the site keeps them.
     */
    public function test_get_graph_with_tags_in_names(): void {
        global $DB;
        set_config('formatstringstriptags', 0);
        $DB->set_field('course_sections', 'name', 'Is <b>p<0.05</b> enough?', ['id' => $this->sections[1]]);
        rebuild_course_cache((int) $this->course->id, true);
        $this->setUser($this->student);
        $result = get_graph::execute((int) $this->course->id);
        $result = external_api::clean_returnvalue(get_graph::execute_returns(), $result);
        $names = array_column($result['nodes'], 'name', 'sectionid');
        $this->assertStringContainsString('enough?', $names[$this->sections[1]]);
    }

    /**
     * The proposal passes the service layer, and learners cannot ask for it.
     */
    public function test_autobuild(): void {
        $this->setUser($this->teacher);
        $result = autobuild_graph::execute((int) $this->course->id, false, true);
        $result = external_api::clean_returnvalue(autobuild_graph::execute_returns(), $result);
        $this->assertSame(2, $result['used']);
        $this->assertCount(1, $result['edges']);
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        autobuild_graph::execute((int) $this->course->id);
    }

    /**
     * New skills become sections with escaped text, tiers and links; loops and empty lists are refused.
     */
    public function test_create_skills(): void {
        $this->setUser($this->teacher);
        $skills = [
            [
                'name' => 'A & B',
                'summary' => 'n<30 <b>',
                'nodetier' => 'foundation',
                'issidequest' => false,
                'posx' => 40,
                'posy' => 40,
            ],
            ['name' => 'Loops', 'summary' => '', 'nodetier' => 'core', 'issidequest' => false, 'posx' => 40, 'posy' => 200],
        ];
        $links = [['from' => 0, 'to' => 1, 'edgetype' => 'and']];
        $result = create_skills::execute((int) $this->course->id, $skills, $links);
        $ids = external_api::clean_returnvalue(create_skills::execute_returns(), $result)['sectionids'];
        $this->assertCount(2, $ids);
        $section = get_fast_modinfo($this->course->id)->get_section_info_by_id($ids[0]);
        $this->assertSame('A & B', $section->name);
        $this->assertSame('<p>n&lt;30 &lt;b&gt;</p>', $section->summary);
        $graph = manager::get_graph((int) $this->course->id);
        $this->assertSame('foundation', $graph['nodes'][$ids[0]]->nodetier);
        $this->assertContains([$ids[0], $ids[1]], manager::links($graph['edges']));

        $count = count($graph['nodes']);
        foreach ([[$skills, [...$links, ['from' => 1, 'to' => 0, 'edgetype' => 'and']]], [[], []]] as [$badskills, $badlinks]) {
            try {
                create_skills::execute((int) $this->course->id, $badskills, $badlinks);
                $this->fail('Refusal expected.');
            } catch (\moodle_exception $e) {
                $this->assertCount($count, manager::get_graph((int) $this->course->id)['nodes']);
            }
        }
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        create_skills::execute((int) $this->course->id, $skills);
    }

    /**
     * Without an AI provider the syllabus service refuses, also for teachers.
     */
    public function test_syllabus_without_provider(): void {
        $this->setUser($this->teacher);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('aiunavailable', 'format_skilltree'));
        ai_generate_graph::execute((int) $this->course->id, 'Week 1: loops', 'new_sections');
    }

    /**
     * Setting a test-out takes the right to override completion; saving an unchanged one does not.
     */
    public function test_testout_needs_override_capability(): void {
        global $DB;
        $cmid = (int) array_values(get_fast_modinfo($this->course->id)->get_instances_of('page'))[0]->id;
        $node = ['sectionid' => $this->sections[1], 'posx' => 0, 'posy' => 0, 'testoutcmid' => $cmid, 'testoutmingrade' => 0];
        $this->setUser($this->teacher);
        $this->save([$node], []);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/course:overridecompletion', CAP_PROHIBIT, $roleid, $context, true);
        $this->save([$node], []);
        $this->expectException(\required_capability_exception::class);
        $this->save([['testoutcmid' => 0] + $node], []);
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

    /**
     * A map that a colleague has saved meanwhile is replaced only on request, and new sections are no such change.
     */
    public function test_map_saved_by_somebody_else(): void {
        global $DB;
        $this->setUser($this->teacher);
        $courseid = (int) $this->course->id;
        $link = fn(int $from, int $to): array => [
            'fromsectionid' => $this->sections[$from],
            'tosectionid' => $this->sections[$to],
            'edgetype' => 'and',
            'syncavailability' => false,
        ];
        $clean = function (array $edges, ?int $revision) use ($courseid): array {
            $result = save_graph::execute($courseid, [], $edges, $revision);
            return external_api::clean_returnvalue(save_graph::execute_returns(), $result);
        };
        get_graph::execute($courseid);
        $opened = manager::revision($courseid);
        $this->assertSame(0, $opened);

        // A section that was added below the map is the work of nobody else.
        course_create_section($courseid);
        get_graph::execute($courseid);
        $first = $clean([$link(1, 2)], $opened)['revision'];
        $this->assertGreaterThanOrEqual($first, $clean([$link(1, 2)], $first)['revision']);
        $first = manager::revision($courseid);

        // A colleague saves a minute later.
        $DB->set_field('format_skilltree_edges', 'timemodified', $first + 60, ['courseid' => $courseid]);
        try {
            $clean([$link(2, 3)], $first);
            $this->fail('The links of the colleague are gone.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:changed', $e->errorcode);
        }
        $this->assertSame([[$this->sections[1], $this->sections[2]]], manager::links(manager::get_graph($courseid)['edges']));
        $clean([$link(2, 3)], null);
        $this->assertSame([[$this->sections[2], $this->sections[3]]], manager::links(manager::get_graph($courseid)['edges']));
    }

    /**
     * A section that was deleted below the map does not stop saving, one of another course does.
     */
    public function test_save_after_section_was_deleted(): void {
        $this->setUser($this->teacher);
        $courseid = (int) $this->course->id;
        $nodes = array_map(
            fn(int $id): array => ['sectionid' => $id, 'posx' => 400, 'posy' => 20],
            array_values($this->sections)
        );
        $edge = fn(int $from, int $to): array => [
            'fromsectionid' => $from, 'tosectionid' => $to, 'edgetype' => 'and', 'syncavailability' => true,
        ];
        $edges = [$edge($this->sections[1], $this->sections[2]), $edge($this->sections[2], $this->sections[3])];
        course_delete_section($this->course, 3, true);
        $this->assertTrue($this->save($nodes, $edges)['saved']);
        $graph = manager::get_graph($courseid);
        $this->assertSame([[$this->sections[1], $this->sections[2]]], manager::links($graph['edges']));
        $this->assertSame(400, (int) $graph['nodes'][$this->sections[1]]->posx);

        $other = $this->getDataGenerator()->create_course(['format' => 'skilltree', 'numsections' => 1]);
        $foreign = (int) get_fast_modinfo($other)->get_section_info(1)->id;
        $this->expectExceptionObject(new \moodle_exception('error:unknownsection', 'format_skilltree', '', $foreign));
        $this->save([['sectionid' => $foreign, 'posx' => 0, 'posy' => 0]], []);
    }

    /**
     * A name from the editor keeps its signs and its languages.
     *
     * @dataProvider name_provider
     * @param string $name Name as typed.
     * @param string $stored Name as stored.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('name_provider')]
    public function test_names_from_the_editor(string $name, string $stored): void {
        global $DB;
        $this->setUser($this->teacher);
        component_callback('format_skilltree', 'inplace_editable', ['sectionname', $this->sections[1], $name]);
        $this->assertSame($stored, $DB->get_field('course_sections', 'name', ['id' => $this->sections[1]]));
    }

    /**
     * Names of skills.
     *
     * @return array<string, string[]>
     */
    public static function name_provider(): array {
        $languages = '<span lang="de" class="multilang">Tests</span><span lang="en" class="multilang">Testing</span>';
        return [
            'signs' => ['Is p<0.05 enough? A & B', 'Is p< 0.05 enough? A & B'],
            'tags' => ['<b>Loops</b>', 'Loops'],
            'languages' => [$languages, $languages],
        ];
    }
}
