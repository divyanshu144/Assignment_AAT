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

use block_studyplan\form\message_form;

#[\PHPUnit\Framework\Attributes\CoversClass(messenger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(message_form::class)]
/**
 * Tests for messaging the learners who are behind.
 *
 * @covers \block_studyplan\local\messenger
 * @covers \block_studyplan\form\message_form
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass[] Learners by first name: ann, dan (behind), bob (no plan), cat (on track). */
    private array $learners;

    /** @var \stdClass The tutor, who is also the signed-in user. */
    private \stdClass $teacher;

    /**
     * Freeze the clock at a London time.
     *
     * @param string $datetime For example '2026-12-09 10:00'.
     * @return \core\clock The frozen clock.
     */
    private function freeze_clock(string $datetime): \core\clock {
        $time = new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/London'));
        return $this->mock_clock_with_frozen($time->getTimestamp());
    }

    /**
     * A course with two behind learners, one without a plan and one on track; a teacher is signed in.
     */
    private function setup_class(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $clock = $this->freeze_clock('2026-12-09 10:00');

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1]);
        foreach (['page', 'page', 'url'] as $modname) {
            $gen->create_module($modname, ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        foreach (['ann' => 'Ann', 'dan' => 'Dan', 'bob' => 'Bob', 'cat' => 'Cat'] as $key => $first) {
            $user = $gen->create_user(['firstname' => $first, 'lastname' => 'Learner', 'timezone' => 'Europe/London']);
            $gen->enrol_user($user->id, $this->course->id, 'student');
            $this->learners[$key] = $user;
        }

        $service = new plan_service($this->course);
        $service->create_or_replan((int) $this->learners['ann']->id, null, 300);
        $service->create_or_replan((int) $this->learners['dan']->id, null, 300);
        $clock->bump(8 * DAYSECS);
        $service->create_or_replan((int) $this->learners['cat']->id, null, 300);

        $this->teacher = $gen->create_user();
        $gen->enrol_user($this->teacher->id, $this->course->id, 'teacher');
        $this->setUser($this->teacher);
    }

    public function test_recipients_are_behind_learners_only(): void {
        $this->setup_class();

        $recipients = messenger::recipients($this->course, 0);

        // Keyed by user id, in the overview's order, with the names the tutor sees; no plan or on track is left out.
        $this->assertSame(
            [(int) $this->learners['ann']->id => 'Ann Learner', (int) $this->learners['dan']->id => 'Dan Learner'],
            $recipients
        );
    }

    public function test_recipients_respect_groups(): void {
        $this->resetAfterTest();
        $this->freeze_clock('2026-12-09 10:00');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $groupa = $gen->create_group(['courseid' => $course->id]);
        $groupb = $gen->create_group(['courseid' => $course->id]);
        $service = new plan_service($course);
        $ids = [];
        foreach (['a' => $groupa, 'b' => $groupb] as $key => $group) {
            $user = $gen->create_user(['firstname' => $key, 'lastname' => 'Learner']);
            $gen->enrol_user($user->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $service->create_or_replan((int) $user->id, null, 300);
            $ids[$key] = (int) $user->id;
        }
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $gen->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);
        $this->freeze_clock('2026-12-21 10:00');

        $this->assertSame([$ids['a'] => 'a Learner'], messenger::recipients($course, (int) $groupa->id));
        // All participants means all of the tutor's own groups; another group's learners can never be reached.
        $this->assertSame([$ids['a'] => 'a Learner'], messenger::recipients($course, 0));
        $this->assertSame([], messenger::recipients($course, (int) $groupb->id));
    }

    public function test_send_messages_each_recipient_from_the_tutor(): void {
        $this->setup_class();
        $sink = $this->redirectMessages();

        $result = messenger::send($this->course, 0, 'Please catch up on the notes.', $this->teacher);

        $this->assertSame(['sent' => 2, 'failed' => 0], $result);
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertEqualsCanonicalizing(
            [(int) $this->learners['ann']->id, (int) $this->learners['dan']->id],
            array_map(fn($message) => (int) $message->useridto, $messages)
        );
        foreach ($messages as $message) {
            $this->assertSame((int) $this->teacher->id, (int) $message->useridfrom);
            $this->assertSame('Please catch up on the notes.', $message->fullmessage);
        }
    }

    public function test_send_recomputes_and_counts_failures(): void {
        global $DB;
        $this->setup_class();
        $sink = $this->redirectMessages();
        // Dan has blocked this tutor, and this tutor's role cannot message people who have.
        assign_capability(
            'moodle/site:messageanyuser',
            CAP_PROHIBIT,
            $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST),
            \context_course::instance($this->course->id)
        );
        \core_message\api::block_user((int) $this->learners['dan']->id, (int) $this->teacher->id);
        // Cat falls behind after the page was shown, so she is reached too: recipients are recomputed when sending.
        $this->freeze_clock('2026-12-21 10:00');

        $result = messenger::send($this->course, 0, 'Hello', $this->teacher);

        $this->assertSame(['sent' => 2, 'failed' => 1], $result);
        $this->assertEqualsCanonicalizing(
            [(int) $this->learners['ann']->id, (int) $this->learners['cat']->id],
            array_map(fn($message) => (int) $message->useridto, $sink->get_messages())
        );
    }

    public function test_send_leaves_out_a_learner_who_caught_up_since_the_page_opened(): void {
        $this->setup_class();
        $sink = $this->redirectMessages();
        $shown = messenger::recipients($this->course, 0);
        $this->assertArrayHasKey((int) $this->learners['ann']->id, $shown);
        $ann = $this->learners['ann'];
        $completion = new \completion_info($this->course);
        foreach (get_fast_modinfo($this->course, $ann->id)->get_cms() as $cm) {
            $completion->update_state($cm, COMPLETION_COMPLETE, $ann->id);
        }

        $result = messenger::send($this->course, 0, 'Hello', $this->teacher);

        $this->assertSame(['sent' => 1, 'failed' => 0], $result);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int) $this->learners['dan']->id, (int) $messages[0]->useridto);
    }

    public function test_send_to_a_course_with_nobody_behind_sends_nothing(): void {
        $this->setup_class();
        $sink = $this->redirectMessages();
        $gen = $this->getDataGenerator();
        $empty = $gen->create_course(['enablecompletion' => 1]);
        $gen->enrol_user($this->teacher->id, $empty->id, 'teacher');

        $result = messenger::send($empty, 0, 'Hello', $this->teacher);

        $this->assertSame(['sent' => 0, 'failed' => 0], $result);
        $this->assertSame([], $sink->get_messages());
    }

    public function test_send_requires_nonempty_text(): void {
        $this->setup_class();
        $form = new message_form('/blocks/studyplan/message.php', ['recipients' => ['Ann Learner']]);

        foreach (['', '   ', "\n\t "] as $text) {
            $errors = $form->validation(['message' => $text], []);
            $this->assertSame(['message'], array_keys($errors), json_encode($text) . ' should be rejected');
            $this->assertSame(get_string('messagerequired', 'block_studyplan'), $errors['message']);
        }
        $this->assertSame([], $form->validation(['message' => 'Hello'], []));
    }

    public function test_message_length_is_limited(): void {
        $this->setup_class();
        $form = new message_form('/blocks/studyplan/message.php', ['recipients' => ['Ann Learner']]);

        $this->assertSame([], $form->validation(['message' => str_repeat('é', messenger::MAX_LENGTH)], []));
        $errors = $form->validation(['message' => str_repeat('é', messenger::MAX_LENGTH + 1)], []);
        $this->assertSame(['message'], array_keys($errors));
        $this->assertSame(get_string('messagetoolong', 'block_studyplan', messenger::MAX_LENGTH), $errors['message']);
    }

    public function test_form_lists_the_recipients_and_limits_the_text_box(): void {
        $this->setup_class();
        $form = new message_form('/blocks/studyplan/message.php', ['recipients' => ['Ann <b>Learner</b>', 'Dan Learner']]);

        $html = $form->render();

        $this->assertStringContainsString('<li>Ann &lt;b&gt;Learner&lt;/b&gt;</li>', $html);
        $this->assertStringContainsString('<li>Dan Learner</li>', $html);
        $this->assertMatchesRegularExpression('/<textarea[^>]*maxlength="2000"/', $html);
    }
}
