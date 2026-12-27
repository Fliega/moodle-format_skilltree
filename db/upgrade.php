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
 * Upgrade steps for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs the upgrade steps.
 *
 * @param int $oldversion Version installed before the upgrade.
 * @return bool
 */
function xmldb_format_skilltree_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121900) {
        $table = new xmldb_table('format_skilltree_awards');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('tier', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeawarded', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('courseusertier', XMLDB_INDEX_UNIQUE, ['courseid', 'userid', 'tier']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121900, 'format', 'skilltree');
    }

    if ($oldversion < 2026121901) {
        $table = new xmldb_table('format_skilltree_progress');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('state', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('done', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('total', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('xp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('sectionid', XMLDB_KEY_FOREIGN, ['sectionid'], 'course_sections', ['id']);
        $table->add_index('courseuser', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'userid']);
        $table->add_index('sectionuser', XMLDB_INDEX_UNIQUE, ['sectionid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        // Fill the new table in the background for every course that uses the format.
        $courseids = $DB->get_fieldset_select('course', 'id', 'format = ?', ['skilltree']);
        foreach ($courseids as $courseid) {
            \format_skilltree\progress_store::queue_course_refresh((int) $courseid);
        }
        upgrade_plugin_savepoint(true, 2026121901, 'format', 'skilltree');
    }

    if ($oldversion < 2026121902) {
        $table = new xmldb_table('format_skilltree_templates');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('treemode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'dag');
        $table->add_field('skillcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('data', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121902, 'format', 'skilltree');
    }

    if ($oldversion < 2026121903) {
        // Darken the accent colours that did not reach 4.5:1 contrast with white node titles.
        $colours = ['#16a34a' => '#15803d', '#d97706' => '#b45309', '#0d9488' => '#0f766e'];
        $courseids = [];
        foreach ($colours as $old => $new) {
            $ids = $DB->get_fieldset_select('format_skilltree_nodes', 'DISTINCT courseid', 'colorhex = ?', [$old]);
            $courseids = array_merge($courseids, $ids);
            $DB->set_field('format_skilltree_nodes', 'colorhex', $new, ['colorhex' => $old]);
        }
        foreach (array_unique($courseids) as $courseid) {
            \format_skilltree\manager::purge_cache((int) $courseid);
        }
        upgrade_plugin_savepoint(true, 2026121903, 'format', 'skilltree');
    }

    if ($oldversion < 2026122600) {
        $table = new xmldb_table('format_skilltree_nodes');
        $fields = [
            new xmldb_field('issidequest', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'masteryrule'),
            new xmldb_field('testoutcmid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'issidequest'),
            new xmldb_field('testoutmingrade', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null, 'testoutcmid'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('format_skilltree_xpimport');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('xp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('courseuser', XMLDB_INDEX_UNIQUE, ['courseid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        // Skills mastered by grade are now locked by grade as well; the background task rewrites their restrictions.
        foreach ($DB->get_fieldset_select('course', 'id', 'format = ?', ['skilltree']) as $courseid) {
            \format_skilltree\manager::purge_cache((int) $courseid);
            \format_skilltree\progress_store::queue_course_refresh((int) $courseid);
        }
        upgrade_plugin_savepoint(true, 2026122600, 'format', 'skilltree');
    }

    if ($oldversion < 2026122701) {
        $table = new xmldb_table('format_skilltree_nodes');
        $fields = [
            new xmldb_field('syncblock', XMLDB_TYPE_TEXT, null, null, null, null, null, 'testoutmingrade'),
            new xmldb_field('countsubsections', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'syncblock'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // Rows of deleted courses and sections.
        foreach (['nodes', 'edges', 'progress', 'awards', 'xpimport'] as $name) {
            $name = 'format_skilltree_' . $name;
            $DB->delete_records_select($name, "NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = {{$name}}.courseid)");
        }
        \format_skilltree\manager::delete_orphans();
        // The restrictions written so far are kept with the skills as well, see availability_sync::store_block().
        $blocks = $DB->get_recordset_select(
            'course_format_options',
            'format = :format AND name = :name AND sectionid <> 0 AND '
                . $DB->sql_isnotempty('course_format_options', 'value', true, true),
            ['format' => 'skilltree', 'name' => 'skilltreesync'],
            '',
            'id, sectionid, value'
        );
        foreach ($blocks as $block) {
            $DB->set_field('format_skilltree_nodes', 'syncblock', $block->value, ['sectionid' => $block->sectionid]);
        }
        $blocks->close();
        // Activities in subsections have not counted so far. Courses that have some keep it like that, so nobody loses a skill.
        $without = \format_skilltree\manager::courses_with_subsections();
        foreach ($DB->get_fieldset_select('course', 'id', 'format = ?', ['skilltree']) as $courseid) {
            $option = ['courseid' => $courseid, 'format' => 'skilltree', 'sectionid' => 0, 'name' => 'countsubsections'];
            if (!$DB->record_exists('course_format_options', $option)) {
                $value = (int) !in_array((int) $courseid, $without, true);
                $DB->insert_record('course_format_options', $option + ['value' => $value]);
                $DB->set_field('format_skilltree_nodes', 'countsubsections', $value, ['courseid' => $courseid]);
            }
            // Hidden activities do not count any more; the background task measures the learners again.
            \format_skilltree\manager::purge_cache((int) $courseid);
            \format_skilltree\progress_store::queue_course_refresh((int) $courseid);
        }
        upgrade_plugin_savepoint(true, 2026122701, 'format', 'skilltree');
    }

    return true;
}
