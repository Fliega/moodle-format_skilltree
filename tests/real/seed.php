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
 * Creates the course and the people of the test plan (docs/TEST_PLAN.md). For test sites only.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

[$options] = cli_get_params(['help' => false, 'password' => '', 'learners' => 300, 'skills' => 24], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Usage: php seed.php --password=<password of the test accounts> [--learners=300] [--skills=24]');
    exit(0);
}
if (empty($CFG->debugdeveloper)) {
    cli_error('Only for test sites: switch on developer debugging first.');
}
if ($DB->record_exists('course', ['shortname' => 'TREETEST'])) {
    cli_error('The course TREETEST exists already. Delete it and the users st_* first.');
}
$learnercount = max(12, (int) $options['learners']);
$skillcount = max(12, (int) $options['skills']);

\core\session\manager::set_user(get_admin());
set_config('enablecompletion', 1);
set_config('enableavailability', 1);
$generator = new testing_data_generator();
mt_srand(42);

// People. The first names are awkward on purpose.
$hash = hash_internal_user_password($options['password']);
$firstnames = ['Anna', 'Zoë', 'Łukasz', 'Mehmet', 'Priya', 'Jürgen', 'Chloé', 'Søren', 'Ngọc', '王', 'محمد', 'Иван'];
$special = [1 => ['<b>Ann</b>', 'Tag'], 2 => ['Ann" onmouseover="alert(1)', 'Quote'], 3 => ['Maximiliana', 'von und zu Hohenlohe']];
$adduser = static function (string $username, string $first, string $last) use ($generator, $hash, $DB): int {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object) [
        'id' => $user->id, 'firstname' => $first, 'lastname' => $last, 'password' => $hash,
    ]);
    return (int) $user->id;
};
$learners = [];
for ($i = 1; $i <= $learnercount; $i++) {
    [$first, $last] = $special[$i] ?? [$firstnames[$i % count($firstnames)], 'Learner ' . $i];
    $learners[$i] = $adduser('st_s' . $i, $first, $last);
}
$teacher = $adduser('st_teacher', 'Erika', 'Editing');
$tutor = $adduser('st_tutor', 'Tom', 'Tutor');
$nogroup = $adduser('st_nogroup', 'Nora', 'Nogroup');
$adduser('st_outsider', 'Otto', 'Outsider');

// Course with separate groups. The last five learners are in no group.
$course = $generator->create_course([
    'shortname' => 'TREETEST',
    'fullname' => 'Statistics A & B: p < 0.05 in practice',
    'format' => 'skilltree',
    'numsections' => $skillcount,
    'enablecompletion' => 1,
    'groupmode' => SEPARATEGROUPS,
    'startdate' => time() - 40 * DAYSECS,
]);
$generator->enrol_user($teacher, $course->id, 'editingteacher');
$generator->enrol_user($tutor, $course->id, 'teacher');
$generator->enrol_user($nogroup, $course->id, 'teacher');
$groups = [];
foreach (['Lab 1', 'Lab "B" & <i>co</i>', 'Lab 3', 'Lab 4', 'Lab 5', 'Lab 6'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name])->id;
}
groups_add_member($groups[0], $tutor);

// Every skill has a page to read, a page to mark as done and a graded report.
$manual = ['completion' => COMPLETION_TRACKING_MANUAL];
$viewed = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1];
$graded = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionusegrade' => 1, 'grade' => 100];
$names = ['Mean & median', 'Is p < 0.05?', 'Verteilungen für Anfänger', '统计', 'Σ and √', 'A "quoted" name'];
$readings = [];
$reports = [];
for ($skill = 1; $skill <= $skillcount; $skill++) {
    $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $skill]);
    course_update_section($course, $section, ['name' => $names[$skill % count($names)] . ' ' . $skill]);
    $base = ['course' => $course->id, 'section' => $skill];
    $readings[$skill][] = $generator->create_module('page', $base + $viewed + ['name' => "Reading $skill"])->cmid;
    $readings[$skill][] = $generator->create_module('page', $base + $manual + ['name' => "Exercise $skill"])->cmid;
    $reports[$skill] = $generator->create_module('assign', $base + $graded + ['name' => "Report $skill: n < 30"])->cmid;
}
$generator->create_module('page', ['course' => $course->id, 'section' => 2, 'name' => 'Hidden solution', 'visible' => 0] + $viewed);
if (core_component::get_component_directory('mod_subsection')) {
    \core\plugininfo\mod::enable_plugin('subsection', 1);
    $subsection = $generator->create_module('subsection', ['course' => $course->id, 'section' => 5, 'name' => 'Extra practice']);
    $delegated = $DB->get_record('course_sections', ['component' => 'mod_subsection', 'itemid' => $subsection->id]);
    $generator->create_module('page', ['course' => $course->id, 'section' => $delegated->section,
        'name' => 'Practice in a subsection'] + $manual);
}
$DB->set_field('course_sections', 'visible', 0, ['course' => $course->id, 'section' => $skillcount]);
rebuild_course_cache($course->id, true);

