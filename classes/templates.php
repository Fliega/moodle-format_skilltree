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
 * Skill map templates: save the map of a course and start other courses from it.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use context;
use context_course;
use context_system;
use format_skilltree\event\template_applied;
use format_skilltree\event\template_created;
use format_skilltree\event\template_deleted;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/format/skilltree/lib.php');

/**
 * Site-wide library of skill maps.
 *
 * A template holds the skills of a course in course order, with their name, position, tier, icon,
 * colour, XP and mastery rule, plus the links between them and the map layout. Applying a template
 * maps its skills onto the first sections of a course, creating sections when needed, fills section
 * names that are still empty and replaces the links of the map. Activities are never copied.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class templates {
    /** @var string Table holding the templates. */
    public const TABLE = 'format_skilltree_templates';

    /** @var int Highest number of skills in a template. */
    public const MAX_SKILLS = 200;

    /** @var int Longest template name. */
    public const MAX_NAME = 255;

    /** @var int Longest template description. */
    public const MAX_DESCRIPTION = 1000;

    /** @var int Version of the stored data format. */
    public const DATA_VERSION = 1;

    /**
     * Regular sections of a course from number 1 on, in course order: no hub and no delegated sections.
     *
     * @param int $courseid Course id.
     * @return stdClass[] Section records with id, section and name.
     */
    public static function regular_sections(int $courseid): array {
        global $DB;
        return array_values($DB->get_records_select(
            'course_sections',
            'course = ? AND section > 0 AND component IS NULL',
            [$courseid],
            'section',
            'id, section, name'
        ));
    }

    /**
     * Builds the template data of a course map.
     *
     * @param int $courseid Course id.
     * @return array Data with version, treemode, skills and links.
     */
    public static function build_data(int $courseid): array {
        manager::ensure_nodes($courseid);
        $graph = manager::get_graph($courseid);
        $index = [];
        $skills = [];
        foreach (self::regular_sections($courseid) as $section) {
            $node = $graph['nodes'][(int) $section->id] ?? null;
            if (!$node || count($skills) >= self::MAX_SKILLS) {
                continue;
            }
            $index[(int) $section->id] = count($skills);
            $skills[] = [
                'name' => (string) $section->name,
                'posx' => (int) $node->posx,
                'posy' => (int) $node->posy,
                'nodetier' => (string) $node->nodetier,
                'icon' => (string) ($node->icon ?? ''),
                'colorhex' => (string) ($node->colorhex ?? ''),
                'xppoints' => (int) $node->xppoints,
                'masteryrule' => $node->masteryrule ? json_decode($node->masteryrule, true) : null,
            ];
        }
        $links = [];
        foreach ($graph['edges'] as $edge) {
            $from = $index[(int) $edge->fromsectionid] ?? null;
            $to = $index[(int) $edge->tosectionid] ?? null;
            if ($from === null || $to === null) {
                continue;
            }
            $links[] = [
                'from' => $from,
                'to' => $to,
                'edgetype' => (string) $edge->edgetype,
                'syncavailability' => (int) $edge->syncavailability,
            ];
        }
        return [
            'version' => self::DATA_VERSION,
            'treemode' => manager::tree_mode($courseid),
            'skills' => $skills,
            'links' => $links,
        ];
    }

    /**
     * Saves the map of a course as a new template.
     *
     * @param int $courseid Course the map is taken from.
     * @param string $name Template name.
     * @param string $description Short description, may be empty.
     * @param int $userid User saving the template.
     * @return int Template id.
     * @throws moodle_exception When the name is empty or the map has no skills.
     */
    public static function save(int $courseid, string $name, string $description, int $userid): int {
        global $DB;
        $name = \core_text::substr(trim(clean_param($name, PARAM_TEXT)), 0, self::MAX_NAME);
        $description = \core_text::substr(trim(clean_param($description, PARAM_TEXT)), 0, self::MAX_DESCRIPTION);
        if ($name === '') {
            throw new moodle_exception('templatenamerequired', 'format_skilltree');
        }
        $data = self::build_data($courseid);
        if (!$data['skills']) {
            throw new moodle_exception('templatenoskills', 'format_skilltree');
        }
        $now = time();
        $id = (int) $DB->insert_record(self::TABLE, (object) [
            'name' => $name,
            'description' => $description,
            'treemode' => $data['treemode'],
            'skillcount' => count($data['skills']),
            'data' => json_encode($data),
            'courseid' => $courseid,
            'userid' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        template_created::create([
            'context' => context_course::instance($courseid),
            'objectid' => $id,
            'other' => ['skills' => count($data['skills'])],
        ])->trigger();
        return $id;
    }

    /**
     * All templates, newest first.
     *
     * @return stdClass[]
     */
    public static function get_all(): array {
        global $DB;
        return $DB->get_records(self::TABLE, null, 'timecreated DESC, id DESC');
    }

    /**
     * Template names for a select field, newest first.
     *
     * @return array<int, string>
     */
    public static function choices(): array {
        $choices = [];
        foreach (self::get_all() as $template) {
            $choices[(int) $template->id] = format_string($template->name, true, ['context' => context_system::instance()]);
        }
        return $choices;
    }

    /**
     * Decodes and validates the stored data of a template.
     *
     * @param stdClass $template Template record.
     * @return array Data with treemode, skills and links; invalid entries are dropped.
     */
    public static function decode(stdClass $template): array {
        $data = json_decode((string) $template->data, true);
        $data = is_array($data) ? $data : [];
        $skills = array_values(array_filter(
            array_slice((array) ($data['skills'] ?? []), 0, self::MAX_SKILLS),
            'is_array'
        ));
        $links = [];
        foreach ((array) ($data['links'] ?? []) as $link) {
            $from = (int) ($link['from'] ?? -1);
            $to = (int) ($link['to'] ?? -1);
            if (isset($skills[$from], $skills[$to]) && $from !== $to) {
                $links[] = ['from' => $from, 'to' => $to] + (array) $link;
            }
        }
        $modes = array_keys(\format_skilltree::get_tree_mode_options());
        $treemode = in_array($data['treemode'] ?? '', $modes, true) ? $data['treemode'] : \format_skilltree::TREEMODE_DAG;
        return ['treemode' => $treemode, 'skills' => $skills, 'links' => $links];
    }

    /**
     * Applies a template to a course.
     *
     * @param int $courseid Course id.
     * @param int $templateid Template id.
     * @return int Number of skills placed.
     * @throws moodle_exception When the template does not exist.
     */
    public static function apply(int $courseid, int $templateid): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $template = $DB->get_record(self::TABLE, ['id' => $templateid]);
        if (!$template) {
            throw new moodle_exception('templatenotfound', 'format_skilltree');
        }
        $data = self::decode($template);
        $sections = self::prepare_sections($courseid, count($data['skills']));

        $nodes = [];
        $sectionids = [];
        foreach ($data['skills'] as $i => $skill) {
            $section = $sections[$i];
            $sectionids[$i] = (int) $section->id;
            $name = \core_text::substr(trim(clean_param((string) ($skill['name'] ?? ''), PARAM_TEXT)), 0, 255);
            if ($name !== '' && (string) $section->name === '') {
                $DB->set_field('course_sections', 'name', $name, ['id' => $section->id]);
            }
            $nodes[] = ['sectionid' => $sectionids[$i]] + array_intersect_key($skill, array_flip([
                'posx', 'posy', 'nodetier', 'icon', 'colorhex', 'xppoints', 'masteryrule',
            ]));
        }
        $edges = [];
        foreach ($data['links'] as $link) {
            $edges[] = [
                'fromsectionid' => $sectionids[$link['from']],
                'tosectionid' => $sectionids[$link['to']],
                'edgetype' => (string) ($link['edgetype'] ?? 'and'),
                'syncavailability' => (int) ($link['syncavailability'] ?? 1),
            ];
        }
        rebuild_course_cache($courseid, true);
        course_get_format($courseid)->update_course_format_options(['treemode' => $data['treemode']]);
        manager::save_graph($courseid, $nodes, $edges, 'template');

        template_applied::create([
            'context' => context_course::instance($courseid),
            'objectid' => (int) $template->id,
            'other' => ['skills' => count($nodes)],
        ])->trigger();
        return count($nodes);
    }

    /**
     * Makes sure a course has enough regular sections for the skills of a template.
     *
     * @param int $courseid Course id.
     * @param int $count Number of skills.
     * @return stdClass[] The first regular sections, at least $count of them.
     */
    protected static function prepare_sections(int $courseid, int $count): array {
        course_create_sections_if_missing($courseid, 0);
        $sections = self::regular_sections($courseid);
        while (count($sections) < $count) {
            course_create_section($courseid);
            $sections = self::regular_sections($courseid);
        }
        return $sections;
    }

    /**
     * Whether a user may delete a template.
     *
     * @param stdClass $template Template record.
     * @param context $context Course context the request comes from.
     * @param int $userid User id.
     * @return bool
     */
    public static function can_delete(stdClass $template, context $context, int $userid): bool {
        if (has_capability('format/skilltree:managetemplates', context_system::instance(), $userid)) {
            return true;
        }
        return (int) $template->userid === $userid && has_capability('format/skilltree:savetemplate', $context, $userid);
    }

    /**
     * Deletes a template.
     *
     * @param int $templateid Template id.
     * @param int $courseid Course the request comes from, for the event.
     */
    public static function delete(int $templateid, int $courseid): void {
        global $DB;
        $template = $DB->get_record(self::TABLE, ['id' => $templateid]);
        if (!$template) {
            return;
        }
        $DB->delete_records(self::TABLE, ['id' => $templateid]);
        template_deleted::create([
            'context' => context_course::instance($courseid),
            'objectid' => $templateid,
            'other' => ['skills' => (int) $template->skillcount],
        ])->trigger();
    }
}
