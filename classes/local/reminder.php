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

namespace block_studyplan\local;

use block_studyplan\output\summary_exporter;
use block_studyplan\output\renderer;

/**
 * The weekly reminder: when a learner is due one, and what it says.
 *
 * Pure of sending: the scheduled task decides who is eligible and sends what message() builds.
 * Everything is worked out for the learner passed in (their timezone, language and completion), never
 * for whoever is signed in, because the task runs as the cron user.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reminder {
    /** @var int The hour on Monday, in the learner's timezone, from which the reminder is due. */
    private const SEND_HOUR = 7;

    /**
     * Whether a learner is due their weekly reminder.
     *
     * Due once their local time has passed Monday 07:00 of the current plan week and they have not been
     * reminded since: each learner gets one around 7am Monday their time, and a missed cron run sends
     * late, but still once, in the same week.
     *
     * @param \stdClass $plan The plan row (remindweekly and lastreminded).
     * @param \stdClass $user The learner (their timezone is used).
     * @param int $now Current time.
     * @return bool
     */
    public static function is_due(\stdClass $plan, \stdClass $user, int $now): bool {
        if (empty($plan->remindweekly)) {
            return false;
        }
        $moment = self::this_weeks_moment($user, $now);
        return $now >= $moment && (int) $plan->lastreminded < $moment;
    }

    /**
     * Build the reminder message for a learner.
     *
     * Overdue items come first under "To catch up", then this week's items with their times, the time
     * planned for the week and the same status wording the learner sees on their plan. The link to the
     * plan page is the message's context link, which Moodle adds to the email.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The learner.
     * @param summary $summary How the learner is doing, from plan_service::summary().
     * @return \core\message\message Ready for message_send().
     */
    public static function message(\stdClass $course, \stdClass $user, summary $summary): \core\message\message {
        // Words, durations and names are read in the learner's language, not the cron user's.
        $previouslang = force_current_language($user->lang ?? '');
        try {
            return self::build_message($course, $user, $summary);
        } finally {
            force_current_language($previouslang);
        }
    }

    /**
     * Monday 07:00 of the week containing a time, in the learner's timezone.
     *
     * @param \stdClass $user The learner.
     * @param int $now The time.
     * @return int
     */
    private static function this_weeks_moment(\stdClass $user, int $now): int {
        $tz = \core_date::get_user_timezone_object($user);
        return (new \DateTimeImmutable('@' . planner::week_start($now, $tz)))
            ->setTimezone($tz)
            ->setTime(self::SEND_HOUR, 0)
            ->getTimestamp();
    }

    /**
     * Build the message in the current language.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The learner.
     * @param summary $summary How the learner is doing.
     * @return \core\message\message
     */
    private static function build_message(\stdClass $course, \stdClass $user, summary $summary): \core\message\message {
        $context = \context_course::instance($course->id);
        $exporter = new summary_exporter($summary, $context);

        $week = null;
        foreach ($summary->weeks as $candidate) {
            if ($candidate['current']) {
                $week = $candidate;
            }
        }
        $thisweek = $week ? array_filter($week['items'], fn($activity) => !$activity->complete) : [];

        $text = [];
        $html = [];
        $sections = [
            [get_string('reminder_catchup', 'block_studyplan'), $summary->catchup],
            [get_string('thisweek', 'block_studyplan'), $thisweek],
        ];
        foreach ($sections as [$heading, $activities]) {
            $rows = $exporter->items(array_values($activities), 'reminder-');
            if (!$rows && $heading === get_string('thisweek', 'block_studyplan')) {
                $text[] = $heading . "\n" . get_string('reminder_nothingthisweek', 'block_studyplan') . "\n";
                $html[] = '<p><strong>' . s($heading) . '</strong><br>'
                    . s(get_string('reminder_nothingthisweek', 'block_studyplan')) . '</p>';
                continue;
            }
            if (!$rows) {
                continue;
            }
            $lines = array_map(
                fn($row) => get_string('reminderitem', 'block_studyplan', ['name' => $row->plainname, 'time' => $row->minutes]),
                $rows
            );
            $text[] = $heading . "\n- " . implode("\n- ", $lines) . "\n";
            $html[] = '<p><strong>' . s($heading) . '</strong></p><ul><li>'
                . implode('</li><li>', array_map('s', $lines)) . '</li></ul>';
        }

        $closing = [];
        if ($week) {
            $closing[] = get_string('reminder_planned', 'block_studyplan', renderer::format_minutes($week['minutes']));
        }
        $closing[] = $exporter->status_text();
        $closing[] = get_string('reminder_footer', 'block_studyplan');
        $text[] = implode("\n", $closing);
        $html[] = '<p>' . implode('<br>', array_map('s', $closing)) . '</p>';

        $coursename = html_entity_decode(
            strip_tags(format_string($course->fullname, true, ['context' => $context])),
            ENT_QUOTES
        );
        $subject = get_string('remindersubject', 'block_studyplan', $coursename);

        $message = new \core\message\message();
        $message->component = 'block_studyplan';
        $message->name = 'weeklyreminder';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->courseid = $course->id;
        $message->subject = $subject;
        $message->fullmessage = implode("\n", $text);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = implode('', $html);
        $message->smallmessage = $exporter->status_text();
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/blocks/studyplan/plan.php', ['courseid' => $course->id]))->out(false);
        $message->contexturlname = get_string('openplan', 'block_studyplan');
        return $message;
    }
}
