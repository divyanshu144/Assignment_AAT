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

namespace block_studyplan\external;

use block_studyplan\local\plan_service;

#[\PHPUnit\Framework\Attributes\CoversClass(get_progress::class)]
/**
 * Tests for the progress web service the tick boxes use to update the page in place.
 *
 * @covers \block_studyplan\external\get_progress
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_progress_test extends \advanced_testcase {
    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /**
     * A course with four manually completed pages (20 minutes each) and one learner with a plan, clock
     * frozen on Wed 9 Dec 2026.
     *
     * @return array [course, learner]
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->clock = $this->mock_clock_with_frozen($now);

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $learner = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($learner->id, $course->id, 'student');
        foreach (range(1, 4) as $ignored) {
            $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        (new plan_service($course))->create_or_replan((int) $learner->id, null, 300);
        return [$course, $learner];
    }

    /**
     * Mark every activity in the list as done for a user.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The user.
     * @param int $count How many activities to complete, in course order.
     */
    private function complete_activities(\stdClass $course, \stdClass $user, int $count): void {
        foreach (array_slice(array_values(get_fast_modinfo($course, $user->id)->get_cms()), 0, $count) as $cm) {
            (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $user->id);
        }
    }

    /**
     * Call the web service the way a client would, including cleaning the returned values.
     *
     * @param int $courseid The course.
     * @return array
     */
    private function call(int $courseid): array {
        return get_progress::clean_returnvalue(get_progress::execute_returns(), get_progress::execute($courseid));
    }

    public function test_returns_the_learners_progress(): void {
        [$course, $learner] = $this->setup_course();
        $this->setUser($learner);

        $result = $this->call((int) $course->id);

        $this->assertSame(0, $result['percent']);
        $this->assertSame('0% of your study time done', $result['percenttext']);
        $this->assertSame('On track', $result['statustext']);
        $this->assertSame('bg-primary text-white', $result['statusclass']);
        $this->assertSame(4, $result['remaining']);
    }

    public function test_returns_the_week_lines_the_page_shows(): void {
        [$course, $learner] = $this->setup_course();
        $this->setUser($learner);

        $result = $this->call((int) $course->id);

        $this->assertSame('About 1h 20m still to do this week', $result['thisweektext']);
        $this->assertSame([['week' => 1, 'progresstext' => '0 of 4 done']], $result['weeks']);

        $this->complete_activities($course, $learner, 1);
        $result = $this->call((int) $course->id);

        $this->assertSame('About 1h still to do this week', $result['thisweektext']);
        $this->assertSame([['week' => 1, 'progresstext' => '1 of 4 done']], $result['weeks']);

        // Nothing left: the line is empty so the page can hide it.
        $this->complete_activities($course, $learner, 4);
        $result = $this->call((int) $course->id);

        $this->assertSame('', $result['thisweektext']);
        $this->assertSame([['week' => 1, 'progresstext' => '4 of 4 done']], $result['weeks']);
    }

    public function test_week_lines_cover_every_planned_week(): void {
        [$course, $learner] = $this->setup_course();
        // One hour a week: two 20 minute pages fit in each week.
        (new plan_service($course))->create_or_replan((int) $learner->id, null, 60);
        $this->setUser($learner);
        $this->complete_activities($course, $learner, 1);

        $result = $this->call((int) $course->id);

        $this->assertSame(
            [['week' => 1, 'progresstext' => '1 of 2 done'], ['week' => 2, 'progresstext' => '0 of 2 done']],
            $result['weeks']
        );
        $this->assertSame('About 20m still to do this week', $result['thisweektext']);
    }

    public function test_follows_completion_and_matches_the_block_wording(): void {
        [$course, $learner] = $this->setup_course();
        $this->setUser($learner);
        $this->complete_activities($course, $learner, 1);

        $result = $this->call((int) $course->id);

        $this->assertSame(25, $result['percent']);
        $this->assertSame('25% of your study time done', $result['percenttext']);
        $this->assertSame(3, $result['remaining']);

        $this->complete_activities($course, $learner, 4);
        $result = $this->call((int) $course->id);

        $this->assertSame(100, $result['percent']);
        $this->assertSame('All done. Brilliant work!', $result['statustext']);
        $this->assertSame('bg-success text-white', $result['statusclass']);
        $this->assertSame(0, $result['remaining']);
    }

    public function test_reports_being_behind_with_the_same_wording_as_the_views(): void {
        [$course, $learner] = $this->setup_course();
        $this->clock->bump(8 * DAYSECS);
        $this->setUser($learner);

        $result = $this->call((int) $course->id);

        $this->assertSame('4 tasks behind (1h 20m)', $result['statustext']);
        $this->assertSame('bg-warning text-dark', $result['statusclass']);
    }

    public function test_returns_readiness_text(): void {
        global $PAGE;
        [$course, $learner] = $this->setup_course();
        $examdate = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service = new plan_service($course);
        $service->create_or_replan((int) $learner->id, $examdate, 300);
        $this->setUser($learner);

        $result = $this->call((int) $course->id);

        // The text is the one the plan page renders, not a second copy of the wording.
        $PAGE->set_url('/blocks/studyplan/plan.php');
        $page = new \block_studyplan\output\plan_page($course, $service->summary((int) $learner->id), '');
        $data = $page->export_for_template($PAGE->get_renderer('block_studyplan'));
        $this->assertStringContainsString('on course to finish by', $result['readinesstext']);
        $this->assertSame($data->readiness, $result['readinesstext']);

        // Nothing left to do: nothing to say, so the page can hide the line.
        $this->complete_activities($course, $learner, 4);
        $this->assertSame('', $this->call((int) $course->id)['readinesstext']);
    }

    public function test_readiness_text_is_empty_without_a_plan(): void {
        [$course] = $this->setup_course();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');
        $this->setUser($other);

        $this->assertSame('', $this->call((int) $course->id)['readinesstext']);
    }

    public function test_returns_catch_up_text_only_when_behind(): void {
        [$course, $learner] = $this->setup_course();
        $this->setUser($learner);

        $this->assertSame('', $this->call((int) $course->id)['catchuptext']);

        $this->clock->bump(8 * DAYSECS);
        $this->assertSame('To catch up, re-plan from today.', $this->call((int) $course->id)['catchuptext']);

        // Ticking everything off brings the learner back on track: the line goes.
        $this->complete_activities($course, $learner, 4);
        $this->assertSame('', $this->call((int) $course->id)['catchuptext']);
    }

    public function test_catch_up_text_is_empty_without_a_plan(): void {
        [$course] = $this->setup_course();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');
        $this->setUser($other);

        $this->assertSame('', $this->call((int) $course->id)['catchuptext']);
    }

    public function test_a_learner_without_a_plan_still_gets_figures(): void {
        [$course] = $this->setup_course();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');
        $this->setUser($other);

        $result = $this->call((int) $course->id);

        $this->assertSame('No plan yet', $result['statustext']);
        $this->assertSame(4, $result['remaining']);
        $this->assertSame('', $result['thisweektext']);
        $this->assertSame([], $result['weeks']);
    }

    public function test_only_ever_describes_the_signed_in_user(): void {
        [$course, $learner] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $other = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($other->id, $course->id, 'student');
        (new plan_service($course))->create_or_replan((int) $other->id, null, 300);
        $this->complete_activities($course, $other, 2);

        // There is no user parameter to ask about someone else with.
        $this->assertSame(['courseid'], array_keys(get_progress::execute_parameters()->keys));

        $this->setUser($learner);
        $this->assertSame(0, $this->call((int) $course->id)['percent']);
        $this->setUser($other);
        $this->assertSame(50, $this->call((int) $course->id)['percent']);
    }

    public function test_refuses_someone_not_enrolled(): void {
        [$course] = $this->setup_course();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\moodle_exception::class);
        $this->call((int) $course->id);
    }

    public function test_refuses_a_suspended_learner(): void {
        [$course] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $suspended = $gen->create_user();
        $gen->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->setUser($suspended);

        $this->expectException(\moodle_exception::class);
        $this->call((int) $course->id);
    }

    public function test_refuses_a_teacher_who_is_not_a_learner(): void {
        [$course] = $this->setup_course();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $this->expectException(\moodle_exception::class);
        $this->call((int) $course->id);
    }

    public function test_refuses_a_learner_without_the_capability(): void {
        global $DB;
        [$course, $learner] = $this->setup_course();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        assign_capability('block/studyplan:plan', CAP_PROHIBIT, $studentrole->id, \context_course::instance($course->id));
        $this->setUser($learner);

        $this->expectException(\required_capability_exception::class);
        $this->call((int) $course->id);
    }
}
