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

namespace block_studyplan\output;

use block_studyplan\local\summary;

/**
 * Everything the full-plan page template needs.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_page implements \renderable, \templatable {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var summary How the learner is doing. */
    private summary $summary;

    /** @var string The settings form, already rendered. */
    private string $formhtml;

    /** @var bool Whether the learner has asked for the weekly reminder. */
    private bool $remindweekly;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param summary $summary The learner's summary.
     * @param string $formhtml The settings form, already rendered.
     * @param bool $remindweekly Whether the learner has asked for the weekly reminder.
     */
    public function __construct(\stdClass $course, summary $summary, string $formhtml, bool $remindweekly = false) {
        $this->course = $course;
        $this->summary = $summary;
        $this->formhtml = $formhtml;
        $this->remindweekly = $remindweekly;
    }

    /**
     * Export the page for its mustache template.
     *
     * @param \renderer_base $output The renderer.
     * @return \stdClass
     */
    public function export_for_template(\renderer_base $output): \stdClass {
        $summary = $this->summary;
        $context = \context_course::instance($this->course->id);
        $exporter = new summary_exporter($summary, $context);

        $data = new \stdClass();
        $data->hasplan = $summary->hasplan;
        $data->hasactivities = $summary->hasactivities;
        $data->percent = $summary->percent;
        $data->percenttext = $exporter->percent_text();
        $data->statustext = $exporter->status_text();
        $data->statusclass = $exporter->status_class();
        $data->examline = $summary->examdate === null
            ? ''
            : get_string('examon', 'block_studyplan', $exporter->date($summary->examdate));
        $data->readiness = $exporter->readiness_text();
        $data->catchuptext = $exporter->catch_up_text();
        $data->thisweekload = $exporter->this_week_text();
        $data->minutesperweek = renderer::format_minutes($summary->minutesperweek);
        $data->printheader = $this->print_header($exporter, $data->minutesperweek);

        $data->catchup = $exporter->items($summary->catchup, 'studyplan-tick-catchup-');
        $data->hascatchup = !empty($data->catchup);

        $data->weeks = [];
        foreach ($summary->weeks as $week) {
            $data->weeks[] = $this->week($week, $exporter);
        }

        $data->newactivities = $exporter->items($summary->newactivities, 'studyplan-tick-');
        $data->hasnewactivities = !empty($data->newactivities);

        $data->formhtml = $this->formhtml;
        $data->canreplan = $summary->hasplan;
        $data->replanaction = 'replan';
        $data->canremind = $summary->hasplan;
        $data->remindweekly = $this->remindweekly;
        $data->reminderaction = 'reminder';
        $data->actionurl = (new \moodle_url('/blocks/studyplan/plan.php'))->out(false);
        $data->courseid = (int) $this->course->id;
        $data->sesskey = sesskey();
        return $data;
    }

    /**
     * The lines at the top of the printed plan: who it is for, what it is for and when it was printed.
     *
     * @param summary_exporter $exporter The shared exporter.
     * @param string $hours The learner's hours per week, already formatted.
     * @return \stdClass
     */
    private function print_header(summary_exporter $exporter, string $hours): \stdClass {
        global $USER;
        $header = new \stdClass();
        $header->learner = fullname($USER);
        $header->course = format_string($this->course->fullname, true, ['context' => \context_course::instance($this->course->id)]);
        $header->exam = $this->summary->examdate === null
            ? get_string('examnotbooked', 'block_studyplan')
            : $exporter->date($this->summary->examdate);
        $header->hours = $hours;
        $header->printedon = get_string('printedon', 'block_studyplan', $exporter->date(\core\di::get(\core\clock::class)->time()));
        return $header;
    }

    /**
     * Export one planned week.
     *
     * @param array $week An entry from summary::$weeks.
     * @param summary_exporter $exporter The shared exporter.
     * @return \stdClass
     */
    private function week(array $week, summary_exporter $exporter): \stdClass {
        $export = new \stdClass();
        $export->week = $week['week'];
        $export->current = $week['current'];
        $export->past = $week['past'];
        $export->open = !$week['past'];
        $export->label = $week['current']
            ? get_string('thisweek', 'block_studyplan')
            : get_string('weekn', 'block_studyplan', $week['week']);
        $export->range = get_string('weekrange', 'block_studyplan', [
            'start' => $exporter->date($week['start']),
            'end' => $exporter->date($exporter->week_end($week['start'])),
        ]);
        $export->minutes = renderer::format_minutes($week['minutes']);
        $export->planned = get_string('weekplanned', 'block_studyplan', $export->minutes);
        $export->progress = $exporter->week_progress_text($week);
        $export->items = $exporter->items($week['items'], 'studyplan-tick-');
        return $export;
    }
}
