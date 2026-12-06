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

namespace block_studyplan\task;

use block_studyplan\local\plan_repository;
use block_studyplan\local\plan_service;

#[\PHPUnit\Framework\Attributes\CoversClass(send_weekly_reminders::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_studyplan\local\reminder::class)]
/**
 * Tests for the scheduled task that sends the weekly reminders.
 *
 * @covers \block_studyplan\task\send_weekly_reminders
 * @covers \block_studyplan\local\reminder
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class send_weekly_reminders_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass[] Pages in course order. */
    private array $pages = [];

    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /**
     * A course with a Study Plan block and three manual-completion pages, clock frozen on Wed 9 Dec 2026 10:00 London.
     */
    private function setup_course(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $this->clock = $this->mock_clock_with_frozen(
            (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp()
        );
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1, 'fullname' => 'AAT Bookkeeping']);
        $gen->create_block('studyplan', ['parentcontextid' => \context_course::instance($this->course->id)->id]);
        foreach (['Notes', 'Quiz notes', 'Summary'] as $name) {
            $this->pages[] = $gen->create_module(
                'page',
                ['course' => $this->course->id, 'name' => $name, 'completion' => COMPLETION_TRACKING_MANUAL]
            );
        }
    }

    /**
     * Enrol a learner and give them a plan that is already in its second week.
     *
     * Notes is planned for week 1 (overdue), the other two for this week.
     *
     * @param bool $remind Whether they opted in to the weekly reminder.
     * @param int|null $examdate Their exam date.
     * @return \stdClass The learner.
     */
    private function learner_with_plan(bool $remind, ?int $examdate = null): \stdClass {
        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($user->id, $this->course->id, 'student');
        $weekstart = (new \DateTimeImmutable('2026-11-30 00:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $repo = new plan_repository();
        $repo->save(
            $user->id,
            $this->course->id,
            $examdate,
            300,
            $weekstart,
            [$this->pages[0]->cmid => 1, $this->pages[1]->cmid => 2, $this->pages[2]->cmid => 2],
            [$this->pages[0]->cmid => 20, $this->pages[1]->cmid => 20, $this->pages[2]->cmid => 20]
        );
        $repo->set_reminder($user->id, $this->course->id, $remind);
        return $user;
    }

    /**
     * Mark a page as done for a learner.
     *
     * @param \stdClass $page The page instance.
     * @param \stdClass $user The learner.
     */
    private function tick(\stdClass $page, \stdClass $user): void {
        $cm = get_fast_modinfo($this->course, $user->id)->get_cm($page->cmid);
        (new \completion_info($this->course))->update_state($cm, COMPLETION_COMPLETE, $user->id);
    }

    /**
     * Run the task, collecting the messages it sends.
     *
     * @return \stdClass[] The messages.
     */
    private function run_task(): array {
        $sink = $this->redirectMessages();
        ob_start();
        (new send_weekly_reminders())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * Run the task with one learner's processing made to fail, returning the messages and what it printed.
     *
     * @param \stdClass $failing The learner whose reminder throws.
     * @param \Throwable $error What is thrown.
     * @return array [messages, printed output]
     */
    private function run_task_failing_for(\stdClass $failing, \Throwable $error): array {
        $task = new class ($failing->id, $error) extends send_weekly_reminders {
            /**
             * Remember who fails and with what.
             *
             * @param int $userid The learner whose reminder throws.
             * @param \Throwable $error What is thrown.
             */
            public function __construct(
                /** @var int The learner whose reminder throws. */
                private int $userid,
                /** @var \Throwable What is thrown. */
                private \Throwable $error
            ) {
            }

            #[\Override]
            protected function remind(\stdClass $course, plan_service $service, \stdClass $plan, int $now): bool {
                if ((int) $plan->userid === $this->userid) {
                    throw $this->error;
                }
                return parent::remind($course, $service, $plan, $now);
            }
        };
        $sink = $this->redirectMessages();
        ob_start();
        $task->execute();
        $printed = ob_get_clean();
        $messages = $sink->get_messages();
        $sink->close();
        return [$messages, $printed];
    }

    public function test_one_learners_failure_does_not_stop_the_others_and_is_reported(): void {
        global $DB;
        $this->setup_course();
        $first = $this->learner_with_plan(true);
        $second = $this->learner_with_plan(true);
        $third = $this->learner_with_plan(true);

        // A TypeError is an Error, not an Exception: it must be caught all the same.
        [$messages, $printed] = $this->run_task_failing_for($first, new \TypeError('Broken record'));

        $this->assertEqualsCanonicalizing(
            [(int) $second->id, (int) $third->id],
            array_map(fn($message) => (int) $message->useridto, $messages)
        );
        $planid = $DB->get_field('block_studyplan_plan', 'id', ['userid' => $first->id]);
        $this->assertStringContainsString("plan {$planid}", $printed);
        $this->assertStringContainsString("user {$first->id}", $printed);
        $this->assertStringContainsString('Broken record', $printed);
        $this->assertStringContainsString('Sent 2 weekly study reminder(s).', $printed);
        $this->assertEquals(0, $DB->get_field('block_studyplan_plan', 'lastreminded', ['userid' => $first->id]));
    }

    public function test_skips_a_hidden_course_unless_the_learner_can_see_hidden_courses(): void {
        global $DB;
        $this->setup_course();
        $user = $this->learner_with_plan(true);
        $DB->set_field('course', 'visible', 0, ['id' => $this->course->id]);

        $this->assertCount(0, $this->run_task(), 'Hidden course');

        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $studentrole, \context_system::instance()->id);
        $this->assertSame([(int) $user->id], array_map(fn($message) => (int) $message->useridto, $this->run_task()));
    }

    public function test_sends_only_to_opted_in(): void {
        $this->setup_course();
        $in = $this->learner_with_plan(true);
        $this->learner_with_plan(false);

        $messages = $this->run_task();

        $this->assertCount(1, $messages);
        $this->assertSame((int) $in->id, (int) $messages[0]->useridto);
        $this->assertSame((int) \core_user::get_noreply_user()->id, (int) $messages[0]->useridfrom);
    }

    public function test_sends_once_per_week_and_records_it(): void {
        global $DB;
        $this->setup_course();
        $user = $this->learner_with_plan(true);

        $this->assertCount(1, $this->run_task());
        $this->assertEquals(
            $this->clock->time(),
            $DB->get_field('block_studyplan_plan', 'lastreminded', ['userid' => $user->id])
        );

        $this->clock->bump(HOURSECS);
        $this->assertCount(0, $this->run_task(), 'Not twice in the same week');

        // The next Monday at 07:00 it goes again.
        $this->clock->set_to((new \DateTimeImmutable('2026-12-14 07:00', new \DateTimeZone('Europe/London')))->getTimestamp());
        $this->assertCount(1, $this->run_task());
    }

    public function test_skips_unenrolled_passed_exam_complete_and_no_block(): void {
        global $DB;
        $this->setup_course();
        $sent = $this->learner_with_plan(true);

        // No longer enrolled: the enrolment is suspended.
        $unenrolled = $this->learner_with_plan(true);
        $this->getDataGenerator()->enrol_user($unenrolled->id, $this->course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        // Exam week already over.
        $passed = $this->learner_with_plan(true, $this->clock->time() - 14 * DAYSECS);

        // Everything in the plan is done.
        $complete = $this->learner_with_plan(true);
        foreach ($this->pages as $page) {
            $this->tick($page, $complete);
        }

        $messages = $this->run_task();

        $this->assertSame([(int) $sent->id], array_map(fn($message) => (int) $message->useridto, $messages));
        foreach ([$unenrolled, $passed, $complete] as $skipped) {
            $this->assertEquals(0, $DB->get_field('block_studyplan_plan', 'lastreminded', ['userid' => $skipped->id]));
        }
    }

    public function test_skips_a_course_without_a_visible_block(): void {
        global $DB;
        $this->setup_course();
        $this->learner_with_plan(true);
        $instance = $DB->get_record('block_instances', ['blockname' => 'studyplan']);

        // Hidden on the course page.
        $DB->insert_record('block_positions', [
            'blockinstanceid' => $instance->id,
            'contextid' => $instance->parentcontextid,
            'pagetype' => 'course-view-topics',
            'subpage' => '',
            'visible' => 0,
            'region' => 'side-pre',
            'weight' => 0,
        ]);
        $this->assertCount(0, $this->run_task(), 'Hidden block');

        // Taken off the course.
        $DB->delete_records('block_positions', ['blockinstanceid' => $instance->id]);
        $DB->delete_records('block_instances', ['id' => $instance->id]);
        $this->assertCount(0, $this->run_task(), 'No block');
    }

    public function test_message_lists_catch_up_then_this_week(): void {
        $this->setup_course();
        $user = $this->learner_with_plan(true);

        $messages = $this->run_task();

        $this->assertCount(1, $messages);
        $message = $messages[0];
        $this->assertSame('Your study week ahead: AAT Bookkeeping', $message->subject);
        $text = $message->fullmessage;
        $catchup = strpos($text, 'To catch up');
        $thisweek = strpos($text, 'This week');
        $this->assertNotFalse($catchup);
        $this->assertGreaterThan($catchup, strpos($text, 'Notes (20m)'));
        $this->assertGreaterThan(strpos($text, 'Notes (20m)'), $thisweek);
        $this->assertGreaterThan($thisweek, strpos($text, 'Quiz notes (20m)'));
        $this->assertGreaterThan($thisweek, strpos($text, 'Summary (20m)'));
        $this->assertStringContainsString('Planned this week: 40m', $text);
        $this->assertStringContainsString('1 task behind (20m)', $text);
        $this->assertStringContainsString('plan.php?courseid=' . $this->course->id, $message->contexturl);
        $this->assertSame('Open my full plan', $message->contexturlname);
        $this->assertStringContainsString('<li>Quiz notes (20m)</li>', $message->fullmessagehtml);
    }

    public function test_message_escapes_activity_names_in_html(): void {
        global $DB;
        $this->setup_course();
        $this->learner_with_plan(true);
        $DB->set_field('page', 'name', 'Tom & <b>Jerry</b>', ['id' => $this->pages[1]->id]);
        rebuild_course_cache($this->course->id, true);

        $messages = $this->run_task();

        $this->assertStringContainsString('Tom & Jerry (20m)', $messages[0]->fullmessage);
        $this->assertStringContainsString('Tom &amp; Jerry (20m)', $messages[0]->fullmessagehtml);
        $this->assertStringNotContainsString('<b>', $messages[0]->fullmessagehtml);
    }

    public function test_replan_keeps_reminder_setting(): void {
        global $DB;
        $this->setup_course();
        $user = $this->learner_with_plan(true);
        $repo = new plan_repository();
        $plan = $repo->get($user->id, $this->course->id);
        $repo->mark_reminded((int) $plan->id, 1234567890);

        (new plan_service($this->course))->create_or_replan($user->id, null, 600);

        $after = $repo->get($user->id, $this->course->id);
        $this->assertSame($plan->id, $after->id);
        $this->assertEquals(1, $after->remindweekly);
        $this->assertEquals(1234567890, $after->lastreminded);
        $this->assertEquals(600, $after->minutesperweek);
    }
}
