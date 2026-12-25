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
 * Template data for the skill map, the structured list and the skill drawer.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\output;

use cm_info;
use completion_info;
use context_course;
use core_availability\info as availability_info;
use format_skilltree\awards;
use format_skilltree\graph\layout_engine;
use format_skilltree\graph\progress;
use format_skilltree\manager;
use format_skilltree\privacy\provider;
use format_skilltree\progress_store;
use section_info;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');

/**
 * Builds the data shared by the course page, the editor and the Moodle App.
 *
 * Node positions are the top left corner of a node card; edges are cubic Bezier paths between card sides.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class skillmap {
    /** @var int Width of a node card in pixels. */
    public const NODE_WIDTH = 200;

    /** @var int Height of a node card in pixels. */
    public const NODE_HEIGHT = 104;

    /** @var int Circumference of the progress ring (radius 14). */
    public const RING = 88;

    /** @var int Width of the mini-map in pixels. */
    public const MINIMAP_WIDTH = 160;

    /** @var string[] Default icon of each tier. */
    public const TIER_ICONS = [
        'foundation' => 'fa-layer-group',
        'core' => 'fa-circle-nodes',
        'elective' => 'fa-code-branch',
        'capstone' => 'fa-trophy',
    ];

    /** @var string[] Icons offered in the editor. */
    public const ICONS = [
        'fa-layer-group', 'fa-circle-nodes', 'fa-code-branch', 'fa-trophy', 'fa-book', 'fa-flask',
        'fa-code', 'fa-calculator', 'fa-language', 'fa-palette', 'fa-music', 'fa-globe',
        'fa-shield-halved', 'fa-gears', 'fa-lightbulb', 'fa-star', 'fa-flag-checkered', 'fa-users',
    ];

    /** @var string[] Accent colours offered in the editor, by language string suffix; all reach 4.5:1 with white text. */
    public const COLOURS = [
        'blue' => '#2563eb',
        'green' => '#15803d',
        'amber' => '#b45309',
        'purple' => '#9333ea',
        'indigo' => '#4f46e5',
        'rose' => '#e11d48',
        'teal' => '#0f766e',
    ];

    /** @var string[] Status icon of each node state. */
    protected const STATE_ICONS = [
        progress::STATE_LOCKED => 'fa-lock',
        progress::STATE_AVAILABLE => 'fa-play',
        progress::STATE_IN_PROGRESS => 'fa-spinner',
        progress::STATE_MASTERED => 'fa-check',
    ];

    /** @var stdClass The course. */
    protected stdClass $course;

    /** @var \core_courseformat\base The course format. */
    protected \core_courseformat\base $format;

    /** @var int The user the progress is for. */
    protected int $userid;

    /** @var bool Whether the user may arrange the map. */
    protected bool $canedit;

    /**
     * Constructor.
     *
     * @param \core_courseformat\base $format The course format.
     * @param int $userid The user the progress is for.
     */
    public function __construct(\core_courseformat\base $format, int $userid) {
        $this->format = $format;
        $this->course = $format->get_course();
        $this->userid = $userid;
        $this->canedit = has_capability('format/skilltree:managegraph', context_course::instance($this->course->id));
    }

    /**
     * Exports the template data.
     *
     * @param bool $editing Whether the map is shown in the editor.
     * @return array
     */
    public function export(bool $editing): array {
        $options = $this->format->get_format_options();
        $editing = $editing && $this->canedit;
        $graph = manager::get_graph((int) $this->course->id);
        $states = progress::get_states($this->course, $this->userid, $graph['nodes'], $graph['edges']);
        if (!$editing && progress_store::is_learner($this->course, $this->userid)) {
            // Releasing a hidden grade triggers no event for the learner, so tiers mastered that way are recorded here.
            if (awards::check_user($this->course, $this->userid, $states)) {
                progress_store::refresh_user($this->course, $this->userid);
            }
        }
        $sections = $this->listed_sections($graph['nodes'], !empty($options['pinhub']), $editing);
        $edges = array_values(array_filter(
            $graph['edges'],
            fn(stdClass $edge): bool => isset($sections[(int) $edge->fromsectionid], $sections[(int) $edge->tosectionid])
        ));
        $ids = array_keys($sections);
        $links = manager::links($edges);
        $order = layout_engine::topological_order($ids, $links);
        $depths = layout_engine::depths($ids, $links);

        $nodes = [];
        foreach ($order as $position => $sectionid) {
            $node = $graph['nodes'][$sectionid];
            $nodes[$sectionid] = $this->export_node($node, $sections[$sectionid], $states[$sectionid], $sections);
            $nodes[$sectionid]['order'] = $position + 1;
            $nodes[$sectionid]['depth'] = min(6, $depths[$sectionid]);
        }
        $this->add_relations($nodes, $edges);
        $this->add_neighbours($nodes, $edges);

        $view = (string) get_user_preferences(provider::PREFERENCE_VIEW, $options['defaultview'], $this->userid);
        $view = $view === \format_skilltree::VIEW_LIST && !$editing ? \format_skilltree::VIEW_LIST : \format_skilltree::VIEW_MAP;
        [$width, $height] = $this->extent($nodes);
        $next = $this->next_node($nodes);
        $issues = $editing ? $this->export_issues($ids, $edges, $nodes) : [];

        return [
            'courseid' => (int) $this->course->id,
            'treemode' => (string) $options['treemode'],
            'treemodelabel' => \format_skilltree::get_tree_mode_options()[$options['treemode']] ?? '',
            'editing' => $editing,
            'canedit' => $this->canedit,
            'ismap' => $view === \format_skilltree::VIEW_MAP,
            'islist' => $view === \format_skilltree::VIEW_LIST,
            'width' => $width,
            'height' => $height,
            'nodewidth' => self::NODE_WIDTH,
            'nodeheight' => self::NODE_HEIGHT,
            'nodes' => array_values($nodes),
            'hasnodes' => !empty($nodes),
            'edges' => $this->export_edges($nodes, $edges),
            'minimap' => $this->minimap($nodes, $width, $height),
            'summary' => $this->summary($nodes),
            'hasnext' => $next !== null,
            'next' => $next,
            'issues' => $issues,
            'hasissues' => !empty($issues),
            'editor' => $editing ? $this->editor_options($options) : null,
            'progressurl' => $this->progress_url(),
            'templatesurl' => $editing ? $this->templates_url() : null,
        ];
    }

    /**
     * Sections shown as nodes: listed for this user, not delegated, and not the pinned hub.
     *
     * @param array $nodes Stored nodes keyed by section id.
     * @param bool $pinhub Whether section 0 is shown as a banner instead of a node.
     * @param bool $editing Whether the map is shown in the editor.
     * @return section_info[] Keyed by section id.
     */
    protected function listed_sections(array $nodes, bool $pinhub, bool $editing): array {
        $sections = [];
        foreach (get_fast_modinfo($this->course, $this->userid)->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            if (!isset($nodes[$sectionid]) || ($pinhub && (int) $section->section === 0)) {
                continue;
            }
            if (method_exists($section, 'is_delegated') && $section->is_delegated()) {
                continue;
            }
            if ($editing || $section->uservisible || ($section->visible && !empty($section->availableinfo))) {
                $sections[$sectionid] = $section;
            }
        }
        return $sections;
    }

    /**
     * Exports one node.
     *
     * @param stdClass $node The stored node.
     * @param section_info $section The section.
     * @param array $state Progress from {@see progress::get_states()}.
     * @param section_info[] $sections Listed sections keyed by id, to name missing prerequisites.
     * @return array
     */
    protected function export_node(stdClass $node, section_info $section, array $state, array $sections): array {
        $tier = (string) $node->nodetier;
        $rule = progress::decode_rule($node->masteryrule ?? null);
        $missing = [];
        foreach ($state['missing'] as $sectionid) {
            if (isset($sections[$sectionid])) {
                $missing[] = ['sectionid' => $sectionid, 'name' => $this->format->get_plain_section_name($sections[$sectionid])];
            }
        }
        $activities = $this->activities($section);
        $name = $this->format->get_plain_section_name($section);
        return [
            'sectionid' => (int) $section->id,
            'sectionnum' => (int) $section->section,
            'name' => $name,
            'x' => (int) $node->posx,
            'y' => (int) $node->posy,
            'tier' => $tier,
            'tierlabel' => get_string('tier_' . $tier, 'format_skilltree'),
            'icon' => (string) (($node->icon ?? '') ?: (self::TIER_ICONS[$tier] ?? 'fa-circle-nodes')),
            'storedicon' => (string) ($node->icon ?? ''),
            'colorhex' => (string) ($node->colorhex ?? ''),
            'hascolor' => !empty($node->colorhex),
            'xppoints' => (int) $node->xppoints,
            'hasxp' => (int) $node->xppoints > 0,
            'rule' => $rule['type'],
            'rulemin' => $rule['min'] ?? 80,
            'criteria' => $this->criteria($rule, $state),
            'state' => $state['state'],
            'statelabel' => get_string('state_' . $state['state'], 'format_skilltree'),
            'stateicon' => self::STATE_ICONS[$state['state']],
            'islocked' => $state['state'] === progress::STATE_LOCKED,
            'ismastered' => $state['state'] === progress::STATE_MASTERED,
            'isavailable' => $state['state'] === progress::STATE_AVAILABLE,
            'isinprogress' => $state['state'] === progress::STATE_IN_PROGRESS,
            'done' => $state['done'],
            'total' => $state['total'],
            'hastotal' => $state['total'] > 0,
            'percent' => $state['percent'],
            'ringdash' => (int) round(self::RING * $state['percent'] / 100),
            'xp' => $state['xp'],
            'missing' => $missing,
            'hasmissing' => !empty($missing),
            'hidden' => !$section->visible,
            'summary' => $this->section_summary($section),
            'activities' => $activities,
            'hasactivities' => !empty($activities),
            'url' => $this->format->get_view_url($section, ['navigation' => true])->out(false),
            'restriction' => $section->uservisible || empty($section->availableinfo)
                ? '' : availability_info::format_info($section->availableinfo, $this->course),
        ];
    }

    /**
     * Plain-language mastery criteria of a node.
     *
     * @param array $rule Rule from {@see progress::decode_rule()}.
     * @param array $state Progress of the node.
     * @return string
     */
    protected function criteria(array $rule, array $state): string {
        if ($rule['type'] === 'grade') {
            return get_string('criteria_grade', 'format_skilltree', $rule['min']);
        }
        if (!$state['total']) {
            return get_string('criteria_none', 'format_skilltree');
        }
        return get_string('criteria_completion', 'format_skilltree', $state['total']);
    }

    /**
     * Formatted section summary.
     *
     * @param section_info $section The section.
     * @return string HTML.
     */
    protected function section_summary(section_info $section): string {
        if (trim(strip_tags((string) $section->summary)) === '' && strpos((string) $section->summary, '<img') === false) {
            return '';
        }
        $context = context_course::instance($this->course->id);
        $summary = file_rewrite_pluginfile_urls(
            $section->summary,
            'pluginfile.php',
            $context->id,
            'course',
            'section',
            $section->id
        );
        return format_text($summary, $section->summaryformat, ['noclean' => true, 'overflowdiv' => true, 'context' => $context]);
    }

    /**
     * Activities of a section the user can see or is told about.
     *
     * @param section_info $section The section.
     * @return array
     */
    protected function activities(section_info $section): array {
        $modinfo = get_fast_modinfo($this->course, $this->userid);
        $completion = new completion_info($this->course);
        $activities = [];
        foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            if (!$cm->is_visible_on_course_page() || !$cm->url || $cm->deletioninprogress) {
                continue;
            }
            $activities[] = $this->export_activity($cm, $completion);
        }
        return $activities;
    }

    /**
     * Exports one activity row.
     *
     * @param cm_info $cm The course module.
     * @param completion_info $completion Completion of the course.
     * @return array
     */
    protected function export_activity(cm_info $cm, completion_info $completion): array {
        $tracked = $completion->is_enabled($cm) != COMPLETION_TRACKING_NONE;
        $complete = false;
        if ($tracked) {
            $state = (int) $completion->get_data($cm, true, $this->userid)->completionstate;
            $complete = $state === COMPLETION_COMPLETE || $state === COMPLETION_COMPLETE_PASS;
        }
        return [
            'cmid' => (int) $cm->id,
            'name' => $cm->get_formatted_name(['escape' => false]),
            'modname' => $cm->get_module_type_name(),
            'iconurl' => $cm->get_icon_url()->out(false),
            'url' => $cm->uservisible ? $cm->url->out(false) : '',
            'available' => (bool) $cm->uservisible,
            'tracked' => $tracked,
            'complete' => $complete,
            'restriction' => $cm->uservisible || empty($cm->availableinfo)
                ? '' : availability_info::format_info($cm->availableinfo, $this->course),
        ];
    }

    /**
     * Adds parent and child ids used for keyboard navigation along edges.
     *
     * @param array $nodes Exported nodes keyed by section id, changed in place.
     * @param stdClass[] $edges Edges between listed nodes.
     */
    protected function add_relations(array &$nodes, array $edges): void {
        foreach ($nodes as $sectionid => $node) {
            $nodes[$sectionid]['parents'] = '';
            $nodes[$sectionid]['children'] = '';
        }
        foreach ($edges as $edge) {
            $from = (int) $edge->fromsectionid;
            $to = (int) $edge->tosectionid;
            $nodes[$from]['children'] = trim($nodes[$from]['children'] . ' ' . $to);
            $nodes[$to]['parents'] = trim($nodes[$to]['parents'] . ' ' . $from);
        }
    }

    /**
     * Adds the named prerequisites and the skills a node unlocks, shown in the drawer and on locked cards.
     *
     * @param array $nodes Exported nodes keyed by section id, changed in place.
     * @param stdClass[] $edges Edges between listed nodes.
     */
    protected function add_neighbours(array &$nodes, array $edges): void {
        foreach ($nodes as $sectionid => $node) {
            $nodes[$sectionid]['prerequisites'] = [];
            $nodes[$sectionid]['unlocks'] = [];
        }
        foreach ($edges as $edge) {
            $from = $nodes[(int) $edge->fromsectionid];
            $to = $nodes[(int) $edge->tosectionid];
            $nodes[$to['sectionid']]['prerequisites'][] = [
                'sectionid' => $from['sectionid'],
                'name' => $from['name'],
                'met' => $from['ismastered'],
                'optional' => $edge->edgetype === 'recommended',
            ];
            $nodes[$from['sectionid']]['unlocks'][] = ['sectionid' => $to['sectionid'], 'name' => $to['name']];
        }
        foreach ($nodes as $sectionid => $node) {
            $nodes[$sectionid]['hasprerequisites'] = !empty($node['prerequisites']);
            $nodes[$sectionid]['hasunlocks'] = !empty($node['unlocks']);
            $nodes[$sectionid]['unlocknames'] = implode(', ', array_column($node['unlocks'], 'name'));
            $nodes[$sectionid]['requiresnames'] = implode(', ', array_column($node['missing'], 'name'));
        }
    }

    /**
     * Canvas size that holds every node.
     *
     * @param array $nodes Exported nodes.
     * @return int[] Width and height in pixels.
     */
    protected function extent(array $nodes): array {
        $width = 2 * layout_engine::MARGIN + self::NODE_WIDTH;
        $height = 2 * layout_engine::MARGIN + self::NODE_HEIGHT;
        foreach ($nodes as $node) {
            $width = max($width, $node['x'] + self::NODE_WIDTH + layout_engine::MARGIN);
            $height = max($height, $node['y'] + self::NODE_HEIGHT + layout_engine::MARGIN);
        }
        return [$width, $height];
    }

    /**
     * Edges with their drawn paths.
     *
     * @param array $nodes Exported nodes keyed by section id.
     * @param stdClass[] $edges Edges between listed nodes.
     * @return array
     */
    protected function export_edges(array $nodes, array $edges): array {
        $result = [];
        foreach ($edges as $edge) {
            $from = $nodes[(int) $edge->fromsectionid];
            $to = $nodes[(int) $edge->tosectionid];
            $result[] = [
                'from' => $from['sectionid'],
                'to' => $to['sectionid'],
                'type' => (string) $edge->edgetype,
                'sync' => (int) (bool) $edge->syncavailability,
                'path' => self::edge_path($from['x'], $from['y'], $to['x'], $to['y']),
                'labelx' => self::edge_midpoint($from['x'], $from['y'], $to['x'], $to['y'])[0],
                'labely' => self::edge_midpoint($from['x'], $from['y'], $to['x'], $to['y'])[1],
                'typelabel' => get_string('edgeshort_' . $edge->edgetype, 'format_skilltree'),
                'isrecommended' => $edge->edgetype === 'recommended',
                'ismet' => $from['ismastered'],
                'label' => get_string('edgelabel', 'format_skilltree', [
                    'from' => $from['name'],
                    'to' => $to['name'],
                    'type' => get_string('edgetype_' . $edge->edgetype, 'format_skilltree'),
                ]),
            ];
        }
        return $result;
    }

    /**
     * Link to the learner progress overview, for users who may see it.
     *
     * @return string|null
     */
    protected function progress_url(): ?string {
        $context = context_course::instance($this->course->id);
        if (!has_capability('format/skilltree:viewprogress', $context)) {
            return null;
        }
        return (new \moodle_url('/course/format/skilltree/progress.php', ['id' => $this->course->id]))->out(false);
    }

    /**
     * Address of the template library, for users who may apply templates.
     *
     * @return string|null
     */
    protected function templates_url(): ?string {
        $context = context_course::instance($this->course->id);
        if (!has_capability('format/skilltree:managegraph', $context)) {
            return null;
        }
        return (new \moodle_url('/course/format/skilltree/templates.php', ['id' => $this->course->id]))->out(false);
    }

    /**
     * SVG path of an edge between two node cards, given by their top left corners.
     *
     * The path leaves the side of the source card that faces the target and enters the facing side of the target.
     * The editor script draws edges with the same formula.
     *
     * @param int $ax Left of the source card.
     * @param int $ay Top of the source card.
     * @param int $bx Left of the target card.
     * @param int $by Top of the target card.
     * @return string
     */
    public static function edge_path(int $ax, int $ay, int $bx, int $by): string {
        return vsprintf('M%d %d C%d %d %d %d %d %d', self::edge_points($ax, $ay, $bx, $by));
    }

    /**
     * Middle of an edge, where the editor shows the link type.
     *
     * @param int $ax Left of the source card.
     * @param int $ay Top of the source card.
     * @param int $bx Left of the target card.
     * @param int $by Top of the target card.
     * @return int[] x and y.
     */
    public static function edge_midpoint(int $ax, int $ay, int $bx, int $by): array {
        $p = self::edge_points($ax, $ay, $bx, $by);
        return [
            (int) round(($p[0] + 3 * $p[2] + 3 * $p[4] + $p[6]) / 8),
            (int) round(($p[1] + 3 * $p[3] + 3 * $p[5] + $p[7]) / 8),
        ];
    }

    /**
     * Control points of the cubic Bezier curve of an edge.
     *
     * The curve leaves the side of the source card that faces the target and enters the facing side of the target.
     * The viewer script draws edges with the same formula.
     *
     * @param int $ax Left of the source card.
     * @param int $ay Top of the source card.
     * @param int $bx Left of the target card.
     * @param int $by Top of the target card.
     * @return int[] Start, two control points and end, as x, y pairs.
     */
    protected static function edge_points(int $ax, int $ay, int $bx, int $by): array {
        $w = self::NODE_WIDTH;
        $h = self::NODE_HEIGHT;
        $dx = ($bx + $w / 2) - ($ax + $w / 2);
        $dy = ($by + $h / 2) - ($ay + $h / 2);
        if (abs($dx) >= abs($dy)) {
            $sign = $dx >= 0 ? 1 : -1;
            $sx = $sign > 0 ? $ax + $w : $ax;
            $sy = $ay + $h / 2;
            $tx = $sign > 0 ? $bx : $bx + $w;
            $ty = $by + $h / 2;
            $bend = $sign * max(40, abs($tx - $sx) / 2);
            $points = [$sx, $sy, $sx + $bend, $sy, $tx - $bend, $ty, $tx, $ty];
        } else {
            $sign = $dy >= 0 ? 1 : -1;
            $sx = $ax + $w / 2;
            $sy = $sign > 0 ? $ay + $h : $ay;
            $tx = $bx + $w / 2;
            $ty = $sign > 0 ? $by : $by + $h;
            $bend = $sign * max(40, abs($ty - $sy) / 2);
            $points = [$sx, $sy, $sx, $sy + $bend, $tx, $ty - $bend, $tx, $ty];
        }
        return array_map(fn($value): int => (int) round($value), $points);
    }

    /**
     * Scaled node boxes for the mini-map.
     *
     * @param array $nodes Exported nodes.
     * @param int $width Canvas width.
     * @param int $height Canvas height.
     * @return array
     */
    protected function minimap(array $nodes, int $width, int $height): array {
        $scale = self::MINIMAP_WIDTH / $width;
        $boxes = [];
        foreach ($nodes as $node) {
            $boxes[] = [
                'x' => (int) round($node['x'] * $scale),
                'y' => (int) round($node['y'] * $scale),
                'w' => max(2, (int) round(self::NODE_WIDTH * $scale)),
                'h' => max(2, (int) round(self::NODE_HEIGHT * $scale)),
                'state' => $node['state'],
            ];
        }
        return [
            'width' => self::MINIMAP_WIDTH,
            'height' => max(24, (int) round($height * $scale)),
            'boxes' => $boxes,
        ];
    }

    /**
     * Totals for the status strip.
     *
     * @param array $nodes Exported nodes.
     * @return array
     */
    protected function summary(array $nodes): array {
        $mastered = count(array_filter($nodes, fn(array $node): bool => $node['ismastered']));
        $total = count($nodes);
        return [
            'mastered' => $mastered,
            'total' => $total,
            'percent' => $total ? (int) floor(100 * $mastered / $total) : 0,
            'xp' => array_sum(array_column($nodes, 'xp')),
            'xptotal' => array_sum(array_column($nodes, 'xppoints')),
            'tiers' => $this->tiers($nodes),
            'hastiers' => count(array_unique(array_column($nodes, 'tier'))) > 1,
        ];
    }

    /**
     * Tier achievements: a tier is earned when every skill of the tier is mastered.
     *
     * @param array $nodes Exported nodes.
     * @return array[] One entry per tier used on the map, in tier order.
     */
    protected function tiers(array $nodes): array {
        $result = [];
        foreach (manager::TIERS as $tier) {
            $members = array_filter($nodes, fn(array $node): bool => $node['tier'] === $tier && !$node['hidden']);
            if (!$members) {
                continue;
            }
            $mastered = count(array_filter($members, fn(array $node): bool => $node['ismastered']));
            $label = get_string('tier_' . $tier, 'format_skilltree');
            $result[] = [
                'tier' => $tier,
                'label' => $label,
                'icon' => self::TIER_ICONS[$tier],
                'earned' => $mastered === count($members),
                'description' => get_string('tierprogress', 'format_skilltree', (object) [
                    'tier' => $label,
                    'done' => $mastered,
                    'total' => count($members),
                ]),
            ];
        }
        return $result;
    }

    /**
     * The skill to suggest next: the first one in progress, else the first available one, in topological order.
     *
     * @param array $nodes Exported nodes in topological order.
     * @return array|null
     */
    protected function next_node(array $nodes): ?array {
        foreach ([progress::STATE_IN_PROGRESS, progress::STATE_AVAILABLE] as $state) {
            foreach ($nodes as $node) {
                if ($node['state'] === $state) {
                    return ['sectionid' => $node['sectionid'], 'name' => $node['name'], 'url' => $node['url']];
                }
            }
        }
        return null;
    }

    /**
     * Linter issues with section names.
     *
     * @param int[] $ids Listed section ids.
     * @param stdClass[] $edges Edges between listed nodes.
     * @param array $nodes Exported nodes keyed by section id.
     * @return array
     */
    protected function export_issues(array $ids, array $edges, array $nodes): array {
        $issues = [];
        foreach (layout_engine::lint($ids, manager::links($edges)) as $issue) {
            $names = array_map(fn(int $id): string => $nodes[$id]['name'] ?? (string) $id, $issue['ids']);
            $issues[] = [
                'type' => $issue['type'],
                'blocking' => $issue['blocking'],
                'message' => get_string('lint_' . $issue['type'], 'format_skilltree', implode(', ', $names)),
            ];
        }
        return $issues;
    }

    /**
     * Choices for the editor inspector.
     *
     * @param array $options Course format options.
     * @return array
     */
    protected function editor_options(array $options): array {
        $tiers = [];
        foreach (manager::TIERS as $tier) {
            $tiers[] = ['value' => $tier, 'label' => get_string('tier_' . $tier, 'format_skilltree')];
        }
        $modes = [];
        foreach (\format_skilltree::get_tree_mode_options() as $value => $label) {
            $modes[] = ['value' => $value, 'label' => $label, 'selected' => $value === $options['treemode']];
        }
        $edgetypes = [];
        foreach (manager::EDGE_TYPES as $type) {
            $edgetypes[] = ['value' => $type, 'label' => get_string('edgetype_' . $type, 'format_skilltree')];
        }
        return [
            'tiers' => $tiers,
            'icons' => array_map(fn(string $icon): array => [
                'value' => $icon,
                'label' => ucfirst(str_replace('-', ' ', substr($icon, 3))),
            ], self::ICONS),
            'colours' => array_map(fn(string $name, string $hex): array => [
                'value' => $hex,
                'label' => get_string('colour_' . $name, 'format_skilltree'),
            ], array_keys(self::COLOURS), self::COLOURS),
            'modes' => $modes,
            'edgetypes' => $edgetypes,
            'syncdefault' => !empty($options['syncavailability']),
        ];
    }
}
