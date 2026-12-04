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
 * The study times page: tutors set how long each activity takes, by type or one at a time.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_studyplan\form\times_form;
use block_studyplan\form\type_form;
use block_studyplan\local\activity_source;
use block_studyplan\local\times_repository;
use core\output\notification;

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('block/studyplan:managetimes', $context);

$url = new moodle_url('/blocks/studyplan/times.php', ['courseid' => $courseid]);
$coursename = format_string($course->fullname, true, ['context' => $context]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('timespagetitle', 'block_studyplan') . ': ' . $coursename);
$PAGE->set_heading($coursename);

// Defaults only: the boxes show what applies when left blank, and saved times are filled in below.
$activities = activity_source::trackable($course, false);
$repository = new times_repository();

$typeform = new type_form($url, ['activities' => $activities]);
$timesform = new times_form($url, ['courseid' => $courseid, 'activities' => $activities]);
$saved = $repository->get($courseid);
$timesform->set_data(['minutes' => array_intersect_key($saved, array_flip(array_column($activities, 'cmid')))]);

if ($data = $typeform->get_data()) {
    require_sesskey();
    $count = $repository->set_for_type($courseid, $data->modname, (int) $data->minutes, (int) $USER->id);
    $message = get_string($count === 1 ? 'typeapplied_one' : 'typeapplied', 'block_studyplan', [
        'minutes' => (int) $data->minutes,
        'count' => $count,
    ]);
    redirect($url, $message, null, notification::NOTIFY_SUCCESS);
}
if ($data = $timesform->get_data()) {
    require_sesskey();
    $repository->set($courseid, times_form::to_values((array) $data->minutes, $activities), (int) $USER->id);
    redirect($url, get_string('timessaved', 'block_studyplan'), null, notification::NOTIFY_SUCCESS);
}

$output = $PAGE->get_renderer('block_studyplan');
echo $output->header();
echo $output->heading(get_string('timespagetitle', 'block_studyplan'));
echo $output->notification(get_string('timesinfo', 'block_studyplan'), notification::NOTIFY_INFO, false);
if (!$activities) {
    echo $output->notification(get_string('notrackableactivities', 'block_studyplan'), notification::NOTIFY_WARNING, false);
    echo $output->footer();
    exit;
}
echo $output->notification(get_string('timesreplannote', 'block_studyplan'), notification::NOTIFY_INFO, false);

echo $output->heading(get_string('settypeheading', 'block_studyplan'), 3);
$typeform->display();
echo $output->heading(get_string('peractivityheading', 'block_studyplan'), 3);
echo html_writer::tag('p', get_string('peractivityhelp', 'block_studyplan'));
$timesform->display();
echo $output->footer();
