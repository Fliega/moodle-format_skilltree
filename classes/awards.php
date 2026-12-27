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
 * Tier achievements: a learner earns a tier when every skill of that tier is mastered.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree;

use context_course;
use format_skilltree\event\tier_mastered;
use format_skilltree\graph\progress;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Records earned tiers, fires the tier mastered event and issues the course badge linked to the tier.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class awards {
    /** @var string Prefix of the course format options that link a badge to a tier. */
    public const BADGE_OPTION = 'badge';

    /**
     * Name of the course format option that holds the badge of a tier.
     *
     * @param string $tier Tier name.
     * @return string
     */
    public static function badge_option(string $tier): string {
        return self::BADGE_OPTION . $tier;
    }

    /**
     * Skill tiers of the course, with the section ids that count for each.
     *
     * The pinned hub, delegated sections, hidden sections and side-quests do not count.
     *
     * @param stdClass $course Course record.
     * @param array $graph Graph from manager::get_graph().
     * @param bool $sidequests Whether to list side-quests as well.
     * @return array<string, int[]> Section ids per tier, only tiers that have skills.
     */
    public static function tier_sections(stdClass $course, array $graph, bool $sidequests = false): array {
        $options = course_get_format($course)->get_format_options();
        $tiers = [];
        foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            if (!isset($graph['nodes'][$sectionid]) || !$section->visible) {
                continue;
            }
            if (!$sidequests && !empty($graph['nodes'][$sectionid]->issidequest)) {
                continue;
            }
            $ishub = !empty($options['pinhub']) && (int) $section->section === 0;
            if ($ishub || (method_exists($section, 'is_delegated') && $section->is_delegated())) {
                continue;
            }
            $tiers[(string) $graph['nodes'][$sectionid]->nodetier][] = $sectionid;
        }
        return $tiers;
    }

    /**
     * Tiers whose skills are all mastered, from learner states.
     *
     * @param array $tiersections Section ids per tier name.
     * @param array $states States per section id from the progress class.
     * @return string[]
     */
    public static function mastered_tiers(array $tiersections, array $states): array {
        $result = [];
        foreach ($tiersections as $tier => $sectionids) {
            // Skills whose activities were all hidden after somebody had mastered them: the others decide.
            $sectionids = array_filter($sectionids, fn(int $sectionid): bool => empty($states[$sectionid]['waived']));
            $all = true;
            foreach ($sectionids as $sectionid) {
                $all = $all && !empty($states[$sectionid]['mastered']);
            }
            if ($all && $sectionids) {
                $result[] = (string) $tier;
            }
        }
        return $result;
    }

    /**
     * Awards the tiers a learner has newly mastered.
     *
     * @param stdClass $course Course record.
     * @param int $userid Learner id.
     * @param array|null $states States per section id when already measured, null to measure them here.
     * @return string[] Tiers awarded by this call.
     */
    public static function check_user(stdClass $course, int $userid, ?array $states = null): array {
        global $DB;
        if ($course->format !== 'skilltree' || !$userid) {
            return [];
        }
        $graph = manager::get_graph((int) $course->id);
        $tiersections = self::tier_sections($course, $graph);
        if (!$tiersections) {
            return [];
        }
        $states = $states ?? progress::get_states($course, $userid, $graph['nodes'], $graph['edges']);
        $mastered = self::mastered_tiers($tiersections, $states);
        if (!array_diff($mastered, array_keys(self::get_user_awards((int) $course->id, $userid)))) {
            return [];
        }
        $new = manager::with_lock("award_{$course->id}_{$userid}", function () use ($DB, $course, $userid, $mastered): array {
            $ids = [];
            foreach (array_diff($mastered, array_keys(self::get_user_awards((int) $course->id, $userid))) as $tier) {
                $ids[$tier] = $DB->insert_record('format_skilltree_awards', (object) [
                    'courseid' => (int) $course->id,
                    'userid' => $userid,
                    'tier' => $tier,
                    'timeawarded' => time(),
                ]);
            }
            return $ids;
        });
        foreach ($new as $tier => $id) {
            tier_mastered::create([
                'context' => context_course::instance($course->id),
                'objectid' => $id,
                'relateduserid' => $userid,
                'other' => ['tier' => $tier],
            ])->trigger();
            self::issue_badge($course, $tier, $userid);
        }
        return array_keys($new);
    }

    /**
     * Earned tiers of a learner.
     *
     * @param int $courseid Course id.
     * @param int $userid Learner id.
     * @return array<string, int> Time awarded per tier.
     */
    public static function get_user_awards(int $courseid, int $userid): array {
        global $DB;
        $records = $DB->get_records('format_skilltree_awards', ['courseid' => $courseid, 'userid' => $userid], 'timeawarded, id');
        $result = [];
        foreach ($records as $record) {
            $result[(string) $record->tier] = (int) $record->timeawarded;
        }
        return $result;
    }

    /**
     * Earned tiers of all learners of a course.
     *
     * @param int $courseid Course id.
     * @return array<int, string[]> Tiers per user id.
     */
    public static function get_course_awards(int $courseid): array {
        global $DB;
        $result = [];
        $rs = $DB->get_recordset(
            'format_skilltree_awards',
            ['courseid' => $courseid],
            'userid, timeawarded, id',
            'id, userid, tier'
        );
        foreach ($rs as $record) {
            $result[(int) $record->userid][] = (string) $record->tier;
        }
        $rs->close();
        return $result;
    }

    /**
     * Course badge linked to a tier, when badges are enabled and the badge belongs to the course and is active.
     *
     * @param stdClass $course Course record.
     * @param string $tier Tier name.
     * @return \core_badges\badge|null
     */
    public static function linked_badge(stdClass $course, string $tier): ?\core_badges\badge {
        global $CFG, $DB;
        if (empty($CFG->enablebadges) || empty($CFG->badges_allowcoursebadges)) {
            return null;
        }
        $options = course_get_format($course)->get_format_options();
        $badgeid = (int) ($options[self::badge_option($tier)] ?? 0);
        if (!$badgeid || !$DB->record_exists('badge', ['id' => $badgeid, 'courseid' => $course->id])) {
            return null;
        }
        require_once($CFG->libdir . '/badgeslib.php');
        $badge = new \core_badges\badge($badgeid);
        return $badge->is_active() ? $badge : null;
    }

    /**
     * Issues the badge linked to a tier, unless the learner already has it.
     *
     * @param stdClass $course Course record.
     * @param string $tier Tier name.
     * @param int $userid Learner id.
     * @return bool True when a badge was issued.
     */
    public static function issue_badge(stdClass $course, string $tier, int $userid): bool {
        $badge = self::linked_badge($course, $tier);
        if (!$badge || $badge->is_issued($userid)) {
            return false;
        }
        $badge->issue($userid);
        return true;
    }

    /**
     * Whether somebody may decide which badge a tier has. A link awards the badge, so it takes that permission.
     *
     * @param int $courseid Course id.
     * @param int|null $userid User id, null for the current user.
     * @return bool
     */
    public static function can_link_badges(int $courseid, ?int $userid = null): bool {
        return has_capability('moodle/badges:awardbadge', context_course::instance($courseid), $userid);
    }

    /**
     * Course badges that can be linked to a tier, for the course settings form.
     *
     * @param int $courseid Course id, 0 for a new course.
     * @return array<int, string> Badge names by id, with 0 for none.
     */
    public static function badge_choices(int $courseid): array {
        global $DB;
        $choices = [0 => get_string('nobadge', 'format_skilltree')];
        if ($courseid) {
            foreach ($DB->get_records('badge', ['courseid' => $courseid], 'name', 'id, name') as $badge) {
                $choices[(int) $badge->id] = format_string($badge->name, true, ['context' => context_course::instance($courseid)]);
            }
        }
        return $choices;
    }

    /**
     * Removes the awards of a course.
     *
     * @param int $courseid Course id.
     */
    public static function delete_course_awards(int $courseid): void {
        global $DB;
        $DB->delete_records('format_skilltree_awards', ['courseid' => $courseid]);
    }
}
