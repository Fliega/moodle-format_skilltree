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
 * Tests for the skill map template data and the course page output.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\output;

use format_skilltree\manager;

/**
 * Tests for the skill map template data and the course page output.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\output\skillmap
 * @covers     \format_skilltree\output\courseformat\content
 * @covers     \format_skilltree\output\mobile
 */
final class skillmap_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by number. */
    private array $sections;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Editing teacher. */
    private \stdClass $teacher;

    /**
     * Creates a course with three skills, tracked pages and a link from skill 1 to skill 2.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'skilltree', 'numsections' => 3, 'enablecompletion' => 1]);
        foreach ([1, 1, 2] as $sectionnum) {
            $generator->create_module('page', [
                'course' => $this->course->id,
                'section' => $sectionnum,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        $this->sections = [];
        foreach (get_fast_modinfo($this->course->id)->get_section_info_all() as $section) {
            $this->sections[$section->section] = (int) $section->id;
        }
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[1], 'posx' => 40, 'posy' => 40, 'xppoints' => 20],
            ['sectionid' => $this->sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'capstone'],
        ], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 0],
        ]);
    }

    /**
     * Learners get their states, prerequisites, totals and the next skill; the pinned hub is not a node.
     */
    public function test_export_for_learner(): void {
        $this->setUser($this->student);
        $map = (new skillmap(course_get_format($this->course), (int) $this->student->id))->export(true);

        $this->assertFalse($map['editing']);
        $this->assertNull($map['editor']);
        $this->assertSame([], $map['issues']);
        $this->assertCount(3, $map['nodes']);
        $this->assertNotContains($this->sections[0], array_column($map['nodes'], 'sectionid'));

        $nodes = array_column($map['nodes'], null, 'sectionid');
        $first = $nodes[$this->sections[1]];
        $second = $nodes[$this->sections[2]];
        $this->assertSame('available', $first['state']);
        $this->assertSame(2, $first['total']);
        $this->assertSame(1, $first['order']);
        $this->assertSame((string) $this->sections[2], $first['children']);
        $this->assertSame('locked', $second['state']);
        $this->assertSame('fa-trophy', $second['icon']);
        $this->assertSame($first['name'], $second['requiresnames']);
        $this->assertSame(1, $second['depth']);
        $this->assertCount(1, $second['activities']);

        $this->assertCount(1, $map['edges']);
        $this->assertSame(skillmap::edge_path(40, 40, 300, 40), $map['edges'][0]['path']);
        $summary = array_intersect_key($map['summary'], array_flip(['mastered', 'total', 'percent', 'xp', 'xptotal']));
        $this->assertSame(['mastered' => 0, 'total' => 3, 'percent' => 0, 'xp' => 0, 'xptotal' => 20], $summary);
        $this->assertTrue($map['summary']['hastiers']);
        $this->assertSame($this->sections[1], $map['next']['sectionid']);
    }

    /**
     * Names are plain text in the template data, because the templates escape them.
     */
    public function test_names_are_escaped_once(): void {
        global $DB;
        $DB->set_field('course_sections', 'name', 'Cells & tissue', ['id' => $this->sections[1]]);
        rebuild_course_cache($this->course->id, true);
        $this->setUser($this->student);
        $map = (new skillmap(course_get_format($this->course->id), (int) $this->student->id))->export(true);
        $nodes = array_column($map['nodes'], null, 'sectionid');
        $this->assertSame('Cells & tissue', $nodes[$this->sections[1]]['name']);
        $this->assertSame('Cells & tissue', $nodes[$this->sections[2]]['requiresnames']);
    }

    /**
     * Mastering the first skill unlocks the second one and counts its XP.
     */
    public function test_export_after_mastery(): void {
        $this->setUser($this->student);
        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        foreach ($modinfo->sections[1] as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, (int) $this->student->id);
        }
        $map = (new skillmap(course_get_format($this->course), (int) $this->student->id))->export(false);
        $nodes = array_column($map['nodes'], null, 'sectionid');

        $this->assertSame('mastered', $nodes[$this->sections[1]]['state']);
        $this->assertSame('available', $nodes[$this->sections[2]]['state']);
        $this->assertTrue($map['edges'][0]['ismet']);
        $this->assertSame(20, $map['summary']['xp']);
        $this->assertSame($this->sections[2], $map['next']['sectionid']);
    }

    /**
     * Editors get the editor choices and the linter findings.
     */
    public function test_export_for_editor(): void {
        $this->setUser($this->teacher);
        $map = (new skillmap(course_get_format($this->course), (int) $this->teacher->id))->export(true);

        $this->assertTrue($map['editing']);
        $this->assertCount(4, $map['editor']['tiers']);
        $this->assertCount(count(skillmap::COLOURS), $map['editor']['colours']);
        $this->assertSame(['empty', 'unnamed'], array_column($map['issues'], 'type'));
        $this->assertFalse($map['start']);
        $this->assertSame('AND', $map['edges'][0]['typelabel']);

        // One link among many skills, as from an access restriction of an older course, is not a map yet.
        course_create_section($this->course);
        course_create_section($this->course);
        $map = (new skillmap(course_get_format($this->course), (int) $this->teacher->id))->export(true);
        $this->assertTrue($map['start']);
    }

    /**
     * The look applies to learners only, and side-quests stay out of the totals.
     */
    public function test_skin_and_sidequest(): void {
        global $DB;
        $DB->set_field('format_skilltree_nodes', 'issidequest', 1, ['sectionid' => $this->sections[2]]);
        course_get_format($this->course)->update_course_format_options(['mapskin' => 'metro']);
        $DB->insert_record('format_skilltree_xpimport', [
            'courseid' => $this->course->id, 'userid' => $this->student->id, 'xp' => 70, 'timecreated' => time(),
        ]);
        $this->setUser($this->student);
        $map = (new skillmap(course_get_format($this->course), (int) $this->student->id))->export(false);
        $this->assertSame('metro', $map['skin']);
        $this->assertStringStartsWith('M', $map['edges'][0]['path']);
        $this->assertStringNotContainsString('C', $map['edges'][0]['path']);
        $this->assertSame(1, $map['summary']['sidequeststotal']);
        $this->assertSame(count($map['nodes']) - 1, $map['summary']['total']);
        $this->assertSame(70, $map['summary']['xpbefore']);

        $this->setUser($this->teacher);
        $map = (new skillmap(course_get_format($this->course), (int) $this->teacher->id))->export(true);
        $this->assertSame('academic', $map['skin']);
        $this->assertSame('academic', \format_skilltree::clean_skin('<script>'));
    }

    /**
     * Metro lines only run straight or at 45 degrees.
     */
    public function test_metro_geometry(): void {
        foreach ([[0, 300], [400, 0], [240, 160], [-240, 160], [160, 160], [500, -80]] as [$dx, $dy]) {
            preg_match_all('/(-?\d+) (-?\d+)/', skillmap::metro_path(600, 600, 600 + $dx, 600 + $dy), $m);
            for ($i = 1; $i < count($m[1]); $i++) {
                $x = abs((int) $m[1][$i] - (int) $m[1][$i - 1]);
                $y = abs((int) $m[2][$i] - (int) $m[2][$i - 1]);
                $this->assertTrue($x === 0 || $y === 0 || abs($x - $y) <= 1, "{$dx},{$dy}: {$x},{$y}");
            }
        }
        $this->assertSame('', skillmap::metro_path(5, 5, 5, 5));
    }

    /**
     * Edges leave the side of the card that faces the target.
     */
    public function test_edge_geometry(): void {
        $w = skillmap::NODE_WIDTH;
        $h = skillmap::NODE_HEIGHT;
        $this->assertStringStartsWith('M' . (40 + $w) . ' ' . (40 + $h / 2) . ' ', skillmap::edge_path(40, 40, 400, 60));
        $this->assertStringStartsWith('M' . (40 + $w / 2) . ' ' . (40 + $h) . ' ', skillmap::edge_path(40, 40, 60, 400));
        $this->assertStringEndsWith((40 + $w / 2) . ' ' . (40 + $h), skillmap::edge_path(60, 400, 40, 40));
        $this->assertSame([(int) ((40 + $w + 400) / 2), 40 + $h / 2], skillmap::edge_midpoint(40, 40, 400, 40));
    }

    /**
     * The course page shows the skill map to learners and the sections stay out of the way.
     */
    public function test_course_page_output(): void {
        global $PAGE;
        $this->setUser($this->student);
        $PAGE->set_url(new \moodle_url('/course/view.php', ['id' => $this->course->id]));
        $PAGE->set_course($this->course);
        $format = course_get_format($this->course);
        $renderer = $PAGE->get_renderer('format_skilltree');
        $class = $format->get_output_classname('content');
        $html = $renderer->render(new $class($format));

        $this->assertStringContainsString('data-region="skilltree"', $html);
        $this->assertStringContainsString('data-region="st-drawer"', $html);
        $this->assertStringNotContainsString('data-region="st-inspector"', $html);
        $this->assertStringNotContainsString('id="section-1"', $html);
    }

    /**
     * The Moodle App tab lists the skills and is limited to skill tree courses.
     */
    public function test_mobile(): void {
        $this->setUser($this->student);
        $other = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $this->getDataGenerator()->enrol_user($this->student->id, $other->id, 'student');

        $init = mobile::mobile_init([]);
        $this->assertSame([(int) $this->course->id], $init['restrict']['courses']);

        $result = mobile::mobile_course_skills(['courseid' => $this->course->id]);
        $html = $result['templates'][0]['html'];
        $name = get_section_name($this->course, 2);
        $this->assertStringContainsString(s($name), $html);
        $this->assertStringContainsString('ion-list', $html);
    }

    /**
     * Outside of the editor only the pinned hub is prepared, and nothing without it.
     */
    public function test_page_has_only_the_hub(): void {
        global $PAGE;
        $this->setUser($this->teacher);
        $PAGE->set_course($this->course);
        $PAGE->set_url('/course/view.php', ['id' => $this->course->id]);
        $format = course_get_format($this->course);
        $renderer = $PAGE->get_renderer('format_skilltree');
        $content = new courseformat\content($format);
        $data = $content->export_for_template($renderer);

        $this->assertSame([0], array_map('intval', array_column($data->sections, 'num')));

        $format->update_course_format_options(['pinhub' => 0]);
        $this->assertSame([], (new courseformat\content($format))->export_for_template($renderer)->sections);
    }
}
