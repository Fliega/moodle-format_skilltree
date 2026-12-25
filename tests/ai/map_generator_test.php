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
 * Tests for reading and cleaning a proposal made from a syllabus.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\ai;

/**
 * Tests for reading and cleaning a proposal made from a syllabus.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\ai\map_generator
 */
final class map_generator_test extends \advanced_testcase {
    /**
     * Without a provider for text the helper is not offered, whoever asks.
     */
    public function test_not_available_without_provider(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'skilltree']);
        $this->assertFalse(map_generator::is_available(\context_course::instance($course->id)));
    }

    /**
     * Answers as models write them.
     *
     * @return array[] Answer and expected number of skills, 0 when it cannot be read.
     */
    public static function answer_provider(): array {
        $fence = str_repeat(chr(96), 3);
        return [
            'plain' => ['{"skills": [{"id": 1}, {"id": 2}]}', 2],
            'with text and fence' => ["Here you go:\n{$fence}json\n{\"skills\": [{\"id\": 1}]}\n{$fence}\nEnjoy {it}", 1],
            'fence only' => ["{$fence}json\n{\"skills\": [{\"id\": 1}]}\n{$fence}", 1],
            'trailing commas' => ['{"skills": [{"id": 1,}, {"id": 2},],}', 2],
            'cut off' => ['{"skills": [{"id": 1, "name": "A"}, {"id": 2, "name": "Lo', 2],
            'no object' => ['I cannot do that.', 0],
            'other object' => ['{"error": "no"}', 0],
        ];
    }

    /**
     * Broken JSON is repaired where that is safe.
     *
     * @dataProvider answer_provider
     * @param string $answer Answer.
     * @param int $count Expected number of skills.
     */
    public function test_parse(string $answer, int $count): void {
        $this->assertCount($count, map_generator::parse($answer)['skills'] ?? []);
    }

    /**
     * New skills: names become plain text, unknown tiers core, loops and unknown ids are dropped.
     */
    public function test_clean_new_skills(): void {
        $result = map_generator::clean(['skills' => [
            ['id' => 1, 'name' => '<b>Basics</b> & more', 'summary' => 'p<0.05 matters', 'tier' => 'Foundation', 'requires' => [3]],
            ['id' => 2, 'name' => 'Loops', 'tier' => 'legendary', 'requires' => [1, 1, 99, 2]],
            ['id' => 3, 'name' => 'Extra', 'optional' => true, 'requires' => [2]],
            ['id' => 4, 'name' => 'Project', 'tier' => 'capstone', 'requires' => [2, 3]],
            ['id' => 4, 'name' => 'Twice'],
            ['id' => 5, 'name' => ['no text']],
            'nonsense',
        ]], []);
        $this->assertSame(['Basics & more', 'Loops', 'Extra', 'Project'], array_column($result['skills'], 'name'));
        $this->assertSame(['foundation', 'core', 'core', 'capstone'], array_column($result['skills'], 'nodetier'));
        $links = array_map(fn(array $link): string => $link['from'] . $link['to'] . $link['edgetype'], $result['links']);
        $this->assertContains('13and', $links);
        $this->assertContains('23recommended', $links);
        $pairs = array_map(fn(array $link): array => [$link['from'], $link['to']], $result['links']);
        $this->assertNull(\format_skilltree\graph\layout_engine::find_cycle([0, 1, 2, 3], $pairs));
    }

    /**
     * Existing sections: only known numbers count, and the names of the course stay.
     */
    public function test_clean_existing_sections(): void {
        $names = [501 => 'Week 1', 502 => 'Week 2', 503 => 'Week 3'];
        $result = map_generator::clean(['skills' => [
            ['id' => 2, 'name' => 'Renamed', 'requires' => [1]],
            ['id' => 1],
            ['id' => 7],
        ]], $names);
        $this->assertSame([502, 501], array_column($result['skills'], 'sectionid'));
        $this->assertSame(['Week 2', 'Week 1'], array_column($result['skills'], 'name'));
        $this->assertSame([['from' => 1, 'to' => 0, 'edgetype' => 'and']], $result['links']);
        $this->assertNull(map_generator::clean(['skills' => [['id' => 1]]], $names));
    }

    /**
     * Links that a longer chain covers are dropped, and a final skill without prerequisites follows the ends of the path.
     */
    public function test_clean_tidies_links(): void {
        $result = map_generator::clean(['skills' => [
            ['id' => 1, 'name' => 'One'],
            ['id' => 2, 'name' => 'Two', 'requires' => [1]],
            ['id' => 3, 'name' => 'Three', 'requires' => [1, 2]],
            ['id' => 4, 'name' => 'Bonus', 'optional' => true, 'requires' => [1, 2]],
            ['id' => 5, 'name' => 'Four', 'requires' => [1]],
            ['id' => 6, 'name' => 'Report', 'tier' => 'capstone'],
        ]], []);
        $pairs = array_map(fn(array $link): string => $link['from'] . '-' . $link['to'], $result['links']);
        sort($pairs);
        $this->assertSame(['0-1', '0-4', '1-2', '1-3', '2-5', '4-5'], $pairs);
    }
}
