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
 * The full study plan page: summary, every week, settings and re-plan.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_studyplan\form\settings_form;
use block_studyplan\local\plan_repository;
use block_studyplan\local\plan_service;
use block_studyplan\output\plan_page;

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('block/studyplan:plan', $context);
if (!is_enrolled($context, $USER, 'block/studyplan:plan', true)) {
    throw new \moodle_exception('notenrolledlearner', 'block_studyplan', new moodle_url('/course/view.php', ['id' => $courseid]));
}

$url = new moodle_url('/blocks/studyplan/plan.php', ['courseid' => $courseid]);
$coursename = format_string($course->fullname, true, ['context' => $context]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('blocktitle', 'block_studyplan') . ': ' . $coursename);
$PAGE->set_heading($coursename);

$service = new plan_service($course);
$existing = (new plan_repository())->get($USER->id, $courseid);

// Re-plan from today, keeping the settings the learner already has.
if (optional_param('action', '', PARAM_ALPHA) === 'replan') {
    require_sesskey();
    if ($existing) {
        $examdate = $existing->examdate === null ? null : (int) $existing->examdate;
        $service->create_or_replan($USER->id, $examdate, (int) $existing->minutesperweek);
        redirect($url, get_string('planrebuilt', 'block_studyplan'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url);
}

// Turn the weekly reminder on or off. It is its own control because saving the settings re-plans.
if (optional_param('action', '', PARAM_ALPHA) === 'reminder') {
    require_sesskey();
    if ($existing) {
        (new plan_repository())->set_reminder($USER->id, $courseid, optional_param('remindweekly', 0, PARAM_BOOL));
        redirect($url, get_string('remindersaved', 'block_studyplan'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url);
}

$defaulthours = $existing ? $existing->minutesperweek / 60 : ($service->suggested_hours() ?? 5);
$form = new settings_form($url, [
    'courseid' => $courseid,
    'defaulthours' => $defaulthours,
    'haveplan' => (bool) $existing,
    'examdate' => $existing->examdate ?? null,
]);
if ($existing) {
    $form->set_data([
        'examdate' => $existing->examdate ?? 0,
        'nodate' => $existing->examdate === null ? 1 : 0,
        'hours' => format_float($defaulthours, -1),
    ]);
}

if ($data = $form->get_data()) {
    $examdate = empty($data->nodate) ? (int) $data->examdate : null;
    $minutes = (int) round($data->hours * 60);
    $service->create_or_replan($USER->id, $examdate, $minutes, !$existing && !empty($data->remindweekly));
    if ($existing) {
        redirect($url, get_string('planrebuilt', 'block_studyplan'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url);
}

$output = $PAGE->get_renderer('block_studyplan');
echo $output->header();
echo $output->render(new plan_page(
    $course,
    $service->summary($USER->id),
    $form->render(),
    (bool) ($existing->remindweekly ?? false)
));
echo $output->footer();
