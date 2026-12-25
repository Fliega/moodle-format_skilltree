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

namespace format_skilltree\output;

use format_skilltree\graph\progress;
use format_skilltree\manager;

/**
 * Tests for the learner progress overview.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\output\progress_overview
 * @covers     \format_skilltree\graph\progress
 */
final class progress_overview_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by number. */
    private array $sections;

    /** @var \stdClass[] Learners: done (both skills), stuck (one skill, long ago) and new (nothing). */
    private array $learners;

    /**
     * Course with two linked skills, a teacher and three learners at different points.
     */
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enablecompletion = true;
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
            ['sectionid' => $this->sections[1], 'posx' => 40, 'posy' => 40, 'xppoints' => 20],
            ['sectionid' => $this->sections[2], 'posx' => 300, 'posy' => 40, 'xppoints' => 30],
        ], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 0],
        ]);

        $this->learners = [
            'done' => $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Anna', 'lastname' => 'Adler']),
            'stuck' => $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Ben', 'lastname' => 'Brandt']),
            'new' => $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Clara', 'lastname' => 'Cole']),
        ];
        $generator->create_and_enrol($this->course, 'editingteacher');

        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        foreach ([1, 2] as $sectionnum) {
            foreach ($modinfo->sections[$sectionnum] as $cmid) {
                $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, (int) $this->learners['done']->id);
            }
        }
        foreach ($modinfo->sections[1] as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, (int) $this->learners['stuck']->id);
        }
        $DB->set_field(
            'course_modules_completion',
            'timemodified',
            time() - 30 * DAYSECS,
            ['userid' => $this->learners['stuck']->id]
        );
    }

    /**
     * Bulk states match the states the learners see on the course page.
     */
    public function test_bulk_states_match_single_learner(): void {
        $graph = manager::get_graph((int) $this->course->id);
        $userids = array_map(fn(\stdClass $user): int => (int) $user->id, array_values($this->learners));
        $bulk = progress::get_states_for_users($this->course, $userids, $graph['nodes'], $graph['edges']);
        foreach ($userids as $userid) {
            $single = progress::get_states($this->course, $userid, $graph['nodes'], $graph['edges']);
            foreach ([1, 2] as $sectionnum) {
                $sectionid = $this->sections[$sectionnum];
                $this->assertSame($single[$sectionid]['state'], $bulk[$userid][$sectionid]['state']);
                $this->assertSame($single[$sectionid]['done'], $bulk[$userid][$sectionid]['done']);
                $this->assertSame($single[$sectionid]['xp'], $bulk[$userid][$sectionid]['xp']);
            }
        }
    }

    /**
     * A skill hidden from learners is marked on the page.
     */
    public function test_hidden_skill_is_marked(): void {
        global $DB, $PAGE;
        $DB->set_field('course_sections', 'visible', 0, ['id' => $this->sections[2]]);
        rebuild_course_cache((int) $this->course->id, true);
        $PAGE->set_url('/course/format/skilltree/progress.php', ['id' => $this->course->id]);
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template(
            'format_skilltree/progress_overview',
            (new progress_overview($this->course))->export_for_template($output)
        );
        $this->assertStringContainsString(get_string('hiddenfromstudents'), $html);
    }

    /**
     * Learner statuses, counts per skill and the bottleneck.
     */
    public function test_compute(): void {
        $overview = new progress_overview($this->course);
        $data = $overview->compute();

        $this->assertCount(3, $data['learners']);
        $this->assertSame(['stuck' => 1, 'notstarted' => 1, 'ontrack' => 0, 'completed' => 1], $data['counts']);
        $done = $data['learners'][(int) $this->learners['done']->id];
        $this->assertSame('completed', $done['status']);
        $this->assertSame(50, $done['xp']);
        $stuck = $data['learners'][(int) $this->learners['stuck']->id];
        $this->assertSame('stuck', $stuck['status']);
        $this->assertSame(1, $stuck['mastered']);

        $this->assertSame([$this->sections[1], $this->sections[2]], array_keys($data['skills']));
        $first = $data['skills'][$this->sections[1]]['counts'];
        $this->assertSame(['mastered' => 2, 'in_progress' => 0, 'available' => 1, 'locked' => 0], $first);
        $second = $data['skills'][$this->sections[2]];
        $this->assertSame(['mastered' => 1, 'in_progress' => 0, 'available' => 1, 'locked' => 1], $second['counts']);
        $this->assertSame(['Ben Brandt'], $second['stuck']);
    }

    /**
     * Template data with a status filter, and the download rows.
     */
    public function test_export_and_download(): void {
        global $PAGE;
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/course/format/skilltree/progress.php', ['id' => $this->course->id]));
        $overview = new progress_overview($this->course, 0, 'stuck');
        $data = $overview->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(3, $data['summary']['learners']);
        $this->assertSame(50, $data['summary']['average']);
        $this->assertTrue($data['summary']['hasbottleneck']);
        $this->assertSame(1, $data['summary']['bottleneck']['count']);
        $this->assertCount(1, $data['learners']);
        $this->assertSame('Ben Brandt', $data['learners'][0]['fullname']);
        $this->assertCount(5, $data['filters']);
        $this->assertTrue($data['filters'][1]['active']);

        $download = $overview->download_rows();
        $this->assertCount(8, $download['columns']);
        $this->assertCount(1, $download['rows']);
        $this->assertSame('Mastered', $download['rows'][0][6]);
        $this->assertSame('Available', $download['rows'][0][7]);
        $this->assertSame('', $download['rows'][0][5]);
    }

    /**
     * Spreadsheet formulas are neutralised in downloads.
     */
    public function test_safe_cell(): void {
        $this->assertSame("'=SUM(A1:A2)", progress_overview::safe_cell('=SUM(A1:A2)'));
        $this->assertSame("'@cmd", progress_overview::safe_cell('@cmd'));
        $this->assertSame('Lena Hoffmann', progress_overview::safe_cell('Lena Hoffmann'));
    }

    /**
     * Teachers get the link in the course navigation and on the skill map; learners do not.
     */
    public function test_navigation_and_map_link(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $context = \context_course::instance($this->course->id);
        $this->setUser($teacher);
        $map = (new skillmap(course_get_format($this->course), (int) $teacher->id))->export(false);
        $this->assertStringContainsString('/course/format/skilltree/progress.php', (string) $map['progressurl']);
        $node = \navigation_node::create('root');
        format_skilltree_extend_navigation_course($node, $this->course, $context);
        $this->assertNotEmpty($node->get('format_skilltree_progress'));

        $this->setUser($this->learners['new']);
        $map = (new skillmap(course_get_format($this->course), (int) $this->learners['new']->id))->export(false);
        $this->assertNull($map['progressurl']);
        $node = \navigation_node::create('root');
        format_skilltree_extend_navigation_course($node, $this->course, $context);
        $this->assertFalse($node->get('format_skilltree_progress'));
    }

    /**
     * Viewing the overview logs an event.
     */
    public function test_event(): void {
        $sink = $this->redirectEvents();
        $context = \context_course::instance($this->course->id);
        \format_skilltree\event\progress_viewed::create(['context' => $context, 'courseid' => $this->course->id])->trigger();
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\format_skilltree\event\progress_viewed::class, $events[0]);
        $this->assertStringContainsString('progress.php', $events[0]->get_url()->out(false));
    }

    /**
     * With separate groups a teacher only sees the own groups, and nobody without a group.
     */
    public function test_separate_groups(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        rebuild_course_cache($this->course->id, true);
        $course = get_course($this->course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $this->learners['stuck']->id]);
        $nogroup = $generator->create_and_enrol($course, 'teacher');
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);
        $editor = $generator->create_and_enrol($course, 'editingteacher');

        $this->setUser($nogroup);
        $groupid = progress_overview::visible_group($course);
        $this->assertSame(progress_overview::NO_GROUP, $groupid);
        $overview = new progress_overview($course, $groupid);
        $this->assertSame([], $overview->compute()['learners']);
        $this->assertSame([], $overview->download_rows()['rows']);

        $this->setUser($tutor);
        $groupid = progress_overview::visible_group($course);
        $this->assertSame((int) $group->id, $groupid);
        $overview = new progress_overview($course, $groupid);
        $this->assertSame([(int) $this->learners['stuck']->id], array_keys($overview->compute()['learners']));

        $this->setUser($editor);
        $this->assertSame(0, progress_overview::visible_group($course));
        $this->assertCount(3, (new progress_overview($course, 0))->compute()['learners']);
    }
}
