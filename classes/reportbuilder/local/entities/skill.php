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
 * Report Builder entity for skills: the course sections shown as nodes on the skill map.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\reportbuilder\local\entities;

use context_course;
use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use format_skilltree\graph\progress;
use lang_string;
use stdClass;

/**
 * Skill entity: name, position, tier, XP reward and mastery rule.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class skill extends base {
    /** @var string[] Tiers in map order. */
    public const TIERS = ['foundation', 'core', 'elective', 'capstone'];

    /**
     * Database tables that this entity uses.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [
            'course_sections',
            'format_skilltree_nodes',
        ];
    }

    /**
     * The default title for this entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('rb_entity_skill', 'format_skilltree');
    }

    /**
     * Initialises the entity.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->get_all_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Tier names for select filters.
     *
     * @return lang_string[]
     */
    public static function tier_options(): array {
        $options = [];
        foreach (self::TIERS as $tier) {
            $options[$tier] = new lang_string('tier_' . $tier, 'format_skilltree');
        }
        return $options;
    }

    /**
     * All columns of the entity.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $sections = $this->get_table_alias('course_sections');
        $nodes = $this->get_table_alias('format_skilltree_nodes');

        $columns[] = (new column('name', new lang_string('rb_skillname', 'format_skilltree'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$sections}.name, {$sections}.section, {$sections}.course")
            ->set_is_sortable(true, ["{$sections}.section"])
            ->add_callback([self::class, 'format_name']);

        $columns[] = (new column('position', new lang_string('rb_position', 'format_skilltree'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$sections}.section")
            ->set_is_sortable(true);

        $columns[] = (new column('tier', new lang_string('nodetier', 'format_skilltree'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$nodes}.nodetier")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $tier): string {
                return in_array($tier, self::TIERS, true) ? get_string('tier_' . $tier, 'format_skilltree') : '';
            });

        $columns[] = (new column('xpreward', new lang_string('xppoints', 'format_skilltree'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$nodes}.xppoints")
            ->set_is_sortable(true);

        $columns[] = (new column('masteryrule', new lang_string('masteryrule', 'format_skilltree'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$nodes}.masteryrule")
            ->set_is_sortable(false)
            ->add_callback([self::class, 'format_rule']);

        return $columns;
    }

    /**
     * All filters of the entity.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $sections = $this->get_table_alias('course_sections');
        $nodes = $this->get_table_alias('format_skilltree_nodes');

        $filters[] = (new filter(
            text::class,
            'name',
            new lang_string('rb_skillname', 'format_skilltree'),
            $this->get_entity_name(),
            "{$sections}.name"
        ))->add_joins($this->get_joins());

        $filters[] = (new filter(
            select::class,
            'tier',
            new lang_string('nodetier', 'format_skilltree'),
            $this->get_entity_name(),
            "{$nodes}.nodetier"
        ))
            ->add_joins($this->get_joins())
            ->set_options(self::tier_options());

        $filters[] = (new filter(
            number::class,
            'xpreward',
            new lang_string('xppoints', 'format_skilltree'),
            $this->get_entity_name(),
            "{$nodes}.xppoints"
        ))->add_joins($this->get_joins());

        return $filters;
    }

    /**
     * Section name, or the default "Skill N" name when the section has none.
     *
     * @param string|null $name Stored section name.
     * @param stdClass $row Row with section and course.
     * @return string
     */
    public static function format_name(?string $name, stdClass $row): string {
        if ($name !== null && $name !== '') {
            return format_string($name, true, ['context' => context_course::instance((int) $row->course)]);
        }
        if (!isset($row->section)) {
            return '';
        }
        if ((int) $row->section === 0) {
            return get_string('section0name', 'format_skilltree');
        }
        return get_string('skillname', 'format_skilltree', (int) $row->section);
    }

    /**
     * Mastery rule in words.
     *
     * @param string|null $json Stored rule.
     * @return string
     */
    public static function format_rule(?string $json): string {
        $rule = progress::decode_rule($json);
        if ($rule['type'] === 'grade') {
            return get_string('rb_rule_grade', 'format_skilltree', (int) $rule['min']);
        }
        return get_string('masteryrule_completion', 'format_skilltree');
    }
}
