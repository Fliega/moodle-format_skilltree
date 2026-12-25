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

namespace format_skilltree\graph;

use format_skilltree\manager;
use section_info;
use stdClass;

/**
 * Proposes a complete map from the structure a course already has.
 *
 * Access restrictions between sections become links, sections without one follow the section before them, and the position
 * in the course decides about the tier. The proposal is shown in the editor and saved by the teacher.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class autobuilder {
    /** @var int From this number of skills on, a plain chain is laid out as a winding path instead of one long column. */
    protected const LONG_CHAIN = 5;

    /**
     * Builds the proposal.
     *
     * @param stdClass $course Course record.
     * @param bool $includeempty Whether sections without activities take part.
     * @param bool $enforce Whether new links lock the next skill; otherwise they only recommend an order.
     * @param string $mode Layout mode.
     * @return array nodes (sectionid, posx, posy, nodetier, issidequest), edges, used (skills in the path) and
     *               leftout (section ids of skills that were left out).
     */
    public static function propose(stdClass $course, bool $includeempty, bool $enforce, string $mode): array {
        $sections = array_filter(
            manager::map_sections($course),
            fn(section_info $section): bool => (int) $section->section > 0
        );
        $used = array_filter(
            $sections,
            fn(section_info $section): bool => $section->visible && ($includeempty || self::has_activities($course, $section))
        );
        $sidequests = array_filter($used, fn(section_info $section): bool => self::is_optional((string) $section->name));
        $main = array_diff_key($used, $sidequests);

        $edges = self::edges($course, array_keys($used), array_keys($main), $enforce);
        $tiers = self::tiers(array_keys($main));
        $positions = self::positions(array_keys($sections), array_keys($used), manager::links($edges), $mode);
        $nodes = [];
        foreach (array_keys($sections) as $sectionid) {
            $node = ['sectionid' => $sectionid, 'posx' => $positions[$sectionid][0], 'posy' => $positions[$sectionid][1]];
            if (isset($used[$sectionid])) {
                $node['nodetier'] = $tiers[$sectionid] ?? 'elective';
                $node['issidequest'] = isset($sidequests[$sectionid]);
            }
            $nodes[] = $node;
        }
        return [
            'nodes' => $nodes,
            'edges' => array_map(fn(stdClass $edge): array => (array) $edge, $edges),
            'used' => count($used),
            'leftout' => array_keys(array_diff_key($sections, $used)),
        ];
    }

    /**
     * Tier of each skill on the main path: the first quarter, the middle and the end of the course.
     *
     * @param int[] $ids Section ids in course order.
     * @return array<int, string>
     */
    public static function tiers(array $ids): array {
        $count = count($ids);
        $foundation = max(1, (int) round($count / 4));
        $capstone = $count > 2 ? max(1, (int) round($count / 10)) : 0;
        $tiers = [];
        foreach (array_values($ids) as $i => $id) {
            $tiers[$id] = $i < $foundation ? 'foundation' : ($i >= $count - $capstone ? 'capstone' : 'core');
        }
        return $tiers;
    }

    /**
     * Whether a section name marks optional material, such as "Matrices (Optional)" or "Bonus: proofs".
     *
     * The words are part of the language pack, so that they fit the language of the site.
     *
     * @param string $name Section name.
     * @return bool
     */
    public static function is_optional(string $name): bool {
        $words = array_filter(array_map('trim', explode(',', get_string('autobuild_optionalwords', 'format_skilltree'))));
        $words = array_merge($words, ['optional', 'bonus']);
        $words = implode('|', array_map(fn(string $word): string => preg_quote($word, '/'), $words));
        return (bool) preg_match('/[(\[]\s*(' . $words . ')\s*[)\]]|^\s*(' . $words . ')\s*[:\x{2013}-]|\bbonus\b/iu', $name);
    }

    /**
     * Whether a section holds an activity or resource.
     *
     * @param stdClass $course Course record.
     * @param section_info $section Section.
     * @return bool
     */
    protected static function has_activities(stdClass $course, section_info $section): bool {
        $modinfo = get_fast_modinfo($course);
        foreach ($modinfo->get_sections()[$section->section] ?? [] as $cmid) {
            if (empty($modinfo->get_cm($cmid)->deletioninprogress)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Links from the access restrictions, completed by a chain in course order.
     *
     * @param stdClass $course Course record.
     * @param int[] $used Section ids of all skills that take part.
     * @param int[] $main Section ids of the main path.
     * @param bool $enforce Whether new links lock.
     * @return stdClass[] Cleaned edges.
     */
    protected static function edges(stdClass $course, array $used, array $main, bool $enforce): array {
        $own = [];
        foreach (manager::get_graph((int) $course->id)['edges'] as $edge) {
            $own[$edge->fromsectionid . '-' . $edge->tosectionid] = (bool) $edge->syncavailability;
        }
        $edges = [];
        $links = [];
        $add = function (int $from, int $to, string $type, bool $sync) use (&$edges, &$links, $used): bool {
            if (layout_engine::find_cycle($used, array_merge($links, [[$from, $to]])) !== null) {
                return false;
            }
            $links[] = [$from, $to];
            $edges[] = manager::clean_edge([
                'fromsectionid' => $from, 'tosectionid' => $to, 'edgetype' => $type, 'syncavailability' => $sync,
            ]);
            return true;
        };
        $haslink = [];
        foreach (availability_sync::read_links($course) as [$from, $to, $type]) {
            if (!in_array($from, $used, true) || !in_array($to, $used, true)) {
                continue;
            }
            // Restrictions written by this format follow the choice of the teacher; those of the teacher stay as they are.
            $isown = $own[$from . '-' . $to] ?? false;
            if ($isown && !$enforce) {
                continue;
            }
            $added = $add($from, $to, in_array($from, $main, true) ? $type : 'recommended', $isown);
            $haslink[$to] = !empty($haslink[$to]) || $added;
        }
        $previous = null;
        foreach ($used as $sectionid) {
            $ismain = in_array($sectionid, $main, true);
            if ($previous && empty($haslink[$sectionid])) {
                $lock = $ismain && $enforce;
                $add($previous, $sectionid, $lock ? 'and' : 'recommended', $lock);
            }
            $previous = $ismain ? $sectionid : $previous;
        }
        return $edges;
    }

    /**
     * Positions of the skills, with those that were left out in rows under the map.
     *
     * @param int[] $ids All section ids.
     * @param int[] $used Section ids of the skills that take part.
     * @param array $links Links.
     * @param string $mode Layout mode.
     * @return array<int, int[]>
     */
    protected static function positions(array $ids, array $used, array $links, string $mode): array {
        if ($mode === 'dag' && count($used) > self::LONG_CHAIN) {
            $widest = max(array_map('count', layout_engine::layers($used, $links)));
            $mode = $widest === 1 ? 'pathway' : $mode;
        }
        $positions = layout_engine::auto_layout($used, $links, $mode);
        $bottom = $positions ? max(array_column($positions, 1)) + layout_engine::SPACING_Y : layout_engine::MARGIN;
        foreach (array_values(array_diff($ids, $used)) as $i => $sectionid) {
            $positions[$sectionid] = [
                layout_engine::MARGIN + ($i % layout_engine::PATH_ROW_LENGTH) * layout_engine::SPACING_X,
                $bottom + intdiv($i, layout_engine::PATH_ROW_LENGTH) * layout_engine::SPACING_Y,
            ];
        }
        return $positions;
    }
}
