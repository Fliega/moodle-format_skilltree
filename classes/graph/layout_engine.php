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
 * Graph checks and automatic layout for skill trees.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\graph;

/**
 * Cycle detection, topological ordering, linting and automatic layout.
 *
 * Works on plain section ids and links given as [fromid, toid] pairs, so it has no database access.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class layout_engine {
    /** @var int Horizontal distance between neighbouring nodes. */
    public const SPACING_X = 260;

    /** @var int Vertical distance between neighbouring nodes. */
    public const SPACING_Y = 160;

    /** @var int Empty space around the whole map. */
    public const MARGIN = 40;

    /** @var int Nodes per row on the milestone path before it turns. */
    public const PATH_ROW_LENGTH = 4;

    /**
     * Outgoing neighbours of each node, ignoring links to unknown nodes.
     *
     * @param int[] $ids Node ids.
     * @param array $links List of [fromid, toid] pairs.
     * @return array<int, int[]>
     */
    protected static function adjacency(array $ids, array $links): array {
        $adjacent = array_fill_keys($ids, []);
        foreach ($links as [$from, $to]) {
            if (isset($adjacent[$from], $adjacent[$to]) && !in_array($to, $adjacent[$from], true)) {
                $adjacent[$from][] = $to;
            }
        }
        return $adjacent;
    }

    /**
     * Finds one cycle in the graph.
     *
     * @param int[] $ids Node ids.
     * @param array $links List of [fromid, toid] pairs.
     * @return int[]|null The cycle as a path that starts and ends on the same node, or null when there is none.
     */
    public static function find_cycle(array $ids, array $links): ?array {
        $adjacent = self::adjacency($ids, $links);
        $state = array_fill_keys($ids, 0);
        foreach ($ids as $id) {
            if ($state[$id] === 0) {
                $stack = [];
                $cycle = self::visit($id, $adjacent, $state, $stack);
                if ($cycle !== null) {
                    return $cycle;
                }
            }
        }
        return null;
    }

    /**
     * Depth-first visit used by find_cycle().
     *
     * @param int $id Node being visited.
     * @param array $adjacent Outgoing neighbours.
     * @param array $state 0 new, 1 on the current path, 2 finished.
     * @param int[] $stack Current path.
     * @return int[]|null
     */
    protected static function visit(int $id, array $adjacent, array &$state, array &$stack): ?array {
        $state[$id] = 1;
        $stack[] = $id;
        foreach ($adjacent[$id] as $next) {
            if ($state[$next] === 1) {
                $start = array_search($next, $stack, true);
                return array_merge(array_slice($stack, $start), [$next]);
            }
            if ($state[$next] === 0) {
                $cycle = self::visit($next, $adjacent, $state, $stack);
                if ($cycle !== null) {
                    return $cycle;
                }
            }
        }
        array_pop($stack);
        $state[$id] = 2;
        return null;
    }

    /**
     * Topological order; ties keep the order of $ids. Nodes on a cycle are appended at the end.
     *
     * @param int[] $ids Node ids in their preferred order (usually section order).
     * @param array $links List of [fromid, toid] pairs.
     * @return int[]
     */
    public static function topological_order(array $ids, array $links): array {
        $adjacent = self::adjacency($ids, $links);
        $indegree = array_fill_keys($ids, 0);
        foreach ($adjacent as $targets) {
            foreach ($targets as $to) {
                $indegree[$to]++;
            }
        }
        $order = [];
        $done = [];
        do {
            $progress = false;
            foreach ($ids as $id) {
                if (!isset($done[$id]) && $indegree[$id] === 0) {
                    $order[] = $id;
                    $done[$id] = true;
                    $progress = true;
                    foreach ($adjacent[$id] as $to) {
                        $indegree[$to]--;
                    }
                    break;
                }
            }
        } while ($progress);
        foreach ($ids as $id) {
            if (!isset($done[$id])) {
                $order[] = $id;
            }
        }
        return $order;
    }

    /**
     * Depth of each node: the length of the longest prerequisite chain leading to it.
     *
     * @param int[] $ids Node ids.
     * @param array $links List of [fromid, toid] pairs.
     * @return array<int, int>
     */
    public static function depths(array $ids, array $links): array {
        $adjacent = self::adjacency($ids, $links);
        $depth = array_fill_keys($ids, 0);
        $position = array_flip(self::topological_order($ids, $links));
        foreach (array_keys($position) as $id) {
            foreach ($adjacent[$id] as $to) {
                if ($position[$to] > $position[$id]) {
                    $depth[$to] = max($depth[$to], $depth[$id] + 1);
                }
            }
        }
        return $depth;
    }

    /**
     * Groups nodes into layers by depth and orders each layer to reduce crossing links.
     *
     * Each node is placed by the average position of its parents in earlier layers.
     *
     * @param int[] $ids Node ids in their preferred order.
     * @param array $links List of [fromid, toid] pairs.
     * @return array<int, int[]> Layers by depth.
     */
    public static function layers(array $ids, array $links): array {
        $depths = self::depths($ids, $links);
        $parents = array_fill_keys($ids, []);
        foreach (self::adjacency($ids, $links) as $from => $targets) {
            foreach ($targets as $to) {
                $parents[$to][] = $from;
            }
        }
        $layers = [];
        foreach ($ids as $id) {
            $layers[$depths[$id]][] = $id;
        }
        ksort($layers);
        $index = [];
        foreach ($layers as $depth => $layer) {
            $weight = [];
            foreach ($layer as $rank => $id) {
                $known = array_values(array_intersect_key($index, array_flip($parents[$id])));
                $weight[$id] = $known ? array_sum($known) / count($known) : $rank;
            }
            usort($layer, fn(int $a, int $b): int => [$weight[$a], $a] <=> [$weight[$b], $b]);
            foreach ($layer as $rank => $id) {
                $index[$id] = $rank;
            }
            $layers[$depth] = $layer;
        }
        return $layers;
    }

    /**
     * Positions every node for the given layout mode.
     *
     * @param int[] $ids Node ids in their preferred order.
     * @param array $links List of [fromid, toid] pairs.
     * @param string $mode One of the format_skilltree::TREEMODE_* values.
     * @return array<int, int[]> [x, y] in pixels for each node id, all at least MARGIN.
     */
    public static function auto_layout(array $ids, array $links, string $mode): array {
        if (!$ids) {
            return [];
        }
        switch ($mode) {
            case 'pathway':
                $points = self::path_points(self::topological_order($ids, $links), $links);
                break;
            case 'radial':
                $points = self::radial_points(self::layers($ids, $links));
                break;
            case 'tracks':
                $points = self::layer_points(self::layers($ids, $links), true);
                break;
            default:
                $points = self::layer_points(self::layers($ids, $links), false);
        }
        return self::normalise($points);
    }

    /**
     * Places layers as rows (top to bottom) or as columns (left to right).
     *
     * @param array $layers Layers by depth.
     * @param bool $columns True for columns.
     * @return array<int, float[]>
     */
    protected static function layer_points(array $layers, bool $columns): array {
        $points = [];
        foreach ($layers as $depth => $layer) {
            $offset = (count($layer) - 1) / 2;
            foreach ($layer as $rank => $id) {
                $across = ($rank - $offset) * ($columns ? self::SPACING_Y : self::SPACING_X);
                $along = $depth * ($columns ? self::SPACING_X : self::SPACING_Y);
                $points[$id] = $columns ? [$along, $across] : [$across, $along];
            }
        }
        return $points;
    }

    /**
     * Places layers on rings around the centre.
     *
     * @param array $layers Layers by depth.
     * @return array<int, float[]>
     */
    protected static function radial_points(array $layers): array {
        $points = [];
        foreach ($layers as $depth => $layer) {
            $count = count($layer);
            $radius = ($depth === 0 && $count === 1) ? 0 : ($depth + 1) * self::SPACING_X * 0.8;
            foreach ($layer as $rank => $id) {
                // Turn each ring a little so nodes of neighbouring rings do not line up.
                $angle = 2 * M_PI * $rank / $count - M_PI / 2 + $depth * 0.6;
                $points[$id] = [$radius * cos($angle), $radius * sin($angle)];
            }
        }
        return $points;
    }

    /**
     * Places nodes on a path that turns at the end of each row, with side branches in a row of their own underneath.
     *
     * @param int[] $order Node ids in path order.
     * @param array $links List of [fromid, toid] pairs.
     * @return array<int, float[]>
     */
    protected static function path_points(array $order, array $links): array {
        $branches = self::branches($order, $links);
        $rows = array_chunk(array_values(array_diff($order, array_keys($branches))), self::PATH_ROW_LENGTH);
        $points = [];
        $y = 0;
        foreach ($rows as $number => $row) {
            $columns = [];
            foreach ($row as $position => $id) {
                $columns[$id] = $number % 2 ? self::PATH_ROW_LENGTH - 1 - $position : $position;
                $points[$id] = [$columns[$id] * self::SPACING_X, $y];
            }
            // The path goes down at the end of the row, so that place stays free.
            $free = range(0, self::PATH_ROW_LENGTH - 1);
            if (isset($rows[$number + 1])) {
                unset($free[end($columns)]);
            }
            $side = array_chunk(array_keys(array_intersect($branches, $row)), count($free));
            foreach ($side as $line => $ids) {
                $places = $free;
                foreach ($ids as $id) {
                    $wanted = $columns[$branches[$id]];
                    usort($places, fn(int $a, int $b): int => [abs($a - $wanted), $a] <=> [abs($b - $wanted), $b]);
                    $points[$id] = [array_shift($places) * self::SPACING_X, $y + ($line + 1) * self::SPACING_Y];
                }
            }
            $y += self::SPACING_Y * (count($side) + 1);
        }
        return $points;
    }

    /**
     * Nodes that lead nowhere while the path goes on from the node before them, such as side-quests.
     *
     * @param int[] $order Node ids in path order.
     * @param array $links List of [fromid, toid] pairs.
     * @return array<int, int> The node each one branches off, by node id.
     */
    protected static function branches(array $order, array $links): array {
        $adjacent = self::adjacency($order, $links);
        $last = end($order);
        $goeson = fn(int $id): bool => $id === $last || !empty($adjacent[$id]);
        $branches = [];
        foreach ($order as $parent) {
            if (!array_filter($adjacent[$parent], $goeson)) {
                continue;
            }
            foreach ($adjacent[$parent] as $child) {
                if (!$goeson($child)) {
                    $branches[$child] = $parent;
                }
            }
        }
        return $branches;
    }

    /**
     * Shifts points so the smallest coordinates equal MARGIN, and rounds them.
     *
     * @param array $points [x, y] by node id.
     * @return array<int, int[]>
     */
    protected static function normalise(array $points): array {
        $minx = min(array_column($points, 0));
        $miny = min(array_column($points, 1));
        $result = [];
        foreach ($points as $id => [$x, $y]) {
            $result[$id] = [(int) round($x - $minx) + self::MARGIN, (int) round($y - $miny) + self::MARGIN];
        }
        return $result;
    }

    /**
     * Problems that stop a graph from being saved, or that a teacher should know about.
     *
     * Types: unknown (link to a node that does not exist), selfloop, duplicate, cycle (blocking) and
     * orphan (a node without any link in a map with several nodes, informational).
     *
     * @param int[] $ids Node ids.
     * @param array $links List of [fromid, toid] pairs.
     * @return array[] Each issue has 'type', 'blocking' and 'ids'.
     */
    public static function lint(array $ids, array $links): array {
        $issues = [];
        $known = array_flip($ids);
        $seen = [];
        $linked = [];
        foreach ($links as [$from, $to]) {
            $key = $from . '-' . $to;
            if (!isset($known[$from], $known[$to])) {
                $issues[] = ['type' => 'unknown', 'blocking' => true, 'ids' => [$from, $to]];
            } else if ($from === $to) {
                $issues[] = ['type' => 'selfloop', 'blocking' => true, 'ids' => [$from]];
            } else if (isset($seen[$key])) {
                $issues[] = ['type' => 'duplicate', 'blocking' => true, 'ids' => [$from, $to]];
            }
            $seen[$key] = true;
            $linked[$from] = true;
            $linked[$to] = true;
        }
        $cycle = self::find_cycle($ids, array_filter($links, fn(array $link): bool => $link[0] !== $link[1]));
        if ($cycle !== null) {
            $issues[] = ['type' => 'cycle', 'blocking' => true, 'ids' => $cycle];
        }
        if (count($ids) > 1) {
            foreach ($ids as $id) {
                if (!isset($linked[$id])) {
                    $issues[] = ['type' => 'orphan', 'blocking' => false, 'ids' => [$id]];
                }
            }
        }
        return $issues;
    }
}
