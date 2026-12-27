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
use format_skilltree\task\refresh_progress;

/**
 * Tests for the stored skill progress.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\progress_store
 * @covers     \format_skilltree\task\refresh_progress
 * @covers     \format_skilltree\observer
 */
final class progress_store_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int[] Section ids by number. */
    private array $sections;

    /** @var \stdClass First learner. */
    private \stdClass $anna;

    /** @var \stdClass Second learner. */
    private \stdClass $lukas;

    /**
     * Course with a foundation skill and a capstone skill that depends on it, two learners and a teacher.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['format' => 'skilltree', 'numsections' => 2, 'enablecompletion' => 1]);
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
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[1], 'posx' => 40, 'posy' => 40, 'nodetier' => 'foundation', 'xppoints' => 50],
            ['sectionid' => $this->sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'capstone', 'xppoints' => 100],
        ], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 0],
        ]);
        $this->anna = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Anna', 'lastname' => 'Becker']);
        $this->lukas = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Lukas', 'lastname' => 'Schmidt']);
        $generator->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Clara', 'lastname' => 'Hoffmann']);
    }

    /**
     * Marks activities of a section complete for a learner.
     *
     * @param int $sectionnum Section number.
     * @param int $userid Learner id.
     * @param int|null $count How many activities, null for all.
     */
    private function complete(int $sectionnum, int $userid, ?int $count = null): void {
        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        $cmids = array_slice($modinfo->sections[$sectionnum], 0, $count);
        foreach ($cmids as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, $userid);
        }
    }

    /**
     * Stored rows of a learner keyed by section number.
     *
     * @param int $userid Learner id.
     * @return array<int, \stdClass>
     */
    private function rows(int $userid): array {
        global $DB;
        $numbers = array_flip($this->sections);
        $result = [];
        foreach ($DB->get_records(progress_store::TABLE, ['courseid' => $this->course->id, 'userid' => $userid]) as $row) {
            $result[$numbers[(int) $row->sectionid]] = $row;
        }
        ksort($result);
        return $result;
    }

    /**
     * A course refresh stores every skill of every learner, and nothing for teachers or the hub.
     */
    public function test_refresh_course(): void {
        global $DB;
        $this->assertSame(2, progress_store::refresh_course($this->course));
        $this->assertSame(4, $DB->count_records(progress_store::TABLE, ['courseid' => $this->course->id]));

        $rows = $this->rows((int) $this->anna->id);
        $this->assertSame([1, 2], array_keys($rows));
        $this->assertSame(progress::STATE_AVAILABLE, $rows[1]->state);
        $this->assertSame(2, (int) $rows[1]->total);
        $this->assertSame(progress::STATE_LOCKED, $rows[2]->state);
        $this->assertSame(1, (int) $rows[2]->total);

        $states = [progress::STATE_LOCKED, progress::STATE_AVAILABLE, progress::STATE_IN_PROGRESS, progress::STATE_MASTERED];
        $this->assertSame($states, \format_skilltree\reportbuilder\local\entities\skill_progress::STATES);
    }

    /**
     * Completing activities refreshes the stored rows of that learner only.
     */
    public function test_refresh_on_completion(): void {
        $this->complete(1, (int) $this->anna->id, 1);
        $rows = $this->rows((int) $this->anna->id);
        $this->assertSame(progress::STATE_IN_PROGRESS, $rows[1]->state);
        $this->assertSame(1, (int) $rows[1]->done);
        $this->assertSame(0, (int) $rows[1]->xp);
        $this->assertSame([], $this->rows((int) $this->lukas->id));

        $this->complete(1, (int) $this->anna->id);
        $rows = $this->rows((int) $this->anna->id);
        $this->assertSame(progress::STATE_MASTERED, $rows[1]->state);
        $this->assertSame(2, (int) $rows[1]->done);
        $this->assertSame(50, (int) $rows[1]->xp);
        $this->assertSame(progress::STATE_AVAILABLE, $rows[2]->state);
        $this->assertSame(['foundation'], array_keys(awards::get_user_awards((int) $this->course->id, (int) $this->anna->id)));
    }

    /**
     * Unchanged rows keep their time of last change.
     */
    public function test_unchanged_rows_are_kept(): void {
        global $DB;
        progress_store::refresh_course($this->course);
        $DB->set_field(progress_store::TABLE, 'timemodified', 1000, ['courseid' => $this->course->id]);
        progress_store::refresh_user($this->course, (int) $this->anna->id);
        $this->assertSame(['1000'], array_values(array_unique($DB->get_fieldset_select(
            progress_store::TABLE,
            'timemodified',
            'courseid = ?',
            [$this->course->id]
        ))));

        $this->complete(1, (int) $this->anna->id, 1);
        $rows = $this->rows((int) $this->anna->id);
        $this->assertGreaterThan(1000, (int) $rows[1]->timemodified);
        $this->assertSame(1000, (int) $rows[2]->timemodified);
    }

    /**
     * Changes to the map or the enrolments queue one course refresh, and the task applies it.
     */
    public function test_refresh_task(): void {
        global $DB;
        $tasks = \core\task\manager::get_adhoc_tasks(refresh_progress::class);
        $this->assertCount(1, $tasks);
        $this->assertSame((int) $this->course->id, (int) reset($tasks)->get_custom_data()->courseid);

        progress_store::queue_course_refresh((int) $this->course->id);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(refresh_progress::class));

        $this->expectOutputRegex('/Refreshed the skill progress of 1 learners in course/');
        $enrol = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual']);
        progress_store::refresh_course($this->course);
        enrol_get_plugin('manual')->unenrol_user($enrol, (int) $this->lukas->id);
        $this->runAdhocTasks(refresh_progress::class);
        $this->assertSame([], $this->rows((int) $this->lukas->id));
        $this->assertCount(2, $this->rows((int) $this->anna->id));
    }

    /**
     * Rows go when their section, their course or the format goes.
     */
    public function test_cleanup(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        progress_store::refresh_course($this->course);
        course_delete_section($this->course, 2, true);
        $this->course = get_course((int) $this->course->id);
        $this->assertSame([1], array_keys($this->rows((int) $this->anna->id)));

        $task = new refresh_progress();
        $task->set_custom_data(['courseid' => $this->course->id]);
        $DB->set_field('course', 'format', 'topics', ['id' => $this->course->id]);
        $task->execute();
        $this->assertFalse($DB->record_exists(progress_store::TABLE, ['courseid' => $this->course->id]));

        $DB->set_field('course', 'format', 'skilltree', ['id' => $this->course->id]);
        progress_store::refresh_course($this->course);
        $this->assertTrue($DB->record_exists(progress_store::TABLE, ['courseid' => $this->course->id]));
        manager::delete_course_data((int) $this->course->id);
        $this->assertFalse($DB->record_exists(progress_store::TABLE, ['courseid' => $this->course->id]));
    }

    /**
     * Refreshing another person, as happens when a teacher grades, does not cost a query per activity.
     */
    public function test_refresh_queries_do_not_grow_with_the_course(): void {
        global $DB;
        $this->complete(1, (int) $this->anna->id);
        $this->setAdminUser();
        $course = get_course($this->course->id);
        progress_store::refresh_user($course, (int) $this->anna->id);
        $before = $DB->perf_get_reads();
        progress_store::refresh_user($course, (int) $this->anna->id);
        $few = $DB->perf_get_reads() - $before;

        for ($i = 0; $i < 10; $i++) {
            $this->getDataGenerator()->create_module('page', [
                'course' => $course->id,
                'section' => 2,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        $course = get_course($course->id);
        progress_store::refresh_user($course, (int) $this->anna->id);
        $before = $DB->perf_get_reads();
        $states = progress_store::refresh_user($course, (int) $this->anna->id);
        $this->assertSame($few, $DB->perf_get_reads() - $before);
        $this->assertSame(2, $states[$this->sections[1]]['done']);
        $this->assertSame(11, $states[$this->sections[2]]['total']);
    }

    /**
     * Activities in a subsection count for the skill that holds it, and hidden activities do not.
     */
    public function test_subsection_and_hidden_activities(): void {
        global $DB;
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        $generator = $this->getDataGenerator();
        $subsection = $generator->create_module('subsection', ['course' => $this->course->id, 'section' => 2]);
        $inner = $DB->get_record('course_sections', ['component' => 'mod_subsection', 'itemid' => $subsection->id]);
        $tracked = ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $page = $generator->create_module('page', $tracked + ['section' => $inner->section]);
        $generator->create_module('page', $tracked + ['section' => 2, 'visible' => 0]);

        $state = progress_store::refresh_user($this->course, (int) $this->anna->id)[$this->sections[2]];
        $this->assertSame(2, $state['total']);

        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        $completion->update_state($modinfo->get_cm($modinfo->sections[2][0]), COMPLETION_COMPLETE, (int) $this->anna->id);
        $state = progress_store::refresh_user($this->course, (int) $this->anna->id)[$this->sections[2]];
        $this->assertFalse($state['mastered']);
        $completion->update_state($modinfo->get_cm($page->cmid), COMPLETION_COMPLETE, (int) $this->anna->id);
        $state = progress_store::refresh_user($this->course, (int) $this->anna->id)[$this->sections[2]];
        $this->assertTrue($state['mastered']);

        // The access restriction of the next skill asks for the same activities.
        manager::save_graph((int) $this->course->id, [], [
            [
                'fromsectionid' => $this->sections[2], 'tosectionid' => $this->sections[1],
                'edgetype' => 'and', 'syncavailability' => 1,
            ],
        ]);
        $json = json_decode(get_fast_modinfo($this->course->id)->get_section_info(1)->availability);
        $this->assertSame(
            [(int) $modinfo->sections[2][0], (int) $page->cmid],
            array_column($json->c[0]->c[0]->c, 'cm')
        );
        $this->assertSame([[$this->sections[2], $this->sections[1], 'and']], graph\availability_sync::read_links($this->course));

        // The setting of the course leaves the subsection out again, for the state and for the restriction.
        update_course((object) ['id' => $this->course->id, 'countsubsections' => 0]);
        $json = json_decode(get_fast_modinfo($this->course->id)->get_section_info(1)->availability);
        $this->assertSame((int) $modinfo->sections[2][0], $json->c[0]->c[0]->cm);
        $completion->update_state($modinfo->get_cm($page->cmid), COMPLETION_INCOMPLETE, (int) $this->anna->id);
        $state = progress_store::refresh_user($this->course, (int) $this->anna->id)[$this->sections[2]];
        $this->assertTrue($state['mastered']);
        $this->assertSame(1, $state['total']);
        $this->assertTrue(manager::left_out_subsections((int) $this->course->id));

        // It survives a visit to another format, and so does the opposite.
        foreach ([0, 1] as $value) {
            update_course((object) ['id' => $this->course->id, 'countsubsections' => $value]);
            update_course((object) ['id' => $this->course->id, 'format' => 'topics']);
            update_course((object) ['id' => $this->course->id, 'format' => 'skilltree']);
            $this->assertSame((bool) $value, manager::counts_subsections((int) $this->course->id));
        }

        // A choice made while switching back counts for the next visit as well.
        update_course((object) ['id' => $this->course->id, 'format' => 'topics']);
        update_course((object) ['id' => $this->course->id, 'format' => 'skilltree', 'countsubsections' => 0]);
        $this->assertTrue(manager::left_out_subsections((int) $this->course->id));
    }

    /**
     * Hiding activities takes nothing away from who has completed them, and does not hold up the others.
     */
    public function test_hiding_takes_nothing_away(): void {
        $annaid = (int) $this->anna->id;
        $lukasid = (int) $this->lukas->id;
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'foundation'],
        ], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 1],
        ]);
        $this->complete(1, $annaid);
        $hidden = get_fast_modinfo($this->course)->sections[1];
        foreach ($hidden as $cmid) {
            set_coursemodule_visible($cmid, 0);
            manager::resync((int) $this->course->id);
            $state = progress_store::refresh_user($this->course, $annaid)[$this->sections[1]];
            $this->assertSame('mastered', $state['state']);
            $this->assertSame(50, $state['xp']);
        }
        $this->assertNull(get_fast_modinfo($this->course->id)->get_section_info(2)->availability);

        $states = progress_store::refresh_user($this->course, $lukasid);
        $this->assertSame('available', $states[$this->sections[1]]['state']);
        $this->assertSame(0, $states[$this->sections[1]]['xp']);
        $this->assertSame('available', $states[$this->sections[2]]['state']);
        $this->assertSame([], array_keys(awards::get_user_awards((int) $this->course->id, $lukasid)));
        $this->complete(2, $lukasid);
        $this->assertSame(['foundation'], array_keys(awards::get_user_awards((int) $this->course->id, $lukasid)));

        // Hiding or showing the whole section measures the learners again.
        ob_start();
        $this->runAdhocTasks(refresh_progress::class);
        ob_end_clean();
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(refresh_progress::class));
        course_update_section($this->course, get_fast_modinfo($this->course)->get_section_info(2), ['visible' => 0]);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(refresh_progress::class));
    }

    /**
     * Activities that are hidden from the start are not published yet: the skill waits for them, and so do tier and next skill.
     */
    public function test_activities_not_published_yet(): void {
        $annaid = (int) $this->anna->id;
        $lukasid = (int) $this->lukas->id;
        $courseid = (int) $this->course->id;
        $cmids = get_fast_modinfo($this->course)->sections[1];
        foreach ($cmids as $cmid) {
            set_coursemodule_visible($cmid, 0);
        }
        manager::save_graph($courseid, [
            ['sectionid' => $this->sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'foundation'],
        ], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 1],
        ]);
        $this->complete(2, $annaid);
        $states = progress_store::refresh_user($this->course, $annaid);
        $this->assertSame('available', $states[$this->sections[1]]['state']);
        $this->assertFalse($states[$this->sections[1]]['met']);
        $this->assertSame([$this->sections[1]], $states[$this->sections[2]]['missing']);
        $this->assertSame([], awards::get_user_awards($courseid, $annaid));
        $this->assertNotNull(get_fast_modinfo($courseid)->get_section_info(2)->availability);

        // With one of them visible, that one decides.
        set_coursemodule_visible($cmids[0], 1);
        manager::resync($courseid);
        $this->complete(1, $annaid, 1);
        $this->assertSame('mastered', $this->rows($annaid)[1]->state);
        $this->assertSame(['foundation'], array_keys(awards::get_user_awards($courseid, $annaid)));

        // Hidden again after somebody has mastered the skill: she keeps it, and nobody waits for it.
        set_coursemodule_visible($cmids[0], 0);
        manager::resync($courseid);
        $states = progress_store::refresh_user($this->course, $annaid);
        $this->assertSame('mastered', $states[$this->sections[1]]['state']);
        $this->assertSame(50, $states[$this->sections[1]]['xp']);
        $this->assertTrue(progress_store::refresh_user($this->course, $lukasid)[$this->sections[1]]['waived']);
        $this->assertNull(get_fast_modinfo($courseid)->get_section_info(2)->availability);
    }

    /**
     * Without stored progress, as after a restore, one run of the task finds the masters and opens the next skill.
     */
    public function test_task_finds_masters_of_hidden_skills(): void {
        $courseid = (int) $this->course->id;
        manager::save_graph($courseid, [], [
            ['fromsectionid' => $this->sections[1], 'tosectionid' => $this->sections[2], 'edgetype' => 'and',
                'syncavailability' => 1],
        ]);
        $this->complete(1, (int) $this->anna->id);
        foreach (get_fast_modinfo($this->course)->sections[1] as $cmid) {
            set_coursemodule_visible($cmid, 0);
        }
        progress_store::delete_course($courseid);
        ob_start();
        $this->runAdhocTasks(refresh_progress::class);
        ob_end_clean();
        $this->assertNull(get_fast_modinfo($courseid)->get_section_info(2)->availability);
        $this->assertSame('available', $this->rows((int) $this->lukas->id)[2]->state);
    }

    /**
     * A reset of completions or grades also takes skills whose activities are hidden.
     */
    public function test_reset_of_hidden_skill(): void {
        $where = ['courseid' => $this->course->id, 'userid' => $this->anna->id, 'state' => 'mastered'];
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'section' => 1]);
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $this->sections[1], 'posx' => 0, 'posy' => 0, 'xppoints' => 50,
                'masteryrule' => ['type' => 'grade', 'min' => 50]],
        ], []);
        $reset = ['id' => $this->course->id, 'courseid' => $this->course->id, 'reset_start_date' => 0, 'reset_end_date' => 0];
        foreach (['reset_gradebook_grades', 'reset_completion'] as $option) {
            set_coursemodule_visible($assign->cmid, 1);
            grade_update('mod/assign', $this->course->id, 'mod', 'assign', $assign->id, 0, [
                'userid' => $this->anna->id, 'rawgrade' => 90,
            ]);
            progress_store::refresh_course($this->course);
            set_coursemodule_visible($assign->cmid, 0);
            foreach ([['reset_notes' => 1, $option => 0], [$option => 1]] as $i => $options) {
                reset_course_userdata((object) ($reset + $options));
                ob_start();
                $this->runAdhocTasks(refresh_progress::class);
                ob_end_clean();
                $this->assertSame(1 - $i, $GLOBALS['DB']->count_records(progress_store::TABLE, $where), $option);
            }
        }
    }

    /**
     * A course reset that deletes the completions also deletes the tiers, and the stored progress follows.
     */
    public function test_course_reset(): void {
        global $DB;
        $completion = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        foreach ($modinfo->sections[1] as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, (int) $this->anna->id);
        }
        $where = ['courseid' => $this->course->id, 'userid' => $this->anna->id];
        $this->assertSame(1, $DB->count_records('format_skilltree_awards', $where));
        $this->assertSame(1, $DB->count_records(progress_store::TABLE, $where + ['state' => 'mastered']));
        $reset = ['id' => $this->course->id, 'courseid' => $this->course->id, 'reset_start_date' => 0, 'reset_end_date' => 0];
        reset_course_userdata((object) ($reset + ['reset_notes' => 1]));
        $this->assertSame(1, $DB->count_records('format_skilltree_awards', $where));

        reset_course_userdata((object) ($reset + ['reset_completion' => 1]));
        $this->assertSame(0, $DB->count_records('format_skilltree_awards', $where));
        ob_start();
        $this->runAdhocTasks(task\refresh_progress::class);
        ob_end_clean();
        $this->assertSame(0, $DB->count_records(progress_store::TABLE, $where + ['state' => 'mastered']));
    }
}
