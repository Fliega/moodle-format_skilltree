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
 * Template library of a skill tree course: save the map, apply or delete templates.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use format_skilltree\form\import_template;
use format_skilltree\output\template_library;
use format_skilltree\templates;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$templateid = optional_param('template', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$course = get_course($id);
$PAGE->set_url('/course/format/skilltree/templates.php', ['id' => $course->id]);
require_login($course);
$context = context_course::instance($course->id);
if (!has_any_capability(['format/skilltree:managegraph', 'format/skilltree:savetemplate'], $context)) {
    throw new required_capability_exception($context, 'format/skilltree:managegraph', 'nopermissions', '');
}
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);
if ($course->format !== 'skilltree') {
    throw new moodle_exception('notskilltree', 'format_skilltree', $courseurl);
}

$url = new moodle_url('/course/format/skilltree/templates.php', ['id' => $course->id]);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$title = get_string('templatelibrary', 'format_skilltree');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title, $url);

if ($action === 'save') {
    require_sesskey();
    require_capability('format/skilltree:savetemplate', $context);
    // Cleaned in templates::save(), which keeps texts such as "p<0.05" complete.
    $name = required_param('name', PARAM_RAW);
    $description = optional_param('description', '', PARAM_RAW);
    templates::save((int) $course->id, $name, $description, (int) $USER->id);
    redirect($url, get_string('templatesaved', 'format_skilltree'), null, notification::NOTIFY_SUCCESS);
}

$importform = null;
if (has_capability('format/skilltree:savetemplate', $context)) {
    $importform = new import_template($url->out(false), ['courseid' => (int) $course->id]);
    if ($importform->get_data()) {
        try {
            $newid = templates::import((string) $importform->get_file_content('templatefile'), (int) $course->id, (int) $USER->id);
            $imported = $DB->get_field(templates::TABLE, 'name', ['id' => $newid]);
            $message = get_string('templateimported', 'format_skilltree', format_string($imported));
            redirect($url, $message, null, notification::NOTIFY_SUCCESS);
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, notification::NOTIFY_ERROR);
        }
    }
}

if ($action === 'export') {
    $template = $DB->get_record(templates::TABLE, ['id' => $templateid], '*', MUST_EXIST);
    send_file(templates::export($template), templates::export_filename($template), 0, 0, true, true, 'application/json');
}

if ($action === 'delete' && $confirm && !$DB->record_exists(templates::TABLE, ['id' => $templateid])) {
    // A second click, or somebody else was quicker. The template is gone, as asked for.
    redirect($url);
}

if ($action === 'apply' || $action === 'delete') {
    $template = $DB->get_record(templates::TABLE, ['id' => $templateid], '*', MUST_EXIST);
    if ($action === 'apply') {
        require_capability('format/skilltree:managegraph', $context);
    } else if (!templates::can_delete($template, $context, (int) $USER->id)) {
        throw new required_capability_exception($context, 'format/skilltree:managetemplates', 'nopermissions', '');
    }
    $name = format_string($template->name, true, ['context' => context_system::instance()]);
    if ($confirm && confirm_sesskey()) {
        if ($action === 'apply') {
            $count = templates::apply((int) $course->id, (int) $template->id);
            redirect($courseurl, get_string('templateapplied', 'format_skilltree', $count), null, notification::NOTIFY_SUCCESS);
        }
        templates::delete((int) $template->id, (int) $course->id);
        redirect($url, get_string('templatedeleted', 'format_skilltree', $name), null, notification::NOTIFY_SUCCESS);
    }
    $a = (object) ['name' => $name, 'count' => (int) $template->skillcount];
    $continue = new moodle_url($url, ['action' => $action, 'template' => $template->id, 'confirm' => 1]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirm' . $action . 'template', 'format_skilltree', $a),
        new single_button(
            $continue,
            get_string($action . 'template', 'format_skilltree'),
            'post',
            single_button::BUTTON_PRIMARY
        ),
        $url
    );
    echo $OUTPUT->footer();
    die();
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$library = new template_library($course);
$data = $library->export_for_template($OUTPUT);
$data['canimport'] = $importform !== null;
$data['importform'] = $importform ? $importform->render() : '';
echo $OUTPUT->render_from_template('format_skilltree/template_library', $data);
echo $OUTPUT->footer();
