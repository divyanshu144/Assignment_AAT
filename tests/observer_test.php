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

namespace block_studyplan;

use block_studyplan\local\plan_repository;
use block_studyplan\local\plan_service;
use block_studyplan\local\times_repository;

#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
/**
 * Tests that plan data is cleaned up when a course or an activity is deleted.
 *
 * @covers \block_studyplan\observer
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer_test extends \advanced_testcase {
    /**
     * A course with two manually completed pages, one enrolled learner, a plan and a study time for each page.
     *
     * @return array [course, learner, [page cmids]]
     */
    private function make_course_with_plan(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $cmids = [];
        foreach (range(1, 2) as $ignored) {
            $page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
            $cmids[] = (int) $page->cmid;
        }
        (new plan_service($course))->create_or_replan((int) $learner->id, null, 300);
        (new times_repository())->set((int) $course->id, array_fill_keys($cmids, 25), (int) $learner->id);
        return [$course, $learner, $cmids];
    }

    /**
     * Delete an activity the way Moodle does, using whichever API this Moodle version has
     * (cmactions::delete() is 5.x only; course_delete_module() is deprecated from 5.2).
     *
     * @param \stdClass $course The course.
     * @param int $cmid The activity.
     */
    private function delete_activity(\stdClass $course, int $cmid): void {
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            (new \core_courseformat\local\cmactions($course))->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }

    public function test_deleting_a_course_removes_its_plans_items_and_times_only(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->make_course_with_plan();
        [$other, $otherlearner, $othercmids] = $this->make_course_with_plan();
        $this->assertSame(4, $DB->count_records('block_studyplan_item'));

        delete_course($course, false);

        $plans = new plan_repository();
        $this->assertNull($plans->get((int) $learner->id, (int) $course->id));
        $this->assertSame(0, $DB->count_records('block_studyplan_plan', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('block_studyplan_times', ['courseid' => $course->id]));
        // The other course is untouched.
        $otherplan = $plans->get((int) $otherlearner->id, (int) $other->id);
        $this->assertNotNull($otherplan);
        $this->assertEqualsCanonicalizing($othercmids, array_keys($plans->get_items((int) $otherplan->id)));
        $this->assertSame(2, $DB->count_records('block_studyplan_item'));
        $this->assertSame([$othercmids[0] => 25, $othercmids[1] => 25], (new times_repository())->get((int) $other->id));
    }

    public function test_deleting_an_activity_removes_its_items_and_time_but_keeps_the_plan(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->make_course_with_plan();
        [$other, $otherlearner, $othercmids] = $this->make_course_with_plan();

        $this->delete_activity($course, $cmids[0]);

        $plans = new plan_repository();
        $plan = $plans->get((int) $learner->id, (int) $course->id);
        $this->assertNotNull($plan);
        $this->assertSame([$cmids[1]], array_keys($plans->get_items((int) $plan->id)));
        $this->assertSame([$cmids[1] => 25], (new times_repository())->get((int) $course->id));
        // The other course's plan and times are untouched.
        $otherplan = $plans->get((int) $otherlearner->id, (int) $other->id);
        $this->assertEqualsCanonicalizing($othercmids, array_keys($plans->get_items((int) $otherplan->id)));
        $this->assertSame([$othercmids[0] => 25, $othercmids[1] => 25], (new times_repository())->get((int) $other->id));
        $this->assertSame(3, $DB->count_records('block_studyplan_item'));
    }

    public function test_removing_the_block_keeps_plans(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->make_course_with_plan();
        $instance = $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);

        blocks_delete_instance($DB->get_record('block_instances', ['id' => $instance->id]));

        $this->assertNotNull((new plan_repository())->get((int) $learner->id, (int) $course->id));
        $this->assertSame(2, $DB->count_records('block_studyplan_item'));
    }

    /**
     * Reset a course's user data the way the "Reset course" page does.
     *
     * @param \stdClass $course The course.
     * @param array $options Reset options, such as ['reset_completion' => 1].
     */
    private function reset_course(\stdClass $course, array $options): void {
        $data = (object) ($options + ['id' => $course->id]);
        reset_course_userdata($data);
    }

    public function test_reset_with_completion_deletes_plans(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->make_course_with_plan();

        $this->reset_course($course, ['reset_completion' => 1]);

        $this->assertNull((new plan_repository())->get((int) $learner->id, (int) $course->id));
        $this->assertSame(0, $DB->count_records('block_studyplan_plan', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('block_studyplan_item'));
    }

    public function test_reset_with_unenrol_deletes_plans(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->make_course_with_plan();
        $studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);

        $this->reset_course($course, ['unenrol_users' => [$studentroleid]]);

        $this->assertNull((new plan_repository())->get((int) $learner->id, (int) $course->id));
        $this->assertSame(0, $DB->count_records('block_studyplan_item'));
    }

    public function test_reset_dates_only_keeps_plans(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner] = $this->make_course_with_plan();

        // Options that neither delete completion data nor unenrol anyone, including an empty unenrol list.
        $this->reset_course($course, ['reset_events' => 1, 'reset_notes' => 1, 'unenrol_users' => []]);

        $plans = new plan_repository();
        $plan = $plans->get((int) $learner->id, (int) $course->id);
        $this->assertNotNull($plan);
        $this->assertCount(2, $plans->get_items((int) $plan->id));
        $this->assertSame(2, $DB->count_records('block_studyplan_item'));
    }

    public function test_reset_keeps_tutor_times(): void {
        $this->resetAfterTest();
        [$course, $learner, $cmids] = $this->make_course_with_plan();
        $roleid = (int) $this->getDataGenerator()->create_role();

        $this->reset_course($course, ['reset_completion' => 1, 'unenrol_users' => [$roleid]]);

        $this->assertNull((new plan_repository())->get((int) $learner->id, (int) $course->id));
        $this->assertSame([$cmids[0] => 25, $cmids[1] => 25], (new times_repository())->get((int) $course->id));
    }

    public function test_reset_other_course_untouched(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->make_course_with_plan();
        [$other, $otherlearner, $othercmids] = $this->make_course_with_plan();

        $this->reset_course($course, ['reset_completion' => 1]);

        $plans = new plan_repository();
        $otherplan = $plans->get((int) $otherlearner->id, (int) $other->id);
        $this->assertNotNull($otherplan);
        $this->assertEqualsCanonicalizing($othercmids, array_keys($plans->get_items((int) $otherplan->id)));
        $this->assertSame(2, $DB->count_records('block_studyplan_item'));
        $this->assertSame([$othercmids[0] => 25, $othercmids[1] => 25], (new times_repository())->get((int) $other->id));
    }
}
