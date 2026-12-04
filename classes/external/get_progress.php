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

namespace block_studyplan\external;

use block_studyplan\local\plan_service;
use block_studyplan\output\summary_exporter;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Gives the tick script the learner's up-to-date progress, so the page can change in place.
 *
 * Always about the signed-in user: there is no way to ask about anyone else. The wording comes from the
 * same exporter the block and the full-plan page use.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_progress extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
        ]);
    }

    /**
     * How the signed-in learner is doing in a course.
     *
     * @param int $courseid The course.
     * @return array The progress figures and wording.
     */
    public static function execute(int $courseid): array {
        global $USER;

        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $course = get_course($courseid);
        $context = \context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/studyplan:plan', $context);
        // The same gate as the block: active enrolments only, so a teacher or admin who is not a learner gets nothing.
        if (!is_enrolled($context, $USER, 'block/studyplan:plan', true)) {
            throw new \moodle_exception('notenrolledlearner', 'block_studyplan');
        }

        $summary = (new plan_service($course))->summary((int) $USER->id);
        $exporter = new summary_exporter($summary, $context);
        return [
            'percent' => $summary->percent,
            'percenttext' => $exporter->percent_text(),
            'statustext' => $exporter->status_text(),
            'statusclass' => $exporter->status_class(),
            'remaining' => $summary->remaining,
            'thisweektext' => $exporter->this_week_text(),
            'readinesstext' => $exporter->readiness_text(),
            'catchuptext' => $exporter->catch_up_text(),
            'weeks' => array_map(fn(array $week): array => [
                'week' => $week['week'],
                'progresstext' => $exporter->week_progress_text($week),
            ], $summary->weeks),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'percent' => new external_value(PARAM_INT, 'Percent of study time done, 0 to 100'),
            'percenttext' => new external_value(PARAM_TEXT, 'The percentage as a sentence'),
            'statustext' => new external_value(PARAM_TEXT, 'The status wording, for example "2 tasks behind (40m)"'),
            'statusclass' => new external_value(PARAM_TEXT, 'Badge classes for the status'),
            'remaining' => new external_value(PARAM_INT, 'Activities still to do'),
            'thisweektext' => new external_value(
                PARAM_TEXT,
                'How much is still to do this week, for example "About 50m still to do this week"; empty when nothing is'
            ),
            'readinesstext' => new external_value(
                PARAM_TEXT,
                'The exam-readiness line, for example "You\'re on course to finish by ..."; empty when there is nothing to say'
            ),
            'catchuptext' => new external_value(
                PARAM_TEXT,
                'The catch-up help line, for example "To catch up, re-plan from today."; empty unless the learner is behind'
            ),
            'weeks' => new external_multiple_structure(
                new external_single_structure([
                    'week' => new external_value(PARAM_INT, 'Week number in the plan, from 1'),
                    'progresstext' => new external_value(
                        PARAM_TEXT,
                        'How many of its activities are done, for example "1 of 2 done"'
                    ),
                ]),
                'The progress line of every planned week, empty when there is no plan'
            ),
        ]);
    }
}
