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

#[\PHPUnit\Framework\Attributes\CoversClass(reminder::class)]
/**
 * Tests for when a weekly reminder is due.
 *
 * @covers \block_studyplan\local\reminder
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reminder_test extends \advanced_testcase {
    /**
     * A timestamp for a wall-clock time in a timezone.
     *
     * @param string $when Y-m-d H:i.
     * @param string $timezone Timezone name.
     * @return int
     */
    private function timestamp_at(string $when, string $timezone): int {
        return (new \DateTimeImmutable($when, new \DateTimeZone($timezone)))->getTimestamp();
    }

    /**
     * A learner in a timezone, with the server in London.
     *
     * @param string $timezone The learner's timezone.
     * @return \stdClass
     */
    private function learner(string $timezone): \stdClass {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        return $this->getDataGenerator()->create_user(['timezone' => $timezone]);
    }

    /**
     * A plan row, as the repository returns it.
     *
     * @param int $remindweekly Whether the learner opted in.
     * @param int $lastreminded When they were last reminded.
     * @return \stdClass
     */
    private function plan(int $remindweekly, int $lastreminded = 0): \stdClass {
        return (object) ['id' => 1, 'remindweekly' => $remindweekly, 'lastreminded' => $lastreminded];
    }

    public function test_is_due_monday_after_seven_local(): void {
        $user = $this->learner('Europe/London');
        $plan = $this->plan(1);

        $this->assertFalse(reminder::is_due($plan, $user, $this->timestamp_at('2026-12-07 06:59', 'Europe/London')));
        $this->assertTrue(reminder::is_due($plan, $user, $this->timestamp_at('2026-12-07 07:00', 'Europe/London')));

        // Sunday still belongs to the week that began on 30 November.
        $sunday = $this->timestamp_at('2026-12-06 23:59', 'Europe/London');
        $this->assertTrue(reminder::is_due($plan, $user, $sunday), 'Never sent: late, not lost');
        $sent = $this->plan(1, $this->timestamp_at('2026-11-30 07:05', 'Europe/London'));
        $this->assertFalse(reminder::is_due($sent, $user, $sunday));
    }

    public function test_not_due_when_not_opted_in(): void {
        $user = $this->learner('Europe/London');

        $this->assertFalse(reminder::is_due($this->plan(0), $user, $this->timestamp_at('2026-12-09 10:00', 'Europe/London')));
    }

    public function test_not_due_twice_same_week(): void {
        $user = $this->learner('Europe/London');
        $plan = $this->plan(1, $this->timestamp_at('2026-12-07 07:05', 'Europe/London'));

        $this->assertFalse(reminder::is_due($plan, $user, $this->timestamp_at('2026-12-07 08:00', 'Europe/London')));
        $this->assertFalse(reminder::is_due($plan, $user, $this->timestamp_at('2026-12-13 23:59', 'Europe/London')));
        $this->assertFalse(reminder::is_due($plan, $user, $this->timestamp_at('2026-12-14 06:59', 'Europe/London')));
        $nextmonday = $this->timestamp_at('2026-12-14 07:00', 'Europe/London');
        $this->assertTrue(reminder::is_due($plan, $user, $nextmonday), 'Next Monday it is due again');
    }

    public function test_due_uses_learner_timezone(): void {
        // The server is in London; each learner was last reminded the Monday before, at 07:05 their time.
        $auckland = $this->learner('Pacific/Auckland');
        $losangeles = $this->getDataGenerator()->create_user(['timezone' => 'America/Los_Angeles']);

        $aucklandplan = $this->plan(1, $this->timestamp_at('2026-11-30 07:05', 'Pacific/Auckland'));
        $this->assertFalse(reminder::is_due($aucklandplan, $auckland, $this->timestamp_at('2026-12-07 06:59', 'Pacific/Auckland')));
        $this->assertTrue(reminder::is_due($aucklandplan, $auckland, $this->timestamp_at('2026-12-07 07:00', 'Pacific/Auckland')));
        // Sunday evening in London is already Monday morning in Auckland.
        $this->assertTrue(reminder::is_due($aucklandplan, $auckland, $this->timestamp_at('2026-12-06 19:00', 'Europe/London')));

        $laplan = $this->plan(1, $this->timestamp_at('2026-11-30 07:05', 'America/Los_Angeles'));
        // Monday 14:59 London is 06:59 in Los Angeles: not yet.
        $this->assertFalse(reminder::is_due($laplan, $losangeles, $this->timestamp_at('2026-12-07 14:59', 'Europe/London')));
        $this->assertTrue(reminder::is_due($laplan, $losangeles, $this->timestamp_at('2026-12-07 15:00', 'Europe/London')));
    }

    public function test_missed_cron_sends_late_once(): void {
        $user = $this->learner('Europe/London');
        $plan = $this->plan(1, $this->timestamp_at('2026-11-30 07:05', 'Europe/London'));
        $thursday = $this->timestamp_at('2026-12-10 15:00', 'Europe/London');

        $this->assertTrue(reminder::is_due($plan, $user, $thursday), 'Cron was down on Monday, so it goes late');

        $plan->lastreminded = $thursday;
        $this->assertFalse(reminder::is_due($plan, $user, $thursday + HOURSECS));
    }
}
