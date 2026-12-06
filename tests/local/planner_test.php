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

#[\PHPUnit\Framework\Attributes\CoversClass(planner::class)]
/**
 * Tests for the pure study plan scheduling and tracking maths.
 *
 * @covers \block_studyplan\local\planner
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class planner_test extends \basic_testcase {
    /**
     * Timestamp of a local time in Europe/London.
     *
     * @param string $datetime Any DateTime string, read in Europe/London.
     * @return int
     */
    private function ts(string $datetime): int {
        return (new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/London')))->getTimestamp();
    }

    /**
     * The Europe/London timezone used throughout.
     *
     * @return \DateTimeZone
     */
    private function tz(): \DateTimeZone {
        return new \DateTimeZone('Europe/London');
    }

    /**
     * Build an items list of cmid (1-based) and minutes.
     *
     * @param int[] $minutes Minutes per item.
     * @return array
     */
    private function items(array $minutes): array {
        $items = [];
        foreach (array_values($minutes) as $i => $m) {
            $items[] = ['cmid' => $i + 1, 'minutes' => $m];
        }
        return $items;
    }

    /**
     * Four 30 minute items planned in weeks 1, 1, 2 and 3.
     *
     * @return array
     */
    private function planned(): array {
        return [
            1 => ['week' => 1, 'minutes' => 30],
            2 => ['week' => 1, 'minutes' => 30],
            3 => ['week' => 2, 'minutes' => 30],
            4 => ['week' => 3, 'minutes' => 30],
        ];
    }

    /**
     * A week starts on Monday at midnight.
     */
    public function test_week_start_is_monday_midnight(): void {
        $this->assertSame(
            $this->ts('2026-12-07 00:00'),
            planner::week_start($this->ts('2026-12-09 10:00'), $this->tz())
        );
    }

    /**
     * The first week only has capacity for the days left in it.
     */
    public function test_build_prorates_first_week(): void {
        $result = planner::build(
            $this->items([45, 30, 20, 30, 45, 30, 20]),
            300,
            $this->ts('2026-12-09 10:00'),
            $this->tz()
        );
        $this->assertSame([1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1, 7 => 2], $result);
    }

    /**
     * An item longer than a week gets a week of its own.
     */
    public function test_build_oversize_item_takes_own_week(): void {
        $result = planner::build($this->items([400, 30]), 300, $this->ts('2026-12-07 09:00'), $this->tz());
        $this->assertSame([1 => 1, 2 => 2], $result);
    }

    /**
     * The week number is a calendar count that survives a clock change.
     */
    public function test_current_week_across_dst(): void {
        $this->assertSame(
            3,
            planner::current_week($this->ts('2027-03-22 09:00'), $this->ts('2027-04-05 00:30'), $this->tz())
        );
    }

    /**
     * Incomplete items from earlier weeks make the learner behind.
     */
    public function test_track_behind(): void {
        $result = planner::track($this->planned(), [3], 2);
        $this->assertSame(2, $result['behindcount']);
        $this->assertSame(60, $result['behindminutes']);
        $this->assertSame(0, $result['aheadcount']);
        $this->assertSame(60, $result['thisweekminutes']);
        $this->assertSame('behind', $result['status']);
    }

    /**
     * Completed items from later weeks make the learner ahead.
     */
    public function test_track_ahead(): void {
        $result = planner::track($this->planned(), [1, 2, 4], 2);
        $this->assertSame(0, $result['behindcount']);
        $this->assertSame(0, $result['behindminutes']);
        $this->assertSame(1, $result['aheadcount']);
        $this->assertSame('ahead', $result['status']);
    }

    /**
     * Nothing behind or ahead is on track, and this week's items count towards the week.
     */
    public function test_track_ontrack(): void {
        $result = planner::track($this->planned(), [1, 2], 2);
        $this->assertSame(0, $result['behindcount']);
        $this->assertSame(0, $result['aheadcount']);
        $this->assertSame(30, $result['thisweekminutes']);
        $this->assertSame('ontrack', $result['status']);
    }

    /**
     * Everything done is complete.
     */
    public function test_track_complete(): void {
        $result = planner::track($this->planned(), [1, 2, 3, 4], 2);
        $this->assertSame('complete', $result['status']);
        $this->assertSame(0, $result['thisweekminutes']);
        $this->assertSame('complete', planner::track([], [], 1)['status']);
    }

    /**
     * Overdue items come first in the up next list.
     */
    public function test_up_next_overdue_first(): void {
        $planned = [
            5 => ['week' => 1, 'minutes' => 30],
            6 => ['week' => 2, 'minutes' => 30],
            7 => ['week' => 2, 'minutes' => 30],
            8 => ['week' => 3, 'minutes' => 30],
        ];
        $this->assertSame([5, 6, 7], planner::up_next($planned, [], 3));
        $this->assertSame([6, 7, 8], planner::up_next($planned, [5], 3));
    }

    /**
     * The projected finish is the start of the last week used.
     */
    public function test_projected_finish(): void {
        $now = $this->ts('2026-12-09 10:00');
        $this->assertSame(
            $this->ts('2026-12-21 00:00'),
            planner::projected_finish($this->items([200, 200, 200]), 300, $now, $this->tz())
        );
        $this->assertSame(0, planner::projected_finish([], 300, $now, $this->tz()));
    }

    /**
     * Required minutes per week are rounded up to the next half hour.
     */
    public function test_required_minutes_rounds_up_to_half_hour(): void {
        $now = $this->ts('2026-12-09 10:00');
        $exam = $this->ts('2027-01-15 09:00');
        $this->assertSame(120, planner::required_minutes_per_week(600, $now, $exam, $this->tz()));
        $this->assertSame(150, planner::required_minutes_per_week(610, $now, $exam, $this->tz()));
        $this->assertSame(0, planner::required_minutes_per_week(0, $now, $exam, $this->tz()));
    }

    /**
     * An exam this week counts as one week left.
     */
    public function test_required_minutes_exam_this_week(): void {
        $this->assertSame(
            120,
            planner::required_minutes_per_week(95, $this->ts('2026-12-09 10:00'), $this->ts('2026-12-11 09:00'), $this->tz())
        );
    }

    /**
     * An exam in an earlier week gives no figure.
     */
    public function test_required_minutes_null_when_exam_passed(): void {
        $this->assertNull(
            planner::required_minutes_per_week(95, $this->ts('2026-12-09 10:00'), $this->ts('2026-12-04 09:00'), $this->tz())
        );
    }
}
