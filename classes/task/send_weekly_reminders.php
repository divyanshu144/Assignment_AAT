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

use block_studyplan\local\plan_repository;
use block_studyplan\local\plan_service;
use block_studyplan\local\reminder;

/**
 * Sends the weekly study reminder to every learner who asked for it and is due one.
 *
 * Runs hourly, so each learner gets theirs around Monday 07:00 in their own timezone. Who is due is decided
 * by reminder::is_due(); this task adds who is still eligible: enrolled, in a course that still shows the
 * block, with an exam that has not passed and something left to do.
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
            if (!$course || !$this->block_is_visible($courseid)) {
                continue;
            }
            $service = new plan_service($course);
            foreach ($courseplans as $plan) {
                try {
                    if ($this->remind($course, $service, $plan, $now)) {
                        $plans->mark_reminded((int) $plan->id, $now);
                        $sent++;
                    }
                } catch (\Exception $e) {
                    // One learner's problem must not stop everyone else's reminder.
                    debugging($e->getMessage(), DEBUG_DEVELOPER, $e->getTrace());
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
    private function remind(\stdClass $course, plan_service $service, \stdClass $plan, int $now): bool {
        global $DB;

        $user = $DB->get_record('user', ['id' => $plan->userid, 'deleted' => 0, 'suspended' => 0]);
        if (!$user || !reminder::is_due($plan, $user, $now)) {
            return false;
        }
        $context = \context_course::instance($course->id);
        if (!is_enrolled($context, $user, 'block/studyplan:plan', true)) {
            return false;
        }

        $summary = $service->summary((int) $user->id);
        if ($summary->examstate === 'passed' || $summary->remaining === 0) {
            return false;
        }
        return (bool) message_send(reminder::message($course, $user, $summary));
    }

    /**
     * Whether the course still has a Study Plan block that is not hidden.
     *
     * @param int $courseid The course.
     * @return bool
     */
    private function block_is_visible(int $courseid): bool {
        global $DB;

        $sql = "SELECT 1
                  FROM {block_instances} bi
                 WHERE bi.blockname = :blockname
                   AND bi.parentcontextid = :contextid
                   AND NOT EXISTS (
                       SELECT 1 FROM {block_positions} bp WHERE bp.blockinstanceid = bi.id AND bp.visible = 0
                   )";
        return $DB->record_exists_sql($sql, [
            'blockname' => 'studyplan',
            'contextid' => \context_course::instance($courseid)->id,
        ]);
    }
}
