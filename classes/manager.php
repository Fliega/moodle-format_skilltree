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
 * Loads, saves and maintains skill tree graphs.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use cache;
use context_course;
use format_skilltree\event\graph_updated;
use format_skilltree\graph\availability_sync;
use format_skilltree\graph\layout_engine;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Entry point for reading and changing the nodes and edges of a course.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var string[] Allowed node tiers. */
    public const TIERS = ['foundation', 'core', 'elective', 'capstone'];

    /** @var string[] Allowed edge types. */
    public const EDGE_TYPES = ['and', 'or', 'recommended'];

    /** @var int Largest coordinate accepted for a node. */
    public const MAX_COORDINATE = 100000;

    /** @var int Largest XP value accepted for a node. */
    public const MAX_XP = 100000;

    /**
     * Whether a course uses this format.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function is_skilltree_course(int $courseid): bool {
        global $DB;
        return $DB->get_field('course', 'format', ['id' => $courseid]) === 'skilltree';
    }

    /**
     * Course record as stored.
     *
     * While the settings of a course are saved, get_course() still returns the record from before, with the old format.
     *
     * @param int $courseid Course id.
     * @return stdClass
     */
    protected static function stored_course(int $courseid): stdClass {
        global $DB;
        return $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
    }

    /**
     * Whether activities in subsections count for the skill that holds the subsection.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function counts_subsections(int $courseid): bool {
        $format = course_get_format((object) ['id' => $courseid, 'format' => 'skilltree']);
        return !empty($format->get_format_options()['countsubsections']);
    }

    /**
     * Courses with activities in subsections that could decide about a skill: tracked or graded ones.
     *
     * @param int $courseid Course id, 0 for all courses that use this format.
     * @return int[] Course ids.
     */
    public static function courses_with_subsections(int $courseid = 0): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT c.id
               FROM {course} c
               JOIN {course_sections} s ON s.course = c.id AND s.component = :component
               JOIN {course_modules} cm ON cm.section = s.id
               JOIN {modules} m ON m.id = cm.module
              WHERE " . ($courseid ? 'c.id = :courseid' : 'c.format = :format') . "
                    AND (cm.completion <> 0 OR EXISTS (
                        SELECT 1
                          FROM {grade_items} gi
                         WHERE gi.courseid = c.id AND gi.itemtype = :itemtype AND gi.itemmodule = m.name
                               AND gi.iteminstance = cm.instance
                    ))",
            ['component' => 'mod_subsection', 'itemtype' => 'mod']
                + ($courseid ? ['courseid' => $courseid] : ['format' => 'skilltree'])
        ));
    }

    /**
     * Whether a course that comes back to this format had left out its subsections, so that nobody loses a skill.
     *
     * Moodle deletes the settings of a format when a course leaves it, so the nodes keep a copy of this one.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function left_out_subsections(int $courseid): bool {
        global $DB;
        $where = ['courseid' => $courseid];
        return $DB->record_exists('format_skilltree_nodes', $where)
            && !$DB->record_exists('format_skilltree_nodes', $where + ['countsubsections' => 1])
            && self::courses_with_subsections($courseid);
    }

    /**
     * Copies the setting for subsections into the nodes, see left_out_subsections().
     *
     * @param int $courseid Course id.
     */
    public static function remember_subsections(int $courseid): void {
        global $DB;
        $value = (int) self::counts_subsections($courseid);
        $DB->set_field('format_skilltree_nodes', 'countsubsections', $value, ['courseid' => $courseid]);
    }

    /**
     * Deletes nodes and links whose section is gone, which happens when a restore empties a course.
     *
     * @param int $courseid Course id, 0 for all courses.
     */
    public static function delete_orphans(int $courseid = 0): void {
        global $DB;
        $where = $courseid ? 'courseid = :courseid AND ' : '';
        $params = $courseid ? ['courseid' => $courseid] : [];
        $gone = "NOT EXISTS (SELECT 1 FROM {course_sections} s WHERE s.id = %s)";
        foreach (['nodes' => ['sectionid'], 'edges' => ['fromsectionid', 'tosectionid']] as $table => $fields) {
            foreach ($fields as $field) {
                $name = 'format_skilltree_' . $table;
                $select = $where . sprintf($gone, '{' . $name . '}.' . $field);
                $DB->delete_records_select($name, $select, $params);
            }
        }
    }

    /**
     * Stops a request for a course that uses another format.
     *
     * @param int $courseid Course id.
     * @throws moodle_exception
     */
    public static function require_skilltree_course(int $courseid): void {
        if (!self::is_skilltree_course($courseid)) {
            throw new moodle_exception('notskilltree', 'format_skilltree');
        }
    }

    /**
     * Sections that are nodes of the map: not the pinned hub and not delegated to an activity.
     *
     * @param stdClass $course Course record.
     * @return \section_info[] Keyed by section id, in course order.
     */
    public static function map_sections(stdClass $course): array {
        $options = course_get_format($course)->get_format_options();
        $sections = [];
        foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
            $ishub = !empty($options['pinhub']) && (int) $section->section === 0;
            if (!$ishub && !(method_exists($section, 'is_delegated') && $section->is_delegated())) {
                $sections[(int) $section->id] = $section;
            }
        }
        return $sections;
    }

    /**
     * Adds sections for new skills at the end of a course and places them under the existing map.
     *
     * @param int $courseid Course id.
     * @param array $skills Skills with name, summary, nodetier, issidequest, posx and posy.
     * @param array $links Links between them: from and to as indexes, and edgetype.
     * @return int[] Ids of the new sections.
     * @throws moodle_exception When the course cannot take that many sections or the links form a loop.
     */
    public static function add_skills(int $courseid, array $skills, array $links): array {
        global $CFG, $DB;
        $course = get_course($courseid);
        $format = course_get_format($course);
        // Moodle 5.1 removed the limit on the number of sections.
        if ((int) $CFG->branch < 501 && $format->get_last_section_number() + count($skills) > $format->get_max_sections()) {
            throw new moodle_exception('maxsectionslimit', 'moodle', '', $format->get_max_sections());
        }
        $pairs = array_map(fn(array $link): array => [(int) $link['from'], (int) $link['to']], $links);
        foreach (layout_engine::lint(array_keys($skills), $pairs) as $issue) {
            if ($issue['blocking']) {
                throw new moodle_exception('error:' . $issue['type'], 'format_skilltree', '', implode(', ', $issue['ids']));
            }
        }
        $graph = self::get_graph($courseid);
        $placed = array_intersect_key($graph['nodes'], self::map_sections($course));
        $bottom = $placed ? max(array_map(fn(stdClass $node): int => (int) $node->posy, $placed)) + layout_engine::SPACING_Y : 0;

        $transaction = $DB->start_delegated_transaction();
        $ids = [];
        $nodes = [];
        foreach ($skills as $i => $skill) {
            $section = course_create_section($courseid);
            $name = self::plain_text((string) $skill['name'], 255);
            $summary = \core_text::substr(trim((string) ($skill['summary'] ?? '')), 0, 1000);
            course_update_section($course, $section, [
                'name' => $name,
                'summary' => $summary === '' ? '' : \html_writer::tag('p', s($summary)),
                'summaryformat' => FORMAT_HTML,
            ]);
            $ids[$i] = (int) $section->id;
            $nodes[] = ['sectionid' => $ids[$i], 'posy' => (int) $skill['posy'] + $bottom]
                + array_intersect_key($skill, array_flip(['posx', 'nodetier', 'issidequest']));
        }
        $edges = $graph['edges'];
        foreach ($links as $link) {
            $edges[] = [
                'fromsectionid' => $ids[$link['from']],
                'tosectionid' => $ids[$link['to']],
                'edgetype' => $link['edgetype'],
                'syncavailability' => (int) ($link['edgetype'] !== 'recommended'
                    && !empty($format->get_format_options()['syncavailability'])),
            ];
        }
        self::save_graph($courseid, $nodes, $edges);
        $transaction->allow_commit();
        return array_values($ids);
    }

    /**
     * Nodes and edges of a course, with a node for every section.
     *
     * @param int $courseid Course id.
     * @return array ['nodes' => stdClass[] keyed by section id, 'edges' => stdClass[]]
     */
    public static function get_graph(int $courseid): array {
        $cache = cache::make('format_skilltree', 'graph');
        $graph = $cache->get($courseid);
        if ($graph === false) {
            self::ensure_nodes($courseid);
            $graph = self::load($courseid);
            $cache->set($courseid, $graph);
        }
        return [
            'nodes' => array_map(fn(array $row): stdClass => (object) $row, $graph['nodes']),
            'edges' => array_map(fn(array $row): stdClass => (object) $row, $graph['edges']),
        ];
    }

    /**
     * Reads the graph from the database as plain arrays (cacheable).
     *
     * @param int $courseid Course id.
     * @return array
     */
    protected static function load(int $courseid): array {
        global $DB;
        $nodes = [];
        foreach ($DB->get_records('format_skilltree_nodes', ['courseid' => $courseid], 'id') as $node) {
            $nodes[(int) $node->sectionid] = (array) $node;
        }
        $edges = array_values(array_map(
            fn(stdClass $edge): array => (array) $edge,
            $DB->get_records('format_skilltree_edges', ['courseid' => $courseid], 'id')
        ));
        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * Section ids of a course in section order.
     *
     * @param int $courseid Course id.
     * @return int[]
     */
    protected static function section_ids(int $courseid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('course_sections', 'id', 'course = ? ORDER BY section', [$courseid]));
    }

    /**
     * Cleans a name or a short text without losing the rest of it after a "less than" sign, as in "p<0.05".
     *
     * @param string $text Text as typed or read from a file.
     * @param int $length Longest length.
     * @return string
     */
    public static function plain_text(string $text, int $length): string {
        $text = preg_replace('/<(?=[^a-z\/!?\s])/i', '< ', $text) ?? $text;
        return \core_text::substr(trim(clean_param($text, PARAM_TEXT)), 0, $length);
    }

    /**
     * Runs work that inserts rows which only one request may insert, such as two pages opened at the same moment.
     *
     * @param string $name What is locked.
     * @param callable $work Work to do; it has to read again what is stored.
     * @return mixed Result of the work.
     */
    public static function with_lock(string $name, callable $work) {
        $lock = \core\lock\lock_config::get_lock_factory('format_skilltree')->get_lock($name, 10);
        try {
            return $work();
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Creates nodes for sections that have none, placed by the automatic layout.
     *
     * @param int $courseid Course id.
     * @return int Number of nodes created.
     */
    public static function ensure_nodes(int $courseid): int {
        if (!self::sections_without_node($courseid)) {
            return 0;
        }
        return self::with_lock('nodes_' . $courseid, fn(): int => self::create_nodes($courseid));
    }

    /**
     * Sections of a course that have no node yet.
     *
     * @param int $courseid Course id.
     * @return int[] Section ids.
     */
    protected static function sections_without_node(int $courseid): array {
        global $DB;
        $existing = $DB->get_records_menu('format_skilltree_nodes', ['courseid' => $courseid], '', 'sectionid, id');
        return array_diff(self::section_ids($courseid), array_map('intval', array_keys($existing)));
    }

    /**
     * Does the work of ensure_nodes() while the lock is held.
     *
     * @param int $courseid Course id.
     * @return int Number of nodes created.
     */
    protected static function create_nodes(int $courseid): int {
        global $DB;
        $new = self::sections_without_node($courseid);
        if (!$new) {
            return 0;
        }
        $sectionids = self::section_ids($courseid);
        $links = self::links($DB->get_records('format_skilltree_edges', ['courseid' => $courseid]));
        $positions = layout_engine::auto_layout($sectionids, $links, self::tree_mode($courseid));
        $now = time();
        $subsections = (int) self::counts_subsections($courseid);
        foreach ($new as $sectionid) {
            $DB->insert_record('format_skilltree_nodes', (object) [
                'courseid' => $courseid,
                'sectionid' => $sectionid,
                'posx' => $positions[$sectionid][0],
                'posy' => $positions[$sectionid][1],
                'nodetier' => 'core',
                'xppoints' => 0,
                'countsubsections' => $subsections,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        self::purge_cache($courseid);
        return count($new);
    }

    /**
     * Layout mode of a course.
     *
     * @param int $courseid Course id.
     * @return string
     */
    public static function tree_mode(int $courseid): string {
        return (string) (course_get_format($courseid)->get_format_options()['treemode'] ?? \format_skilltree::TREEMODE_DAG);
    }

    /**
     * Edges as [from, to] pairs.
     *
     * @param stdClass[] $edges Edge records.
     * @param bool $blockingonly Leave out recommended links.
     * @return array
     */
    public static function links(array $edges, bool $blockingonly = false): array {
        $links = [];
        foreach ($edges as $edge) {
            if (!$blockingonly || $edge->edgetype !== 'recommended') {
                $links[] = [(int) $edge->fromsectionid, (int) $edge->tosectionid];
            }
        }
        return $links;
    }

    /**
     * Replaces the graph of a course and mirrors it into the section restrictions.
     *
     * Nodes not listed keep their current values. Edges not listed are removed.
     *
     * @param int $courseid Course id.
     * @param array $nodes Node data: sectionid, posx, posy and optionally nodetier, icon, colorhex, xppoints, masteryrule,
     *                     issidequest, testoutcmid, testoutmingrade.
     * @param array $edges Edge data: fromsectionid, tosectionid, edgetype, syncavailability.
     * @param string $source What made the change: editor, import, layout or template.
     * @param int|null $revision Revision the changes are based on, null to replace whatever is there.
     * @return array Lint issues that do not block saving.
     * @throws moodle_exception When the graph is invalid, or somebody else has saved a newer one.
     */
    public static function save_graph(
        int $courseid,
        array $nodes,
        array $edges,
        string $source = 'editor',
        ?int $revision = null
    ): array {
        self::ensure_nodes($courseid);
        return self::with_lock('save_' . $courseid, function () use ($courseid, $nodes, $edges, $source, $revision): array {
            if ($revision !== null && $revision < self::revision($courseid)) {
                throw new moodle_exception('error:changed', 'format_skilltree');
            }
            return self::replace_graph($courseid, $nodes, $edges, $source);
        });
    }

    /**
     * Time of the last saving of the map, 0 when nobody has saved it.
     *
     * New sections get a card of their own without anybody saving the map. It counts only after its first change, and
     * deleting a section does not count either: neither replaces the work of somebody.
     *
     * @param int $courseid Course id.
     * @return int
     */
    public static function revision(int $courseid): int {
        global $DB;
        $nodes = $DB->get_field_select(
            'format_skilltree_nodes',
            'MAX(timemodified)',
            'courseid = ? AND timemodified > timecreated',
            [$courseid]
        );
        $edges = $DB->get_field_select('format_skilltree_edges', 'MAX(timemodified)', 'courseid = ?', [$courseid]);
        return max((int) $nodes, (int) $edges);
    }

    /**
     * Takes sections out that were deleted while the editor was open, for example in the list below the map.
     *
     * Sections of other courses stay in, and {@see validate()} refuses them.
     *
     * @param int[] $sectionids Sections of the course.
     * @param array $nodes Clean nodes.
     * @param array $edges Clean edges.
     * @return array The nodes and the edges that are left.
     */
    protected static function without_deleted(array $sectionids, array $nodes, array $edges): array {
        global $DB;
        $used = array_merge(array_column($nodes, 'sectionid'), ...self::links($edges));
        $foreign = array_diff(array_unique($used), $sectionids);
        if (!$foreign) {
            return [$nodes, $edges];
        }
        [$sql, $params] = $DB->get_in_or_equal($foreign);
        $gone = array_flip(array_diff($foreign, $DB->get_fieldset_select('course_sections', 'id', "id {$sql}", $params)));
        return [
            array_values(array_filter($nodes, fn(stdClass $node): bool => !isset($gone[$node->sectionid]))),
            array_values(array_filter(
                $edges,
                fn(stdClass $edge): bool => !isset($gone[$edge->fromsectionid]) && !isset($gone[$edge->tosectionid])
            )),
        ];
    }

    /**
     * Stores a graph in place of the old one.
     *
     * @param int $courseid Course id.
     * @param array $nodes Node data.
     * @param array $edges Edge data.
     * @param string $source What made the change.
     * @return array Lint issues that do not block saving.
     */
    protected static function replace_graph(int $courseid, array $nodes, array $edges, string $source): array {
        global $DB;
        $sectionids = self::section_ids($courseid);
        $cleannodes = array_map([self::class, 'clean_node'], $nodes);
        $existing = $DB->get_records(
            'format_skilltree_nodes',
            ['courseid' => $courseid],
            '',
            'sectionid, id, issidequest'
        );
        $cleanedges = array_map([self::class, 'clean_edge'], $edges);
        [$cleannodes, $cleanedges] = self::without_deleted($sectionids, $cleannodes, $cleanedges);
        self::check_testouts($courseid, $cleannodes);
        $cleanedges = self::free_main_path($cleanedges, $cleannodes, $existing);
        $issues = self::validate($sectionids, $cleannodes, $cleanedges);

        $transaction = $DB->start_delegated_transaction();
        $now = time();
        foreach ($cleannodes as $node) {
            $node->id = $existing[$node->sectionid]->id;
            $node->timemodified = $now;
            $DB->update_record('format_skilltree_nodes', $node);
        }
        $DB->delete_records('format_skilltree_edges', ['courseid' => $courseid]);
        foreach ($cleanedges as $edge) {
            $edge->courseid = $courseid;
            $edge->timecreated = $now;
            $edge->timemodified = $now;
            $DB->insert_record('format_skilltree_edges', $edge);
        }
        $transaction->allow_commit();

        self::purge_cache($courseid);
        availability_sync::sync_course(self::stored_course($courseid), $cleanedges);
        graph_updated::create([
            'context' => context_course::instance($courseid),
            'other' => ['nodes' => count($cleannodes), 'edges' => count($cleanedges), 'source' => $source],
        ])->trigger();
        progress_store::queue_course_refresh($courseid);
        return $issues;
    }

    /**
     * Checks a graph before saving.
     *
     * @param int[] $sectionids Sections of the course.
     * @param stdClass[] $nodes Cleaned nodes.
     * @param stdClass[] $edges Cleaned edges.
     * @return array Non-blocking issues.
     * @throws moodle_exception On the first blocking issue.
     */
    protected static function validate(array $sectionids, array $nodes, array $edges): array {
        $known = array_flip($sectionids);
        foreach ($nodes as $node) {
            if (!isset($known[$node->sectionid])) {
                throw new moodle_exception('error:unknownsection', 'format_skilltree', '', $node->sectionid);
            }
        }
        $issues = layout_engine::lint($sectionids, self::links($edges));
        $blocking = array_values(array_filter($issues, fn(array $issue): bool => $issue['blocking']));
        if ($blocking) {
            throw new moodle_exception('error:' . $blocking[0]['type'], 'format_skilltree', '', implode(', ', $blocking[0]['ids']));
        }
        return array_values(array_filter($issues, fn(array $issue): bool => !$issue['blocking']));
    }

    /**
     * Drops test-out activities that are not in the section of their skill.
     *
     * @param int $courseid Course id.
     * @param stdClass[] $nodes Cleaned nodes, changed in place.
     */
    protected static function check_testouts(int $courseid, array $nodes): void {
        global $DB;
        $nodes = array_filter($nodes, fn(stdClass $node): bool => !empty($node->testoutcmid));
        if (!$nodes) {
            return;
        }
        $sections = $DB->get_records_menu('course_modules', ['course' => $courseid], '', 'id, section');
        foreach ($nodes as $node) {
            if ((int) ($sections[$node->testoutcmid] ?? 0) !== $node->sectionid) {
                $node->testoutcmid = null;
                $node->testoutmingrade = null;
            }
        }
    }

    /**
     * Turns links that would make a side-quest compulsory for the main path into recommendations.
     *
     * @param stdClass[] $edges Cleaned edges.
     * @param stdClass[] $nodes Cleaned nodes that are being saved.
     * @param stdClass[] $existing Stored nodes keyed by section id.
     * @return stdClass[]
     */
    protected static function free_main_path(array $edges, array $nodes, array $existing): array {
        $sidequests = array_map(fn(stdClass $node): bool => !empty($node->issidequest), $existing);
        foreach ($nodes as $node) {
            if (isset($node->issidequest)) {
                $sidequests[$node->sectionid] = (bool) $node->issidequest;
            }
        }
        foreach ($edges as $edge) {
            if (!empty($sidequests[$edge->fromsectionid]) && empty($sidequests[$edge->tosectionid])) {
                $edge->edgetype = 'recommended';
                $edge->syncavailability = 0;
            }
        }
        return $edges;
    }

    /**
     * Cleans one node from the editor.
     *
     * @param array|stdClass $data Raw node.
     * @return stdClass
     */
    public static function clean_node($data): stdClass {
        $data = (array) $data;
        $node = (object) [
            'sectionid' => clean_param($data['sectionid'] ?? 0, PARAM_INT),
            'posx' => max(0, min(self::MAX_COORDINATE, clean_param($data['posx'] ?? 0, PARAM_INT))),
            'posy' => max(0, min(self::MAX_COORDINATE, clean_param($data['posy'] ?? 0, PARAM_INT))),
        ];
        if (array_key_exists('nodetier', $data)) {
            $node->nodetier = in_array($data['nodetier'], self::TIERS, true) ? $data['nodetier'] : 'core';
        }
        if (array_key_exists('icon', $data)) {
            $icon = clean_param((string) $data['icon'], PARAM_ALPHANUMEXT);
            $node->icon = $icon === '' ? null : \core_text::substr($icon, 0, 100);
        }
        if (array_key_exists('colorhex', $data)) {
            $color = strtolower((string) $data['colorhex']);
            $node->colorhex = preg_match('/^#[0-9a-f]{6}$/', $color) ? $color : null;
        }
        if (array_key_exists('xppoints', $data)) {
            $node->xppoints = max(0, min(self::MAX_XP, clean_param($data['xppoints'], PARAM_INT)));
        }
        if (array_key_exists('masteryrule', $data)) {
            $node->masteryrule = self::clean_rule($data['masteryrule']);
        }
        if (array_key_exists('issidequest', $data)) {
            $node->issidequest = empty($data['issidequest']) ? 0 : 1;
        }
        if (array_key_exists('testoutcmid', $data)) {
            $node->testoutcmid = max(0, clean_param($data['testoutcmid'] ?? 0, PARAM_INT)) ?: null;
            $min = max(0, min(100, (float) ($data['testoutmingrade'] ?? 0)));
            $node->testoutmingrade = $node->testoutcmid && $min > 0 ? $min : null;
        }
        return $node;
    }

    /**
     * Normalises a mastery rule to stored JSON.
     *
     * @param mixed $rule Array, JSON string or null.
     * @return string|null JSON, or null for the default rule (all tracked activities complete).
     */
    public static function clean_rule($rule): ?string {
        if (is_string($rule)) {
            $rule = json_decode($rule, true);
        }
        $rule = graph\progress::decode_rule(is_array($rule) ? json_encode($rule) : null);
        return $rule['type'] === 'completion' ? null : json_encode($rule);
    }

    /**
     * Cleans one edge from the editor.
     *
     * @param array|stdClass $data Raw edge.
     * @return stdClass
     */
    public static function clean_edge($data): stdClass {
        $data = (array) $data;
        $type = (string) ($data['edgetype'] ?? 'and');
        return (object) [
            'fromsectionid' => clean_param($data['fromsectionid'] ?? 0, PARAM_INT),
            'tosectionid' => clean_param($data['tosectionid'] ?? 0, PARAM_INT),
            'edgetype' => in_array($type, self::EDGE_TYPES, true) ? $type : 'and',
            'syncavailability' => empty($data['syncavailability']) ? 0 : 1,
        ];
    }

    /**
     * Prepares the map of a course that switches to this format.
     *
     * A course that had this format before gets its map back. For all others the restrictions become links.
     *
     * @param int $courseid Course id.
     */
    public static function start_map(int $courseid): void {
        global $DB;
        self::delete_orphans($courseid);
        if (!$DB->record_exists('format_skilltree_edges', ['courseid' => $courseid]) && !self::has_edited_nodes($courseid)) {
            self::import_from_availability($courseid);
            self::remember_subsections($courseid);
            return;
        }
        self::purge_cache($courseid);
        self::ensure_nodes($courseid);
        self::remember_subsections($courseid);
        $edges = array_values($DB->get_records('format_skilltree_edges', ['courseid' => $courseid]));
        availability_sync::recognise_blocks(self::stored_course($courseid), $edges);
        self::resync($courseid);
        progress_store::queue_course_refresh($courseid);
    }

    /**
     * Whether somebody has chosen a tier, XP, a mastery rule or a look for a skill of the course.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    protected static function has_edited_nodes(int $courseid): bool {
        global $DB;
        foreach ($DB->get_records('format_skilltree_nodes', ['courseid' => $courseid]) as $node) {
            if (
                $node->nodetier !== 'core' || $node->xppoints || $node->issidequest || $node->testoutcmid
                || (string) $node->masteryrule . $node->icon . $node->colorhex !== ''
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Builds the graph from the restrictions a course already has, and lays it out.
     *
     * Used when a course switches to this format. Imported links are not synced back, because the
     * restrictions they came from already enforce them.
     *
     * @param int $courseid Course id.
     * @return int Number of links found.
     */
    public static function import_from_availability(int $courseid): int {
        global $DB;
        $links = availability_sync::read_links(self::stored_course($courseid));
        $sectionids = self::section_ids($courseid);
        $kept = [];
        foreach ($links as $link) {
            if (layout_engine::find_cycle($sectionids, array_merge(self::pairs($kept), self::pairs([$link]))) === null) {
                $kept[] = $link;
            }
        }
        $DB->delete_records('format_skilltree_nodes', ['courseid' => $courseid]);
        $DB->delete_records('format_skilltree_edges', ['courseid' => $courseid]);
        $edges = [];
        foreach ($kept as [$from, $to, $type]) {
            $edges[] = ['fromsectionid' => $from, 'tosectionid' => $to, 'edgetype' => $type, 'syncavailability' => 0];
        }
        $positions = layout_engine::auto_layout($sectionids, self::pairs($kept), self::tree_mode($courseid));
        $nodes = [];
        foreach ($positions as $sectionid => [$x, $y]) {
            $nodes[] = ['sectionid' => $sectionid, 'posx' => $x, 'posy' => $y];
        }
        self::purge_cache($courseid);
        self::save_graph($courseid, $nodes, $edges, 'import');
        return count($kept);
    }

    /**
     * Links without their type.
     *
     * @param array $links List of [fromsectionid, tosectionid, edgetype].
     * @return array List of [fromsectionid, tosectionid].
     */
    protected static function pairs(array $links): array {
        return array_map(fn(array $link): array => [$link[0], $link[1]], $links);
    }

    /**
     * Removes the node and links of a deleted section and updates the sections it unlocked.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Deleted section id.
     */
    public static function delete_section_data(int $courseid, int $sectionid): void {
        global $DB;
        $select = 'courseid = :courseid AND (fromsectionid = :from OR tosectionid = :to)';
        $params = ['courseid' => $courseid, 'from' => $sectionid, 'to' => $sectionid];
        $removed = $DB->count_records_select('format_skilltree_edges', $select, $params);
        $DB->delete_records_select('format_skilltree_edges', $select, $params);
        $DB->delete_records('format_skilltree_nodes', ['courseid' => $courseid, 'sectionid' => $sectionid]);
        progress_store::delete_section($courseid, $sectionid);
        self::purge_cache($courseid);
        if ($removed) {
            self::resync($courseid);
        }
    }

    /**
     * Re-applies synced links to the section restrictions, for example after activities change.
     *
     * @param int $courseid Course id.
     * @return int Number of sections changed.
     */
    public static function resync(int $courseid): int {
        global $DB;
        $edges = array_values($DB->get_records('format_skilltree_edges', ['courseid' => $courseid]));
        $synced = array_filter($edges, fn(stdClass $edge): bool => !empty($edge->syncavailability));
        $hasblocks = $DB->record_exists_select(
            'course_format_options',
            'courseid = ? AND format = ? AND name = ? AND sectionid <> 0 AND ' .
                $DB->sql_isnotempty('course_format_options', 'value', true, true),
            [$courseid, 'skilltree', availability_sync::OPTION]
        );
        if (!$synced && !$hasblocks) {
            return 0;
        }
        return availability_sync::sync_course(self::stored_course($courseid), $edges);
    }

    /**
     * Drops the cached graph of a course.
     *
     * @param int $courseid Course id.
     */
    public static function purge_cache(int $courseid): void {
        cache::make('format_skilltree', 'graph')->delete($courseid);
    }

    /**
     * Removes all graph data of a course.
     *
     * @param int $courseid Course id.
     */
    public static function delete_course_data(int $courseid): void {
        global $DB;
        $DB->delete_records('format_skilltree_edges', ['courseid' => $courseid]);
        $DB->delete_records('format_skilltree_nodes', ['courseid' => $courseid]);
        awards::delete_course_awards($courseid);
        progress_store::delete_course($courseid);
        xp_import::delete_course($courseid);
        self::purge_cache($courseid);
    }
}
