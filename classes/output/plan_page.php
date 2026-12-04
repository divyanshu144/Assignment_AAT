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

use block_studyplan\local\activity;
use block_studyplan\local\planner;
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

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param summary $summary The learner's summary.
     * @param string $formhtml The settings form, already rendered.
     */
    public function __construct(\stdClass $course, summary $summary, string $formhtml) {
        $this->course = $course;
        $this->summary = $summary;
        $this->formhtml = $formhtml;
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
        $tz = \core_date::get_user_timezone_object();

        $data = new \stdClass();
        $data->hasplan = $summary->hasplan;
        $data->hasactivities = $summary->hasactivities;
        $data->percent = $summary->percent;
        $data->percenttext = get_string('percentcomplete', 'block_studyplan', $summary->percent);
        $data->statustext = $summary->hasplan ? $this->status_text() : get_string('status_noplan', 'block_studyplan');
        $data->statusclass = $this->status_class();
        $data->examline = $summary->examdate === null
            ? ''
            : get_string('examon', 'block_studyplan', $this->date($summary->examdate));
        $data->readiness = $summary->hasplan ? $this->readiness($tz) : '';
        $data->thisweekload = $summary->hasplan && $summary->thisweekminutes > 0
            ? get_string('thisweekload', 'block_studyplan', renderer::format_minutes($summary->thisweekminutes))
            : '';
        $data->minutesperweek = renderer::format_minutes($summary->minutesperweek);

        $data->catchup = $this->items($summary->catchup, $context, 'studyplan-tick-catchup-');
        $data->hascatchup = !empty($data->catchup);

        $data->weeks = [];
        foreach ($summary->weeks as $week) {
            $data->weeks[] = $this->week($week, $context, $tz);
        }

        $data->newactivities = $this->items($summary->newactivities, $context, 'studyplan-tick-');
        $data->hasnewactivities = !empty($data->newactivities);

        $data->formhtml = $this->formhtml;
        $data->canreplan = $summary->hasplan;
        $data->replanaction = 'replan';
        $data->actionurl = (new \moodle_url('/blocks/studyplan/plan.php'))->out(false);
        $data->courseid = (int) $this->course->id;
        $data->sesskey = sesskey();
        return $data;
    }

    /**
     * The status pill's wording.
     *
     * @return string
     */
    private function status_text(): string {
        $summary = $this->summary;
        switch ($summary->status) {
            case 'behind':
                return get_string('status_behind', 'block_studyplan', [
                    'count' => $summary->behindcount,
                    'time' => renderer::format_minutes($summary->behindminutes),
                ]);
            case 'ahead':
                return get_string('status_ahead', 'block_studyplan', ['count' => $summary->aheadcount]);
            case 'complete':
                return get_string('status_complete', 'block_studyplan');
            default:
                return get_string('status_ontrack', 'block_studyplan');
        }
    }

    /**
     * The Bootstrap badge colour for the status. Colour backs up the wording, it never replaces it.
     *
     * @return string
     */
    private function status_class(): string {
        return match ($this->summary->status) {
            'behind' => 'bg-warning text-dark',
            'ahead', 'complete' => 'bg-success',
            'noplan' => 'bg-secondary',
            default => 'bg-primary',
        };
    }

    /**
     * The exam-readiness message, or an empty string when there is nothing useful to say.
     *
     * @param \DateTimeZone $tz The learner's timezone.
     * @return string
     */
    private function readiness(\DateTimeZone $tz): string {
        $summary = $this->summary;
        if ($summary->examstate === 'passed') {
            return get_string('readiness_passed', 'block_studyplan');
        }
        if ($summary->projectedfinish <= 0) {
            // Nothing left to do, so there is no finishing date to talk about.
            return '';
        }
        // The remaining work is done by the end of that week: its Sunday.
        $finish = $this->date($this->week_end($summary->projectedfinish, $tz));
        $hours = renderer::format_minutes($summary->minutesperweek);

        switch ($summary->examstate) {
            case 'oncourse':
                $weeks = (int) round(
                    (planner::week_start((int) $summary->examdate, $tz) - $summary->projectedfinish) / WEEKSECS
                );
                $string = 'readiness_oncourse';
                if ($weeks <= 0) {
                    $string = 'readiness_oncourse_same';
                } else if ($weeks === 1) {
                    $string = 'readiness_oncourse_one';
                }
                return get_string($string, 'block_studyplan', ['finish' => $finish, 'weeks' => $weeks]);
            case 'short':
                return get_string('readiness_short', 'block_studyplan', [
                    'hours' => $hours,
                    'required' => renderer::format_minutes((int) $summary->requiredminutes),
                ]);
            default:
                return get_string('readiness_none', 'block_studyplan', ['hours' => $hours, 'finish' => $finish]);
        }
    }

    /**
     * Export one planned week.
     *
     * @param array $week An entry from summary::$weeks.
     * @param \context $context The course context.
     * @param \DateTimeZone $tz The learner's timezone.
     * @return \stdClass
     */
    private function week(array $week, \context $context, \DateTimeZone $tz): \stdClass {
        $total = count($week['items']);
        $export = new \stdClass();
        $export->week = $week['week'];
        $export->current = $week['current'];
        $export->past = $week['past'];
        $export->open = !$week['past'];
        $export->label = $week['current']
            ? get_string('thisweek', 'block_studyplan')
            : get_string('weekn', 'block_studyplan', $week['week']);
        $export->range = get_string('weekrange', 'block_studyplan', [
            'start' => $this->date($week['start']),
            'end' => $this->date($this->week_end($week['start'], $tz)),
        ]);
        $export->minutes = renderer::format_minutes($week['minutes']);
        $export->planned = get_string('weekplanned', 'block_studyplan', $export->minutes);
        $export->progress = get_string('weekdone', 'block_studyplan', ['done' => $week['donecount'], 'total' => $total]);
        $export->items = $this->items($week['items'], $context, 'studyplan-tick-');
        return $export;
    }

    /**
     * Export activities as rows of the shared activity_item template.
     *
     * @param activity[] $activities The activities.
     * @param \context $context The course context, for formatting names.
     * @param string $idprefix Prefix for the tick box ids. A row that appears twice on the page
     *                         (in "Catch up" and in its week) needs a different prefix each time.
     * @return array
     */
    private function items(array $activities, \context $context, string $idprefix): array {
        $currentweek = $this->summary->currentweek;
        $rows = [];
        foreach ($activities as $activity) {
            $name = format_string($activity->name, true, ['context' => $context]);
            $plainname = html_entity_decode(strip_tags($name), ENT_QUOTES);
            $rows[] = (object) [
                'cmid' => $activity->cmid,
                'tickid' => $idprefix . $activity->cmid,
                'name' => $name,
                'plainname' => $plainname,
                'ticklabel' => get_string('markasdone', 'block_studyplan', $plainname),
                'url' => $activity->url,
                'hasurl' => $activity->url !== '',
                'minutes' => renderer::format_minutes($activity->minutes),
                'manual' => $activity->manual,
                'complete' => $activity->complete,
                'overdue' => !$activity->complete
                    && $activity->plannedweek !== null
                    && $activity->plannedweek < $currentweek,
                'modfullname' => $activity->modfullname,
            ];
        }
        return $rows;
    }

    /**
     * Format a timestamp as a date.
     *
     * @param int $time The timestamp.
     * @return string
     */
    private function date(int $time): string {
        return userdate($time, get_string('strftimedaydate', 'langconfig'));
    }

    /**
     * The Sunday of the week that starts at a given time, kept in the learner's timezone across clock changes.
     *
     * @param int $weekstart Start of a week (Monday 00:00).
     * @param \DateTimeZone $tz The learner's timezone.
     * @return int
     */
    private function week_end(int $weekstart, \DateTimeZone $tz): int {
        return (new \DateTimeImmutable('@' . $weekstart))->setTimezone($tz)->modify('+6 days')->getTimestamp();
    }
}
