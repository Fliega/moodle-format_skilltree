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

use format_skilltree\output\template_library;

/**
 * Tests for skill map templates.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\templates
 * @covers     \format_skilltree\output\template_library
 * @covers     \format_skilltree\event\template_created
 * @covers     \format_skilltree\event\template_applied
 * @covers     \format_skilltree\event\template_deleted
 * @covers     \format_skilltree\event\template_imported
 * @covers     \format_skilltree
 */
final class templates_test extends \advanced_testcase {
    /** @var \stdClass Source course. */
    private \stdClass $course;

    /** @var \stdClass Editing teacher of the source course. */
    private \stdClass $teacher;

    /**
     * Source course "Introduction to Data Science" with three skills and two links.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course([
            'fullname' => 'Introduction to Data Science',
            'format' => 'skilltree',
            'numsections' => 3,
            'treemode' => 'tracks',
        ]);
        foreach ([1 => 'Python basics', 2 => 'Data wrangling with pandas'] as $num => $name) {
            $DB->set_field('course_sections', 'name', $name, ['course' => $this->course->id, 'section' => $num]);
        }
        rebuild_course_cache((int) $this->course->id, true);
        $sections = $this->section_ids((int) $this->course->id);
        manager::save_graph((int) $this->course->id, [
            ['sectionid' => $sections[1], 'posx' => 40, 'posy' => 40, 'nodetier' => 'foundation', 'xppoints' => 50,
                'icon' => 'python', 'colorhex' => '#0f766e'],
            ['sectionid' => $sections[2], 'posx' => 300, 'posy' => 40, 'nodetier' => 'core', 'xppoints' => 100,
                'masteryrule' => ['type' => 'grade', 'min' => 75]],
            ['sectionid' => $sections[3], 'posx' => 560, 'posy' => 180, 'nodetier' => 'capstone', 'xppoints' => 200],
        ], [
            ['fromsectionid' => $sections[1], 'tosectionid' => $sections[2], 'edgetype' => 'and', 'syncavailability' => 1],
            ['fromsectionid' => $sections[2], 'tosectionid' => $sections[3], 'edgetype' => 'recommended',
                'syncavailability' => 0],
        ]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher', [
            'firstname' => 'Clara',
            'lastname' => 'Hoffmann',
        ]);
    }

    /**
     * Section ids of a course by section number.
     *
     * @param int $courseid Course id.
     * @return int[]
     */
    private function section_ids(int $courseid): array {
        global $DB;
        return array_map('intval', $DB->get_records_menu('course_sections', ['course' => $courseid], 'section', 'section, id'));
    }

    /**
     * Saves the source course as a template.
     *
     * @return int Template id.
     */
    private function save_template(): int {
        return templates::save(
            (int) $this->course->id,
            'Data science foundations',
            'Python, pandas and a project.',
            (int) $this->teacher->id
        );
    }

