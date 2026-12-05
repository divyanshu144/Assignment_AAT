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

namespace block_studyplan\task;

use block_studyplan\local\course_block;
use block_studyplan\local\plan_repository;
use block_studyplan\local\plan_service;
use block_studyplan\local\reminder;

/**
 * Sends the weekly study reminder to every learner who asked for it and is due one.
 *
 * Runs hourly, so each learner gets theirs around Monday 07:00 in their own timezone. Who is due is decided
 * by reminder::is_due(); this task adds who is still eligible: enrolled, in a course they can see that still shows
 * the block, with an exam that has not passed and something left to do.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_weekly_reminders extends \core\task\scheduled_task {
    /**
     * The task's name in the admin list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskweeklyreminders', 'block_studyplan');
    }

    /**
     * Send the reminders that are due.
     */
    public function execute(): void {
        global $DB;

        $now = \core\di::get(\core\clock::class)->time();
        $plans = new plan_repository();
        $bycourse = [];
        foreach ($DB->get_records('block_studyplan_plan', ['remindweekly' => 1], 'courseid ASC, id ASC') as $plan) {
            $bycourse[(int) $plan->courseid][] = $plan;
        }

        $sent = 0;
        foreach ($bycourse as $courseid => $courseplans) {
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$course || !course_block::is_visible($courseid)) {
                continue;
            }
            $service = new plan_service($course);
            foreach ($courseplans as $plan) {
                try {
                    if ($this->remind($course, $service, $plan, $now)) {
                        $plans->mark_reminded((int) $plan->id, $now);
                        $sent++;
                    }
                } catch (\Throwable $e) {
                    // One learner's problem (even a TypeError) must not stop everyone else's reminder, now or on
                    // later runs. It is printed so it shows in the cron output and the task log.
                    mtrace("Weekly study reminder failed for plan {$plan->id}, user {$plan->userid}: " . $e->getMessage());
                }
            }
        }
        mtrace("Sent {$sent} weekly study reminder(s).");
    }

    /**
     * Send one learner's reminder, if they are due it and still eligible.
     *
     * @param \stdClass $course The course.
     * @param plan_service $service The course's plan service.
     * @param \stdClass $plan The learner's plan row.
     * @param int $now Current time.
     * @return bool Whether a reminder was sent.
     */
    protected function remind(\stdClass $course, plan_service $service, \stdClass $plan, int $now): bool {
        global $DB;

        $user = $DB->get_record('user', ['id' => $plan->userid, 'deleted' => 0, 'suspended' => 0]);
        if (!$user || !reminder::is_due($plan, $user, $now)) {
            return false;
        }
        $context = \context_course::instance($course->id);
        if (
            !($course->visible || has_capability('moodle/course:viewhiddencourses', $context, $user))
            || !is_enrolled($context, $user, 'block/studyplan:plan', true)
        ) {
            return false;
        }

        $summary = $service->summary((int) $user->id);
        if ($summary->examstate === 'passed' || $summary->remaining === 0) {
            return false;
        }
        return (bool) message_send(reminder::message($course, $user, $summary));
    }
}
