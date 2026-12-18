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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Describes and exports the only personal data the format keeps: the learner's preferred view.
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
}
