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
 * Restore support for the Skill tree course format.
 *
 * @package    format_skilltree
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_skilltree\graph\availability_sync;
use format_skilltree\graph\layout_engine;
use format_skilltree\manager;
use format_skilltree\xp_import;

/**
 * Restores the nodes and links written by backup_format_skilltree_plugin.
 *
 * Links point at sections that may not exist yet while the course is being restored, so they are
 * parked in the backup ids table and written in after_restore_course(), when every section has its
 * new id. The copies of the synced restriction blocks kept in section options are remapped to the
 * restored activities there too, so later syncs still recognise the block in the restrictions.
 *
 * @package    format_skilltree
 * @category   backup
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_format_skilltree_plugin extends restore_format_plugin {
    /** @var string Backup ids item name for parked links. */
    public const EDGE_ITEM = 'format_skilltree_edge';

    /** @var string Backup ids item name for parked test-out activities. */
    public const TESTOUT_ITEM = 'format_skilltree_testout';

    /** @var string[]|null Badges linked before, by option name, if the person may not link others. */
    private ?array $linkedbadges = null;

    /**
     * Course level paths. Also notes the linked badges, because Moodle writes the settings of the format without asking it.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        global $DB;
        $courseid = (int) $this->task->get_courseid();
        if (!\format_skilltree\awards::can_link_badges($courseid, (int) $this->task->get_userid())) {
            $where = ['courseid' => $courseid, 'format' => 'skilltree', 'sectionid' => 0];
            $this->linkedbadges = $DB->get_records_menu('course_format_options', $where, '', 'name, value');
        }
        return [
            new restore_path_element($this->get_namefor('edge'), $this->get_pathfor('/skilltree_edges/skilltree_edge')),
            new restore_path_element($this->get_namefor('point'), $this->get_pathfor('/skilltree_points/skilltree_point')),
        ];
    }

    /**
     * Section level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_section_plugin_structure() {
        return [
            new restore_path_element($this->get_namefor('node'), $this->get_pathfor('/skilltree_node')),
        ];
    }

    /**
     * Restores the node of the section being restored, replacing one that already exists.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_skilltree_node($data) {
        global $DB;
        $data = (object) $data;
        $sectionid = (int) $this->task->get_sectionid();
        $record = (object) [
            'courseid' => (int) $this->task->get_courseid(),
            'sectionid' => $sectionid,
            'posx' => (int) $data->posx,
            'posy' => (int) $data->posy,
            'nodetier' => in_array($data->nodetier, manager::TIERS, true) ? $data->nodetier : 'core',
            'icon' => $data->icon === null || $data->icon === '' ? null : clean_param($data->icon, PARAM_ALPHANUMEXT),
            'colorhex' => preg_match('/^#[0-9a-f]{6}$/', (string) $data->colorhex) ? $data->colorhex : null,
            'xppoints' => (int) $data->xppoints,
            'masteryrule' => manager::clean_rule($data->masteryrule),
            'issidequest' => empty($data->issidequest) ? 0 : 1,
            'testoutcmid' => null,
            'testoutmingrade' => null,
            'countsubsections' => empty($data->countsubsections) ? 0 : 1,
            'timecreated' => (int) $data->timecreated,
            'timemodified' => (int) $data->timemodified,
        ];
        $existing = $DB->get_field('format_skilltree_nodes', 'id', ['sectionid' => $sectionid]);
        if ($existing) {
            $record->id = $existing;
            $DB->update_record('format_skilltree_nodes', $record);
        } else {
            $DB->insert_record('format_skilltree_nodes', $record);
        }
        if (!empty($data->testoutcmid)) {
            // Activities are restored after their section.
            restore_dbops::set_backup_ids_record($this->get_restoreid(), self::TESTOUT_ITEM, $sectionid, 0, null, (object) [
                'cmid' => (int) $data->testoutcmid,
                'min' => $data->testoutmingrade ?? null,
            ]);
        }
    }

    /**
     * Restores the points a learner earned before the course became a skill tree.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_skilltree_point($data) {
        global $DB;
        $data = (object) $data;
        $record = ['courseid' => (int) $this->task->get_courseid(), 'userid' => (int) $this->get_mappingid('user', $data->userid)];
        if ($record['userid'] && !$DB->record_exists(xp_import::TABLE, $record)) {
            $DB->insert_record(xp_import::TABLE, (object) ($record + [
                'xp' => max(0, min(xp_import::MAX_XP, (int) $data->xp)),
                'timecreated' => (int) $data->timecreated,
            ]));
        }
    }

    /**
     * Parks one link until every section has been restored.
     *
     * @param array|stdClass $data Backup data.
     */
    public function process_format_skilltree_edge($data) {
        $data = (object) $data;
        restore_dbops::set_backup_ids_record($this->get_restoreid(), self::EDGE_ITEM, $data->id, 0, null, $data);
    }

    /**
     * Writes the parked links with the new section ids and remaps the stored restriction blocks.
     *
     * Moodle calls this for every restored course, whatever its format.
     */
    protected function after_restore_course() {
        $courseid = (int) $this->task->get_courseid();
        if (!manager::is_skilltree_course($courseid)) {
            return;
        }
        $this->restore_edges($courseid);
        $this->restore_testouts($courseid);
        $this->remap_sync_blocks($courseid);
        $this->clear_foreign_badges($courseid);
        $this->keep_old_subsections($courseid);
        manager::purge_cache($courseid);
        manager::ensure_nodes($courseid);
    }

    /**
     * Unlinks tier badges that do not belong to the restored course, and those that the person may not link.
     *
     * Course badges are restored after the course structure, so links to the badges of the original course
     * cannot be mapped; teachers link the restored badges again in the course settings.
     *
     * @param int $courseid Restored course id.
     */
    protected function clear_foreign_badges(int $courseid): void {
        global $DB;
        foreach (manager::TIERS as $tier) {
            $name = \format_skilltree\awards::badge_option($tier);
            $record = $DB->get_record('course_format_options', [
                'courseid' => $courseid,
                'format' => 'skilltree',
                'sectionid' => 0,
                'name' => $name,
            ]);
            $badgeid = $record ? (int) $record->value : 0;
            $allowed = $this->linkedbadges === null ? $badgeid : (int) ($this->linkedbadges[$name] ?? 0);
            if ($allowed && !$DB->record_exists('badge', ['id' => $allowed, 'courseid' => $courseid])) {
                $allowed = 0;
            }
            if ($record && $allowed !== $badgeid) {
                $DB->set_field('course_format_options', 'value', (string) $allowed, ['id' => $record->id]);
                \core_courseformat\base::reset_course_cache($courseid);
            }
        }
    }

    /**
     * Inserts the parked links whose sections were restored, skipping duplicates and loops.
     *
     * @param int $courseid Restored course id.
     */
    protected function restore_edges(int $courseid): void {
        global $DB;
        $itemids = $DB->get_fieldset_select(
            'backup_ids_temp',
            'itemid',
            'backupid = ? AND itemname = ?',
            [$this->get_restoreid(), self::EDGE_ITEM]
        );
        sort($itemids);
        $sectionids = array_map('intval', $DB->get_fieldset_select('course_sections', 'id', 'course = ?', [$courseid]));
        $links = manager::links(array_values($DB->get_records('format_skilltree_edges', ['courseid' => $courseid])));
        foreach ($itemids as $itemid) {
            $data = (object) restore_dbops::get_backup_ids_record($this->get_restoreid(), self::EDGE_ITEM, $itemid)->info;
            $from = (int) $this->get_mappingid('course_section', $data->fromsectionid);
            $to = (int) $this->get_mappingid('course_section', $data->tosectionid);
            $link = [$from, $to];
            if (!$from || !$to || $from === $to || in_array($link, $links, true)) {
                continue;
            }
            if (layout_engine::find_cycle($sectionids, array_merge($links, [$link])) !== null) {
                continue;
            }
            $links[] = $link;
            $DB->insert_record('format_skilltree_edges', (object) [
                'courseid' => $courseid,
                'fromsectionid' => $from,
                'tosectionid' => $to,
                'edgetype' => in_array($data->edgetype, manager::EDGE_TYPES, true) ? $data->edgetype : 'and',
                'syncavailability' => empty($data->syncavailability) ? 0 : 1,
                'timecreated' => (int) $data->timecreated,
                'timemodified' => (int) $data->timemodified,
            ]);
        }
    }

    /**
     * Links the parked test-out activities, leaving out those that were not restored into the section.
     *
     * @param int $courseid Restored course id.
     */
    protected function restore_testouts(int $courseid): void {
        global $DB;
        $sectionids = $DB->get_fieldset_select(
            'backup_ids_temp',
            'itemid',
            'backupid = ? AND itemname = ?',
            [$this->get_restoreid(), self::TESTOUT_ITEM]
        );
        foreach ($sectionids as $sectionid) {
            $data = (object) restore_dbops::get_backup_ids_record($this->get_restoreid(), self::TESTOUT_ITEM, $sectionid)->info;
            $cmid = (int) $this->get_mappingid('course_module', $data->cmid);
            $where = ['courseid' => $courseid, 'sectionid' => $sectionid];
            if (!$cmid || !$DB->record_exists('course_modules', ['id' => $cmid, 'section' => $sectionid])) {
                continue;
            }
            $min = max(0, min(100, (float) $data->min));
            $DB->set_field('format_skilltree_nodes', 'testoutcmid', $cmid, $where);
            $DB->set_field('format_skilltree_nodes', 'testoutmingrade', $min ?: null, $where);
        }
    }

    /**
     * Points the activity ids in the stored restriction blocks at the restored activities.
     *
     * @param int $courseid Restored course id.
     */
    protected function remap_sync_blocks(int $courseid): void {
        global $DB;
        $records = $DB->get_records('course_format_options', [
            'courseid' => $courseid,
            'format' => 'skilltree',
            'name' => availability_sync::OPTION,
        ]);
        foreach ($records as $record) {
            if ((string) $record->value === '' || !$record->sectionid) {
                continue;
            }
            $block = json_decode($record->value);
            if (!is_object($block)) {
                continue;
            }
            $value = json_encode($this->remap_node($block));
            if ($value !== $record->value) {
                $DB->set_field('course_format_options', 'value', $value, ['id' => $record->id]);
            }
            $DB->set_field('format_skilltree_nodes', 'syncblock', $value, ['sectionid' => $record->sectionid]);
        }
    }

    /**
     * Leaves activities in subsections out if the backup is from a version without this setting.
     *
     * The settings of an existing course stay as they are, unless the restore replaces them.
     *
     * @param int $courseid Course id.
     */
    protected function keep_old_subsections(int $courseid): void {
        global $DB;
        $isnew = $this->task->get_target() == backup::TARGET_NEW_COURSE;
        $replaced = $isnew || ($this->task->setting_exists('overwrite_conf') && $this->get_setting_value('overwrite_conf'));
        if ($replaced && manager::left_out_subsections($courseid)) {
            $where = ['courseid' => $courseid, 'format' => 'skilltree', 'sectionid' => 0, 'name' => 'countsubsections'];
            $DB->set_field('course_format_options', 'value', '0', $where);
            \core_courseformat\base::reset_course_cache($courseid);
        }
        manager::remember_subsections($courseid);
    }

    /**
     * Remaps completion and grade conditions in a tree, the same way core remaps section restrictions.
     *
     * @param stdClass $node Tree or condition.
     * @return stdClass
     */
    protected function remap_node(stdClass $node): stdClass {
        if (isset($node->c) && is_array($node->c)) {
            $node->c = array_map([$this, 'remap_node'], $node->c);
            return $node;
        }
        if (($node->type ?? '') === 'completion' && !empty($node->cm)) {
            $newcm = $this->get_mappingid('course_module', $node->cm);
            if ($newcm) {
                $node->cm = (int) $newcm;
            }
        }
        if (($node->type ?? '') === 'grade' && !empty($node->id)) {
            // Core writes 0 for a grade item that was not restored.
            $node->id = (int) $this->get_mappingid('grade_item', $node->id);
        }
        return $node;
    }
}
