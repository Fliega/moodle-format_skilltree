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
 * Privacy provider for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\privacy;

use context;
use context_course;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use format_skilltree\reportbuilder\local\entities\skill;

/**
 * Describes, exports and deletes the personal data the format keeps: the preferred view, earned tiers,
 * stored skill progress and the author of saved templates.
 *
 * Node and link records describe the course, not a person, so they hold no personal data.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string Name of the preferred view preference. */
    public const PREFERENCE_VIEW = 'format_skilltree_view';

    /** @var string[] Tables with personal data, each with courseid and userid fields. */
    protected const TABLES = ['format_skilltree_awards', 'format_skilltree_progress', 'format_skilltree_xpimport'];

    /**
     * Describes the stored personal data.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_user_preference(self::PREFERENCE_VIEW, 'privacy:metadata:preference:view');
        $collection->add_database_table('format_skilltree_awards', [
            'courseid' => 'privacy:metadata:awards:courseid',
            'userid' => 'privacy:metadata:awards:userid',
            'tier' => 'privacy:metadata:awards:tier',
            'timeawarded' => 'privacy:metadata:awards:timeawarded',
        ], 'privacy:metadata:awards');
        $collection->add_database_table('format_skilltree_progress', [
            'courseid' => 'privacy:metadata:progress:courseid',
            'userid' => 'privacy:metadata:progress:userid',
            'sectionid' => 'privacy:metadata:progress:sectionid',
            'state' => 'privacy:metadata:progress:state',
            'done' => 'privacy:metadata:progress:done',
            'total' => 'privacy:metadata:progress:total',
            'xp' => 'privacy:metadata:progress:xp',
            'timemodified' => 'privacy:metadata:progress:timemodified',
        ], 'privacy:metadata:progress');
        $collection->add_database_table('format_skilltree_templates', [
            'userid' => 'privacy:metadata:templates:userid',
            'name' => 'privacy:metadata:templates:name',
            'timecreated' => 'privacy:metadata:templates:timecreated',
        ], 'privacy:metadata:templates');
        $collection->add_database_table('format_skilltree_xpimport', [
            'courseid' => 'privacy:metadata:xpimport:courseid',
            'userid' => 'privacy:metadata:xpimport:userid',
            'xp' => 'privacy:metadata:xpimport:xp',
            'timecreated' => 'privacy:metadata:xpimport:timecreated',
        ], 'privacy:metadata:xpimport');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        return $collection;
    }

    /**
     * Exports the user's preferred view.
     *
     * @param int $userid User id.
     */
    public static function export_user_preferences(int $userid) {
        $view = get_user_preferences(self::PREFERENCE_VIEW, null, $userid);
        if ($view !== null) {
            $viewname = get_string('view_' . $view, 'format_skilltree');
            $description = get_string('privacy:preference:view', 'format_skilltree', $viewname);
            writer::export_user_preference('format_skilltree', self::PREFERENCE_VIEW, $view, $description);
        }
    }

    /**
     * Course contexts where the user has earned tiers or stored progress.
     *
     * @param int $userid User id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        foreach (self::TABLES as $table) {
            $sql = "SELECT ctx.id
                      FROM {{$table}} t
                      JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :contextlevel
                     WHERE t.userid = :userid";
            $contextlist->add_from_sql($sql, ['contextlevel' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        if ($DB->record_exists('format_skilltree_templates', ['userid' => $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with earned tiers or stored progress in a course context.
     *
     * @param userlist $userlist List to fill.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof context_system) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {format_skilltree_templates} WHERE userid > 0', []);
            return;
        }
        if (!$context instanceof context_course) {
            return;
        }
        foreach (self::TABLES as $table) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {{$table}} WHERE courseid = :courseid",
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Exports the earned tiers and skill progress of the user in the approved course contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_course) {
                self::export_awards($context, $userid);
                self::export_progress($context, $userid);
                self::export_points($context, $userid);
            } else if ($context instanceof context_system) {
                self::export_templates($context, $userid);
            }
        }
    }

    /**
     * Exports the earned tiers of the user in one course.
     *
     * @param context_course $context Course context.
     * @param int $userid User id.
     */
    protected static function export_awards(context_course $context, int $userid): void {
        global $DB;
        $records = $DB->get_records(
            'format_skilltree_awards',
            ['courseid' => $context->instanceid, 'userid' => $userid],
            'timeawarded, id'
        );
        if (!$records) {
            return;
        }
        $tiers = array_values(array_map(fn(\stdClass $record): array => [
            'tier' => get_string('tier_' . $record->tier, 'format_skilltree'),
            'timeawarded' => transform::datetime($record->timeawarded),
        ], $records));
        writer::with_context($context)->export_data(
            [get_string('pluginname', 'format_skilltree'), get_string('privacy:path:awards', 'format_skilltree')],
            (object) ['tiers' => $tiers]
        );
    }

    /**
     * Exports the stored skill progress of the user in one course.
     *
     * @param context_course $context Course context.
     * @param int $userid User id.
     */
    protected static function export_progress(context_course $context, int $userid): void {
        global $DB;
        $sql = "SELECT p.id, p.state, p.done, p.total, p.xp, p.timemodified, cs.name, cs.section, cs.course
                  FROM {format_skilltree_progress} p
                  JOIN {course_sections} cs ON cs.id = p.sectionid
                 WHERE p.courseid = :courseid AND p.userid = :userid
              ORDER BY cs.section";
        $records = $DB->get_records_sql($sql, ['courseid' => $context->instanceid, 'userid' => $userid]);
        if (!$records) {
            return;
        }
        $skills = array_values(array_map(fn(\stdClass $record): array => [
            'skill' => skill::format_name($record->name, $record),
            'state' => get_string('state_' . $record->state, 'format_skilltree'),
            'done' => (int) $record->done,
            'total' => (int) $record->total,
            'xp' => (int) $record->xp,
            'timemodified' => transform::datetime($record->timemodified),
        ], $records));
        writer::with_context($context)->export_data(
            [get_string('pluginname', 'format_skilltree'), get_string('privacy:path:progress', 'format_skilltree')],
            (object) ['skills' => $skills]
        );
    }

    /**
     * Exports the points the user earned before the course became a skill tree.
     *
     * @param context_course $context Course context.
     * @param int $userid User id.
     */
    protected static function export_points(context_course $context, int $userid): void {
        global $DB;
        $record = $DB->get_record('format_skilltree_xpimport', ['courseid' => $context->instanceid, 'userid' => $userid]);
        if ($record) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'format_skilltree'), get_string('privacy:path:xpimport', 'format_skilltree')],
                (object) ['xp' => (int) $record->xp, 'timecreated' => transform::datetime($record->timecreated)]
            );
        }
    }

    /**
     * Exports the templates the user saved.
     *
     * @param context_system $context System context.
     * @param int $userid User id.
     */
    protected static function export_templates(context_system $context, int $userid): void {
        global $DB;
        $records = $DB->get_records('format_skilltree_templates', ['userid' => $userid], 'timecreated, id');
        if (!$records) {
            return;
        }
        $templates = array_values(array_map(fn(\stdClass $record): array => [
            'name' => format_string($record->name, true, ['context' => $context]),
            'timecreated' => transform::datetime($record->timecreated),
        ], $records));
        writer::with_context($context)->export_data(
            [get_string('pluginname', 'format_skilltree'), get_string('privacy:path:templates', 'format_skilltree')],
            (object) ['templates' => $templates]
        );
    }

    /**
     * Deletes all earned tiers and stored progress in a course context; in the system context, removes template authors.
     *
     * @param context $context Context.
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;
        if ($context instanceof context_course) {
            foreach (self::TABLES as $table) {
                $DB->delete_records($table, ['courseid' => $context->instanceid]);
            }
        } else if ($context instanceof context_system) {
            // Templates are shared with every teacher, so they stay and lose their author.
            $DB->set_field_select('format_skilltree_templates', 'userid', 0, 'userid > 0');
        }
    }

    /**
     * Deletes the earned tiers and stored progress of the user, and removes them as author of templates.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_system) {
                $DB->set_field('format_skilltree_templates', 'userid', 0, ['userid' => $userid]);
            }
            if (!$context instanceof context_course) {
                continue;
            }
            foreach (self::TABLES as $table) {
                $DB->delete_records($table, ['courseid' => $context->instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Deletes the earned tiers and stored progress of several users, or removes them as authors of templates.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }
        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        if ($context instanceof context_system) {
            $DB->set_field_select('format_skilltree_templates', 'userid', 0, "userid {$usql}", $params);
            return;
        }
        if (!$context instanceof context_course) {
            return;
        }
        $params['courseid'] = $context->instanceid;
        foreach (self::TABLES as $table) {
            $DB->delete_records_select($table, "courseid = :courseid AND userid {$usql}", $params);
        }
    }
}
