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
 * Pure scheduling and tracking maths for a study plan.
 *
 * Nothing here touches the database or globals. Weeks run Monday to Sunday in the
 * timezone given, and all week arithmetic uses calendar dates so it is safe across
 * clock changes.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class planner {
    /** @var int Minutes are rounded up to a multiple of this when suggesting hours. */
    private const ROUND_MINUTES = 30;

    /**
     * Midnight on the Monday of the week containing a time.
     *
     * @param int $time Unix timestamp.
     * @param \DateTimeZone $tz Timezone the weeks are read in.
     * @return int Unix timestamp.
     */
    public static function week_start(int $time, \DateTimeZone $tz): int {
        return self::week_start_date($time, $tz)->getTimestamp();
    }

    /**
     * The 1-based week number of now, where week 1 contains the start date.
     *
     * @param int $startdate Plan start date.
     * @param int $now Current time.
     * @param \DateTimeZone $tz Timezone the weeks are read in.
     * @return int Always at least 1.
     */
    public static function current_week(int $startdate, int $now, \DateTimeZone $tz): int {
        $weeks = self::weeks_between(self::week_start_date($startdate, $tz), self::week_start_date($now, $tz));
        return max(1, $weeks + 1);
    }

    /**
     * Pack activities into weeks, in order, starting from now.
     *
     * The first week has capacity prorated by the days left in it (today included).
     * An item goes in the current week if it fits or if that week is empty, so an
     * item longer than a week's capacity gets a week of its own.
     *
     * @param array $items Ordered list of ['cmid' => int, 'minutes' => int].
     * @param int $minutesperweek Weekly capacity in minutes.
     * @param int $now Current time.
     * @param \DateTimeZone $tz Timezone the weeks are read in.
     * @return int[] Week number (1-based) keyed by cmid.
     */
    public static function build(array $items, int $minutesperweek, int $now, \DateTimeZone $tz): array {
        $daysleft = 8 - (int) (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->format('N');
        $remaining = intdiv($minutesperweek * $daysleft, 7);
        $week = 1;
        $empty = true;
        $weeks = [];

        foreach ($items as $item) {
            if (!$empty && $item['minutes'] > $remaining) {
                $week++;
                $remaining = $minutesperweek;
                $empty = true;
            }
            $weeks[$item['cmid']] = $week;
            $remaining -= $item['minutes'];
            $empty = false;
        }

        return $weeks;
    }

    /**
     * Work out how the learner is doing against their plan.
     *
     * @param array $planned Plan in order: cmid => ['week' => int, 'minutes' => int].
     * @param int[] $completedcmids Cmids the learner has completed.
     * @param int $currentweek The current week number.
     * @return array Keys behindcount, behindminutes, aheadcount, thisweekminutes and status
     *               (behind, ahead, ontrack or complete).
     */
    public static function track(array $planned, array $completedcmids, int $currentweek): array {
        $done = array_flip($completedcmids);
        $behindcount = 0;
        $behindminutes = 0;
        $aheadcount = 0;
        $thisweekminutes = 0;
        $incomplete = 0;

        foreach ($planned as $cmid => $item) {
            if (isset($done[$cmid])) {
                if ($item['week'] > $currentweek) {
                    $aheadcount++;
                }
                continue;
            }
            $incomplete++;
            if ($item['week'] < $currentweek) {
                $behindcount++;
                $behindminutes += $item['minutes'];
            }
            if ($item['week'] <= $currentweek) {
                $thisweekminutes += $item['minutes'];
            }
        }

        if ($incomplete === 0) {
            $status = 'complete';
        } else if ($behindcount > 0) {
            $status = 'behind';
        } else if ($aheadcount > 0) {
            $status = 'ahead';
        } else {
            $status = 'ontrack';
        }

        return [
            'behindcount' => $behindcount,
            'behindminutes' => $behindminutes,
            'aheadcount' => $aheadcount,
            'thisweekminutes' => $thisweekminutes,
            'status' => $status,
        ];
    }

    /**
     * The next incomplete items in plan order, so overdue items come first.
     *
     * @param array $planned Plan in order: cmid => ['week' => int, 'minutes' => int].
     * @param int[] $completedcmids Cmids the learner has completed.
     * @param int $limit Most items to return.
     * @return int[] Cmids.
     */
    public static function up_next(array $planned, array $completedcmids, int $limit = 3): array {
        $done = array_flip($completedcmids);
        $next = [];
        foreach (array_keys($planned) as $cmid) {
            if (count($next) >= $limit) {
                break;
            }
            if (!isset($done[$cmid])) {
                $next[] = $cmid;
            }
        }
        return $next;
    }

    /**
     * The start of the last week that build() would use for these items.
     *
     * @param array $items Ordered list of ['cmid' => int, 'minutes' => int].
     * @param int $minutesperweek Weekly capacity in minutes.
     * @param int $now Current time.
     * @param \DateTimeZone $tz Timezone the weeks are read in.
     * @return int Week start timestamp, or 0 when there are no items.
     */
    public static function projected_finish(array $items, int $minutesperweek, int $now, \DateTimeZone $tz): int {
        if (empty($items)) {
            return 0;
        }
        $lastweek = max(self::build($items, $minutesperweek, $now, $tz));
        return self::week_start_date($now, $tz)->modify('+' . ($lastweek - 1) . ' weeks')->getTimestamp();
    }

    /**
     * Minutes per week needed to finish before the exam week, rounded up to the next half hour.
     *
     * @param int $remainingminutes Minutes of work left.
     * @param int $now Current time.
     * @param int $examdate Exam date.
     * @param \DateTimeZone $tz Timezone the weeks are read in.
     * @return int|null Null when the exam week has already passed.
     */
    public static function required_minutes_per_week(int $remainingminutes, int $now, int $examdate, \DateTimeZone $tz): ?int {
        $weeksleft = self::weeks_between(self::week_start_date($now, $tz), self::week_start_date($examdate, $tz));
        if ($weeksleft < 0) {
            return null;
        }
        $perweek = (int) ceil($remainingminutes / max(1, $weeksleft));
        return (int) (ceil($perweek / self::ROUND_MINUTES) * self::ROUND_MINUTES);
    }

    /**
     * Midnight on the Monday of the week containing a time.
     *
     * @param int $time Unix timestamp.
     * @param \DateTimeZone $tz Timezone the weeks are read in.
     * @return \DateTimeImmutable
     */
    private static function week_start_date(int $time, \DateTimeZone $tz): \DateTimeImmutable {
        $date = (new \DateTimeImmutable('@' . $time))->setTimezone($tz);
        return $date->setISODate((int) $date->format('o'), (int) $date->format('W'), 1)->setTime(0, 0);
    }

    /**
     * Whole weeks from one week start to another, by calendar date.
     *
     * @param \DateTimeImmutable $from Earlier week start.
     * @param \DateTimeImmutable $to Later week start.
     * @return int Negative when $to is before $from.
     */
    private static function weeks_between(\DateTimeImmutable $from, \DateTimeImmutable $to): int {
        $diff = $from->diff($to);
        $weeks = (int) round($diff->days / 7);
        return $diff->invert ? -$weeks : $weeks;
    }
}
