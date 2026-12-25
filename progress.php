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
 * Learner progress overview of a skill tree course.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_skilltree\output\progress_overview;

require(__DIR__ . '/../../../config.php');

$id = required_param('id', PARAM_INT);
$status = optional_param('status', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

$course = get_course($id);
$PAGE->set_url('/course/format/skilltree/progress.php', ['id' => $course->id]);
require_login($course);
$context = context_course::instance($course->id);
require_capability('format/skilltree:viewprogress', $context);
if ($course->format !== 'skilltree') {
    throw new moodle_exception('notskilltree', 'format_skilltree', new moodle_url('/course/view.php', ['id' => $course->id]));
}

$url = new moodle_url('/course/format/skilltree/progress.php', ['id' => $course->id]);
if ($status !== '') {
    $url->param('status', $status);
}
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$title = get_string('progressoverview', 'format_skilltree');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$groupid = progress_overview::visible_group($course);
$overview = new progress_overview($course, $groupid, $status, $page);

if ($download !== '') {
    $data = $overview->download_rows();
    $filename = clean_filename(format_string($course->shortname) . '-' . get_string('progressoverview', 'format_skilltree'));
    \core\dataformat::download_data($filename, $download, $data['columns'], new ArrayIterator($data['rows']));
    die();
}

\format_skilltree\event\progress_viewed::create(['context' => $context, 'courseid' => $course->id])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('progressoverview', 'format_skilltree'));
if ($groupid === progress_overview::NO_GROUP) {
    echo $OUTPUT->notification(get_string('notingroup', 'format_skilltree'), \core\output\notification::NOTIFY_INFO);
} else {
    echo html_writer::div(groups_print_course_menu($course, $url, true), 'st-progress-groups mb-3');
}
echo $OUTPUT->render_from_template('format_skilltree/progress_overview', $overview->export_for_template($OUTPUT));
echo $OUTPUT->footer();
