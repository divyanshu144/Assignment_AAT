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
 * Turns parts of a summary into the wording and rows that the block and the full-plan page share.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary_exporter {
    /** @var summary How the learner is doing. */
    private summary $summary;

    /** @var \context The course context, for formatting names. */
    private \context $context;

    /** @var \DateTimeZone The learner's timezone. */
    private \DateTimeZone $tz;

    /** @var bool Whether the wording is for a tutor reading about a learner, not for the learner. */
    private bool $fortutor;

    /**
     * Constructor.
     *
     * @param summary $summary The learner's summary.
     * @param \context $context The course context.
     * @param bool $fortutor True for a tutor reading about the learner: the status is plain and neutral,
     *                       without the encouragement the learner themselves is given.
     */
    public function __construct(summary $summary, \context $context, bool $fortutor = false) {
        $this->summary = $summary;
        $this->context = $context;
        $this->fortutor = $fortutor;
        $this->tz = \core_date::get_user_timezone_object();
    }

    /**
     * The progress wording that goes with the percentage ring or bar, for screen readers and as plain text.
     *
     * @return string
     */
    public function percent_text(): string {
        return get_string('percentcomplete', 'block_studyplan', $this->summary->percent);
    }

    /**
     * How much is still to do this week, or an empty string when there is nothing to say.
     *
     * @return string
     */
    public function this_week_text(): string {
        if (!$this->summary->hasplan || $this->summary->thisweekminutes <= 0) {
            return '';
        }
        return get_string('thisweekload', 'block_studyplan', renderer::format_minutes($this->summary->thisweekminutes));
    }

    /**
     * The exam-readiness message, or an empty string when there is nothing useful to say.
     *
     * Shared by the full-plan page and the progress web service, so the line reads the same after a tick.
     *
     * @return string
     */
    public function readiness_text(): string {
        $summary = $this->summary;
        if (!$summary->hasplan) {
            return '';
        }
        if ($summary->examstate === 'passed') {
            return get_string('readiness_passed', 'block_studyplan');
        }
        if ($summary->projectedfinish <= 0) {
            // Nothing left to do, so there is no finishing date to talk about.
            return '';
        }
        // The remaining work is done by the end of that week: its Sunday.
        $finish = $this->finish_date();
        $hours = renderer::format_minutes($summary->minutesperweek);

        switch ($summary->examstate) {
            case 'oncourse':
                $weeks = (int) round(
                    (planner::week_start((int) $summary->examdate, $this->tz) - $summary->projectedfinish) / WEEKSECS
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
     * The encouraging catch-up line, or an empty string unless the learner is behind.
     *
     * With an exam booked and a weekly figure that would get them there, it gives that figure as an
     * alternative to re-planning. Otherwise it only suggests re-planning from today.
     * Shared by the block, the full-plan page and the progress web service.
     *
     * @return string
     */
    public function catch_up_text(): string {
        $summary = $this->summary;
        if ($summary->status !== 'behind') {
            return '';
        }
        if ($summary->examdate !== null && $summary->requiredminutes !== null && $summary->requiredminutes > 0) {
            return get_string('catchup_hours', 'block_studyplan', renderer::format_minutes($summary->requiredminutes));
        }
        return get_string('catchup_replan', 'block_studyplan');
    }

    /**
     * How many of a planned week's activities are done, e.g. "1 of 2 done".
     *
     * @param array $week An entry from summary::$weeks.
     * @return string
     */
    public function week_progress_text(array $week): string {
        return get_string('weekdone', 'block_studyplan', ['done' => $week['donecount'], 'total' => count($week['items'])]);
    }

    /**
     * The status pill's wording.
     *
     * The learner is encouraged ("nice work"); a tutor reading about them gets the plain facts.
     *
     * @return string
     */
    public function status_text(): string {
        $summary = $this->summary;
        switch ($summary->status) {
            case 'behind':
                return get_string($summary->behindcount === 1 ? 'status_behind_one' : 'status_behind', 'block_studyplan', [
                    'count' => $summary->behindcount,
                    'time' => renderer::format_minutes($summary->behindminutes),
                ]);
            case 'ahead':
                $prefix = $this->fortutor ? 'tutor_status_ahead' : 'status_ahead';
                return get_string($summary->aheadcount === 1 ? $prefix . '_one' : $prefix, 'block_studyplan', [
                    'count' => $summary->aheadcount,
                ]);
            case 'complete':
                return get_string($this->fortutor ? 'tutor_status_complete' : 'status_complete', 'block_studyplan');
            case 'noplan':
                return get_string('status_noplan', 'block_studyplan');
            default:
                return get_string('status_ontrack', 'block_studyplan');
        }
    }

    /**
     * The Bootstrap badge colour for the status. Colour backs up the wording, it never replaces it.
     *
     * @return string
     */
    public function status_class(): string {
        return match ($this->summary->status) {
            'behind' => 'bg-warning text-dark',
            'ahead', 'complete' => 'bg-success text-white',
            'noplan' => 'bg-light text-dark border',
            default => 'bg-primary text-white',
        };
    }

    /**
     * Export activities as rows of the shared activity_item template.
     *
     * @param activity[] $activities The activities.
     * @param string $idprefix Prefix for the tick box ids. A row that appears twice on the page
     *                         (in "Catch up" and in its week) needs a different prefix each time.
     * @return array
     */
    public function items(array $activities, string $idprefix): array {
        $currentweek = $this->summary->currentweek;
        $rows = [];
        foreach ($activities as $activity) {
            $name = format_string($activity->name, true, ['context' => $this->context]);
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
     * The date the remaining work would be finished by: the Sunday of the projected finishing week.
     *
     * @return string The formatted date, or an empty string when nothing is left to do.
     */
    public function finish_date(): string {
        if ($this->summary->projectedfinish <= 0) {
            return '';
        }
        return $this->date($this->week_end($this->summary->projectedfinish));
    }

    /**
     * Format a timestamp as a date.
     *
     * @param int $time The timestamp.
     * @return string
     */
    public function date(int $time): string {
        return userdate($time, get_string('strftimedaydate', 'langconfig'));
    }

    /**
     * The Sunday of the week that starts at a given time, kept in the learner's timezone across clock changes.
     *
     * @param int $weekstart Start of a week (Monday 00:00).
     * @return int
     */
    public function week_end(int $weekstart): int {
        return (new \DateTimeImmutable('@' . $weekstart))->setTimezone($this->tz)->modify('+6 days')->getTimestamp();
    }
}
