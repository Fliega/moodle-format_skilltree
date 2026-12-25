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
 * Takes over the points of the Level Up XP block, after a confirmation.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use format_skilltree\xp_import;

require(__DIR__ . '/../../../config.php');

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
$url = new moodle_url('/course/format/skilltree/importxp.php', ['id' => $course->id]);
$PAGE->set_url($url);
require_login($course);
$context = context_course::instance($course->id);
require_capability('format/skilltree:managegraph', $context);
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);
if ($course->format !== 'skilltree') {
    throw new moodle_exception('notskilltree', 'format_skilltree', $courseurl);
}
$imported = xp_import::imported($course);
if (!$imported['learners'] && !xp_import::is_available($course)) {
    throw new moodle_exception('importxp_none', 'format_skilltree', $courseurl);
}

if ($action === 'run' && xp_import::is_available($course)) {
    require_sesskey();
    $count = xp_import::run($course);
    redirect($courseurl, get_string('importxp_done', 'format_skilltree', $count), null, notification::NOTIFY_SUCCESS);
}
if ($action === 'undo') {
    require_sesskey();
    xp_import::undo($course);
    redirect($courseurl, get_string('importxp_undone', 'format_skilltree'), null, notification::NOTIFY_SUCCESS);
}

$title = get_string('importxp', 'format_skilltree');
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title, $url);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if ($imported['learners']) {
    $message = get_string('importxp_already', 'format_skilltree', (object) $imported);
    echo $OUTPUT->notification($message, notification::NOTIFY_INFO, false);
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'undo']), get_string('importxp_undo', 'format_skilltree'));
}
if (xp_import::is_available($course)) {
    echo $OUTPUT->confirm(
        get_string('importxp_confirm', 'format_skilltree', (object) xp_import::find($course)),
        new single_button(new moodle_url($url, ['action' => 'run']), get_string('importxp_button', 'format_skilltree')),
        $courseurl
    );
}
echo $OUTPUT->footer();
