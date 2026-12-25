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
 * Template library of a skill tree course.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\output;

use context_course;
use context_system;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use core_user;
use format_skilltree\manager;
use format_skilltree\templates;
use moodle_url;
use stdClass;

/**
 * Lists the saved templates with a preview of each map, and offers to save the current map.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_library implements renderable, templatable {
    /** @var int Width of a skill card on the map, in map units. */
    protected const CARD_WIDTH = 200;

    /** @var int Height of a skill card on the map, in map units. */
    protected const CARD_HEIGHT = 104;

    /** @var stdClass Course record. */
    protected stdClass $course;

    /**
     * Constructor.
     *
     * @param stdClass $course Course record.
     */
    public function __construct(stdClass $course) {
        $this->course = $course;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $context = context_course::instance($this->course->id);
        $baseurl = new moodle_url('/course/format/skilltree/templates.php', ['id' => $this->course->id]);
        $canapply = has_capability('format/skilltree:managegraph', $context);
        $currentskills = count(templates::build_data((int) $this->course->id)['skills']);
        $items = [];
        foreach (templates::get_all() as $template) {
            $item = $this->export_template($template);
            $item['canapply'] = $canapply;
            $item['candelete'] = templates::can_delete($template, $context, (int) $USER->id);
            $item['applyurl'] = (new moodle_url($baseurl, ['action' => 'apply', 'template' => $template->id]))->out(false);
            $item['deleteurl'] = (new moodle_url($baseurl, ['action' => 'delete', 'template' => $template->id]))->out(false);
            $item['exporturl'] = (new moodle_url($baseurl, ['action' => 'export', 'template' => $template->id]))->out(false);
            $items[] = $item;
        }
        return [
            'courseid' => (int) $this->course->id,
            'actionurl' => $baseurl->out(false),
            'courseurl' => (new moodle_url('/course/view.php', ['id' => $this->course->id]))->out(false),
            'sesskey' => sesskey(),
            'cansave' => has_capability('format/skilltree:savetemplate', $context),
            'currentskills' => $currentskills,
            'hascurrentskills' => $currentskills > 0,
            'maxname' => templates::MAX_NAME,
            'maxdescription' => templates::MAX_DESCRIPTION,
            'templates' => $items,
            'hastemplates' => !empty($items),
            'count' => count($items),
        ];
    }

    /**
     * Card data of one template.
     *
     * @param stdClass $template Template record.
     * @return array
     */
    protected function export_template(stdClass $template): array {
        $data = templates::decode($template);
        $tiers = [];
        foreach ($data['skills'] as $skill) {
            $tier = in_array($skill['nodetier'] ?? '', manager::TIERS, true) ? $skill['nodetier'] : 'core';
            $tiers[$tier] = ($tiers[$tier] ?? 0) + 1;
        }
        $tierlist = [];
        foreach (manager::TIERS as $tier) {
            if (!empty($tiers[$tier])) {
                $tierlist[] = [
                    'tier' => $tier,
                    'label' => get_string('tier_' . $tier, 'format_skilltree'),
                    'count' => $tiers[$tier],
                ];
            }
        }
        $author = $template->userid ? core_user::get_user((int) $template->userid) : null;
        $modes = \format_skilltree::get_tree_mode_options();
        $options = ['context' => context_system::instance(), 'escape' => false];
        $created = userdate((int) $template->timecreated, get_string('strftimedatefullshort', 'core_langconfig'));
        return [
            'id' => (int) $template->id,
            'name' => format_string($template->name, true, $options),
            'description' => format_string((string) $template->description, true, $options),
            'hasdescription' => trim((string) $template->description) !== '',
            'skillcount' => count($data['skills']),
            'linkcount' => count($data['links']),
            'treemode' => $modes[$data['treemode']] ?? '',
            'summary' => get_string('templatesummary', 'format_skilltree', (object) [
                'skills' => count($data['skills']),
                'links' => count($data['links']),
            ]),
            'byline' => $author && !$author->deleted
                ? get_string('templateby', 'format_skilltree', (object) ['author' => fullname($author), 'date' => $created])
                : $created,
            'tiers' => $tierlist,
            'preview' => self::preview($data),
        ];
    }

    /**
     * Small SVG preview of a template map: one rounded box per skill and a line per link.
     *
     * @param array $data Decoded template data.
     * @return array Viewbox, nodes and edges in map units.
     */
    public static function preview(array $data): array {
        if (!$data['skills']) {
            return ['viewbox' => '0 0 400 200', 'nodes' => [], 'edges' => []];
        }
        $xs = array_map(fn(array $skill): int => (int) ($skill['posx'] ?? 0), $data['skills']);
        $ys = array_map(fn(array $skill): int => (int) ($skill['posy'] ?? 0), $data['skills']);
        $pad = 40;
        $minx = min($xs) - $pad;
        $miny = min($ys) - $pad;
        $width = max($xs) - min($xs) + self::CARD_WIDTH + 2 * $pad;
        $height = max($ys) - min($ys) + self::CARD_HEIGHT + 2 * $pad;
        $nodes = [];
        foreach ($data['skills'] as $i => $skill) {
            $tier = in_array($skill['nodetier'] ?? '', manager::TIERS, true) ? $skill['nodetier'] : 'core';
            $nodes[] = [
                'x' => $xs[$i] - $minx,
                'y' => $ys[$i] - $miny,
                'width' => self::CARD_WIDTH,
                'height' => self::CARD_HEIGHT,
                'tier' => $tier,
            ];
        }
        $edges = [];
        foreach ($data['links'] as $link) {
            $from = $nodes[$link['from']];
            $to = $nodes[$link['to']];
            $edges[] = [
                'x1' => $from['x'] + intdiv(self::CARD_WIDTH, 2),
                'y1' => $from['y'] + intdiv(self::CARD_HEIGHT, 2),
                'x2' => $to['x'] + intdiv(self::CARD_WIDTH, 2),
                'y2' => $to['y'] + intdiv(self::CARD_HEIGHT, 2),
                'recommended' => ($link['edgetype'] ?? '') === 'recommended',
            ];
        }
        return ['viewbox' => "0 0 {$width} {$height}", 'nodes' => $nodes, 'edges' => $edges];
    }
}
