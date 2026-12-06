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

/**
 * The learner's study plans across their courses, for the Dashboard, and the class summaries for the courses a
 * tutor teaches.
 *
 * Lists the courses a user is actively studying where the Study Plan is on offer: the course is visible to
 * them, they hold block/studyplan:plan, and the teacher has a Study Plan block there that is not hidden.
 * Courses that have ended but are still visible are included, as the learner may still be revising.
 * Every figure comes from plan_service::summary() for the given user only.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard {
    /**
     * One row per course the user is studying with a Study Plan.
     *
     * Ordered behind first, then by exam date (earliest first, no exam last), then by course name. Each row has
     * courseid, coursename (formatted), url (the full plan), hasplan, percent, percenttext, statustext,
     * statusclass, nexttext (the next thing to do, or an empty string), behind and examdate (or null).
     *
     * @param int $userid The user.
     * @return array[]
     */
    public static function rows(int $userid): array {
        $rows = [];
        foreach (enrol_get_users_courses($userid, true) as $course) {
            $context = \context_course::instance($course->id);
            if (
                !($course->visible || has_capability('moodle/course:viewhiddencourses', $context, $userid))
                || !is_enrolled($context, $userid, 'block/studyplan:plan', true)
                || !course_block::is_visible((int) $course->id)
            ) {
                continue;
            }
            // The enrolment list only carries a few course fields; the plan needs the whole record.
            $rows[] = self::row(get_course($course->id), $context, $userid);
        }
        usort($rows, static function (array $a, array $b): int {
            return [!$a['behind'], $a['examdate'] ?? PHP_INT_MAX, \core_text::strtolower($a['coursename'])]
                <=> [!$b['behind'], $b['examdate'] ?? PHP_INT_MAX, \core_text::strtolower($b['coursename'])];
        });
        return $rows;
    }

    /**
     * One row per course the signed-in user teaches with a Study Plan: courses they are enrolled in but not
     * studying, where they may view the class overview and the block is not hidden.
     *
     * The counts follow the same group rules as the class overview, so they are worked out for the signed-in
     * user. Ordered by the number behind (most first), then by course name. Each row has courseid, coursename
     * (formatted), url (the class overview), learners, plans and behind.
     *
     * @return array[]
     */
    public static function teaching_rows(): array {
        global $USER;
        $rows = [];
        foreach (enrol_get_users_courses((int) $USER->id, true) as $course) {
            $context = \context_course::instance($course->id);
            if (
                !($course->visible || has_capability('moodle/course:viewhiddencourses', $context))
                || is_enrolled($context, $USER, 'block/studyplan:plan', true)
                || !has_capability('block/studyplan:viewreports', $context)
                || !course_block::is_visible((int) $course->id)
            ) {
                continue;
            }
            $course = get_course($course->id);
            // All the groups the tutor may see (only their own in a separate-groups course).
            $counts = overview::plan_counts($course, 0);
            $rows[] = [
                'courseid' => (int) $course->id,
                'coursename' => format_string($course->fullname, true, ['context' => $context]),
                'url' => (new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $course->id]))->out(false),
                'learners' => $counts['learners'],
                'plans' => $counts['plans'],
                'behind' => $counts['behind'],
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            return [-$a['behind'], \core_text::strtolower($a['coursename'])]
                <=> [-$b['behind'], \core_text::strtolower($b['coursename'])];
        });
        return $rows;
    }

    /**
     * One course's row.
     *
     * @param \stdClass $course The course.
     * @param \context_course $context The course context.
     * @param int $userid The user.
     * @return array
     */
    private static function row(\stdClass $course, \context_course $context, int $userid): array {
        $summary = (new plan_service($course))->summary($userid);
        $exporter = new summary_exporter($summary, $context);
        return [
            'courseid' => (int) $course->id,
            'coursename' => format_string($course->fullname, true, ['context' => $context]),
            'url' => (new \moodle_url('/blocks/studyplan/plan.php', ['courseid' => $course->id]))->out(false),
            'hasplan' => $summary->hasplan,
            'percent' => $summary->percent,
            'percenttext' => $exporter->percent_text(),
            'statustext' => $exporter->status_text(),
            'statusclass' => $exporter->status_class(),
            'nexttext' => $summary->upnext ? format_string($summary->upnext[0]->name, true, ['context' => $context]) : '',
            'behind' => $summary->status === 'behind',
            'examdate' => $summary->examdate,
        ];
    }
}
