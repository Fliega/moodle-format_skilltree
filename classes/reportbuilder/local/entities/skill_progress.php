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
 * Report Builder entity for the stored progress of a learner in a skill.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Skill progress entity: state, completed activities, progress percentage, XP earned and last change.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class skill_progress extends base {
    /** @var string[] States in learning order, the values of the progress class state constants. */
    public const STATES = ['locked', 'available', 'in_progress', 'mastered'];

    /**
     * Database tables that this entity uses.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [
            'format_skilltree_progress',
        ];
    }

    /**
     * The default title for this entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('rb_entity_skillprogress', 'format_skilltree');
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
     * State names for select filters.
     *
     * @return lang_string[]
     */
    public static function state_options(): array {
        $options = [];
        foreach (self::STATES as $state) {
            $options[$state] = new lang_string('state_' . $state, 'format_skilltree');
        }
        return $options;
    }

    /**
     * SQL for the progress percentage of a row.
     *
     * @return string
     */
    protected function percent_sql(): string {
        $alias = $this->get_table_alias('format_skilltree_progress');
        return "CASE WHEN {$alias}.total > 0 THEN 100.0 * {$alias}.done / {$alias}.total ELSE 0 END";
    }

    /**
     * SQL that is 1 for a mastered skill and 0 otherwise.
     *
     * @return string
     */
    protected function mastered_sql(): string {
        $alias = $this->get_table_alias('format_skilltree_progress');
        return "CASE WHEN {$alias}.state = 'mastered' THEN 1 ELSE 0 END";
    }

    /**
     * All columns of the entity.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('format_skilltree_progress');
        $entity = $this->get_entity_name();

        $columns[] = (new column('state', new lang_string('rb_state', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.state")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $state): string {
                return in_array($state, self::STATES, true) ? get_string('state_' . $state, 'format_skilltree') : '';
            });

        $columns[] = (new column('mastered', new lang_string('state_mastered', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_BOOLEAN)
            ->add_field($this->mastered_sql(), 'mastered')
            ->set_is_sortable(true)
            ->add_callback([format::class, 'boolean_as_text']);

        $columns[] = (new column('done', new lang_string('rb_done', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.done")
            ->set_is_sortable(true);

        $columns[] = (new column('total', new lang_string('rb_total', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.total")
            ->set_is_sortable(true);

        $columns[] = (new column('percent', new lang_string('rb_percent', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_FLOAT)
            ->add_field($this->percent_sql(), 'percent')
            ->set_is_sortable(true)
            ->add_callback([format::class, 'percent']);

        $columns[] = (new column('xp', new lang_string('rb_xpearned', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.xp")
            ->set_is_sortable(true);

        $columns[] = (new column('timemodified', new lang_string('rb_timemodified', 'format_skilltree'), $entity))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$alias}.timemodified")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        return $columns;
    }

    /**
     * All filters of the entity.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_table_alias('format_skilltree_progress');
        $entity = $this->get_entity_name();

        $filters[] = (new filter(
            select::class,
            'state',
            new lang_string('rb_state', 'format_skilltree'),
            $entity,
            "{$alias}.state"
        ))
            ->add_joins($this->get_joins())
            ->set_options(self::state_options());

        $filters[] = (new filter(
            boolean_select::class,
            'mastered',
            new lang_string('state_mastered', 'format_skilltree'),
            $entity,
            $this->mastered_sql()
        ))->add_joins($this->get_joins());

        $filters[] = (new filter(
            number::class,
            'percent',
            new lang_string('rb_percent', 'format_skilltree'),
            $entity,
            $this->percent_sql()
        ))->add_joins($this->get_joins());

        $filters[] = (new filter(
            number::class,
            'xp',
            new lang_string('rb_xpearned', 'format_skilltree'),
            $entity,
            "{$alias}.xp"
        ))->add_joins($this->get_joins());

        $filters[] = (new filter(
            date::class,
            'timemodified',
            new lang_string('rb_timemodified', 'format_skilltree'),
            $entity,
            "{$alias}.timemodified"
        ))
            ->add_joins($this->get_joins())
            ->set_limited_operators([
                date::DATE_ANY,
                date::DATE_CURRENT,
                date::DATE_LAST,
                date::DATE_RANGE,
            ]);

        return $filters;
    }
}
