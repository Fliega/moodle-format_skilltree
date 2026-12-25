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
 * Tests for the graph checks and automatic layout.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

/**
 * Tests for the graph checks and automatic layout.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\graph\layout_engine
 */
final class layout_engine_test extends \basic_testcase {
    /** @var int[] Node ids of the sample graph. */
    private const IDS = [10, 11, 12, 13, 14];

    /** @var array Diamond 10 to 11 and 12, both to 13; 14 stands alone. */
    private const LINKS = [[10, 11], [10, 12], [11, 13], [12, 13]];

    /**
     * A graph without loops has no cycle; a loop is reported as a closed path.
     */
    public function test_find_cycle(): void {
        $this->assertNull(layout_engine::find_cycle(self::IDS, self::LINKS));
        $this->assertSame([11, 12, 13, 11], layout_engine::find_cycle(self::IDS, [[10, 11], [11, 12], [12, 13], [13, 11]]));
    }

    /**
     * Prerequisites come first and ties keep the given order.
     */
    public function test_topological_order(): void {
        $this->assertSame([10, 12, 11, 13, 14], layout_engine::topological_order([13, 12, 11, 10, 14], self::LINKS));
        $this->assertSame([14, 10, 11, 12], layout_engine::topological_order([10, 11, 12, 14], [[10, 11], [11, 12], [12, 10]]));
    }

    /**
     * Depth is the length of the longest chain of prerequisites.
     */
    public function test_depths(): void {
        $this->assertSame([10 => 0, 11 => 1, 12 => 1, 13 => 2, 14 => 0], layout_engine::depths(self::IDS, self::LINKS));
    }

    /**
     * Layout modes.
     *
     * @return array
     */
    public static function mode_provider(): array {
        return [['dag'], ['tracks'], ['radial'], ['pathway']];
    }

    /**
     * Every mode places every node once, inside the margin and without two nodes on one spot.
     *
     * @dataProvider mode_provider
     * @param string $mode Layout mode.
     */
    public function test_auto_layout(string $mode): void {
        $points = layout_engine::auto_layout(self::IDS, self::LINKS, $mode);
        $this->assertSame(self::IDS, self::sorted(array_keys($points)));
        $spots = [];
        foreach ($points as [$x, $y]) {
            $this->assertGreaterThanOrEqual(layout_engine::MARGIN, $x);
            $this->assertGreaterThanOrEqual(layout_engine::MARGIN, $y);
            $spots[] = $x . ',' . $y;
        }
        $this->assertCount(count(self::IDS), array_unique($spots));
        $this->assertSame([], layout_engine::auto_layout([], [], $mode));
    }

    /**
     * In the graph layout children sit below their prerequisites.
     */
    public function test_dag_layout_flows_down(): void {
        $points = layout_engine::auto_layout(self::IDS, self::LINKS, 'dag');
        foreach (self::LINKS as [$from, $to]) {
            $this->assertGreaterThan($points[$from][1], $points[$to][1]);
        }
    }

    /**
     * On the milestone path side branches get places of their own and never cut into the path.
     */
    public function test_path_layout_moves_branches_aside(): void {
        $links = [[1, 2], [2, 3], [3, 4], [4, 5], [5, 6], [4, 20], [2, 21], [2, 22], [2, 23], [2, 24]];
        $points = layout_engine::auto_layout([1, 2, 20, 21, 22, 23, 24, 3, 4, 5, 6], $links, 'pathway');
        $this->assertCount(11, array_unique(array_map(fn(array $point): string => implode(',', $point), $points)));
        $this->assertSame([$points[4][0]], [$points[5][0]]);
        foreach ([1, 2, 3] as $id) {
            $this->assertSame($points[4][1], $points[$id][1]);
        }
        foreach ([20, 21, 22, 23, 24] as $id) {
            $this->assertGreaterThan($points[4][1], $points[$id][1]);
            $this->assertLessThan($points[5][1], $points[$id][1]);
            $this->assertNotSame($points[4][0], $points[$id][0]);
        }
    }

    /**
     * The linter reports blocking problems and orphans.
     */
    public function test_lint(): void {
        $issues = layout_engine::lint(self::IDS, [[10, 11], [10, 11], [12, 12], [11, 99], [11, 10]]);
        $types = array_column($issues, 'type');
        sort($types);
        $this->assertSame(['cycle', 'duplicate', 'orphan', 'orphan', 'selfloop', 'unknown'], $types);
        foreach ($issues as $issue) {
            $this->assertSame($issue['type'] !== 'orphan', $issue['blocking']);
        }
        $this->assertSame([['type' => 'orphan', 'blocking' => false, 'ids' => [14]]], layout_engine::lint(self::IDS, self::LINKS));
    }

    /**
     * Sorted copy of a list.
     *
     * @param int[] $list List.
     * @return int[]
     */
    private static function sorted(array $list): array {
        sort($list);
        return $list;
    }
}
