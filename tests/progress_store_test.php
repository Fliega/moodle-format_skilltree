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
}
