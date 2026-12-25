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
 * Tests for the findings shown to teachers.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

use format_skilltree\manager;

/**
 * Tests for the findings shown to teachers.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\graph\advisor
 */
final class advisor_test extends \advanced_testcase {
    /**
     * Each finding appears for the skills it is about, and goes away once it is solved.
     */
    public function test_issues(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 4, 'enablecompletion' => 1]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 2, 'completion' => COMPLETION_TRACKING_NONE]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 3, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $ids = [];
        foreach (get_fast_modinfo($course->id)->get_section_info_all() as $section) {
            $ids[(int) $section->section] = (int) $section->id;
        }
        $DB->set_field('course_sections', 'name', 'Loops', ['id' => $ids[1]]);
        rebuild_course_cache((int) $course->id, true);
        $course = get_course($course->id);

        $issues = array_column(advisor::issues($course), null, 'type');
        $this->assertSame([$ids[2]], $issues['untracked']['ids']);
        $this->assertStringContainsString('/course/editbulkcompletion.php', $issues['untracked']['url']);
        $this->assertSame([$ids[4]], $issues['empty']['ids']);
        $this->assertSame([$ids[2], $ids[3], $ids[4]], $issues['unnamed']['ids']);
        $this->assertArrayNotHasKey('orphan', $issues);

        manager::save_graph((int) $course->id, [
            ['sectionid' => $ids[3], 'posx' => 0, 'posy' => 0, 'masteryrule' => ['type' => 'grade', 'min' => 50]],
            ['sectionid' => $ids[4], 'posx' => 0, 'posy' => 0, 'issidequest' => 1],
        ], [['fromsectionid' => $ids[1], 'tosectionid' => $ids[2], 'edgetype' => 'recommended', 'syncavailability' => 0]]);
        $issues = array_column(advisor::issues($course), null, 'type');
        $this->assertSame([$ids[3]], $issues['orphan']['ids']);
        $this->assertSame([$ids[3]], $issues['nograde']['ids']);
    }

    /**
     * A course without completion tracking gets one finding with a link to the settings, not one per skill.
     */
    public function test_no_completion(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'skilltree', 'numsections' => 2, 'enablecompletion' => 0]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1]);
        $issues = array_column(advisor::issues(get_course($course->id)), null, 'type');
        $this->assertSame('completion', $issues['nocompletion']['action']);
        $this->assertArrayNotHasKey('untracked', $issues);
    }
}
