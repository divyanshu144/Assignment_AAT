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

/**
 * Everything a view needs to know about one learner's study plan, worked out at a point in time.
 *
 * Immutable. Built by plan_service::summary() and rendered by the block, the full-plan page and
 * the tutor overview, so all three always agree. Every field has a default (the "no plan" state), so
 * callers use named arguments and name only the fields that matter.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary {
    /**
     * Constructor.
     *
     * @param bool $hasplan Whether the learner has a plan.
     * @param bool $hasactivities Whether the course has any activities that can be planned for them.
     * @param string $status noplan, ontrack, behind, ahead or complete.
     * @param int $percent Minutes done over minutes of all included activities, 0 to 100.
     * @param int $remaining Included activities that are not done yet.
     * @param int $behindcount Planned items from earlier weeks that are not done.
     * @param int $behindminutes Minutes in those items.
     * @param int $aheadcount Done items planned for later weeks.
     * @param int $currentweek Current week number, 0 when there is no plan.
     * @param int $thisweekminutes Minutes still to do this week, overdue items included.
     * @param int|null $examdate Exam date, or null when not booked.
     * @param string $examstate none, oncourse, short or passed.
     * @param int|null $examweeksleft Whole weeks from this week to the exam week; negative once passed.
     * @param int $projectedfinish Start of the week the remaining work would finish in, 0 when none is left.
     * @param int|null $requiredminutes Minutes per week needed to be ready for the exam, when short.
     * @param int $minutesperweek The plan's weekly minutes.
     * @param int $startdate The plan's start date.
     * @param array $weeks One entry per planned week: week, start, minutes, items (activity[]),
     *                     current, past and donecount.
     * @param activity[] $upnext The next few things to do, in plan order.
     * @param activity[] $catchup Items planned for earlier weeks that are not done.
     * @param activity[] $newactivities Included activities that were not in the plan when it was made.
     * @param int|null $lastcompleted When the learner last completed an activity.
     */
    public function __construct(
        /** @var bool Whether the learner has a plan. */
        public readonly bool $hasplan = false,
        /** @var bool Whether there is anything to plan. */
        public readonly bool $hasactivities = false,
        /** @var string noplan, ontrack, behind, ahead or complete. */
        public readonly string $status = 'noplan',
        /** @var int Percent of study minutes done, 0 to 100. */
        public readonly int $percent = 0,
        /** @var int Activities still to do. */
        public readonly int $remaining = 0,
        /** @var int Overdue incomplete items. */
        public readonly int $behindcount = 0,
        /** @var int Minutes in the overdue items. */
        public readonly int $behindminutes = 0,
        /** @var int Done items planned for later weeks. */
        public readonly int $aheadcount = 0,
        /** @var int Current week number. */
        public readonly int $currentweek = 0,
        /** @var int Minutes still to do this week, overdue included. */
        public readonly int $thisweekminutes = 0,
        /** @var int|null Exam date. */
        public readonly ?int $examdate = null,
        /** @var string none, oncourse, short or passed. */
        public readonly string $examstate = 'none',
        /** @var int|null Weeks until the exam week. */
        public readonly ?int $examweeksleft = null,
        /** @var int Start of the projected finishing week. */
        public readonly int $projectedfinish = 0,
        /** @var int|null Minutes per week needed for the exam. */
        public readonly ?int $requiredminutes = null,
        /** @var int Planned minutes per week. */
        public readonly int $minutesperweek = 0,
        /** @var int Plan start date. */
        public readonly int $startdate = 0,
        /** @var array Planned weeks. */
        public readonly array $weeks = [],
        /** @var activity[] Next things to do. */
        public readonly array $upnext = [],
        /** @var activity[] Overdue items. */
        public readonly array $catchup = [],
        /** @var activity[] Activities not in the plan. */
        public readonly array $newactivities = [],
        /** @var int|null Last completion time. */
        public readonly ?int $lastcompleted = null,
    ) {
    }
}
