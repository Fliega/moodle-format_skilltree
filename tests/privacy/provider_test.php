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
 * Tests for the privacy provider.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Tests for the privacy provider.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * The view preference is described.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('format_skilltree'))->get_collection();
        $this->assertCount(6, $items);
        $this->assertSame(provider::PREFERENCE_VIEW, $items[0]->get_name());
        $this->assertSame('format_skilltree_awards', $items[1]->get_name());
        $this->assertSame('format_skilltree_progress', $items[2]->get_name());
        $this->assertSame('format_skilltree_templates', $items[3]->get_name());
        $this->assertSame('format_skilltree_xpimport', $items[4]->get_name());
        $this->assertSame('core_ai', $items[5]->get_name());
    }

    /**
     * The view preference is exported when set.
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        provider::export_user_preferences((int) $user->id);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());

        set_user_preference(provider::PREFERENCE_VIEW, 'list', $user);
        provider::export_user_preferences((int) $user->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('format_skilltree');
        $this->assertSame('list', $prefs->{provider::PREFERENCE_VIEW}->value);
    }

    /**
     * Points earned before are found, exported and deleted.
     */
    public function test_imported_points(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree']);
        $context = \context_course::instance($course->id);
        [$user, $other] = [$generator->create_user(), $generator->create_user()];
        foreach ([$user, $other] as $learner) {
            $DB->insert_record('format_skilltree_xpimport', [
                'courseid' => $course->id, 'userid' => $learner->id, 'xp' => 70, 'timecreated' => time(),
            ]);
        }
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int) $user->id)->get_contextids());
        $approved = new approved_contextlist($user, 'format_skilltree', [$context->id]);
        provider::export_user_data($approved);
        $path = [get_string('pluginname', 'format_skilltree'), get_string('privacy:path:xpimport', 'format_skilltree')];
        $this->assertSame(70, writer::with_context($context)->get_data($path)->xp);
        provider::delete_data_for_user($approved);
        $this->assertEquals([$other->id], $DB->get_fieldset_select('format_skilltree_xpimport', 'userid', '1 = 1'));
    }

    /**
     * Earned tiers are found, exported and deleted per user and per course.
     */
    public function test_awards(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree']);
        $context = \context_course::instance($course->id);
        $anna = $generator->create_user();
        $ben = $generator->create_user();
        foreach ([[$anna, 'foundation'], [$anna, 'core'], [$ben, 'foundation']] as [$user, $tier]) {
            $DB->insert_record('format_skilltree_awards', (object) [
                'courseid' => $course->id,
                'userid' => $user->id,
                'tier' => $tier,
                'timeawarded' => time(),
            ]);
        }

        $contexts = provider::get_contexts_for_userid((int) $anna->id)->get_contextids();
        $this->assertEquals([$context->id], $contexts);
        $userlist = new userlist($context, 'format_skilltree');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int) $anna->id, (int) $ben->id], array_map('intval', $userlist->get_userids()));

        provider::export_user_data(new approved_contextlist($anna, 'format_skilltree', [$context->id]));
        $data = writer::with_context($context)->get_data([
            get_string('pluginname', 'format_skilltree'),
            get_string('privacy:path:awards', 'format_skilltree'),
        ]);
        $this->assertCount(2, $data->tiers);

        provider::delete_data_for_users(new approved_userlist($context, 'format_skilltree', [(int) $ben->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_awards', ['userid' => $ben->id]));
        provider::delete_data_for_user(new approved_contextlist($anna, 'format_skilltree', [$context->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_awards', ['userid' => $anna->id]));

        $DB->insert_record('format_skilltree_awards', (object) [
            'courseid' => $course->id, 'userid' => $ben->id, 'tier' => 'core', 'timeawarded' => time(),
        ]);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('format_skilltree_awards', ['courseid' => $course->id]));
    }

    /**
     * Stored skill progress is found, exported and deleted per user and per course.
     */
    public function test_progress(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'skilltree', 'numsections' => 2]);
        $context = \context_course::instance($course->id);
        $sections = $DB->get_records_menu('course_sections', ['course' => $course->id], 'section', 'section, id');
        $DB->set_field('course_sections', 'name', 'Statistik Grundlagen', ['id' => $sections[1]]);
        $anna = $generator->create_and_enrol($course, 'student', ['firstname' => 'Anna', 'lastname' => 'Becker']);
        $ben = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ben', 'lastname' => 'Walker']);
        foreach ([[$anna, 1, 'mastered'], [$anna, 2, 'available'], [$ben, 1, 'in_progress']] as [$user, $num, $state]) {
            $DB->insert_record('format_skilltree_progress', (object) [
                'courseid' => $course->id,
                'userid' => $user->id,
                'sectionid' => $sections[$num],
                'state' => $state,
                'done' => $state === 'mastered' ? 2 : 0,
                'total' => 2,
                'xp' => $state === 'mastered' ? 50 : 0,
                'timemodified' => time(),
            ]);
        }

        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int) $anna->id)->get_contextids());
        $userlist = new userlist($context, 'format_skilltree');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int) $anna->id, (int) $ben->id], array_map('intval', $userlist->get_userids()));

        provider::export_user_data(new approved_contextlist($anna, 'format_skilltree', [$context->id]));
        $data = writer::with_context($context)->get_data([
            get_string('pluginname', 'format_skilltree'),
            get_string('privacy:path:progress', 'format_skilltree'),
        ]);
        $this->assertCount(2, $data->skills);
        $this->assertSame('Statistik Grundlagen', $data->skills[0]['skill']);
        $this->assertSame(get_string('state_mastered', 'format_skilltree'), $data->skills[0]['state']);
        $this->assertSame(50, $data->skills[0]['xp']);
        $this->assertSame('Skill 2', $data->skills[1]['skill']);

        provider::delete_data_for_users(new approved_userlist($context, 'format_skilltree', [(int) $ben->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_progress', ['userid' => $ben->id]));
        provider::delete_data_for_user(new approved_contextlist($anna, 'format_skilltree', [$context->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_progress', ['userid' => $anna->id]));
    }

    /**
     * Template authors are found and exported in the system context; deletion keeps the template without its author.
     */
    public function test_templates(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $anna = $generator->create_user(['firstname' => 'Anna', 'lastname' => 'Becker']);
        $ben = $generator->create_user(['firstname' => 'Ben', 'lastname' => 'Walker']);
        $system = \context_system::instance();
        foreach ([[$anna, 'Statistik Grundlagen'], [$ben, 'Academic writing']] as [$user, $name]) {
            $DB->insert_record('format_skilltree_templates', (object) [
                'name' => $name,
                'treemode' => 'dag',
                'skillcount' => 1,
                'data' => '{"skills":[],"links":[]}',
                'userid' => $user->id,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        $contextids = array_map('intval', provider::get_contexts_for_userid((int) $anna->id)->get_contextids());
        $this->assertContains((int) $system->id, $contextids);
        $userlist = new userlist($system, 'format_skilltree');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int) $anna->id, (int) $ben->id], array_map('intval', $userlist->get_userids()));

        provider::export_user_data(new approved_contextlist($anna, 'format_skilltree', [$system->id]));
        $data = writer::with_context($system)->get_data([
            get_string('pluginname', 'format_skilltree'),
            get_string('privacy:path:templates', 'format_skilltree'),
        ]);
        $this->assertSame('Statistik Grundlagen', $data->templates[0]['name']);

        provider::delete_data_for_user(new approved_contextlist($anna, 'format_skilltree', [$system->id]));
        $this->assertFalse($DB->record_exists('format_skilltree_templates', ['userid' => $anna->id]));
        $this->assertSame(2, $DB->count_records('format_skilltree_templates'));
        provider::delete_data_for_users(new approved_userlist($system, 'format_skilltree', [(int) $ben->id]));
        $this->assertSame(2, $DB->count_records('format_skilltree_templates', ['userid' => 0]));
    }
}
