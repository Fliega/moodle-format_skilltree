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
 * Tests for test-out activities, side-quests and mastery by grade.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use format_skilltree\graph\mastery;
use format_skilltree\graph\progress;

/**
 * Tests for test-out activities, side-quests and mastery by grade.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\testout
 * @covers     \format_skilltree\graph\mastery
 * @covers     \format_skilltree\graph\progress
 * @covers     \format_skilltree\graph\availability_sync
 * @covers     \format_skilltree\observer
 */
final class testout_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by number. */
    private array $sections = [];

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /** @var \stdClass[] Assignments of section 1. */
    private array $assigns = [];

    /** @var int Course module id of the page in section 1. */
    private int $pagecmid;

    /**
     * A course with a page and two graded assignments in the first skill, and a page in the second and third.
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
        $base = ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $this->pagecmid = (int) $generator->create_module('page', $base + ['section' => 1])->cmid;
        foreach ([1, 2] as $i) {
            $options = ['section' => 1, 'grade' => 50, 'name' => "Task {$i}"];
            $this->assigns[$i] = $generator->create_module('assign', $base + $options);
        }
        $generator->create_module('page', $base + ['section' => 2]);
        $generator->create_module('page', $base + ['section' => 3]);
        foreach (get_fast_modinfo($this->course->id)->get_section_info_all() as $section) {
            $this->sections[(int) $section->section] = (int) $section->id;
        }
        $this->course = get_course($this->course->id);
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Saves settings of the first skill and a locking link to the second.
     *
     * @param array $node Settings.
     */
    private function save(array $node): void {
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[1], 'posx' => 0, 'posy' => 0, 'xppoints' => 40] + $node,
        ], [[
            'fromsectionid' => $this->sections[1],
            'tosectionid' => $this->sections[2],
            'edgetype' => 'and',
            'syncavailability' => 1,
        ]]);
    }

    /**
     * Grades the learner in one assignment, with a percentage of its maximum of 50.
     *
     * @param int $assign Assignment number.
     * @param float $percent Grade in percent.
     */
    private function grade(int $assign, float $percent): void {
        grade_update('mod/assign', $this->course->id, 'mod', 'assign', $this->assigns[$assign]->id, 0, [
            'userid' => $this->student->id,
            'rawgrade' => $percent / 2,
        ]);
    }

    /**
     * State of a skill of the learner.
     *
     * @param int $sectionnum Section number.
     * @return string
     */
    private function state(int $sectionnum): string {
        $graph = manager::get_graph((int) $this->course->id);
        $states = progress::get_states($this->course, (int) $this->student->id, $graph['nodes'], $graph['edges']);
        return $states[$this->sections[$sectionnum]]['state'];
    }

    /**
     * Whether core lets the learner into a section.
     *
     * @param int $sectionnum Section number.
     * @return bool
     */
    private function is_open(int $sectionnum): bool {
        get_fast_modinfo($this->course, (int) $this->student->id, true);
        return (bool) get_fast_modinfo($this->course, (int) $this->student->id)->get_section_info($sectionnum)->available;
    }

    /**
     * A grade under the limit changes nothing; one above it masters the skill, completes the rest and unlocks what follows.
     */
    public function test_testout_by_grade(): void {
        $this->save(['testoutcmid' => (int) $this->assigns[1]->cmid, 'testoutmingrade' => 80]);
        $this->assertFalse($this->is_open(2));

        $this->grade(1, 60);
        $this->assertNotSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertFalse($this->is_open(2));

        $this->grade(1, 85);
        $this->assertSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertTrue($this->is_open(2));
        $completion = new \completion_info($this->course);
        $cm = get_fast_modinfo($this->course)->get_cm($this->pagecmid);
        $this->assertSame(COMPLETION_COMPLETE, (int) $completion->get_data($cm, false, $this->student->id)->completionstate);
    }

    /**
     * Without a minimum grade, completing the test-out activity is enough.
     */
    public function test_testout_by_completion(): void {
        $this->save(['testoutcmid' => $this->pagecmid]);
        $completion = new \completion_info($this->course);
        $this->setUser($this->student);
        $cm = get_fast_modinfo($this->course)->get_cm($this->pagecmid);
        $completion->update_state($cm, COMPLETION_COMPLETE, $this->student->id);
        $this->assertSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertTrue($this->is_open(2));
    }

    /**
     * A hidden grade must not show through the map or the lock.
     */
    public function test_hidden_grade_does_not_leak(): void {
        global $DB;
        $this->save(['testoutcmid' => (int) $this->assigns[1]->cmid, 'testoutmingrade' => 80]);
        $DB->set_field('grade_items', 'hidden', 1, ['itemmodule' => 'assign', 'iteminstance' => $this->assigns[1]->id]);
        $this->grade(1, 95);
        $this->assertNotSame(progress::STATE_MASTERED, $this->state(1));
    }

    /**
     * Test-out settings with an activity of another section are refused, and a hidden activity is ignored.
     */
    public function test_unusable_testout(): void {
        $other = (int) array_values(get_fast_modinfo($this->course)->get_instances_of('page'))[1]->id;
        $refused = false;
        try {
            $this->save(['testoutcmid' => $other]);
        } catch (\moodle_exception $e) {
            $refused = true;
        }
        $stored = manager::get_graph((int) $this->course->id)['nodes'][$this->sections[1]]->testoutcmid;
        $this->assertTrue($refused || !$stored);

        $this->save(['testoutcmid' => $this->pagecmid]);
        set_coursemodule_visible($this->pagecmid, 0);
        $graph = manager::get_graph((int) $this->course->id);
        $requirements = mastery::requirements(get_fast_modinfo($this->course), $graph['nodes']);
        $this->assertNull($requirements[$this->sections[1]]['testout']);
    }

    /**
     * With the grade rule every graded activity has to reach the minimum, on the map and in the restriction of the next skill.
     */
    public function test_grade_rule_locks_by_every_grade(): void {
        $this->save(['masteryrule' => ['type' => 'grade', 'min' => 70]]);
        $availability = get_fast_modinfo($this->course)->get_section_info(2)->availability;
        $this->assertSame(2, substr_count($availability, '"type":"grade"'));

        $this->grade(1, 100);
        $this->grade(2, 60);
        $this->assertNotSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertFalse($this->is_open(2));

        $this->grade(2, 70);
        $this->assertSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertTrue($this->is_open(2));
    }

    /**
     * Hiding the graded activities keeps the skill for who had reached the grade, and shows nothing about later grades.
     */
    public function test_hidden_graded_activities(): void {
        $this->save(['masteryrule' => ['type' => 'grade', 'min' => 70]]);
        $late = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->grade(1, 100);
        $this->grade(2, 70);
        $this->assertSame(progress::STATE_MASTERED, $this->state(1));
        foreach ($this->assigns as $assign) {
            set_coursemodule_visible($assign->cmid, 0);
        }
        manager::resync((int) $this->course->id);
        progress_store::refresh_course(get_course($this->course->id));
        $this->assertSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertTrue($this->is_open(2));

        $this->student = $late;
        $this->grade(1, 100);
        $this->grade(2, 100);
        $this->assertNotSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertTrue($this->is_open(2));
    }

    /**
     * Graded activities that nobody has seen yet hold up the skill and what follows, also if another activity is visible.
     */
    public function test_graded_activities_not_published_yet(): void {
        foreach ($this->assigns as $assign) {
            set_coursemodule_visible($assign->cmid, 0);
        }
        $this->save(['masteryrule' => ['type' => 'grade', 'min' => 70], 'nodetier' => 'foundation']);
        $this->assertFalse($this->is_open(2));
        $completion = new \completion_info($this->course);
        $cm = get_fast_modinfo($this->course)->get_cm($this->pagecmid);
        $completion->update_state($cm, COMPLETION_COMPLETE, (int) $this->student->id);
        $this->assertNotSame(progress::STATE_MASTERED, $this->state(1));
        $this->assertSame(progress::STATE_LOCKED, $this->state(2));
        $this->assertFalse($this->is_open(2));
        $this->assertSame([], awards::get_user_awards((int) $this->course->id, (int) $this->student->id));

        foreach ($this->assigns as $i => $assign) {
            set_coursemodule_visible($assign->cmid, 1);
            $this->grade($i, 90);
        }
        manager::resync((int) $this->course->id);
        $this->assertTrue($this->is_open(2));
    }

    /**
     * Hiding the test-out activity leaves the next skill open for who has passed it, by grade and by completion.
     */
    public function test_hidden_testout(): void {
        $testout = (int) $this->assigns[1]->cmid;
        foreach ([80, 0] as $min) {
            $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $settings = ['testoutcmid' => $min ? $testout : $this->pagecmid, 'testoutmingrade' => $min];
            set_coursemodule_visible($settings['testoutcmid'], 0);
            $this->save($settings);
            // A test that nobody has seen yet is not named in the restriction.
            $this->assertStringNotContainsString('"op":"|"', get_fast_modinfo($this->course)->get_section_info(2)->availability);

            set_coursemodule_visible($settings['testoutcmid'], 1);
            manager::resync((int) $this->course->id);
            if ($min) {
                $this->grade(1, 85);
            } else {
                $cm = get_fast_modinfo($this->course)->get_cm($this->pagecmid);
                (new \completion_info($this->course))->update_state($cm, COMPLETION_COMPLETE, (int) $this->student->id);
            }
            $this->assertTrue($this->is_open(2));
            // Somebody who has nothing but the test, as with an activity that was added later.
            $this->getDataGenerator()->create_module('page', [
                'course' => $this->course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
            set_coursemodule_visible($settings['testoutcmid'], 0);
            manager::resync((int) $this->course->id);
            $this->assertSame(progress::STATE_MASTERED, $this->state(1));
            $this->assertTrue($this->is_open(2));

            course_update_section($this->course, get_fast_modinfo($this->course)->get_section_info(1), ['visible' => 0]);
            manager::resync((int) $this->course->id);
            $this->assertTrue($this->is_open(2));
            course_update_section($this->course, get_fast_modinfo($this->course)->get_section_info(1), ['visible' => 1]);
            progress_store::delete_course((int) $this->course->id);
        }
    }

    /**
     * A side-quest never locks the main path and does not count for tiers.
     */
    public function test_sidequest_never_blocks(): void {
        $this->save(['issidequest' => 1, 'nodetier' => 'core']);
        $edge = array_values(manager::get_graph((int) $this->course->id)['edges'])[0];
        $this->assertSame('recommended', $edge->edgetype);
        $this->assertSame(0, (int) $edge->syncavailability);
        $this->assertTrue($this->is_open(2));
        $tiers = awards::tier_sections($this->course, manager::get_graph((int) $this->course->id));
        $this->assertNotContains($this->sections[1], array_merge(...array_values($tiers)));
    }
}
