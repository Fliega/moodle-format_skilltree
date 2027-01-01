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
 * Course format library for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/format/lib.php');

use core\output\inplace_editable;

/**
 * Skill tree course format: each section is a skill node on a prerequisite map.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class format_skilltree extends core_courseformat\base {
    /** @var string Directed prerequisite graph layout. */
    public const TREEMODE_DAG = 'dag';

    /** @var string Multi-track specialisation layout. */
    public const TREEMODE_TRACKS = 'tracks';

    /** @var string Radial constellation layout. */
    public const TREEMODE_RADIAL = 'radial';

    /** @var string Linear milestone pathway layout. */
    public const TREEMODE_PATHWAY = 'pathway';

    /** @var string Field of the new course form that names the template to start from. */
    public const TEMPLATE_FIELD = 'skilltreetemplate';

    /** @var string Students start on the interactive map. */
    public const VIEW_MAP = 'map';

    /** @var string Students start on the structured list. */
    public const VIEW_LIST = 'list';

    /** @var string Card look of the map, as in 2.0. */
    public const SKIN_ACADEMIC = 'academic';

    /** @var string Look of an underground map: stations and coloured lines. */
    public const SKIN_METRO = 'metro';

    /** @var string Dark look with glowing skills. */
    public const SKIN_CONSTELLATION = 'constellation';

    /**
     * Looks of the map with their display names.
     *
     * @return array<string, string>
     */
    public static function get_skin_options(): array {
        $options = [];
        foreach ([self::SKIN_ACADEMIC, self::SKIN_METRO, self::SKIN_CONSTELLATION] as $skin) {
            $options[$skin] = get_string('mapskin_' . $skin, 'format_skilltree');
        }
        return $options;
    }

    /**
     * A known look, whatever was stored or restored.
     *
     * @param string $skin Stored value.
     * @return string
     */
    public static function clean_skin(string $skin): string {
        return in_array($skin, [self::SKIN_METRO, self::SKIN_CONSTELLATION], true) ? $skin : self::SKIN_ACADEMIC;
    }

    /**
     * Layout modes with their display names.
     *
     * @return array<string, string>
     */
    public static function get_tree_mode_options(): array {
        $options = [];
        foreach ([self::TREEMODE_DAG, self::TREEMODE_TRACKS, self::TREEMODE_RADIAL, self::TREEMODE_PATHWAY] as $mode) {
            $options[$mode] = get_string('treemode_' . $mode, 'format_skilltree');
        }
        return $options;
    }

    /**
     * Starting views with their display names.
     *
     * @return array<string, string>
     */
    public static function get_view_options(): array {
        return [
            self::VIEW_MAP => get_string('view_map', 'format_skilltree'),
            self::VIEW_LIST => get_string('view_list', 'format_skilltree'),
        ];
    }

    /**
     * The format uses sections.
     *
     * @return bool
     */
    public function uses_sections() {
        return true;
    }

    /**
     * The format uses the course index.
     *
     * @return bool
     */
    public function uses_course_index() {
        return true;
    }

    /**
     * Activities are not indented on a skill node.
     *
     * @return bool
     */
    public function uses_indentation(): bool {
        return false;
    }

    /**
     * The format supports reactive course editor components.
     *
     * @return bool
     */
    public function supports_components() {
        return true;
    }

    /**
     * The format supports the AJAX course editor.
     *
     * @return stdClass
     */
    public function supports_ajax() {
        $ajaxsupport = new stdClass();
        $ajaxsupport->capable = true;
        return $ajaxsupport;
    }

    /**
     * The course hub (section 0) holds the announcements forum.
     *
     * @return bool
     */
    public function supports_news() {
        return true;
    }

    /**
     * Title of a single section page.
     *
     * @return string
     */
    public function page_title(): string {
        return get_string('skilloutline', 'format_skilltree');
    }

    /**
     * Display name of a section: its own name, or the default "Skill N".
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_section_name($section) {
        $section = $this->get_section($section);
        if ((string) $section->name !== '') {
            return format_string($section->name, true, ['context' => context_course::instance($this->courseid)]);
        }
        return $this->get_default_section_name($section);
    }

    /**
     * Display name of a section as plain text, for templates that escape it themselves.
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_plain_section_name($section): string {
        return html_entity_decode($this->get_section_name($section), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Default section name: "Course hub" for section 0, "Skill N" for the others.
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_default_section_name($section) {
        $section = $this->get_section($section);
        if ((int) $section->sectionnum === 0) {
            return get_string('section0name', 'format_skilltree');
        }
        return get_string('skillname', 'format_skilltree', $section->sectionnum);
    }

    /**
     * Course-level format options.
     *
     * @param bool $foreditform Whether the options are needed for the course edit form.
     * @return array
     */
    public function course_format_options($foreditform = false) {
        $config = get_config('format_skilltree');
        $options = [
            'treemode' => [
                'default' => $config->treemode ?? self::TREEMODE_DAG,
                'type' => PARAM_ALPHA,
            ],
            'defaultview' => [
                'default' => $config->defaultview ?? self::VIEW_MAP,
                'type' => PARAM_ALPHA,
            ],
            'mapskin' => [
                'default' => $config->mapskin ?? self::SKIN_ACADEMIC,
                'type' => PARAM_ALPHA,
            ],
            'pinhub' => [
                'default' => (int) ($config->pinhub ?? 1),
                'type' => PARAM_BOOL,
            ],
            'syncavailability' => [
                'default' => (int) ($config->syncavailability ?? 1),
                'type' => PARAM_BOOL,
            ],
            'countsubsections' => [
                'default' => 1,
                'type' => PARAM_BOOL,
            ],
        ];
        foreach (\format_skilltree\manager::TIERS as $tier) {
            $options[\format_skilltree\awards::badge_option($tier)] = ['default' => 0, 'type' => PARAM_INT];
        }
        if (!$foreditform) {
            return $options;
        }
        $courseid = (int) $this->get_courseid();
        $manager = \format_skilltree\manager::class;
        if ($courseid && !$manager::is_skilltree_course($courseid) && $manager::left_out_subsections($courseid)) {
            $options['countsubsections']['default'] = 0;
        }

        $yesno = [0 => new lang_string('no'), 1 => new lang_string('yes')];
        $edit = [
            'treemode' => ['element_type' => 'select', 'element_attributes' => [self::get_tree_mode_options()]],
            'defaultview' => ['element_type' => 'select', 'element_attributes' => [self::get_view_options()]],
            'mapskin' => ['element_type' => 'select', 'element_attributes' => [self::get_skin_options()]],
            'pinhub' => ['element_type' => 'select', 'element_attributes' => [$yesno]],
            'syncavailability' => ['element_type' => 'select', 'element_attributes' => [$yesno]],
            'countsubsections' => ['element_type' => 'select', 'element_attributes' => [$yesno]],
        ];
        $result = [];
        foreach ($options as $name => $option) {
            if (!isset($edit[$name])) {
                continue;
            }
            $result[$name] = $option + $edit[$name] + [
                'label' => new lang_string($name, 'format_skilltree'),
                'help' => $name,
                'help_component' => 'format_skilltree',
            ];
        }
        return $result + $this->badge_format_options($options);
    }

    /**
     * Adds the template choice to the form of a new course.
     *
     * @param MoodleQuickForm $mform Form.
     * @param bool $forsection Whether the form is for a section.
     * @return array Added elements.
     */
    public function create_edit_form_elements(&$mform, $forsection = false) {
        $elements = parent::create_edit_form_elements($mform, $forsection);
        if ($forsection || $this->get_courseid()) {
            return $elements;
        }
        $choices = \format_skilltree\templates::choices();
        if (!$choices) {
            return $elements;
        }
        $elements[] = $mform->addElement(
            'select',
            self::TEMPLATE_FIELD,
            get_string('starttemplate', 'format_skilltree'),
            [0 => get_string('starttemplate_none', 'format_skilltree')] + $choices
        );
        $mform->setType(self::TEMPLATE_FIELD, PARAM_INT);
        $mform->addHelpButton(self::TEMPLATE_FIELD, 'starttemplate', 'format_skilltree');
        return $elements;
    }

    /**
     * Section-level format options.
     *
     * 'skilltreesync' keeps the block of restrictions this format last wrote, so it can be replaced later
     * without touching the teacher's own restrictions. It is never shown in forms.
     *
     * @param bool $foreditform Whether the options are needed for the section edit form.
     * @return array
     */
    public function section_format_options($foreditform = false) {
        $options = [
            \format_skilltree\graph\availability_sync::OPTION => ['default' => '', 'type' => PARAM_RAW],
        ];
        if ($foreditform) {
            $options[\format_skilltree\graph\availability_sync::OPTION] += ['element_type' => 'hidden', 'label' => ''];
        }
        return $options;
    }

    /**
     * Saves course options; when a course switches to this format, prepares its map.
     *
     * @param stdClass|array $data Submitted course data.
     * @param stdClass|null $oldcourse Course before the change, null for a new course.
     * @return bool Whether anything changed.
     */
    public function update_course_format_options($data, $oldcourse = null) {
        $data = (array) $data;
        $before = $this->get_courseid() ? $this->get_format_options() : [];
        if ($oldcourse !== null) {
            $oldcourse = (array) $oldcourse;
            foreach (array_keys($this->course_format_options()) as $key) {
                if (!array_key_exists($key, $data) && array_key_exists($key, $oldcourse)) {
                    $data[$key] = $oldcourse[$key];
                }
            }
        }
        $courseid = (int) $this->get_courseid();
        if ($courseid && !\format_skilltree\awards::can_link_badges($courseid)) {
            foreach (\format_skilltree\manager::TIERS as $tier) {
                $name = \format_skilltree\awards::badge_option($tier);
                $data[$name] = $before[$name] ?? 0;
            }
        }
        $isnew = $oldcourse !== null && ($oldcourse['format'] ?? '') !== 'skilltree';
        if ($isnew && !isset($data['countsubsections'])) {
            $data['countsubsections'] = (int) !\format_skilltree\manager::left_out_subsections($courseid);
        }
        $changed = $this->update_format_options($data);
        if ($isnew) {
            \format_skilltree\manager::start_map($courseid);
        } else if ($before && $before['countsubsections'] != $this->get_format_options()['countsubsections']) {
            \format_skilltree\manager::remember_subsections($courseid);
            \format_skilltree\manager::resync($courseid);
            \format_skilltree\progress_store::queue_course_refresh($courseid);
        }
        $templateid = (int) ($data[self::TEMPLATE_FIELD] ?? 0);
        if ($oldcourse === null && $templateid && $this->get_courseid()) {
            \format_skilltree\templates::apply((int) $this->get_courseid(), $templateid);
            $changed = true;
        }
        $this->queue_badge_issuing($before);
        return $changed;
    }

    /**
     * Course settings fields that link a course badge to each tier.
     *
     * The fields are hidden when course badges are disabled on the site, and from people who may not award badges.
     *
     * @param array $options Course format options with their defaults.
     * @return array
     */
    protected function badge_format_options(array $options): array {
        global $CFG;
        $enabled = !empty($CFG->enablebadges) && !empty($CFG->badges_allowcoursebadges);
        $courseid = (int) $this->get_courseid();
        $enabled = $enabled && (!$courseid || \format_skilltree\awards::can_link_badges($courseid));
        $choices = $enabled ? \format_skilltree\awards::badge_choices($courseid) : [];
        $result = [];
        foreach (\format_skilltree\manager::TIERS as $tier) {
            $name = \format_skilltree\awards::badge_option($tier);
            $tiername = new lang_string('tier_' . $tier, 'format_skilltree');
            $result[$name] = $options[$name] + ($enabled ? [
                'element_type' => 'select',
                'element_attributes' => [$choices],
                'label' => new lang_string('tierbadge', 'format_skilltree', $tiername),
                'help' => 'tierbadge',
                'help_component' => 'format_skilltree',
            ] : [
                'element_type' => 'hidden',
                'label' => new lang_string('tierbadge', 'format_skilltree', $tiername),
            ]);
        }
        return $result;
    }

    /**
     * Queues issuing a tier badge to learners who earned the tier before the badge was linked.
     *
     * @param array $before Course format options before the update.
     */
    protected function queue_badge_issuing(array $before): void {
        $courseid = (int) $this->get_courseid();
        if (!$courseid) {
            return;
        }
        $after = $this->get_format_options();
        foreach (\format_skilltree\manager::TIERS as $tier) {
            $name = \format_skilltree\awards::badge_option($tier);
            if (!empty($after[$name]) && (int) $after[$name] !== (int) ($before[$name] ?? 0)) {
                $task = new \format_skilltree\task\issue_tier_badges();
                $task->set_custom_data(['courseid' => $courseid, 'tier' => $tier]);
                \core\task\manager::queue_adhoc_task($task, true);
            }
        }
    }

    /**
     * Format options exposed to web services and the Moodle App.
     *
     * @return array
     */
    public function get_config_for_external() {
        return $this->get_format_options();
    }

    /**
     * Removes skill tree nodes and edges when the course is deleted.
     */
    public function delete_format_data() {
        parent::delete_format_data();
        \format_skilltree\manager::delete_course_data((int) $this->get_courseid());
    }
}

