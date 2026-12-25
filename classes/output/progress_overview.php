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
 * Learner progress overview for teachers.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\output;

use context_course;
use core\output\paging_bar;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use core_user\fields;
use format_skilltree\awards;
use format_skilltree\graph\layout_engine;
use format_skilltree\graph\progress;
use format_skilltree\manager;
use format_skilltree\xp_import;
use moodle_url;
use stdClass;

/**
 * Shows where the learners of a course are on the skill map: per skill and per learner.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_overview implements renderable, templatable {
    /** @var string All skills mastered. */
    public const STATUS_COMPLETED = 'completed';

    /** @var string Started, with recent progress. */
    public const STATUS_ONTRACK = 'ontrack';

    /** @var string Started, but no progress for a while. */
    public const STATUS_STUCK = 'stuck';

    /** @var string Nothing completed yet. */
    public const STATUS_NOTSTARTED = 'notstarted';

    /** @var string[] Status filter values in display order. */
    public const STATUSES = [self::STATUS_STUCK, self::STATUS_NOTSTARTED, self::STATUS_ONTRACK, self::STATUS_COMPLETED];

    /** @var string[] Skill states in display order. */
    public const STATES = [
        progress::STATE_MASTERED,
        progress::STATE_IN_PROGRESS,
        progress::STATE_AVAILABLE,
        progress::STATE_LOCKED,
    ];

    /** @var int Learners per page. */
    public const PER_PAGE = 50;

    /** @var int Learner names listed per skill. */
    public const NAMES_PER_SKILL = 20;

    /** @var int Group id for a teacher who may not see any group: the overview stays empty. */
    public const NO_GROUP = -1;

    /** @var stdClass Course record. */
    protected stdClass $course;

    /** @var \core_courseformat\base Course format. */
    protected \core_courseformat\base $format;

    /** @var int Group id, 0 for all, NO_GROUP for nobody. */
    protected int $groupid;

    /** @var string Status filter, empty for all. */
    protected string $status;

    /** @var int Page of the learner table, from 0. */
    protected int $page;

    /** @var moodle_url Page URL without the status filter and page. */
    protected moodle_url $baseurl;

    /** @var int Days without progress before a learner counts as stuck. */
    protected int $stuckdays;

    /** @var array|null Computed data, see compute(). */
    protected ?array $data = null;

    /**
     * Constructor.
     *
     * @param stdClass $course Course record.
     * @param int $groupid Group id, 0 for all learners, NO_GROUP for nobody.
     * @param string $status Status filter, empty for all.
     * @param int $page Page of the learner table, from 0.
     */
    public function __construct(stdClass $course, int $groupid = 0, string $status = '', int $page = 0) {
        $this->course = $course;
        $this->format = course_get_format($course);
        $this->groupid = $groupid;
        $this->status = in_array($status, self::STATUSES, true) ? $status : '';
        $this->page = max(0, $page);
        $this->baseurl = new moodle_url('/course/format/skilltree/progress.php', ['id' => $course->id]);
        $this->stuckdays = max(1, (int) (get_config('format_skilltree', 'stuckdays') ?: 14));
    }

    /**
     * The group the current user is looking at, taking the group menu into account.
     *
     * Core returns 0 both for "all groups" and for a teacher who is in no group of a course with separate groups. The
     * second one must not see anybody.
     *
     * @param stdClass $course Course record.
     * @return int Group id, 0 for all learners or NO_GROUP.
     */
    public static function visible_group(stdClass $course): int {
        $groupid = (int) groups_get_course_group($course, true);
        $separate = (int) groups_get_course_groupmode($course) === SEPARATEGROUPS &&
            !has_capability('moodle/site:accessallgroups', context_course::instance($course->id));
        return !$groupid && $separate ? self::NO_GROUP : $groupid;
    }

    /**
     * Skills shown in the overview, in prerequisite order.
     *
     * @param array $graph Graph from manager::get_graph().
     * @return array<int, array> Per section id: name and tier label.
     */
    protected function skills(array $graph): array {
        $options = $this->format->get_format_options();
        $sections = [];
        foreach (get_fast_modinfo($this->course)->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            if (!isset($graph['nodes'][$sectionid]) || (!empty($options['pinhub']) && (int) $section->section === 0)) {
                continue;
            }
            if (method_exists($section, 'is_delegated') && $section->is_delegated()) {
                continue;
            }
            $sections[$sectionid] = $section;
        }
        $ids = array_keys($sections);
        $links = manager::links(array_values(array_filter(
            $graph['edges'],
            fn(stdClass $edge): bool => isset($sections[(int) $edge->fromsectionid], $sections[(int) $edge->tosectionid])
        )));
        $skills = [];
        foreach (layout_engine::topological_order($ids, $links) as $sectionid) {
            $tier = (string) $graph['nodes'][$sectionid]->nodetier;
            $skills[$sectionid] = [
                'sectionid' => $sectionid,
                'name' => $this->format->get_plain_section_name($sections[$sectionid]),
                'tierlabel' => get_string('tier_' . $tier, 'format_skilltree'),
                'hidden' => !$sections[$sectionid]->visible,
                'issidequest' => !empty($graph['nodes'][$sectionid]->issidequest),
            ];
        }
        return $skills;
    }

    /**
     * Learners of the course (or group) who appear in completion reports.
     *
     * @return stdClass[] User records keyed by id, sorted by last name.
     */
    protected function learners(): array {
        if ($this->groupid === self::NO_GROUP) {
            return [];
        }
        $context = context_course::instance($this->course->id);
        $namefields = 'u.id, u.' . implode(', u.', fields::get_name_fields());
        return get_enrolled_users(
            $context,
            'moodle/course:isincompletionreports',
            $this->groupid,
            $namefields,
            'u.lastname, u.firstname, u.id',
            0,
            0,
            true
        );
    }

    /**
     * Time of the last completed activity per learner.
     *
     * @param int[] $userids Learner ids.
     * @return array<int, int> Per user id.
     */
    protected function last_progress(array $userids): array {
        global $DB;
        $result = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$usql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $params['courseid'] = $this->course->id;
            $sql = "SELECT cmc.userid, MAX(cmc.timemodified) AS lastprogress
                      FROM {course_modules_completion} cmc
                      JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                     WHERE cm.course = :courseid AND cmc.userid {$usql} AND cmc.completionstate > 0
                  GROUP BY cmc.userid";
            foreach ($DB->get_records_sql_menu($sql, $params) as $userid => $time) {
                $result[(int) $userid] = (int) $time;
            }
        }
        return $result;
    }

    /**
     * Works out the state of every skill for every learner, the learner status and the totals per skill.
     *
     * @return array learners (per user id), skills (per section id) and counts (per status).
     */
    public function compute(): array {
        if ($this->data !== null) {
            return $this->data;
        }
        $graph = manager::get_graph((int) $this->course->id);
        $skills = $this->skills($graph);
        $users = $this->learners();
        $userids = array_map('intval', array_keys($users));
        $states = progress::get_states_for_users($this->course, $userids, $graph['nodes'], $graph['edges']);
        $last = $this->last_progress($userids);
        $awards = awards::get_course_awards((int) $this->course->id);
        $before = xp_import::points((int) $this->course->id);
        foreach ($skills as $sectionid => $skill) {
            $skills[$sectionid]['counts'] = array_fill_keys(self::STATES, 0);
            $skills[$sectionid]['stuck'] = [];
            $skills[$sectionid]['working'] = [];
        }
        $learners = [];
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($users as $userid => $user) {
            $learner = $this->learner($user, $states[(int) $userid], $skills, $last[(int) $userid] ?? 0);
            $learner['tiers'] = array_values(array_intersect(\format_skilltree\manager::TIERS, $awards[(int) $userid] ?? []));
            $learner['xp'] += $before[(int) $userid] ?? 0;
            $counts[$learner['status']]++;
            foreach ($learner['states'] as $sectionid => $state) {
                $skills[$sectionid]['counts'][$state]++;
                if ($state === progress::STATE_IN_PROGRESS || $state === progress::STATE_AVAILABLE) {
                    $skills[$sectionid]['working'][] = $learner['fullname'];
                    if ($learner['status'] === self::STATUS_STUCK) {
                        $skills[$sectionid]['stuck'][] = $learner['fullname'];
                    }
                }
            }
            $learners[(int) $userid] = $learner;
        }
        $this->data = ['learners' => $learners, 'skills' => $skills, 'counts' => $counts];
        return $this->data;
    }

    /**
     * Summary of one learner.
     *
     * @param stdClass $user User record with name fields.
     * @param array $states States from progress::get_states_for_users() for this learner.
     * @param array $skills Skills in prerequisite order.
     * @param int $lastprogress Time of the last completed activity, 0 for none.
     * @return array
     */
    protected function learner(stdClass $user, array $states, array $skills, int $lastprogress): array {
        $mastered = 0;
        $xp = 0;
        $current = [];
        $available = [];
        $done = 0;
        $perskill = [];
        $total = count(array_filter($skills, fn(array $skill): bool => !$skill['issidequest']));
        foreach ($skills as $sectionid => $skill) {
            $state = $states[$sectionid]['state'] ?? progress::STATE_LOCKED;
            $perskill[$sectionid] = $state;
            $mastered += $state === progress::STATE_MASTERED && !$skill['issidequest'] ? 1 : 0;
            $xp += (int) ($states[$sectionid]['xp'] ?? 0);
            $done += (int) ($states[$sectionid]['done'] ?? 0);
            if ($state === progress::STATE_IN_PROGRESS) {
                $current[] = $skill['name'];
            } else if ($state === progress::STATE_AVAILABLE) {
                $available[] = $skill['name'];
            }
        }
        return [
            'userid' => (int) $user->id,
            'fullname' => fullname($user),
            'mastered' => $mastered,
            'total' => $total,
            'percent' => $total ? (int) round(100 * $mastered / $total) : 0,
            'xp' => $xp,
            'current' => $current ?: array_slice($available, 0, 2),
            'lastprogress' => $lastprogress,
            'status' => $this->status_of($mastered, $total, $done, $lastprogress),
            'states' => $perskill,
        ];
    }

    /**
     * Status of a learner.
     *
     * @param int $mastered Skills mastered.
     * @param int $total Skills in the course.
     * @param int $done Activities completed in all skills.
     * @param int $lastprogress Time of the last completed activity, 0 for none.
     * @return string One of the STATUS_* constants.
     */
    protected function status_of(int $mastered, int $total, int $done, int $lastprogress): string {
        if ($total > 0 && $mastered === $total) {
            return self::STATUS_COMPLETED;
        }
        if ($done === 0 && $mastered === 0) {
            return self::STATUS_NOTSTARTED;
        }
        if ($lastprogress && $lastprogress < time() - $this->stuckdays * DAYSECS) {
            return self::STATUS_STUCK;
        }
        return self::STATUS_ONTRACK;
    }

    /**
     * Learners matching the status filter.
     *
     * @return array[]
     */
    public function filtered_learners(): array {
        $learners = $this->compute()['learners'];
        if ($this->status === '') {
            return array_values($learners);
        }
        return array_values(array_filter($learners, fn(array $learner): bool => $learner['status'] === $this->status));
    }

    /**
     * Rows for the download, one per learner, with the state of every skill.
     *
     * @return array ['columns' => string[], 'rows' => array[]]
     */
    public function download_rows(): array {
        $data = $this->compute();
        $columns = [
            get_string('progress_learner', 'format_skilltree'),
            get_string('progress_status', 'format_skilltree'),
            get_string('progress_mastered', 'format_skilltree'),
            get_string('progress_xp', 'format_skilltree'),
            get_string('progress_lastprogress', 'format_skilltree'),
            get_string('tierachievements', 'format_skilltree'),
        ];
        foreach ($data['skills'] as $skill) {
            $columns[] = self::safe_cell($skill['name']);
        }
        $rows = [];
        foreach ($this->filtered_learners() as $learner) {
            $row = [
                self::safe_cell($learner['fullname']),
                get_string('status_' . $learner['status'], 'format_skilltree'),
                $learner['mastered'] . '/' . $learner['total'],
                $learner['xp'],
                $learner['lastprogress']
                    ? userdate($learner['lastprogress'], get_string('strftimedatetimeshort', 'langconfig'))
                    : '',
                implode(', ', array_map(
                    fn(string $tier): string => get_string('tier_' . $tier, 'format_skilltree'),
                    $learner['tiers']
                )),
            ];
            foreach ($learner['states'] as $state) {
                $row[] = get_string('state_' . $state, 'format_skilltree');
            }
            $rows[] = $row;
        }
        return ['columns' => $columns, 'rows' => $rows];
    }

    /**
     * Neutralises spreadsheet formulas in a text cell.
     *
     * @param string $value Cell text.
     * @return string
     */
    public static function safe_cell(string $value): string {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * Template data.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $data = $this->compute();
        $total = count($data['learners']);
        $page = $this->page;
        $filtered = $this->filtered_learners();
        $baseurl = new moodle_url($this->baseurl, ['status' => $this->status]);
        $pagelearners = array_slice($filtered, $page * self::PER_PAGE, self::PER_PAGE);

        return [
            'courseid' => (int) $this->course->id,
            'courseurl' => (new moodle_url('/course/view.php', ['id' => $this->course->id]))->out(false),
            'stuckdays' => $this->stuckdays,
            'summary' => $this->export_summary($data, $total),
            'skills' => array_values(array_map(fn(array $skill): array => $this->export_skill($skill, $total), $data['skills'])),
            'hasskills' => !empty($data['skills']),
            'legend' => array_map(fn(string $state): array => [
                'state' => $state,
                'label' => get_string('state_' . $state, 'format_skilltree'),
            ], self::STATES),
            'filters' => $this->export_filters($data['counts'], $total, $baseurl),
            'learners' => array_map(fn(array $learner): array => $this->export_learner($learner), $pagelearners),
            'haslearners' => !empty($pagelearners),
            'paging' => $output->render(new paging_bar(count($filtered), $page, self::PER_PAGE, $baseurl)),
            'download' => $output->download_dataformat_selector(
                get_string('downloadprogress', 'format_skilltree'),
                $baseurl->out_omit_querystring(),
                'download',
                ['id' => $this->course->id, 'status' => $this->status, 'group' => max(0, $this->groupid)]
            ),
        ];
    }

    /**
     * Summary strip data.
     *
     * @param array $data Computed data.
     * @param int $total Number of learners.
     * @return array
     */
    protected function export_summary(array $data, int $total): array {
        $average = $total ? (int) round(array_sum(array_column($data['learners'], 'percent')) / $total) : 0;
        $bottleneck = null;
        foreach ($data['skills'] as $skill) {
            if ($skill['stuck'] && (!$bottleneck || count($skill['stuck']) > $bottleneck['count'])) {
                $bottleneck = ['name' => $skill['name'], 'count' => count($skill['stuck'])];
            }
        }
        return [
            'learners' => $total,
            'average' => $average,
            'stuck' => $data['counts'][self::STATUS_STUCK],
            'completed' => $data['counts'][self::STATUS_COMPLETED],
            'notstarted' => $data['counts'][self::STATUS_NOTSTARTED],
            'hasbottleneck' => $bottleneck !== null,
            'bottleneck' => $bottleneck,
        ];
    }

    /**
     * One skill row.
     *
     * @param array $skill Computed skill.
     * @param int $total Number of learners.
     * @return array
     */
    protected function export_skill(array $skill, int $total): array {
        $segments = [];
        foreach (self::STATES as $state) {
            $count = $skill['counts'][$state];
            $segments[] = [
                'state' => $state,
                'label' => get_string('state_' . $state, 'format_skilltree'),
                'count' => $count,
                'percent' => $total ? round(100 * $count / $total, 2) : 0,
                'hascount' => $count > 0,
            ];
        }
        $names = array_slice($skill['working'], 0, self::NAMES_PER_SKILL);
        return [
            'sectionid' => $skill['sectionid'],
            'name' => $skill['name'],
            'tierlabel' => $skill['tierlabel'],
            'hidden' => $skill['hidden'],
            'issidequest' => $skill['issidequest'],
            'segments' => $segments,
            'mastered' => $skill['counts'][progress::STATE_MASTERED],
            'working' => count($skill['working']),
            'stuck' => count($skill['stuck']),
            'hasstuck' => !empty($skill['stuck']),
            'names' => array_map(fn(string $name): array => [
                'name' => $name,
                'isstuck' => in_array($name, $skill['stuck'], true),
            ], $names),
            'hasnames' => !empty($names),
            'morenames' => max(0, count($skill['working']) - count($names)),
            'hasmorenames' => count($skill['working']) > count($names),
        ];
    }

    /**
     * Status filter pills.
     *
     * @param array $counts Learners per status.
     * @param int $total Number of learners.
     * @param moodle_url $baseurl Page URL.
     * @return array[]
     */
    protected function export_filters(array $counts, int $total, moodle_url $baseurl): array {
        $filters = [[
            'label' => get_string('status_all', 'format_skilltree'),
            'count' => $total,
            'url' => (new moodle_url($baseurl, ['status' => '']))->out(false),
            'active' => $this->status === '',
        ]];
        foreach (self::STATUSES as $status) {
            $filters[] = [
                'label' => get_string('status_' . $status, 'format_skilltree'),
                'count' => $counts[$status],
                'url' => (new moodle_url($baseurl, ['status' => $status]))->out(false),
                'active' => $this->status === $status,
            ];
        }
        return $filters;
    }

    /**
     * One learner row.
     *
     * @param array $learner Computed learner.
     * @return array
     */
    protected function export_learner(array $learner): array {
        return [
            'fullname' => $learner['fullname'],
            'profileurl' => (new moodle_url('/user/view.php', ['id' => $learner['userid'], 'course' => $this->course->id]))
                ->out(false),
            'mastered' => $learner['mastered'],
            'total' => $learner['total'],
            'percent' => $learner['percent'],
            'xp' => $learner['xp'],
            'current' => implode(', ', $learner['current']),
            'hascurrent' => !empty($learner['current']),
            'lastprogress' => $learner['lastprogress']
                ? userdate($learner['lastprogress'], get_string('strftimedatefullshort', 'langconfig'))
                : get_string('never'),
            'status' => $learner['status'],
            'statuslabel' => get_string('status_' . $learner['status'], 'format_skilltree'),
            'tiers' => array_map(fn(string $tier): array => [
                'tier' => $tier,
                'label' => get_string('tier_' . $tier, 'format_skilltree'),
                'icon' => skillmap::TIER_ICONS[$tier],
            ], $learner['tiers']),
            'hastiers' => !empty($learner['tiers']),
        ];
    }
}
