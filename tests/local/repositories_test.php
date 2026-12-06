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

#[\PHPUnit\Framework\Attributes\CoversClass(plan_repository::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(times_repository::class)]
/**
 * Tests for the study plan and tutor times repositories.
 *
 * @covers \block_studyplan\local\plan_repository
 * @covers \block_studyplan\local\times_repository
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class repositories_test extends \advanced_testcase {
    public function test_get_returns_null_when_no_plan(): void {
        $this->resetAfterTest();
        $this->assertNull((new plan_repository())->get(5, 6));
    }

    public function test_save_creates_plan_and_items(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();

        $planid = $repo->save(2, 3, 1800000000, 300, 1700000000, [10 => 1, 20 => 2], [10 => 25, 20 => 30]);

        $plan = $repo->get(2, 3);
        $this->assertSame($planid, (int) $plan->id);
        $this->assertSame(1800000000, (int) $plan->examdate);
        $this->assertSame(300, (int) $plan->minutesperweek);
        $this->assertSame(1700000000, (int) $plan->startdate);
        $this->assertGreaterThan(0, (int) $plan->timecreated);
        $this->assertSame([10 => ['week' => 1, 'minutes' => 25], 20 => ['week' => 2, 'minutes' => 30]], $repo->get_items($planid));
    }

    public function test_save_allows_null_examdate(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();

        $repo->save(2, 3, null, 300, 1700000000, [10 => 1], [10 => 25]);

        $this->assertNull($repo->get(2, 3)->examdate);
    }

    public function test_reminder_is_off_by_default_and_can_be_set_on_creation(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();

        $repo->save(2, 3, null, 300, 1700000000, [10 => 1], [10 => 25]);
        $repo->save(4, 3, null, 300, 1700000000, [10 => 1], [10 => 25], true);

        $this->assertEquals(0, $repo->get(2, 3)->remindweekly);
        $this->assertEquals(0, $repo->get(2, 3)->lastreminded);
        $this->assertEquals(1, $repo->get(4, 3)->remindweekly);
    }

    public function test_set_reminder_and_mark_reminded(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();
        $planid = $repo->save(2, 3, null, 300, 1700000000, [10 => 1], [10 => 25]);

        $repo->set_reminder(2, 3, true);
        $repo->mark_reminded($planid, 1800000000);
        $plan = $repo->get(2, 3);
        $this->assertEquals(1, $plan->remindweekly);
        $this->assertEquals(1800000000, $plan->lastreminded);

        $repo->set_reminder(2, 3, false);
        $this->assertEquals(0, $repo->get(2, 3)->remindweekly);
        $this->assertEquals(1800000000, $repo->get(2, 3)->lastreminded);
    }

    public function test_save_over_an_existing_plan_keeps_the_reminder_fields(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();
        $planid = $repo->save(2, 3, null, 300, 1700000000, [10 => 1], [10 => 25], true);
        $repo->mark_reminded($planid, 1800000000);

        // A re-plan, even one that says "no reminder", leaves both fields alone.
        $repo->save(2, 3, null, 600, 1700100000, [10 => 1], [10 => 25], false);

        $plan = $repo->get(2, 3);
        $this->assertEquals(1, $plan->remindweekly);
        $this->assertEquals(1800000000, $plan->lastreminded);
        $this->assertEquals(600, $plan->minutesperweek);
    }

    public function test_save_replaces_items(): void {
        global $DB;
        $this->resetAfterTest();
        $repo = new plan_repository();
        $first = $repo->save(2, 3, null, 300, 1700000000, [10 => 1, 20 => 1], [10 => 25, 20 => 30]);
        $created = (int) $repo->get(2, 3)->timecreated;

        $second = $repo->save(2, 3, 1800000000, 450, 1700500000, [30 => 1], [30 => 15]);

        $this->assertSame($first, $second);
        $this->assertSame(1, $DB->count_records('block_studyplan_plan', ['userid' => 2, 'courseid' => 3]));
        $this->assertSame([30 => ['week' => 1, 'minutes' => 15]], $repo->get_items($second));
        $this->assertSame(1, $DB->count_records('block_studyplan_item', ['planid' => $second]));
        $plan = $repo->get(2, 3);
        $this->assertSame(450, (int) $plan->minutesperweek);
        $this->assertSame(1800000000, (int) $plan->examdate);
        $this->assertSame($created, (int) $plan->timecreated);
    }

    public function test_get_items_order(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();

        // Callers pass course order; the keys are deliberately not ascending.
        $planid = $repo->save(2, 3, null, 300, 1700000000, [30 => 1, 10 => 1, 20 => 2], [30 => 5, 10 => 5, 20 => 5]);

        $this->assertSame([30, 10, 20], array_keys($repo->get_items($planid)));
    }

    public function test_get_items_empty_for_unknown_plan(): void {
        $this->resetAfterTest();
        $this->assertSame([], (new plan_repository())->get_items(999));
    }

    public function test_delete_for_course_removes_plans_and_items_only_there(): void {
        global $DB;
        $this->resetAfterTest();
        $repo = new plan_repository();
        $repo->save(2, 3, null, 300, 1700000000, [10 => 1], [10 => 5]);
        $repo->save(9, 3, null, 300, 1700000000, [12 => 1], [12 => 5]);
        $keep = $repo->save(2, 4, null, 300, 1700000000, [11 => 1], [11 => 5]);

        $repo->delete_for_course(3);

        $this->assertSame([], $repo->get_for_course(3));
        $this->assertSame([$keep], array_map(fn($plan) => (int) $plan->id, array_values($repo->get_for_course(4))));
        $this->assertSame(1, $DB->count_records('block_studyplan_item'));
        // A course with nothing stored is harmless.
        $repo->delete_for_course(99);
    }

    public function test_delete_items_for_cm_keeps_the_plans(): void {
        global $DB;
        $this->resetAfterTest();
        $repo = new plan_repository();
        $plan = $repo->save(2, 3, null, 300, 1700000000, [10 => 1, 11 => 1], [10 => 5, 11 => 5]);
        $other = $repo->save(9, 3, null, 300, 1700000000, [10 => 1], [10 => 5]);

        $repo->delete_items_for_cm(10);

        $this->assertSame([11], array_keys($repo->get_items($plan)));
        $this->assertSame([], $repo->get_items($other));
        $this->assertSame(2, $DB->count_records('block_studyplan_plan'));
    }

    public function test_get_for_course_keyed_by_userid(): void {
        $this->resetAfterTest();
        $repo = new plan_repository();
        $repo->save(2, 3, null, 300, 1700000000, [10 => 1], [10 => 5]);
        $repo->save(9, 3, null, 600, 1700000000, [10 => 1], [10 => 5]);
        $repo->save(7, 4, null, 300, 1700000000, [11 => 1], [11 => 5]);

        $plans = $repo->get_for_course(3);

        $this->assertEqualsCanonicalizing([2, 9], array_keys($plans));
        $this->assertSame(600, (int) $plans[9]->minutesperweek);
        $this->assertSame([], $repo->get_for_course(99));
    }

    public function test_times_get_empty(): void {
        $this->resetAfterTest();
        $this->assertSame([], (new times_repository())->get(3));
    }

    public function test_times_set_and_get(): void {
        global $DB;
        $this->resetAfterTest();
        $repo = new times_repository();

        $repo->set(3, [10 => 25, 11 => 0], 2);
        $repo->set(4, [12 => 5], 2);

        $this->assertSame([10 => 25, 11 => 0], $repo->get(3));
        $row = $DB->get_record('block_studyplan_times', ['cmid' => 10]);
        $this->assertSame(2, (int) $row->usermodified);
        $this->assertSame(3, (int) $row->courseid);

        // Updating an existing row keeps one row per cm.
        $repo->set(3, [10 => 35], 8);
        $this->assertSame([10 => 35, 11 => 0], $repo->get(3));
        $this->assertSame(1, $DB->count_records('block_studyplan_times', ['cmid' => 10]));
        $this->assertSame(8, (int) $DB->get_field('block_studyplan_times', 'usermodified', ['cmid' => 10]));
    }

    public function test_times_set_null_resets(): void {
        $this->resetAfterTest();
        $repo = new times_repository();
        $repo->set(3, [10 => 25, 11 => 40], 2);

        $repo->set(3, [10 => null], 2);

        $this->assertSame([11 => 40], $repo->get(3));
    }

    public function test_set_for_type_only_touches_that_type(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $other = $gen->create_course(['enablecompletion' => 1]);
        $tracked = ['completion' => COMPLETION_TRACKING_MANUAL];
        $page1 = $gen->create_module('page', ['course' => $course->id] + $tracked);
        $page2 = $gen->create_module('page', ['course' => $course->id] + $tracked);
        $url = $gen->create_module('url', ['course' => $course->id, 'externalurl' => 'https://example.com'] + $tracked);
        $otherpage = $gen->create_module('page', ['course' => $other->id] + $tracked);
        $repo = new times_repository();

        $count = $repo->set_for_type($course->id, 'page', 25, 2);

        $this->assertSame(2, $count);
        $this->assertSame([(int) $page1->cmid => 25, (int) $page2->cmid => 25], $repo->get($course->id));
        $this->assertArrayNotHasKey((int) $url->cmid, $repo->get($course->id));
        $this->assertSame([], $repo->get($other->id));
        $this->assertNotContains((int) $otherpage->cmid, array_keys($repo->get($course->id)));
    }

    public function test_set_for_type_skips_activities_that_are_not_tracked(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $tracked = $gen->create_module(
            'page',
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]
        );
        $untracked = $gen->create_module('page', ['course' => $course->id]);
        $hidden = $gen->create_module(
            'page',
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL, 'visible' => 0]
        );
        $repo = new times_repository();

        $count = $repo->set_for_type($course->id, 'page', 25, 2);

        $this->assertSame(1, $count);
        $this->assertSame([(int) $tracked->cmid => 25], $repo->get($course->id));
        $this->assertArrayNotHasKey((int) $untracked->cmid, $repo->get($course->id));
        $this->assertArrayNotHasKey((int) $hidden->cmid, $repo->get($course->id));
    }

    public function test_set_for_type_replaces_existing_values_of_that_type(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $tracked = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $page1 = $gen->create_module('page', $tracked);
        $page2 = $gen->create_module('page', $tracked);
        $url = $gen->create_module('url', $tracked + ['externalurl' => 'https://example.com']);
        $repo = new times_repository();
        $repo->set($course->id, [(int) $page1->cmid => 5, (int) $url->cmid => 7], 2);

        $repo->set_for_type($course->id, 'page', 40, 2);

        $this->assertSame(
            [(int) $page1->cmid => 40, (int) $url->cmid => 7, (int) $page2->cmid => 40],
            $repo->get($course->id)
        );
    }

    public function test_times_set_rejects_negative_and_huge_minutes(): void {
        global $DB;
        $this->resetAfterTest();
        $repo = new times_repository();
        $repo->set(3, [10 => 25], 2);

        foreach ([-1, times_repository::MAX_MINUTES + 1] as $minutes) {
            try {
                $repo->set(3, [11 => 30, 10 => $minutes], 2);
                $this->fail("Minutes $minutes should be rejected");
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('minutes', $e->getMessage());
            }
        }

        // Nothing was written, not even the valid value submitted alongside.
        $this->assertSame([10 => 25], $repo->get(3));
        $this->assertSame(1, $DB->count_records('block_studyplan_times'));
        $repo->set(3, [10 => 0, 11 => times_repository::MAX_MINUTES], 2);
        $this->assertSame([10 => 0, 11 => 600], $repo->get(3));
    }

    public function test_times_set_never_touches_another_courses_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $repo = new times_repository();
        $repo->set(4, [12 => 5], 2);

        foreach ([[12 => 99], [12 => null]] as $values) {
            try {
                $repo->set(3, $values, 8);
                $this->fail('A cmid saved for another course should be refused');
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('12', $e->getMessage());
            }
        }

        $row = $DB->get_record('block_studyplan_times', ['cmid' => 12]);
        $this->assertSame(4, (int) $row->courseid);
        $this->assertSame(5, (int) $row->minutes);
        $this->assertSame(2, (int) $row->usermodified);
        $this->assertSame([], $repo->get(3));
    }

    public function test_set_for_type_with_no_matching_modules(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $this->assertSame(0, (new times_repository())->set_for_type($course->id, 'page', 25, 2));
    }
}
