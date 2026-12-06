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

#[\PHPUnit\Framework\Attributes\CoversClass(plan_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(summary::class)]
/**
 * Tests for the plan service and the summary it produces.
 *
 * @covers \block_studyplan\local\plan_service
 * @covers \block_studyplan\local\summary
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plan_service_test extends \advanced_testcase {
    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /**
     * Create a course and a London student, with the clock frozen at Wed 9 Dec 2026 10:00 London time.
     *
     * @return array [course, student]
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->clock = $this->mock_clock_with_frozen($now);

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $student = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($student->id, $course->id, 'student');
        return [$course, $student];
    }

    /**
     * Create a module in a course with manual completion tracking.
     *
     * @param string $modname Module type.
     * @param \stdClass $course The course.
     * @return \stdClass The module instance (with cmid).
     */
    private function add_module(string $modname, \stdClass $course): \stdClass {
        return $this->getDataGenerator()->create_module(
            $modname,
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]
        );
    }

    /**
     * Mark an activity as done for a learner.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $module Module instance (with cmid).
     * @param \stdClass $student The learner.
     */
    private function tick(\stdClass $course, \stdClass $module, \stdClass $student): void {
        $cm = get_fast_modinfo($course, $student->id)->get_cm($module->cmid);
        (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $student->id);
    }

    /**
     * Collect cmids from a list of activities.
     *
     * @param activity[] $activities The activities.
     * @return int[]
     */
    private function cmids(array $activities): array {
        return array_map(fn($activity) => $activity->cmid, $activities);
    }

    public function test_summary_noplan(): void {
        [$course, $student] = $this->setup_course();
        $this->add_module('page', $course);

        $summary = (new plan_service($course))->summary((int) $student->id);

        $this->assertSame('noplan', $summary->status);
        $this->assertFalse($summary->hasplan);
        $this->assertTrue($summary->hasactivities);
        $this->assertSame(0, $summary->percent);
        $this->assertSame([], $summary->weeks);
        $this->assertSame([], $summary->upnext);
    }

    public function test_reminder_choice_is_stored_on_creation_and_kept_on_replan(): void {
        [$course, $student] = $this->setup_course();
        $this->add_module('page', $course);
        $service = new plan_service($course);
        $repo = new plan_repository();

        $service->create_or_replan((int) $student->id, null, 300, true);
        $this->assertEquals(1, $repo->get($student->id, $course->id)->remindweekly);

        // A re-plan never changes it, whatever the caller passes.
        $service->create_or_replan((int) $student->id, null, 300, false);
        $this->assertEquals(1, $repo->get($student->id, $course->id)->remindweekly);
    }

    public function test_create_plan_and_summary_ontrack(): void {
        [$course, $student] = $this->setup_course();
        $pages = [];
        for ($i = 0; $i < 3; $i++) {
            $pages[] = (int) $this->add_module('page', $course)->cmid;
        }
        $service = new plan_service($course);

        $service->create_or_replan((int) $student->id, null, 300);
        $summary = $service->summary((int) $student->id);

        $this->assertTrue($summary->hasplan);
        $this->assertSame('ontrack', $summary->status);
        $this->assertSame(0, $summary->percent);
        $this->assertSame(1, $summary->currentweek);
        $this->assertSame(300, $summary->minutesperweek);
        $this->assertSame(60, $summary->thisweekminutes);
        $this->assertSame('none', $summary->examstate);
        $this->assertNull($summary->examweeksleft);
        $this->assertCount(1, $summary->weeks);
        $this->assertSame(1, $summary->weeks[0]['week']);
        $this->assertTrue($summary->weeks[0]['current']);
        $this->assertFalse($summary->weeks[0]['past']);
        $this->assertSame(60, $summary->weeks[0]['minutes']);
        $this->assertSame($pages, $this->cmids($summary->weeks[0]['items']));
        $this->assertSame($pages, $this->cmids($summary->upnext));
        $this->assertSame(1, $summary->upnext[0]->plannedweek);
        $this->assertSame([], $summary->catchup);
        $this->assertSame([], $summary->newactivities);
    }

    public function test_summary_behind_after_time_passes(): void {
        [$course, $student] = $this->setup_course();
        for ($i = 0; $i < 3; $i++) {
            $this->add_module('page', $course);
        }
        $service = new plan_service($course);
        $service->create_or_replan((int) $student->id, null, 300);

        $this->clock->bump(14 * DAYSECS);
        $summary = $service->summary((int) $student->id);

        $this->assertSame('behind', $summary->status);
        $this->assertSame(3, $summary->currentweek);
        $this->assertSame(3, $summary->behindcount);
        $this->assertSame(60, $summary->behindminutes);
        $this->assertCount(3, $summary->catchup);
        $this->assertTrue($summary->weeks[0]['past']);
        $this->assertFalse($summary->weeks[0]['current']);
    }

    public function test_ticking_updates_percent(): void {
        [$course, $student] = $this->setup_course();
        $first = $this->add_module('page', $course);
        $this->add_module('page', $course);
        $this->add_module('page', $course);
        $service = new plan_service($course);
        $service->create_or_replan((int) $student->id, null, 300);

        $this->tick($course, $first, $student);
        $summary = $service->summary((int) $student->id);

        $this->assertSame(33, $summary->percent);
        $this->assertSame(1, $summary->weeks[0]['donecount']);
        $this->assertCount(2, $summary->upnext);
        $this->assertNotNull($summary->lastcompleted);
    }

    public function test_summary_exam_passed(): void {
        [$course, $student] = $this->setup_course();
        $this->add_module('page', $course);
        $service = new plan_service($course);
        $examdate = (new \DateTimeImmutable('2026-12-01 09:00', new \DateTimeZone('Europe/London')))->getTimestamp();

        $service->create_or_replan((int) $student->id, $examdate, 300);
        $summary = $service->summary((int) $student->id);

        $this->assertSame('passed', $summary->examstate);
        $this->assertSame($examdate, $summary->examdate);
        $this->assertNull($summary->requiredminutes);
        $this->assertLessThan(0, $summary->examweeksleft);
    }

    public function test_summary_exam_short(): void {
        [$course, $student] = $this->setup_course();
        $this->setAdminUser();
        for ($i = 0; $i < 10; $i++) {
            $this->add_module('scorm', $course);
        }
        $service = new plan_service($course);
        $examdate = (new \DateTimeImmutable('2026-12-25 09:00', new \DateTimeZone('Europe/London')))->getTimestamp();

        $service->create_or_replan((int) $student->id, $examdate, 60);
        $summary = $service->summary((int) $student->id);

        $this->assertSame('short', $summary->examstate);
        $this->assertSame(2, $summary->examweeksleft);
        $this->assertSame(240, $summary->requiredminutes);
    }

    public function test_summary_exam_on_course(): void {
        [$course, $student] = $this->setup_course();
        $this->add_module('page', $course);
        $service = new plan_service($course);
        $examdate = (new \DateTimeImmutable('2026-12-25 09:00', new \DateTimeZone('Europe/London')))->getTimestamp();

        $service->create_or_replan((int) $student->id, $examdate, 300);
        $summary = $service->summary((int) $student->id);

        $this->assertSame('oncourse', $summary->examstate);
        $this->assertNull($summary->requiredminutes);
    }

    public function test_suggested_hours_from_block_config(): void {
        [$course] = $this->setup_course();
        $service = new plan_service($course);
        $this->assertNull($service->suggested_hours());

        $context = \context_course::instance($course->id);
        $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object) ['suggestedhours' => 6])),
        ]);

        $this->assertSame(6.0, $service->suggested_hours());
    }

    public function test_suggested_hours_null_when_block_has_no_setting(): void {
        [$course] = $this->setup_course();
        $context = \context_course::instance($course->id);
        $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*',
        ]);

        $this->assertNull((new plan_service($course))->suggested_hours());
    }

    public function test_summary_no_trackable_activities(): void {
        [$course, $student] = $this->setup_course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $service = new plan_service($course);

        $service->create_or_replan((int) $student->id, null, 300);
        $summary = $service->summary((int) $student->id);

        $this->assertFalse($summary->hasactivities);
        $this->assertSame(0, $summary->percent);
        $this->assertSame('ontrack', $summary->status);
    }

    public function test_replan_when_everything_complete(): void {
        global $DB;
        [$course, $student] = $this->setup_course();
        $first = $this->add_module('page', $course);
        $second = $this->add_module('page', $course);
        $service = new plan_service($course);
        $service->create_or_replan((int) $student->id, null, 300);
        $this->tick($course, $first, $student);
        $this->tick($course, $second, $student);

        $service->create_or_replan((int) $student->id, null, 300);
        $summary = $service->summary((int) $student->id);

        $plan = (new plan_repository())->get((int) $student->id, (int) $course->id);
        $this->assertSame(0, $DB->count_records('block_studyplan_item', ['planid' => $plan->id]));
        $this->assertSame('complete', $summary->status);
        $this->assertSame(100, $summary->percent);
        $this->assertSame([], $summary->newactivities);
    }

    public function test_summary_ignores_removed_activity(): void {
        [$course, $student] = $this->setup_course();
        $removed = $this->add_module('page', $course);
        $kept = $this->add_module('page', $course);
        $service = new plan_service($course);
        $service->create_or_replan((int) $student->id, null, 300);

        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            (new \core_courseformat\local\cmactions($course))->delete((int) $removed->cmid);
        } else {
            course_delete_module($removed->cmid);
        }
        rebuild_course_cache($course->id, true);
        $summary = $service->summary((int) $student->id);

        $this->assertSame([(int) $kept->cmid], $this->cmids($summary->weeks[0]['items']));
        $this->assertSame([(int) $kept->cmid], $this->cmids($summary->upnext));
        $this->assertSame('ontrack', $summary->status);
    }

    public function test_new_activity_listed_after_plan(): void {
        [$course, $student] = $this->setup_course();
        for ($i = 0; $i < 3; $i++) {
            $this->add_module('page', $course);
        }
        $service = new plan_service($course);
        $service->create_or_replan((int) $student->id, null, 300);

        $added = $this->add_module('page', $course);
        $this->clock->bump(14 * DAYSECS);
        $summary = $service->summary((int) $student->id);

        $this->assertSame([(int) $added->cmid], $this->cmids($summary->newactivities));
        $this->assertSame(3, $summary->behindcount);
        $this->assertCount(3, $summary->catchup);
        $this->assertNotContains((int) $added->cmid, $this->cmids($summary->upnext));
        // The ring counts the new activity too: nothing done of four.
        $this->assertSame(0, $summary->percent);
    }

    public function test_summaries_match_a_summary_for_each_learner(): void {
        global $DB;
        [$course, $first] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $second = $gen->create_user(['timezone' => 'Europe/London']);
        $third = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($second->id, $course->id, 'student');
        $gen->enrol_user($third->id, $course->id, 'student');
        $modules = [];
        for ($i = 0; $i < 4; $i++) {
            $modules[] = $this->add_module('page', $course);
        }
        $service = new plan_service($course);
        foreach ([$first, $second] as $learner) {
            $service->create_or_replan((int) $learner->id, null, 300);
        }
        $this->clock->bump(8 * DAYSECS);
        // The first learner has done one and failed one, the second has done everything, the third has no plan.
        $this->tick($course, $modules[0], $first);
        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $modules[1]->cmid,
            'userid' => $first->id,
            'completionstate' => COMPLETION_COMPLETE_FAIL,
            'overrideby' => null,
            'timemodified' => $this->clock->time(),
        ]);
        foreach ($modules as $module) {
            $this->tick($course, $module, $second);
        }
        $ids = [(int) $first->id, (int) $second->id, (int) $third->id];

        $summaries = $service->summaries($ids);

        $this->assertSame($ids, array_keys($summaries));
        foreach ($ids as $id) {
            $this->assertEquals($service->summary($id), $summaries[$id]);
        }
        $this->assertSame(25, $summaries[$ids[0]]->percent);
        $this->assertSame(3, $summaries[$ids[0]]->remaining);
        $this->assertSame('behind', $summaries[$ids[0]]->status);
        $this->assertSame(100, $summaries[$ids[1]]->percent);
        $this->assertSame('noplan', $summaries[$ids[2]]->status);
        $this->assertSame([], $service->summaries([]));
    }

    public function test_summaries_empty_does_no_course_work(): void {
        global $DB;
        [$course] = $this->setup_course();
        $this->add_module('page', $course);
        $service = new plan_service($course);
        // Warm any caches so only the call under test is measured.
        $service->summaries([]);

        $before = $DB->perf_get_reads();
        $summaries = $service->summaries([]);
        $reads = $DB->perf_get_reads() - $before;

        $this->assertSame([], $summaries);
        $this->assertSame(0, $reads);
    }
}
