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

use block_studyplan\local\plan_service;

#[\PHPUnit\Framework\Attributes\CoversClass(summary_exporter::class)]
/**
 * Tests for the wording shared by the block and the full-plan page.
 *
 * @covers \block_studyplan\output\summary_exporter
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary_exporter_test extends \advanced_testcase {
    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /**
     * A course with two one-hour assignments, so a 1h-a-week plan puts one in each week.
     *
     * @return array [course, student, first module, second module, plan_service]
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
        $modules = [];
        for ($i = 0; $i < 2; $i++) {
            $modules[] = $gen->create_module('assign', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        return [$course, $student, $modules[0], $modules[1], new plan_service($course)];
    }

    public function test_status_text_is_singular_for_one_task_behind(): void {
        [$course, $student, , , $service] = $this->setup_course();
        $service->create_or_replan((int) $student->id, null, 60);

        $this->clock->bump(8 * DAYSECS);
        $summary = $service->summary((int) $student->id);
        $exporter = new summary_exporter($summary, \context_course::instance($course->id));

        $this->assertSame('behind', $summary->status);
        $this->assertSame(1, $summary->behindcount);
        $this->assertSame('1 task behind (1h)', $exporter->status_text());
    }

    public function test_status_text_is_plural_for_several_tasks_behind(): void {
        [$course, $student, , , $service] = $this->setup_course();
        $service->create_or_replan((int) $student->id, null, 60);

        $this->clock->bump(15 * DAYSECS);
        $exporter = new summary_exporter($service->summary((int) $student->id), \context_course::instance($course->id));

        $this->assertSame('2 tasks behind (2h)', $exporter->status_text());
    }

    public function test_status_text_is_singular_for_one_task_ahead(): void {
        [$course, $student, , $second, $service] = $this->setup_course();
        $service->create_or_replan((int) $student->id, null, 60);
        $cm = get_fast_modinfo($course, $student->id)->get_cm($second->cmid);
        (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $student->id);

        $summary = $service->summary((int) $student->id);
        $exporter = new summary_exporter($summary, \context_course::instance($course->id));

        $this->assertSame('ahead', $summary->status);
        $this->assertSame('1 task ahead, nice work', $exporter->status_text());
    }

    public function test_tutor_wording_is_plain_where_the_learner_is_encouraged(): void {
        [$course, $student, $first, $second, $service] = $this->setup_course();
        $context = \context_course::instance($course->id);
        $service->create_or_replan((int) $student->id, null, 60);
        $info = new \completion_info($course);
        $info->update_state(get_fast_modinfo($course, $student->id)->get_cm($second->cmid), COMPLETION_COMPLETE, $student->id);

        $summary = $service->summary((int) $student->id);
        $this->assertSame('ahead', $summary->status);
        $this->assertSame('1 task ahead, nice work', (new summary_exporter($summary, $context))->status_text());
        $this->assertSame('1 task ahead', (new summary_exporter($summary, $context, true))->status_text());

        $info->update_state(get_fast_modinfo($course, $student->id)->get_cm($first->cmid), COMPLETION_COMPLETE, $student->id);
        $summary = $service->summary((int) $student->id);
        $this->assertSame('complete', $summary->status);
        $this->assertSame('All done. Brilliant work!', (new summary_exporter($summary, $context))->status_text());
        $this->assertSame('All done', (new summary_exporter($summary, $context, true))->status_text());
    }

    public function test_tutor_wording_matches_the_learners_for_behind_and_on_track(): void {
        [$course, $student, , , $service] = $this->setup_course();
        $context = \context_course::instance($course->id);
        $service->create_or_replan((int) $student->id, null, 60);
        $summary = $service->summary((int) $student->id);

        $this->assertSame('On track', (new summary_exporter($summary, $context, true))->status_text());

        $this->clock->bump(8 * DAYSECS);
        $summary = $service->summary((int) $student->id);
        $this->assertSame('1 task behind (1h)', (new summary_exporter($summary, $context, true))->status_text());
    }

    public function test_finish_date_is_the_sunday_of_the_projected_week(): void {
        [$course, $student, , , $service] = $this->setup_course();
        $service->create_or_replan((int) $student->id, null, 60);

        $exporter = new summary_exporter($service->summary((int) $student->id), \context_course::instance($course->id));

        // Two hours of work at an hour a week: done in the week of Mon 14 Dec, which ends Sun 20 Dec.
        $this->assertStringContainsString('20 December 2026', $exporter->finish_date());
    }

    public function test_items_use_the_given_tick_id_prefix(): void {
        [$course, $student, , , $service] = $this->setup_course();
        $service->create_or_replan((int) $student->id, null, 60);
        $summary = $service->summary((int) $student->id);
        $exporter = new summary_exporter($summary, \context_course::instance($course->id));

        $rows = $exporter->items($summary->upnext, 'studyplan-tick-block-');

        $this->assertCount(2, $rows);
        $this->assertSame('studyplan-tick-block-' . $rows[0]->cmid, $rows[0]->tickid);
        $this->assertTrue($rows[0]->manual);
        $this->assertFalse($rows[0]->overdue);
    }

    public function test_catch_up_text_with_exam(): void {
        [$course, $student, , , $service] = $this->setup_course();
        // Six one-hour assignments, and an exam in the coming week: all six hours are needed in one week.
        $gen = $this->getDataGenerator();
        for ($i = 0; $i < 4; $i++) {
            $gen->create_module('assign', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $examdate = (new \DateTimeImmutable('2026-12-18', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service->create_or_replan((int) $student->id, $examdate, 60);
        $this->clock->bump(8 * DAYSECS);

        $summary = $service->summary((int) $student->id);
        $exporter = new summary_exporter($summary, \context_course::instance($course->id));

        $this->assertSame('behind', $summary->status);
        $this->assertSame(360, $summary->requiredminutes);
        $this->assertSame(
            'To catch up, re-plan from today, or study about 6h a week until your exam.',
            $exporter->catch_up_text()
        );
    }

    public function test_catch_up_text_without_exam(): void {
        [$course, $student, , , $service] = $this->setup_course();
        $service->create_or_replan((int) $student->id, null, 60);
        $this->clock->bump(8 * DAYSECS);

        $summary = $service->summary((int) $student->id);
        $exporter = new summary_exporter($summary, \context_course::instance($course->id));

        $this->assertSame('behind', $summary->status);
        $this->assertSame('To catch up, re-plan from today.', $exporter->catch_up_text());
    }

    public function test_catch_up_text_without_a_weekly_figure_only_suggests_a_re_plan(): void {
        [$course, $student, , , $service] = $this->setup_course();
        // Behind the plan, but with an exam far enough off that the finish is still before it.
        $examdate = (new \DateTimeImmutable('2027-06-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service->create_or_replan((int) $student->id, $examdate, 60);
        $this->clock->bump(8 * DAYSECS);

        $summary = $service->summary((int) $student->id);
        $exporter = new summary_exporter($summary, \context_course::instance($course->id));

        $this->assertSame('behind', $summary->status);
        $this->assertNull($summary->requiredminutes);
        $this->assertSame('To catch up, re-plan from today.', $exporter->catch_up_text());
    }

    public function test_catch_up_text_empty_when_not_behind(): void {
        [$course, $student, , $second, $service] = $this->setup_course();
        $context = \context_course::instance($course->id);

        // No plan.
        $this->assertSame('', (new summary_exporter($service->summary((int) $student->id), $context))->catch_up_text());

        // On track.
        $service->create_or_replan((int) $student->id, null, 60);
        $summary = $service->summary((int) $student->id);
        $this->assertSame('ontrack', $summary->status);
        $this->assertSame('', (new summary_exporter($summary, $context))->catch_up_text());

        // Ahead.
        $cm = get_fast_modinfo($course, $student->id)->get_cm($second->cmid);
        (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $student->id);
        $summary = $service->summary((int) $student->id);
        $this->assertSame('ahead', $summary->status);
        $this->assertSame('', (new summary_exporter($summary, $context))->catch_up_text());
    }
}
