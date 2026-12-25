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

use completion_info;
use format_skilltree\manager;
use format_skilltree\xp_import;
use moodle_url;
use stdClass;

/**
 * Findings for the teacher: what keeps skills from working, and what a course that came from another format still needs.
 *
 * Nothing here changes the course. Each finding can carry an action that the editor offers as a button.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class advisor {
    /**
     * Findings for a course, the most important first.
     *
     * @param stdClass $course Course record.
     * @return array[] Each with type, blocking, ids (section ids), action and url.
     */
    public static function issues(stdClass $course): array {
        $graph = manager::get_graph((int) $course->id);
        $sections = manager::map_sections($course);
        $ids = array_keys($sections);
        $edges = array_filter(
            $graph['edges'],
            fn(stdClass $edge): bool => isset($sections[(int) $edge->fromsectionid], $sections[(int) $edge->tosectionid])
        );
        $links = manager::links($edges);
        $issues = [];
        $orphans = [];
        foreach (layout_engine::lint($ids, $links) as $issue) {
            if ($issue['type'] === 'orphan') {
                $orphans = array_merge($orphans, $issue['ids']);
            } else {
                $issues[] = self::issue($issue['type'], $issue['ids'], '', null, $issue['blocking']);
            }
        }
        $issues = array_merge($issues, self::completion_issues($course, $sections, $graph['nodes']));
        $issues[] = self::issue('importlinks', self::unlinked_restrictions($course, $ids, $links), 'autobuild');
        $filled = get_fast_modinfo($course)->get_sections();
        $issues[] = self::issue('empty', array_keys(array_filter(
            $sections,
            fn($section): bool => $section->section && empty($filled[$section->section])
        )));
        $issues[] = self::issue('unnamed', array_keys(array_filter(
            $sections,
            fn($section): bool => $section->section && (string) $section->name === ''
        )));
        if ($links) {
            // An unlinked side-quest is fine, hidden and empty skills can wait, and a map without any link has the start panel.
            $issues[] = self::issue('orphan', array_values(array_filter(
                $orphans,
                fn(int $id): bool => empty($graph['nodes'][$id]->issidequest)
                    && $sections[$id]->visible && !empty($filled[$sections[$id]->section])
            )));
        }
        $issues = array_values(array_filter($issues, fn(array $issue): bool => $issue['ids'] || $issue['action'] === 'completion'));
        if (xp_import::is_offered($course)) {
            $url = new moodle_url('/course/format/skilltree/importxp.php', ['id' => $course->id]);
            $issues[] = self::issue('blockxp', [], 'importxp', $url);
        }
        return $issues;
    }

    /**
     * Skills that cannot be mastered, or not in the way the teacher has set.
     *
     * @param stdClass $course Course record.
     * @param \section_info[] $sections Sections on the map keyed by id.
     * @param stdClass[] $nodes Node records keyed by section id.
     * @return array[]
     */
    protected static function completion_issues(stdClass $course, array $sections, array $nodes): array {
        $modinfo = get_fast_modinfo($course);
        $filled = $modinfo->get_sections();
        $enabled = (new completion_info($course))->is_enabled();
        $requirements = mastery::requirements($modinfo, $nodes);
        $found = ['testoutinvalid' => [], 'untracked' => [], 'nograde' => []];
        foreach ($sections as $sectionid => $section) {
            $requirement = $requirements[$sectionid];
            $rule = progress::decode_rule($nodes[$sectionid]->masteryrule ?? null);
            if (!empty($nodes[$sectionid]->testoutcmid) && !$requirement['testout']) {
                $found['testoutinvalid'][] = $sectionid;
            }
            $hascontent = !empty($filled[$section->section]);
            if ($rule['type'] === 'grade' && !$requirement['items']) {
                $found['nograde'][] = $sectionid;
            } else if ($enabled && $section->section && $requirement['min'] === null && !$requirement['cms'] && $hascontent) {
                $found['untracked'][] = $sectionid;
            }
        }
        $issues = [];
        if (!$enabled) {
            $issues[] = self::issue('nocompletion', [], 'completion', new moodle_url('/course/edit.php', ['id' => $course->id]));
        }
        $bulkurl = new moodle_url('/course/editbulkcompletion.php', ['id' => $course->id]);
        $issues[] = self::issue('untracked', $found['untracked'], 'bulkcompletion', $bulkurl);
        $issues[] = self::issue('nograde', $found['nograde']);
        $issues[] = self::issue('testoutinvalid', $found['testoutinvalid']);
        return $issues;
    }

    /**
     * Sections whose access restrictions name another section, without a link on the map.
     *
     * @param stdClass $course Course record.
     * @param int[] $ids Section ids on the map.
     * @param array $links Links on the map.
     * @return int[]
     */
    protected static function unlinked_restrictions(stdClass $course, array $ids, array $links): array {
        $result = [];
        foreach (availability_sync::read_links($course) as [$from, $to]) {
            $onmap = in_array($from, $ids, true) && in_array($to, $ids, true);
            if ($onmap && !in_array([$from, $to], $links, true) && !in_array([$to, $from], $links, true)) {
                $result[$to] = $to;
            }
        }
        return array_values($result);
    }

    /**
     * One finding.
     *
     * @param string $type Type, also the suffix of its language string.
     * @param int[] $ids Section ids.
     * @param string $action What the editor offers: autobuild, completion, bulkcompletion, importxp or nothing.
     * @param moodle_url|null $url Page of the action.
     * @param bool $blocking Whether the map cannot be saved like this.
     * @return array
     */
    protected static function issue(
        string $type,
        array $ids,
        string $action = '',
        ?moodle_url $url = null,
        bool $blocking = false
    ): array {
        return [
            'type' => $type,
            'blocking' => $blocking,
            'ids' => array_map('intval', array_values($ids)),
            'action' => $action,
            'url' => $url ? $url->out(false) : '',
        ];
    }
}