/**
 * User preferences the format lets users set through web services.
 *
 * @return array
 */
function format_skilltree_user_preferences(): array {
    return [
        \format_skilltree\privacy\provider::PREFERENCE_VIEW => [
            'type' => PARAM_ALPHA,
            'null' => NULL_NOT_ALLOWED,
            'default' => format_skilltree::VIEW_MAP,
            'choices' => [format_skilltree::VIEW_MAP, format_skilltree::VIEW_LIST],
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ],
    ];
}

/**
 * In-place editing of section names.
 *
 * @param string $itemtype Type of the editable item.
 * @param int $itemid Section id.
 * @param mixed $newvalue New value.
 * @return inplace_editable|null
 */
function format_skilltree_inplace_editable($itemtype, $itemid, $newvalue) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/course/lib.php');
    if ($itemtype !== 'sectionname' && $itemtype !== 'sectionnamenl') {
        return null;
    }
    $section = $DB->get_record_sql(
        'SELECT s.* FROM {course_sections} s JOIN {course} c ON s.course = c.id WHERE s.id = ? AND c.format = ?',
        [$itemid, 'skilltree'],
        MUST_EXIST
    );
    // Core would cut a name such as "p<0.05" at the sign.
    $length = $DB->get_columns('course_sections')['name']->max_length;
    $newvalue = \format_skilltree\manager::plain_text((string) $newvalue, $length);
    return course_get_format($section->course)->inplace_editable_update_section_name($section, $itemtype, $newvalue);
}

