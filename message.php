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
 * Message the learners who are behind: one note from the tutor to each of them.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_studyplan\form\message_form;
use block_studyplan\local\messenger;
use core\notification;

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('block/studyplan:viewreports', $context);
// Core checks this site-wide when sending, so it is checked the same way here.
require_capability('moodle/site:sendmessage', context_system::instance());

// Reads (and remembers) the group picked on the overview; the recipients are checked against it again below.
$groupid = (int) groups_get_course_group($course, true);
$params = ['courseid' => $courseid] + ($groupid ? ['group' => $groupid] : []);
$url = new moodle_url('/blocks/studyplan/message.php', $params);
$overviewurl = new moodle_url('/blocks/studyplan/overview.php', $params);

$coursename = format_string($course->fullname, true, ['context' => $context]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('messagepagetitle', 'block_studyplan') . ': ' . $coursename);
$PAGE->set_heading($coursename);

if (empty($CFG->messaging)) {
    $output = $PAGE->get_renderer('block_studyplan');
    echo $output->header();
    echo $output->heading(get_string('messagepagetitle', 'block_studyplan'));
    echo $output->notification(get_string('messagingoff', 'block_studyplan'), \core\output\notification::NOTIFY_INFO, false);
    echo $output->continue_button($overviewurl);
    echo $output->footer();
    exit;
}

$recipients = messenger::recipients($course, $groupid);
$form = new message_form($url, ['recipients' => array_values($recipients)]);

if ($form->is_cancelled()) {
    redirect($overviewurl);
}
if ($data = $form->get_data()) {
    require_sesskey();
    // Who is behind is worked out again here, so someone who caught up since the page opened is left alone.
    $result = messenger::send($course, $groupid, trim($data->message), $USER);
    if ($result['sent'] + $result['failed'] === 0) {
        notification::info(get_string('messagenobody', 'block_studyplan'));
    }
    if ($result['sent'] > 0) {
        $string = $result['sent'] === 1 ? 'messagesent_one' : 'messagesent';
        notification::success(get_string($string, 'block_studyplan', $result['sent']));
    }
    if ($result['failed'] > 0) {
        notification::warning(
            $result['failed'] === 1
                ? get_string('messagenotsent_one', 'block_studyplan')
                : get_string('messagenotsent', 'block_studyplan', $result['failed'])
        );
    }
    redirect($overviewurl);
}

$output = $PAGE->get_renderer('block_studyplan');
echo $output->header();
echo $output->heading(get_string('messagepagetitle', 'block_studyplan'));
if ($recipients) {
    $form->display();
} else {
    echo $output->notification(get_string('messagenobody', 'block_studyplan'), \core\output\notification::NOTIFY_INFO, false);
    echo $output->continue_button($overviewurl);
}
echo $output->footer();
