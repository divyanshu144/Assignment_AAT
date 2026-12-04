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
 * The class overview page: how every learner in the course is doing against their study plan.
 *
 * Read-only, so there is nothing to protect with a session key.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_studyplan\local\overview;
use block_studyplan\output\overview_page;

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$filter = optional_param('filter', 'all', PARAM_ALPHA);
if (!in_array($filter, overview::FILTERS, true)) {
    $filter = 'all';
}
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('block/studyplan:viewreports', $context);

// Reads (and remembers) the group picked in the menu; false when the course has no groups.
$groupid = (int) groups_get_course_group($course, true);

$baseurl = new moodle_url('/blocks/studyplan/overview.php', ['courseid' => $courseid, 'filter' => $filter]);
$url = new moodle_url($baseurl, $groupid ? ['group' => $groupid] : []);
$coursename = format_string($course->fullname, true, ['context' => $context]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('classoverview', 'block_studyplan') . ': ' . $coursename);
$PAGE->set_heading($coursename);

$output = $PAGE->get_renderer('block_studyplan');
echo $output->header();
echo $output->heading(get_string('classoverview', 'block_studyplan'));
groups_print_course_menu($course, $baseurl);
echo $output->render(new overview_page($course, overview::rows($course, $filter, $groupid), $filter, $url));
echo $output->footer();
