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
 * Custom report source for the skill progress of learners.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\reportbuilder\datasource;

use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use format_skilltree\reportbuilder\local\entities\skill;
use format_skilltree\reportbuilder\local\entities\skill_progress as skill_progress_entity;

/**
 * One row per learner and skill in courses that use the skill tree format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class skill_progress extends datasource {
    /**
     * User facing name of the report source.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('rb_source_skillprogress', 'format_skilltree');
    }

    /**
     * Initialises the report source.
     */
    protected function initialise(): void {
        $progress = new skill_progress_entity();
        $progressalias = $progress->get_table_alias('format_skilltree_progress');
        $this->set_main_table('format_skilltree_progress', $progressalias);
        $this->add_entity($progress);

        $skill = new skill();
        $sectionsalias = $skill->get_table_alias('course_sections');
        $nodesalias = $skill->get_table_alias('format_skilltree_nodes');
        $this->add_entity($skill->add_joins([
            "JOIN {course_sections} {$sectionsalias} ON {$sectionsalias}.id = {$progressalias}.sectionid",
            "LEFT JOIN {format_skilltree_nodes} {$nodesalias} ON {$nodesalias}.sectionid = {$progressalias}.sectionid",
        ]));

        $course = new course();
        $coursealias = $course->get_table_alias('course');
        $this->add_entity($course->add_join(
            "JOIN {course} {$coursealias} ON {$coursealias}.id = {$progressalias}.courseid"
        ));

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join(
            "JOIN {user} {$useralias} ON {$useralias}.id = {$progressalias}.userid AND {$useralias}.deleted = 0"
        ));

        $this->add_all_from_entities();
    }

    /**
     * Columns added to a new report.
     *
     * @return string[]
     */
    public function get_default_columns(): array {
        return [
            'course:coursefullnamewithlink',
            'user:fullnamewithlink',
            'skill:name',
            'skill:tier',
            'skill_progress:state',
            'skill_progress:percent',
            'skill_progress:xp',
        ];
    }

    /**
     * Column sorting of a new report.
     *
     * @return int[]
     */
    public function get_default_column_sorting(): array {
        return [
            'course:coursefullnamewithlink' => SORT_ASC,
            'user:fullnamewithlink' => SORT_ASC,
            'skill:name' => SORT_ASC,
        ];
    }

    /**
     * Filters added to a new report.
     *
     * @return string[]
     */
    public function get_default_filters(): array {
        return [
            'user:fullname',
            'skill:tier',
            'skill_progress:state',
        ];
    }

    /**
     * Conditions added to a new report.
     *
     * @return string[]
     */
    public function get_default_conditions(): array {
        return [
            'course:fullname',
        ];
    }
}
