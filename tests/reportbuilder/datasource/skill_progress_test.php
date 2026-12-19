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

namespace format_skilltree\reportbuilder\datasource;

use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\tests\core_reportbuilder_testcase;
use format_skilltree\manager;
use format_skilltree\progress_store;

/**
 * Tests for the skill progress report source.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\reportbuilder\datasource\skill_progress
 * @covers     \format_skilltree\reportbuilder\local\entities\skill
 * @covers     \format_skilltree\reportbuilder\local\entities\skill_progress
 */
final class skill_progress_test extends core_reportbuilder_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /**
     * Course "Introduction to Data Science" with two skills; Anna Becker has mastered the first, Lukas Schmidt nothing.
     */
    private function create_data(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course([
            'fullname' => 'Introduction to Data Science',
            'format' => 'skilltree',
            'numsections' => 2,
            'enablecompletion' => 1,
        ]);
        foreach ([1 => 'Python basics', 2 => 'Capstone project'] as $sectionnum => $name) {
            $generator->create_module('page', [
                'course' => $this->course->id,
                'section' => $sectionnum,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
            $DB->set_field('course_sections', 'name', $name, ['course' => $this->course->id, 'section' => $sectionnum]);
        }
        rebuild_course_cache((int) $this->course->id, true);
        $sections = [];
        foreach (get_fast_modinfo($this->course->id)->get_section_info_all() as $section) {
            $sections[$section->section] = (int) $section->id;
        }
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $sections[1], 'posx' => 40, 'posy' => 40, 'nodetier' => 'foundation', 'xppoints' => 50],
            ['sectionid' => $sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'capstone', 'xppoints' => 100,
                'masteryrule' => ['type' => 'grade', 'min' => 80]],
        ], [
            ['fromsectionid' => $sections[1], 'tosectionid' => $sections[2], 'edgetype' => 'and', 'syncavailability' => 0],
        ]);
        $anna = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Anna', 'lastname' => 'Becker']);
        $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Lukas', 'lastname' => 'Schmidt']);

        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        foreach ($modinfo->sections[1] as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, (int) $anna->id);
        }
        progress_store::refresh_course($this->course);
    }

    /**
     * A new report shows course, learner, skill, tier, state, progress and XP.
     */
    public function test_datasource_default(): void {
        $this->create_data();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Skills', 'source' => skill_progress::class, 'default' => 1]);

        $content = array_map('array_values', $this->get_custom_report_content($report->get('id')));
        $this->assertCount(4, $content);
        $this->assertStringContainsString('Introduction to Data Science', $content[0][0]);
        $this->assertStringContainsString('Anna Becker', $content[0][1]);
        $this->assertStringContainsString('Lukas Schmidt', $content[3][1]);
        $this->assertEquals([
            ['Python basics', 'Foundation', 'Mastered', '100.0%', 50],
            ['Capstone project', 'Capstone', 'Available', '0.0%', 0],
            ['Python basics', 'Foundation', 'Available', '0.0%', 0],
            ['Capstone project', 'Capstone', 'Locked', '0.0%', 0],
        ], array_map(fn(array $row): array => array_slice($row, 2), $content));
    }

    /**
     * Columns that are not part of a new report.
     */
    public function test_datasource_non_default_columns(): void {
        $this->create_data();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Skills', 'source' => skill_progress::class, 'default' => 0]);
        $columns = ['user:firstname', 'skill:position', 'skill:xpreward', 'skill:masteryrule', 'skill_progress:mastered',
            'skill_progress:done', 'skill_progress:total', 'skill_progress:timemodified'];
        foreach ($columns as $identifier) {
            $generator->create_column(['reportid' => $report->get('id'), 'uniqueidentifier' => $identifier]);
        }

        $content = array_map('array_values', $this->get_custom_report_content($report->get('id')));
        usort($content, fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $this->assertCount(4, $content);
        $this->assertEquals(['Anna', 1, 50, 'All activities are complete', 'Yes', 1, 1], array_slice($content[0], 0, 7));
        $this->assertEquals(['Anna', 2, 100, 'Grade of at least 80%', 'No', 0, 1], array_slice($content[1], 0, 7));
        $this->assertNotEmpty($content[0][7]);
    }

    /**
     * Filters narrow the rows.
     */
    public function test_datasource_filters(): void {
        $this->create_data();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $cases = [
            ['skill_progress:state', ['_operator' => select::EQUAL_TO, '_value' => 'mastered'], 1],
            ['skill_progress:mastered', ['_operator' => boolean_select::NOT_CHECKED], 3],
            ['skill_progress:percent', ['_operator' => number::GREATER_THAN, '_value1' => 50], 1],
            ['skill_progress:xp', ['_operator' => number::EQUAL_TO, '_value1' => 50], 1],
            ['skill:tier', ['_operator' => select::EQUAL_TO, '_value' => 'capstone'], 2],
            ['skill:xpreward', ['_operator' => number::EQUAL_TO, '_value1' => 100], 2],
            ['skill:name', ['_operator' => text::IS_EQUAL_TO, '_value' => 'Python basics'], 2],
        ];
        foreach ($cases as [$filter, $values, $expected]) {
            $report = $generator->create_report(['name' => $filter, 'source' => skill_progress::class, 'default' => 0]);
            $generator->create_column(['reportid' => $report->get('id'), 'uniqueidentifier' => 'skill_progress:state']);
            $generator->create_filter(['reportid' => $report->get('id'), 'uniqueidentifier' => $filter]);
            $filtervalues = [];
            foreach ($values as $suffix => $value) {
                $filtervalues[$filter . $suffix] = $value;
            }
            $content = $this->get_custom_report_content($report->get('id'), 30, $filtervalues);
            $this->assertCount($expected, $content, $filter);
        }
    }

    /**
     * Every column, aggregation and condition of the source runs without errors.
     */
    public function test_stress_datasource(): void {
        $this->create_data();
        $this->datasource_stress_test_columns(skill_progress::class);
        $this->datasource_stress_test_columns_aggregation(skill_progress::class);
        $this->datasource_stress_test_conditions(skill_progress::class, 'skill_progress:state');
    }
}
