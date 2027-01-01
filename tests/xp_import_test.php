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
 * Tests for the import of points from the Level Up XP block.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

/**
 * Tests for the import of points from the Level Up XP block.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\xp_import
 */
final class xp_import_test extends \advanced_testcase {
    /** @var \stdClass Course with separate groups. */
    private \stdClass $course;

    /** @var \stdClass[] Learners. */
    private array $students = [];

    /** @var \stdClass[] Groups. */
    private array $groups = [];

    /**
     * Two learners in different groups with points, and one former learner.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course([
            'format' => 'skilltree', 'numsections' => 2, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1,
        ]);
        if (!\core_component::get_component_directory('block_xp')) {
            return;
        }
        foreach ([120, 80] as $i => $xp) {
            $this->students[$i] = $generator->create_and_enrol($this->course, 'student');
            $this->groups[$i] = $generator->create_group(['courseid' => $this->course->id]);
            $generator->create_group_member(['groupid' => $this->groups[$i]->id, 'userid' => $this->students[$i]->id]);
            $DB->insert_record('block_xp', ['courseid' => $this->course->id, 'userid' => $this->students[$i]->id, 'xp' => $xp]);
        }
        $DB->insert_record('block_xp', ['courseid' => $this->course->id, 'userid' => $generator->create_user()->id, 'xp' => 999]);
    }

    /**
     * Skips tests that need the block.
     */
    private function require_block(): void {
        if (!\core_component::get_component_directory('block_xp')) {
            $this->markTestSkipped('The Level Up XP block is not installed.');
        }
    }

    /**
     * Without the block, or without points, nothing is offered.
     */
    public function test_not_offered_without_points(): void {
        $this->setAdminUser();
        $other = $this->getDataGenerator()->create_course(['format' => 'skilltree']);
        $this->assertFalse(xp_import::is_available($other));
        $this->assertFalse(xp_import::is_offered($other));
        $this->assertSame(['learners' => 0, 'points' => 0], xp_import::imported($other));
    }

    /**
     * The import copies the points of current learners, can be repeated and undone, and leaves the block alone.
     */
    public function test_run_and_undo(): void {
        global $DB;
        $this->require_block();
        $this->setAdminUser();
        $before = $DB->get_records('block_xp', [], 'id');
        $this->assertTrue(xp_import::is_offered($this->course));
        $this->assertSame(['learners' => 2, 'points' => 200], xp_import::find($this->course));
        $this->assertSame(2, xp_import::run($this->course));
        $this->assertSame(2, xp_import::run($this->course));
        $this->assertFalse(xp_import::is_offered($this->course));
        $points = xp_import::points((int) $this->course->id);
        $this->assertSame(120, $points[$this->students[0]->id]);
        $this->assertCount(2, $points);

        xp_import::undo($this->course);
        $this->assertSame([], xp_import::points((int) $this->course->id));
        $this->assertEquals($before, $DB->get_records('block_xp', [], 'id'));
    }

    /**
     * Teachers of separate groups see, import and undo only their own learners.
     */
    public function test_separate_groups(): void {
        $this->require_block();
        $generator = $this->getDataGenerator();
        $roleid = $generator->create_role(['archetype' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context, true);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $this->course->id, $roleid);

        $this->setAdminUser();
        xp_import::run($this->course);
        $this->setUser($teacher);
        $this->assertFalse(xp_import::is_available($this->course));
        $this->assertSame(0, xp_import::imported($this->course)['learners']);
        xp_import::undo($this->course);
        $this->assertCount(2, xp_import::points((int) $this->course->id));

        $generator->create_group_member(['groupid' => $this->groups[1]->id, 'userid' => $teacher->id]);
        $this->assertSame(['learners' => 1, 'points' => 80], xp_import::find($this->course));
        xp_import::undo($this->course);
        $this->assertSame([(int) $this->students[0]->id], array_keys(xp_import::points((int) $this->course->id)));
        $this->assertSame(1, xp_import::run($this->course));
        $this->assertCount(2, xp_import::points((int) $this->course->id));

        assign_capability('block/xp:viewreport', CAP_PROHIBIT, $roleid, $context, true);
        $this->assertFalse(xp_import::is_available($this->course));
    }

    /**
     * A group that is only for messages gives a teacher no access to the imported points of its members.
     */
    public function test_group_without_participation(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $courseid = (int) $this->course->id;
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $courseid]);
        $learner = $generator->create_and_enrol($this->course, 'student');
        $roleid = $generator->create_role(['archetype' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, \context_course::instance($courseid), true);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $courseid, $roleid);
        $group = $generator->create_group(['courseid' => $courseid, 'participation' => 0]);
        groups_add_member($group, $learner);
        groups_add_member($group, $teacher);
        $DB->insert_record(xp_import::TABLE, (object) [
            'courseid' => $courseid, 'userid' => $learner->id, 'xp' => 40, 'timecreated' => time(),
        ]);
        $this->setUser($teacher);
        $course = get_course($courseid);
        $this->assertSame(0, xp_import::imported($course)['learners']);
        xp_import::undo($course);
        $this->assertSame(40, xp_import::points($courseid)[$learner->id]);
    }
}