// The map: three rows of four skills, then chains. Skill 6 needs one of two, 7 a grade, 8 can be tested out, 9 is a side-quest.
$sections = $DB->get_records_menu('course_sections', ['course' => $course->id], 'section', 'section, id');
$tiers = ['foundation', 'core', 'elective', 'capstone'];
$nodes = [];
$edges = [];
for ($skill = 1; $skill <= $skillcount; $skill++) {
    $nodes[$skill] = [
        'sectionid' => (int) $sections[$skill],
        'posx' => 40 + 260 * (($skill - 1) % 4),
        'posy' => 40 + 180 * intdiv($skill - 1, 4),
        'nodetier' => $tiers[min(3, intdiv(4 * ($skill - 1), $skillcount))],
        'xppoints' => 10 * $skill,
    ];
    if ($skill > 4) {
        $edges[] = ['fromsectionid' => (int) $sections[$skill - 4], 'tosectionid' => (int) $sections[$skill],
            'edgetype' => $skill === 6 ? 'or' : 'and', 'syncavailability' => $skill % 2];
    }
}
$edges[] = [
    'fromsectionid' => (int) $sections[1], 'tosectionid' => (int) $sections[6], 'edgetype' => 'or', 'syncavailability' => 0,
];
$edges[] = ['fromsectionid' => (int) $sections[3], 'tosectionid' => (int) $sections[4], 'edgetype' => 'recommended',
    'syncavailability' => 0];
$nodes[7]['masteryrule'] = '{"type":"grade","min":60}';
$nodes[8]['testoutcmid'] = (int) $reports[8];
$nodes[8]['testoutmingrade'] = 90;
$nodes[9]['issidequest'] = 1;
\format_skilltree\manager::save_graph((int) $course->id, array_values($nodes), $edges);

foreach ($learners as $i => $userid) {
    $generator->enrol_user($userid, $course->id, 'student');
    if ($i <= $learnercount - 5) {
        groups_add_member($groups[($i - 1) % 6], $userid);
    }
}

// Progress: a tenth has not started, the others are at different places. The map is worked out once at the end instead of
// after each of the 10,000 completions, therefore the course has another format meanwhile.
$DB->set_field('course', 'format', 'topics', ['id' => $course->id]);
rebuild_course_cache($course->id, true);
$course = get_course($course->id);
$completion = new completion_info($course);
$modinfo = get_fast_modinfo($course);
foreach ($learners as $i => $userid) {
    if ($i % 10 === 0) {
        continue;
    }
    $reach = 1 + ($i * 5 + intdiv($i, 7)) % ($skillcount - 1);
    for ($skill = 1; $skill <= $reach; $skill++) {
        $completion->update_state($modinfo->get_cm($readings[$skill][0]), COMPLETION_COMPLETE, $userid, true);
        $completion->update_state($modinfo->get_cm($readings[$skill][1]), COMPLETION_COMPLETE, $userid);
        if ($i % 3 !== 0 || $skill < $reach) {
            $cm = $modinfo->get_cm($reports[$skill]);
            $assign = new assign(\context_module::instance($cm->id), $cm, $course);
            $assign->save_grade($userid, (object) [
                'grade' => [100, 95, 82, 64, 35][($i + $skill) % 5],
                'attemptnumber' => -1,
                'addattempt' => 0,
                'workflowstate' => '',
                'applytoall' => 0,
            ]);
        }
    }
}
$DB->set_field('course', 'format', 'skilltree', ['id' => $course->id]);
rebuild_course_cache($course->id, true);
$course = get_course($course->id);
\format_skilltree\progress_store::refresh_course($course);
foreach ($learners as $userid) {
    \format_skilltree\awards::check_user($course, $userid);
}
purge_all_caches();

cli_writeln("Course {$course->id} (TREETEST): {$learnercount} learners st_s1 to st_s{$learnercount}, " .
    'st_teacher, st_tutor (Lab 1), st_nogroup, st_outsider.');
cli_writeln('Mastered skills: ' .
    $DB->count_records('format_skilltree_progress', ['courseid' => $course->id, 'state' => 'mastered']) .
    ', awards: ' . $DB->count_records('format_skilltree_awards', ['courseid' => $course->id]));