/**
 * Adds the template library and the learner progress overview to the course navigation of skill tree courses.
 *
 * @param navigation_node $navigation Course administration node.
 * @param stdClass $course Course record.
 * @param context $context Course context.
 */
function format_skilltree_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if ($course->format !== 'skilltree') {
        return;
    }
    if (has_any_capability(['format/skilltree:managegraph', 'format/skilltree:savetemplate'], $context)) {
        $navigation->add(
            get_string('templatelibrary', 'format_skilltree'),
            new moodle_url('/course/format/skilltree/templates.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'format_skilltree_templates',
            new pix_icon('i/folder', '')
        );
    }
    $manages = has_capability('format/skilltree:managegraph', $context);
    $xpimport = \format_skilltree\xp_import::class;
    if ($manages && ($xpimport::is_available($course) || $xpimport::imported($course)['learners'])) {
        $navigation->add(
            get_string('importxp', 'format_skilltree'),
            new moodle_url('/course/format/skilltree/importxp.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'format_skilltree_importxp',
            new pix_icon('i/import', '')
        );
    }
    if (!has_capability('format/skilltree:viewprogress', $context)) {
        return;
    }
    $navigation->add(
        get_string('progressoverview', 'format_skilltree'),
        new moodle_url('/course/format/skilltree/progress.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'format_skilltree_progress',
        new pix_icon('i/report', '')
    );
}
