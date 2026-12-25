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
 * Tests for the map proposed from the structure of a course.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

use format_skilltree\manager;

/**
 * Tests for the map proposed from the structure of a course.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\graph\autobuilder
 */
final class autobuilder_test extends \advanced_testcase {
    /**
     * Creates a topics course with a page in the first sections, as teachers have it before they switch the format.
     *
     * @param int $numsections Number of sections.
     * @param int $filled Number of sections with a page.
     * @return array Course and sections ids by number.
     */
    private function create_course(int $numsections, int $filled): array {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'topics', 'numsections' => $numsections, 'enablecompletion' => 1]);
        for ($i = 1; $i <= $filled; $i++) {
            $options = ['course' => $course->id, 'section' => $i, 'completion' => COMPLETION_TRACKING_MANUAL];
            $generator->create_module('page', $options);
        }
        $sections = [];
        foreach (get_fast_modinfo($course->id)->get_section_info_all() as $section) {
            $sections[(int) $section->section] = (int) $section->id;
        }
        return [$course, $sections];
    }

    /**
     * Switches a course to the skill tree format.
     *
     * @param \stdClass $course Course.
     * @return \stdClass
     */
    private function switch_format(\stdClass $course): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        update_course((object) ['id' => $course->id, 'format' => 'skilltree']);
        return get_course($course->id);
    }

    /**
     * Ten sections become a chain with tiers; empty ones are left out unless asked for; nothing is saved.
     */
    public function test_chain_with_tiers(): void {
        [$course, $sections] = $this->create_course(12, 10);
        $course = $this->switch_format($course);
        $proposal = autobuilder::propose($course, false, true, 'dag');

        $this->assertSame(10, $proposal['used']);
        $this->assertSame([$sections[11], $sections[12]], $proposal['leftout']);
        $this->assertCount(12, $proposal['nodes']);
        $this->assertCount(9, $proposal['edges']);
        foreach ($proposal['edges'] as $i => $edge) {
            $this->assertSame($sections[$i + 1], $edge['fromsectionid']);
            $this->assertSame($sections[$i + 2], $edge['tosectionid']);
            $this->assertSame('and', $edge['edgetype']);
            $this->assertSame(1, $edge['syncavailability']);
        }
        $tiers = array_count_values(array_column($proposal['nodes'], 'nodetier'));
        $this->assertSame(['foundation' => 3, 'core' => 6, 'capstone' => 1], $tiers);
        $positions = array_map(fn(array $node): string => $node['posx'] . '-' . $node['posy'], $proposal['nodes']);
        $this->assertCount(12, array_unique($positions));
        $this->assertSame([], manager::get_graph((int) $course->id)['edges']);

        $all = autobuilder::propose($course, true, false, 'dag');
        $this->assertSame(12, $all['used']);
        $this->assertSame(['recommended'], array_values(array_unique(array_column($all['edges'], 'edgetype'))));
        $this->assertSame([0], array_values(array_unique(array_column($all['edges'], 'syncavailability'))));
    }

    /**
     * Existing restrictions decide about the links, and the restrictions of the teacher are not taken over.
     */
    public function test_restrictions_become_links(): void {
        global $DB;
        [$course, $sections] = $this->create_course(4, 4);
        $cm = array_values(get_fast_modinfo($course->id)->get_instances_of('page'))[0];
        $DB->set_field('course_sections', 'availability', json_encode([
            'op' => '&', 'c' => [['type' => 'completion', 'cm' => (int) $cm->id, 'e' => 1]], 'showc' => [true],
        ]), ['id' => $sections[4]]);
        rebuild_course_cache((int) $course->id, true);
        $course = $this->switch_format($course);

        $edges = autobuilder::propose($course, false, true, 'dag')['edges'];
        $into = array_values(array_filter($edges, fn(array $edge): bool => $edge['tosectionid'] === $sections[4]));
        $this->assertCount(1, $into);
        $this->assertSame($sections[1], $into[0]['fromsectionid']);
        $this->assertSame(0, $into[0]['syncavailability']);
    }

    /**
     * Optional sections become side-quests beside the path, and hidden ones stay out.
     */
    public function test_optional_and_hidden(): void {
        global $DB;
        [$course, $sections] = $this->create_course(4, 4);
        $DB->set_field('course_sections', 'name', 'Matrices (Optional)', ['id' => $sections[2]]);
        $DB->set_field('course_sections', 'visible', 0, ['id' => $sections[3]]);
        rebuild_course_cache((int) $course->id, true);
        $course = $this->switch_format($course);

        $proposal = autobuilder::propose($course, false, true, 'dag');
        $nodes = array_column($proposal['nodes'], null, 'sectionid');
        $this->assertTrue($nodes[$sections[2]]['issidequest']);
        $this->assertSame('elective', $nodes[$sections[2]]['nodetier']);
        $this->assertSame([$sections[3]], $proposal['leftout']);
        $types = array_column($proposal['edges'], 'edgetype', 'tosectionid');
        $this->assertSame('recommended', $types[$sections[2]]);
        $this->assertSame('and', $types[$sections[4]]);
    }

    /**
     * Names of optional sections.
     *
     * @return array[]
     */
    public static function name_provider(): array {
        return [
            ['Matrices (Optional)', true],
            ['[bonus] Proofs', true],
            ['Bonus: Proofs', true],
            ['Extra: more practice', true],
            ['Optional reading of Kant', false],
            ['Extraterrestrial life', false],
            ['Week 3', false],
        ];
    }

    /**
     * Only clear marks count as optional.
     *
     * @dataProvider name_provider
     * @param string $name Section name.
     * @param bool $expected Expected result.
     */
    public function test_is_optional(string $name, bool $expected): void {
        $this->assertSame($expected, autobuilder::is_optional($name));
    }

    /**
     * Courses with nothing or a single skill still give a valid proposal.
     */
    public function test_small_courses(): void {
        [$course] = $this->create_course(1, 0);
        $course = $this->switch_format($course);
        $this->assertSame([], autobuilder::propose($course, false, true, 'dag')['edges']);
        $one = autobuilder::propose($course, true, true, 'tracks');
        $this->assertSame(1, $one['used']);
        $this->assertSame([], $one['edges']);
    }
}