    /**
     * Saving keeps the skills in course order with their styling and the links by position.
     */
    public function test_save(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $id = $this->save_template();
        $events = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof event\template_created));
        $sink->close();

        $record = $DB->get_record(templates::TABLE, ['id' => $id]);
        $this->assertSame('Data science foundations', $record->name);
        $this->assertSame(3, (int) $record->skillcount);
        $this->assertSame('tracks', $record->treemode);
        $this->assertSame((int) $this->teacher->id, (int) $record->userid);

        $data = templates::decode($record);
        $this->assertSame(['Python basics', 'Data wrangling with pandas', ''], array_column($data['skills'], 'name'));
        $this->assertSame(['foundation', 'core', 'capstone'], array_column($data['skills'], 'nodetier'));
        $this->assertSame('python', $data['skills'][0]['icon']);
        $this->assertSame(['type' => 'grade', 'min' => 75], $data['skills'][1]['masteryrule']);
        $this->assertSame([[0, 1, 'and'], [1, 2, 'recommended']], array_map(
            fn(array $link): array => [$link['from'], $link['to'], $link['edgetype']],
            $data['links']
        ));

        $this->assertCount(1, $events);
        $this->assertSame($id, (int) $events[0]->objectid);
        $this->assertSame(3, $events[0]->other['skills']);
    }

    /**
     * A template needs a name and at least one skill.
     */
    public function test_save_validation(): void {
        try {
            templates::save((int) $this->course->id, '   ', '', (int) $this->teacher->id);
            $this->fail('A template without a name was saved.');
        } catch (\moodle_exception $e) {
            $this->assertSame('templatenamerequired', $e->errorcode);
        }
        $empty = $this->getDataGenerator()->create_course(['format' => 'skilltree', 'numsections' => 0]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('templatenoskills', 'format_skilltree'));
        templates::save((int) $empty->id, 'Empty', '', (int) $this->teacher->id);
    }

    /**
     * Applying fills an existing course: sections are added, own names kept, links and layout replaced.
     */
    public function test_apply_to_existing_course(): void {
        global $DB;
        $id = $this->save_template();
        $target = $this->getDataGenerator()->create_course([
            'fullname' => 'Grundlagen der Datenanalyse',
            'format' => 'skilltree',
            'numsections' => 1,
        ]);
        $DB->set_field('course_sections', 'name', 'Einführung', ['course' => $target->id, 'section' => 1]);
        rebuild_course_cache((int) $target->id, true);

        $sink = $this->redirectEvents();
        $this->assertSame(3, templates::apply((int) $target->id, $id));
        $applied = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof event\template_applied));
        $sink->close();
        $this->assertCount(1, $applied);

        $sections = $this->section_ids((int) $target->id);
        $this->assertCount(4, $sections);
        $names = $DB->get_records_menu('course_sections', ['course' => $target->id], 'section', 'section, name');
        $this->assertSame('Einführung', $names[1]);
        $this->assertSame('Data wrangling with pandas', $names[2]);
        $this->assertEmpty($names[3]);

        $graph = manager::get_graph((int) $target->id);
        $this->assertSame('foundation', $graph['nodes'][$sections[1]]->nodetier);
        $this->assertSame(200, (int) $graph['nodes'][$sections[3]]->xppoints);
        $this->assertSame(560, (int) $graph['nodes'][$sections[3]]->posx);
        $links = array_map(
            fn($edge): array => [(int) $edge->fromsectionid, (int) $edge->tosectionid, $edge->edgetype],
            array_values($graph['edges'])
        );
        $this->assertEqualsCanonicalizing([
            [$sections[1], $sections[2], 'and'],
            [$sections[2], $sections[3], 'recommended'],
        ], $links);
        $this->assertSame('tracks', manager::tree_mode((int) $target->id));
    }

    /**
     * A new course created with a template choice starts with the template map.
     */
    public function test_new_course_from_template(): void {
        $id = $this->save_template();
        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Introduction to Data Science (winter term)',
            'format' => 'skilltree',
            'numsections' => 1,
            \format_skilltree::TEMPLATE_FIELD => $id,
        ]);
        $sections = $this->section_ids((int) $course->id);
        $this->assertCount(4, $sections);
        $graph = manager::get_graph((int) $course->id);
        $this->assertCount(2, $graph['edges']);
        $this->assertSame('capstone', $graph['nodes'][$sections[3]]->nodetier);
        $modinfo = get_fast_modinfo($course);
        $this->assertSame('Python basics', $modinfo->get_section_info(1)->name);
    }

    /**
     * Authors delete their own templates, managers delete any, other teachers none.
     */
    public function test_delete(): void {
        global $DB;
        $id = $this->save_template();
        $template = $DB->get_record(templates::TABLE, ['id' => $id]);
        $context = \context_course::instance($this->course->id);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', (int) $manager->id);

        $this->assertTrue(templates::can_delete($template, $context, (int) $this->teacher->id));
        $this->assertFalse(templates::can_delete($template, $context, (int) $other->id));
        $this->assertTrue(templates::can_delete($template, $context, (int) $manager->id));

        $sink = $this->redirectEvents();
        templates::delete($id, (int) $this->course->id);
        $deleted = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof event\template_deleted));
        $sink->close();
        $this->assertCount(1, $deleted);
        $this->assertFalse($DB->record_exists(templates::TABLE, ['id' => $id]));
        $this->expectException(\moodle_exception::class);
        templates::apply((int) $this->course->id, $id);
    }

    /**
     * The library lists templates with a preview, tier counts and the allowed actions.
     */
    public function test_library_export(): void {
        global $PAGE;
        $this->save_template();
        $this->setUser($this->teacher);
        $data = (new template_library($this->course))->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data['cansave']);
        $this->assertSame(3, $data['currentskills']);
        $this->assertSame(1, $data['count']);
        $card = $data['templates'][0];
        $this->assertSame('Data science foundations', $card['name']);
        $this->assertSame('3 skills, 2 links', $card['summary']);
        $this->assertStringContainsString('Clara Hoffmann', $card['byline']);
        $this->assertTrue($card['canapply']);
        $this->assertTrue($card['candelete']);
        $this->assertSame(['foundation', 'core', 'capstone'], array_column($card['tiers'], 'tier'));
        $this->assertCount(3, $card['preview']['nodes']);
        $this->assertSame([false, true], array_column($card['preview']['edges'], 'recommended'));
        $this->assertSame('0 0 800 324', $card['preview']['viewbox']);
        $this->assertSame(40, $card['preview']['nodes'][0]['x']);
    }

    /**
     * An exported template imports into another site with the same map and without any ids.
     */
    public function test_export_import_round_trip(): void {
        global $DB;
        $id = $this->save_template();
        $template = $DB->get_record(templates::TABLE, ['id' => $id]);
        $json = templates::export($template);
        $this->assertSame('skillmap-data-science-foundations.json', templates::export_filename($template));

        $file = json_decode($json, true);
        $this->assertSame(templates::FILE_FORMAT, $file['format']);
        $this->assertSame('Data science foundations', $file['name']);
        $this->assertArrayNotHasKey('userid', $file);
        $this->assertArrayNotHasKey('courseid', $file);

        $target = $this->getDataGenerator()->create_course(['format' => 'skilltree', 'numsections' => 0]);
        $sink = $this->redirectEvents();
        $newid = templates::import($json, (int) $target->id, (int) $this->teacher->id);
        $imported = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof event\template_imported));
        $sink->close();
        $this->assertCount(1, $imported);
        $this->assertSame(3, $imported[0]->other['skills']);

        $copy = $DB->get_record(templates::TABLE, ['id' => $newid]);
        $this->assertSame('Data science foundations', $copy->name);
        $this->assertSame(3, (int) $copy->skillcount);
        $this->assertSame((int) $target->id, (int) $copy->courseid);
        $this->assertSame(templates::decode($template), templates::decode($copy));

        $this->assertSame(3, templates::apply((int) $target->id, $newid));
        $this->assertSame('tracks', manager::tree_mode((int) $target->id));
    }

    /**
     * Imported values are cleaned like editor input; broken and duplicate links are dropped.
     */
    public function test_import_cleans_values(): void {
        global $DB;
        $file = json_decode(file_get_contents(__DIR__ . '/fixtures/academic_writing.json'), true);
        $file['name'] = '<b>Academic writing pathway</b>';
        $file['treemode'] = 'spiral';
        $file['skills'][0] += ['extra' => 'ignored'];
        $file['skills'][1]['nodetier'] = 'legendary';
        $file['skills'][1]['colorhex'] = 'red';
        $file['skills'][2]['xppoints'] = 999999999;
        $file['skills'][2]['posx'] = -50;
        $file['skills'][3]['icon'] = '<script>';
        $file['skills'][] = 'not a skill';
        $file['links'][] = ['from' => 0, 'to' => 1, 'edgetype' => 'or'];
        $file['links'][] = ['from' => 2, 'to' => 9];
        $file['links'][] = ['from' => 3, 'to' => 3];

        $id = templates::import(json_encode($file), (int) $this->course->id, (int) $this->teacher->id);
        $template = $DB->get_record(templates::TABLE, ['id' => $id]);
        $data = templates::decode($template);

        $this->assertSame('Academic writing pathway', $template->name);
        $this->assertSame('dag', $data['treemode']);
        $this->assertCount(4, $data['skills']);
        $this->assertArrayNotHasKey('extra', $data['skills'][0]);
        $this->assertSame('core', $data['skills'][1]['nodetier']);
        $this->assertSame('', $data['skills'][1]['colorhex']);
        $this->assertSame(manager::MAX_XP, $data['skills'][2]['xppoints']);
        $this->assertSame(0, $data['skills'][2]['posx']);
        $this->assertSame('script', $data['skills'][3]['icon']);
        $this->assertSame(['type' => 'grade', 'min' => 60], array_intersect_key(
            $data['skills'][3]['masteryrule'],
            ['type' => 0, 'min' => 0]
        ));
        $this->assertCount(4, $data['links']);
        $this->assertSame('or', $data['links'][0]['edgetype']);
    }

    /**
     * Files that are not templates, come from a newer version or hold no skills are refused.
     *
     * @dataProvider invalid_import_provider
     * @param string $content File content.
     * @param string $error Expected error string.
     */
    public function test_import_rejects(string $content, string $error): void {
        $this->expectExceptionMessage(get_string($error, 'format_skilltree'));
        templates::import($content, (int) $this->course->id, (int) $this->teacher->id);
    }

    /**
     * Invalid template files.
     *
     * @return array
     */
    public static function invalid_import_provider(): array {
        $valid = ['format' => 'format_skilltree_template', 'version' => 1, 'name' => 'Statistik I',
            'skills' => [['name' => 'Deskriptive Statistik']], 'links' => []];
        return [
            'not json' => ['Matrikelnummer;Name', 'templateimportinvalid'],
            'other json' => [json_encode(['name' => 'Statistik I']), 'templateimportinvalid'],
            'newer version' => [json_encode(['version' => 99] + $valid), 'templateimportversion'],
            'no name' => [json_encode(['name' => ' '] + $valid), 'templatenamerequired'],
            'no skills' => [json_encode(['skills' => []] + $valid), 'templatenoskills'],
            'too large' => [json_encode($valid) . str_repeat(' ', 1048576), 'templateimportinvalid'],
        ];
    }

    /**
     * A "less than" sign does not cut names and descriptions, and markup is still removed.
     */
    public function test_plain_text(): void {
        $this->assertSame('Is p< 0.05 & n< 30?', manager::plain_text(' Is p<0.05 & n<30? ', 255));
        $this->assertSame('a < b', manager::plain_text('a < b', 255));
        $this->assertSame('alert(1)Ann', manager::plain_text('<script>alert(1)</script><b>Ann</b>', 255));
        $this->assertSame('Is p<', manager::plain_text('Is p<0.05', 5));
    }
}
