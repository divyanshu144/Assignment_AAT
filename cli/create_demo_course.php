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
 * CLI script that creates an ITBK-shaped demo course, demo users and the Study Plan block.
 *
 * Usage: php blocks/studyplan/cli/create_demo_course.php --password=<password> [--shortname=ITBKDEMO]
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Moodle 4.5 keeps the plugin at <root>/blocks/studyplan; Moodle 5.x at <root>/public/blocks/studyplan.
// In 5.x the three-levels-up config.php is the loader in public/, which includes the real one.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (is_readable(__DIR__ . '/../../../config.php')) {
    require(__DIR__ . '/../../../config.php');
} else if (is_readable(__DIR__ . '/../../../../config.php')) {
    require(__DIR__ . '/../../../../config.php');
} else {
    fwrite(STDERR, "Could not find Moodle's config.php. Run this script from a Moodle install.\n");
    exit(1);
}
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options, $unrecognised] = cli_get_params(
    ['help' => false, 'shortname' => 'ITBKDEMO', 'password' => ''],
    ['h' => 'help']
);

if ($unrecognised) {
    $unrecognised = implode(PHP_EOL . '  ', $unrecognised);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognised));
}

if ($options['help']) {
    cli_writeln(<<<EOT
Create an ITBK-shaped demo course with demo users and the Study Plan block.

Options:
-h, --help          Print out this help
--shortname=STRING  Course short name (default: ITBKDEMO)
--password=STRING   Password for the demo users (required)

Example:
\$ php blocks/studyplan/cli/create_demo_course.php --password='choose-a-password'
EOT);
    exit(0);
}

if (trim((string) $options['password']) === '') {
    cli_error('The --password option is required (it is used for learner1, learner2 and tutor1).');
}

$shortname = trim((string) $options['shortname']);
if ($shortname === '') {
    cli_error('The --shortname option must not be empty.');
}

$existing = $DB->get_record('course', ['shortname' => $shortname]);

// Some generators need an admin user in the session.
\core\session\manager::set_user(get_admin());

$gen = new testing_data_generator();

if ($existing) {
    $course = $existing;
} else {
    // Course with six sections: Introduction (section 0), four chapters and Revision.
    $course = $gen->create_course([
        'fullname' => 'Q22 - 2.2 Introduction to Bookkeeping (Demo)',
        'shortname' => $shortname,
        'format' => 'topics',
        'numsections' => 5,
        'enablecompletion' => 1,
        'summary' => 'Demo course shaped like the live ITBK course, for the Study Plan block.',
    ]);

    $sectionnames = [
        0 => 'Introduction',
        1 => 'Chapter 1: The Sales System',
        2 => 'Chapter 2: VAT and Discounts',
        3 => 'Chapter 3: Coding',
        4 => 'Chapter 4: The Books of Prime Entry for Sales',
        5 => 'Revision',
    ];
    foreach ($sectionnames as $number => $name) {
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $number], '*', MUST_EXIST);
        course_update_section($course, $section, ['name' => $name]);
    }

    $manual = ['completion' => COMPLETION_TRACKING_MANUAL];
    $viewcompletion = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1];

    // Chapter topics, keyed by section number.
    $chapters = [
        1 => 'The Sales System',
        2 => 'VAT and Discounts',
        3 => 'Coding',
        4 => 'The Books of Prime Entry for Sales',
    ];

    foreach ($chapters as $number => $topic) {
        // A short label to introduce the chapter (no completion).
        $gen->create_module('label', [
            'course' => $course->id,
            'section' => $number,
            'intro' => '<p>In this chapter you will work through ' . s($topic) . '. Take your time and tick '
                . 'each activity off as you finish it.</p>',
        ]);

        // SCORM-like e-learning, modelled as a page with manual completion.
        $gen->create_module('page', [
            'course' => $course->id,
            'section' => $number,
            'name' => "E-Learning: {$topic}",
            'content' => '<p>Interactive e-learning for ' . s($topic) . '.</p>',
        ] + $manual);

        $gen->create_module('resource', [
            'course' => $course->id,
            'section' => $number,
            'name' => "Course Notes: {$topic}",
        ] + $manual);

        $gen->create_module('quiz', [
            'course' => $course->id,
            'section' => $number,
            'name' => "Quiz: {$topic}",
        ] + $viewcompletion);

        $gen->create_module('page', [
            'course' => $course->id,
            'section' => $number,
            'name' => "Activity {$number}a",
            'content' => '<p>Practice activity for ' . s($topic) . '.</p>',
        ] + $manual);
    }

    // The timed practice assessment in the Revision section (two hours).
    $gen->create_module('quiz', [
        'course' => $course->id,
        'section' => 5,
        'name' => 'Practice Assessment 1',
        'timelimit' => 7200,
    ] + $viewcompletion);
}

// Users: reuse existing accounts when the username is already taken. This section and the block
// below are idempotent, so a rerun completes anything an interrupted run left undone.
$coursecontext = context_course::instance($course->id);
$people = [
    'learner1' => ['firstname' => 'Lena', 'lastname' => 'Learner', 'role' => 'student'],
    'learner2' => ['firstname' => 'Lewis', 'lastname' => 'Learner', 'role' => 'student'],
    'tutor1' => ['firstname' => 'Tessa', 'lastname' => 'Tutor', 'role' => 'editingteacher'],
];
foreach ($people as $username => $person) {
    $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);
    if (!$user) {
        $user = $gen->create_user([
            'username' => $username,
            'password' => $options['password'],
            'firstname' => $person['firstname'],
            'lastname' => $person['lastname'],
            'email' => $username . '@example.com',
        ]);
    } else if (!empty($user->suspended)) {
        cli_writeln("Notice: existing account {$username} is suspended, so it cannot log in.");
    }
    $roleid = $DB->get_field('role', 'id', ['shortname' => $person['role']], MUST_EXIST);
    if (!is_enrolled($coursecontext, $user)) {
        $gen->enrol_user($user->id, $course->id, $person['role']);
    } else if (!user_has_role_assignment($user->id, $roleid, $coursecontext->id)) {
        role_assign($roleid, $user->id, $coursecontext->id);
    }
}

// The Study Plan block on the course page.
if (!$DB->record_exists('block_instances', ['blockname' => 'studyplan', 'parentcontextid' => $coursecontext->id])) {
    $gen->create_block('studyplan', [
        'parentcontextid' => $coursecontext->id,
        'pagetypepattern' => 'course-view-*',
        'defaultregion' => 'side-pre',
        'defaultweight' => 0,
    ]);
}

rebuild_course_cache($course->id, true);

$url = new moodle_url('/course/view.php', ['id' => $course->id]);
if ($existing) {
    cli_writeln("Course {$shortname} already exists: " . $url->out(false) . ' (users and block checked)');
} else {
    cli_writeln("Created course {$shortname}: " . $url->out(false));
}
cli_writeln('Users: learner1, learner2 (student), tutor1 (editingteacher). '
    . 'New users use the password you supplied; existing accounts were left unchanged.');
