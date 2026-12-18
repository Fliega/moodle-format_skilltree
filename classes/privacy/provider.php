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
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Describes, exports and deletes the personal data the format keeps: the preferred view and earned tiers.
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
     * Course contexts where the user has earned tiers.
     *
     * @param int $userid User id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {format_skilltree_awards} a
                  JOIN {context} ctx ON ctx.instanceid = a.courseid AND ctx.contextlevel = :contextlevel
                 WHERE a.userid = :userid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, ['contextlevel' => CONTEXT_COURSE, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with earned tiers in a course context.
     *
     * @param userlist $userlist List to fill.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof context_course) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {format_skilltree_awards} WHERE courseid = :courseid',
            ['courseid' => $context->instanceid]
        );
    }

    /**
     * Exports the earned tiers of the user in the approved course contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_course) {
                continue;
            }
            $records = $DB->get_records(
                'format_skilltree_awards',
                ['courseid' => $context->instanceid, 'userid' => $userid],
                'timeawarded, id'
            );
            if (!$records) {
                continue;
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
    }

    /**
     * Deletes all earned tiers in a course context.
     *
     * @param context $context Context.
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;
        if ($context instanceof context_course) {
            $DB->delete_records('format_skilltree_awards', ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Deletes the earned tiers of the user in the approved course contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_course) {
                $DB->delete_records('format_skilltree_awards', ['courseid' => $context->instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Deletes the earned tiers of several users in a course context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$context instanceof context_course || !$userids) {
            return;
        }
        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $DB->delete_records_select('format_skilltree_awards', "courseid = :courseid AND userid {$usql}", $params);
    }
}
