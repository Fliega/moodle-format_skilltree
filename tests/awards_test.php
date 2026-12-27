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

namespace format_skilltree;

use format_skilltree\graph\progress;
use format_skilltree\output\skillmap;

/**
 * Tests for tier achievements and tier badges.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\awards
 * @covers     \format_skilltree\observer
 * @covers     \format_skilltree\task\issue_tier_badges
 * @covers     \format_skilltree\event\tier_mastered
 */
final class awards_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by number. */
    private array $sections;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /**
     * Course with a foundation skill and a capstone skill that depends on it.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enablecompletion = true;
        $CFG->enablebadges = 1;
        $CFG->badges_allowcoursebadges = 1;
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'skilltree', 'numsections' => 2, 'enablecompletion' => 1]);
        foreach ([1, 2] as $sectionnum) {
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
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[1], 'posx' => 40, 'posy' => 40, 'nodetier' => 'foundation'],
            ['sectionid' => $this->sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'capstone'],
        ], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 0],
        ]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Marks the activities of a section complete for the learner.
     *
     * @param int $sectionnum Section number.
     */
    private function complete_section(int $sectionnum): void {
        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        foreach ($modinfo->sections[$sectionnum] as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, (int) $this->student->id);
        }
    }

    /**
     * Creates an active course badge.
     *
     * @param int $courseid Course id.
     * @return \core_badges\badge
     */
    private function create_badge(int $courseid): \core_badges\badge {
        return $this->getDataGenerator()->get_plugin_generator('core_badges')->create_badge([
            'name' => 'Programming foundations',
            'type' => BADGE_TYPE_COURSE,
            'courseid' => $courseid,
            'status' => BADGE_STATUS_ACTIVE,
            'image' => 'badges/tests/behat/badge.png',
        ]);
    }

    /**
     * Completing a tier records the award once and fires the event.
     */
    public function test_tier_awarded_on_completion(): void {
        // Observers do not run while events are redirected, so the award is checked directly.
        $sink = $this->redirectEvents();
        $this->complete_section(1);
        $this->assertSame([], awards::get_user_awards((int) $this->course->id, (int) $this->student->id));
        $this->assertSame(['foundation'], awards::check_user($this->course, (int) $this->student->id));
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($event): bool => $event instanceof event\tier_mastered
        ));
        $sink->close();

        $this->assertCount(1, $events);
        $this->assertSame((int) $this->student->id, (int) $events[0]->relateduserid);
        $this->assertSame('foundation', $events[0]->other['tier']);
        $this->assertSame(['foundation'], array_keys(awards::get_user_awards((int) $this->course->id, (int) $this->student->id)));

        $this->assertSame([], awards::check_user($this->course, (int) $this->student->id));
        $this->complete_section(2);
        $awards = awards::get_user_awards((int) $this->course->id, (int) $this->student->id);
        $this->assertSame(['foundation', 'capstone'], array_keys($awards));
        $expected = [(int) $this->student->id => ['foundation', 'capstone']];
        $this->assertSame($expected, awards::get_course_awards((int) $this->course->id));
    }

    /**
     * A badge linked to a tier is issued when the tier is mastered.
     */
    public function test_linked_badge_issued(): void {
        $this->setAdminUser();
        $sink = $this->redirectMessages();
        $badge = $this->create_badge((int) $this->course->id);
        course_get_format($this->course)->update_course_format_options([awards::badge_option('foundation') => $badge->id]);
        $this->expectOutputRegex('/Issued the foundation tier badge to 0 learners/');
        $this->runAdhocTasks();
        $this->assertFalse($badge->is_issued($this->student->id));

        $this->complete_section(1);
        $this->assertTrue($badge->is_issued($this->student->id));
        $sink->close();
    }

    /**
     * Learners who mastered the tier earlier get a badge linked afterwards.
     */
    public function test_badge_linked_later(): void {
        $this->setAdminUser();
        $sink = $this->redirectMessages();
        $this->complete_section(1);
        $badge = $this->create_badge((int) $this->course->id);
        $this->assertFalse($badge->is_issued($this->student->id));

        course_get_format($this->course)->update_course_format_options([awards::badge_option('foundation') => $badge->id]);
        $this->expectOutputRegex('/Issued the foundation tier badge to 1 learners/');
        $this->runAdhocTasks(task\issue_tier_badges::class);
        $this->assertTrue($badge->is_issued($this->student->id));
        $sink->close();
    }

    /**
     * Only people who may award badges decide which badge a tier has. A badge linked before goes on being issued.
     */
    public function test_linking_needs_permission(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/externallib.php');
        $this->setAdminUser();
        $sink = $this->redirectMessages();
        $id = (int) $this->course->id;
        $linked = $this->create_badge($id);
        $wanted = $this->create_badge($id);
        $first = awards::badge_option('foundation');
        $last = awards::badge_option('capstone');
        course_get_format($id)->update_course_format_options([$first => $linked->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $context = \context_course::instance($id);
        assign_capability('moodle/badges:awardbadge', CAP_PROHIBIT, $role, $context->id);

        $this->setUser($teacher);
        \core_courseformat\base::reset_course_cache($id);
        $this->assertSame('hidden', course_get_format($id)->course_format_options(true)[$first]['element_type']);
        $result = \core_course_external::update_courses([['id' => $id, 'courseformatoptions' => [
            ['name' => $first, 'value' => 0],
            ['name' => $last, 'value' => $wanted->id],
            ['name' => 'hiddensections', 'value' => 1],
        ]]]);
        $this->assertSame([], $result['warnings']);
        $options = course_get_format($id)->get_format_options();
        $this->assertEquals([$linked->id, 0], [$options[$first], $options[$last]]);

        $this->complete_section(1);
        $this->assertTrue($linked->is_issued($this->student->id));

        assign_capability('moodle/badges:awardbadge', CAP_ALLOW, $role, $context->id, true);
        \core_courseformat\base::reset_course_cache($id);
        course_get_format($id)->update_course_format_options([$last => $wanted->id]);
        $this->assertEquals($wanted->id, course_get_format($id)->get_format_options()[$last]);
        $sink->close();
    }

    /**
     * Badges of another course, inactive badges and disabled course badges are never issued.
     */
    public function test_badge_guards(): void {
        global $CFG, $DB;
        $this->setAdminUser();
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->create_badge((int) $other->id);
        $format = course_get_format($this->course);
        $format->update_course_format_options([awards::badge_option('foundation') => $foreign->id]);
        $this->assertNull(awards::linked_badge($this->course, 'foundation'));

        $badge = $this->create_badge((int) $this->course->id);
        $DB->set_field('badge', 'status', BADGE_STATUS_INACTIVE, ['id' => $badge->id]);
        course_get_format($this->course)->update_course_format_options([awards::badge_option('foundation') => $badge->id]);
        $this->assertNull(awards::linked_badge($this->course, 'foundation'));

        $DB->set_field('badge', 'status', BADGE_STATUS_ACTIVE, ['id' => $badge->id]);
        $this->assertNotNull(awards::linked_badge($this->course, 'foundation'));
        $CFG->badges_allowcoursebadges = 0;
        $this->assertNull(awards::linked_badge($this->course, 'foundation'));

        $choices = awards::badge_choices((int) $this->course->id);
        $this->assertSame([0, (int) $badge->id], array_keys($choices));
    }

    /**
     * The skill map shows earned and open tiers.
     */
    public function test_map_tiers(): void {
        $this->complete_section(1);
        $this->setUser($this->student);
        $map = (new skillmap(course_get_format($this->course), (int) $this->student->id))->export(false);
        $this->assertTrue($map['summary']['hastiers']);
        $tiers = array_column($map['summary']['tiers'], null, 'tier');
        $this->assertSame(['foundation', 'capstone'], array_keys($tiers));
        $this->assertTrue($tiers['foundation']['earned']);
        $this->assertFalse($tiers['capstone']['earned']);
        $this->assertSame('Capstone: 0 of 1 skills mastered', $tiers['capstone']['description']);
    }

    /**
     * Deleting the course data removes the awards.
     */
    public function test_delete_course_data(): void {
        global $DB;
        $this->complete_section(1);
        $this->assertTrue($DB->record_exists('format_skilltree_awards', ['courseid' => $this->course->id]));
        manager::delete_course_data((int) $this->course->id);
        $this->assertFalse($DB->record_exists('format_skilltree_awards', ['courseid' => $this->course->id]));
    }

    /**
     * Data for test_hidden_grades.
     *
     * @return array[]
     */
    public static function hidden_grades_provider(): array {
        return [
            'visible' => ['', 0, true],
            'hidden grade' => ['grade_grades', 1, false],
            'hidden item' => ['grade_items', 1, false],
            'grade hidden until later' => ['grade_grades', DAYSECS, false],
            'item hidden until later' => ['grade_items', DAYSECS, false],
            'grade released' => ['grade_grades', -DAYSECS, true],
        ];
    }

    /**
     * A hidden grade does not master a skill or a tier before it is released.
     *
     * @dataProvider hidden_grades_provider
     * @param string $table Table with the hidden flag, empty for none.
     * @param int $hidden 1 for hidden, otherwise seconds from now until the release.
     * @param bool $mastered Whether the skill counts as mastered.
     */
    public function test_hidden_grades(string $table, int $hidden, bool $mastered): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $generator = $this->getDataGenerator();
        $courseid = (int) $this->course->id;
        $userid = (int) $this->student->id;
        $assign = $generator->create_module('assign', ['course' => $courseid, 'section' => 1, 'grade' => 100]);
        $DB->set_field('format_skilltree_nodes', 'masteryrule', '{"type":"grade","min":80}', [
            'courseid' => $courseid,
            'sectionid' => $this->sections[1],
        ]);
        manager::purge_cache($courseid);

        $sink = $this->redirectEvents();
        grade_update('mod/assign', $courseid, 'mod', 'assign', $assign->id, 0, ['userid' => $userid, 'rawgrade' => 95]);
        $sink->close();
        $itemid = $DB->get_field('grade_items', 'id', ['itemmodule' => 'assign', 'iteminstance' => $assign->id], MUST_EXIST);
        if ($table !== '') {
            $where = $table === 'grade_items' ? ['id' => $itemid] : ['itemid' => $itemid, 'userid' => $userid];
            $DB->set_field($table, 'hidden', $hidden === 1 ? 1 : time() + $hidden, $where);
        }

        $graph = manager::get_graph($courseid);
        $sectionid = $this->sections[1];
        $single = progress::get_states($this->course, $userid, $graph['nodes'], $graph['edges']);
        $bulk = progress::get_states_for_users($this->course, [$userid], $graph['nodes'], $graph['edges']);
        $this->assertSame($mastered, $single[$sectionid]['mastered']);
        $this->assertSame($single[$sectionid]['state'], $bulk[$userid][$sectionid]['state']);

        // Opening the course records a tier whose grade has been released in the meantime.
        $this->setUser($this->student);
        (new skillmap(course_get_format($this->course), $userid))->export(false);
        $this->assertSame($mastered, isset(awards::get_user_awards($courseid, $userid)['foundation']));
    }
}
