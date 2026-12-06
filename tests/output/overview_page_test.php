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

use block_studyplan\local\overview;
use block_studyplan\local\plan_service;

#[\PHPUnit\Framework\Attributes\CoversClass(overview_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(renderer::class)]
/**
 * Tests for the class overview page's data and markup.
 *
 * @covers \block_studyplan\output\overview_page
 * @covers \block_studyplan\output\renderer
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class overview_page_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass A learner who is behind. */
    private \stdClass $behind;

    /** @var \stdClass A learner without a plan. */
    private \stdClass $noplan;

    /**
     * A course with one learner who is a week behind, one with no plan, and a teacher.
     */
    private function setup_class(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $clock = $this->mock_clock_with_frozen($now);

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1]);
        foreach (['page', 'url'] as $modname) {
            $gen->create_module($modname, ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $this->behind = $gen->create_user(['firstname' => 'Bea', 'lastname' => 'Behind', 'timezone' => 'Europe/London']);
        $this->noplan = $gen->create_user(['firstname' => 'Nia', 'lastname' => 'Noplan', 'timezone' => 'Europe/London']);
        foreach ([$this->behind, $this->noplan] as $user) {
            $gen->enrol_user($user->id, $this->course->id, 'student');
        }
        $exam = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        (new plan_service($this->course))->create_or_replan((int) $this->behind->id, $exam, 300);
        $clock->bump(8 * DAYSECS);

        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->course->id, 'teacher');
        $this->setUser($teacher);
    }

    /**
     * Export the page.
     *
     * @param string $filter The filter.
     * @return \stdClass
     */
    private function export(string $filter): \stdClass {
        global $PAGE;
        $url = new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $this->course->id, 'filter' => $filter]);
        $PAGE->set_url($url);
        $page = new overview_page($this->course, overview::rows($this->course, $filter, 0), $filter, $url);
        return $page->export_for_template($PAGE->get_renderer('block_studyplan'));
    }

    public function test_export_rows(): void {
        $this->setup_class();

        $data = $this->export('all');

        $this->assertTrue($data->hasrows);
        $this->assertCount(2, $data->rows);
        [$behind, $noplan] = $data->rows;

        $this->assertSame('Bea Behind', $behind->fullname);
        $this->assertTrue($behind->hasplan);
        $this->assertSame('Yes', $behind->plan);
        $this->assertSame('2 tasks behind (30m)', $behind->statustext);
        $this->assertStringContainsString('bg-warning', $behind->statusclass);
        $this->assertSame('1 March 2027', $behind->examdate);
        $this->assertSame('0%', $behind->progress);
        $this->assertFalse($behind->hascompleted);
        $this->assertStringContainsString('/message/index.php?id=' . $this->behind->id, $behind->messageurl);
        $this->assertStringContainsString('/user/view.php?id=' . $this->behind->id, $behind->profileurl);

        $this->assertFalse($noplan->hasplan);
        $this->assertSame('No plan yet', $noplan->plan);
        $this->assertSame('Not booked', $noplan->examdate);
    }

    public function test_export_status_is_worded_for_the_tutor_not_the_learner(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->mock_clock_with_frozen($now);
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1]);
        foreach (range(1, 3) as $ignored) {
            $gen->create_module('assign', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $service = new plan_service($this->course);
        $cms = array_values(get_fast_modinfo($this->course)->get_cms());
        // An hour a week and an hour per assignment, so the plan has one activity a week.
        $ticked = ['One' => [1, 2], 'Two' => [2], 'Three' => [0, 1, 2]];
        foreach ($ticked as $name => $indexes) {
            $user = $gen->create_user(['firstname' => $name, 'lastname' => 'Learner', 'timezone' => 'Europe/London']);
            $gen->enrol_user($user->id, $this->course->id, 'student');
            $service->create_or_replan((int) $user->id, null, 60);
            foreach ($indexes as $index) {
                (new \completion_info($this->course))->update_state($cms[$index], COMPLETION_COMPLETE, $user->id);
            }
        }
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->course->id, 'teacher');
        $this->setUser($teacher);

        $statuses = array_column($this->export('all')->rows, 'statustext', 'fullname');

        // The learner is told "nice work" in their own views; the tutor just gets the facts.
        $this->assertSame('2 tasks ahead', $statuses['One Learner']);
        $this->assertSame('1 task ahead', $statuses['Two Learner']);
        $this->assertSame('All done', $statuses['Three Learner']);
    }

    public function test_export_filters_mark_the_current_one(): void {
        $this->setup_class();

        $data = $this->export('behind');

        $this->assertSame(['All', 'Behind', 'No plan yet'], array_column($data->filters, 'label'));
        $this->assertSame([false, true, false], array_column($data->filters, 'current'));
        $this->assertStringContainsString('filter=noplan', $data->filters[2]->url);
        $this->assertStringContainsString('courseid=' . $this->course->id, $data->filters[2]->url);
        $this->assertCount(1, $data->rows);
    }

    /**
     * Export the page the way overview.php does, with a count of learners who are behind.
     *
     * @param int $behindcount Learners who are behind in the tutor's groups.
     * @param int $groupid The group in the URL, 0 for none.
     * @return \stdClass
     */
    private function export_with_behind_count(int $behindcount, int $groupid = 0): \stdClass {
        global $PAGE;
        $params = ['courseid' => $this->course->id, 'filter' => 'all'] + ($groupid ? ['group' => $groupid] : []);
        $url = new \moodle_url('/blocks/studyplan/overview.php', $params);
        $PAGE->set_url($url);
        $page = new overview_page($this->course, overview::rows($this->course, 'all', 0), 'all', $url, $behindcount);
        return $page->export_for_template($PAGE->get_renderer('block_studyplan'));
    }

    public function test_message_link_is_offered_when_learners_are_behind(): void {
        $this->setup_class();

        $data = $this->export_with_behind_count(1, 7);

        $this->assertTrue($data->hasmessagelink);
        $this->assertSame('Message learners who are behind (1)', $data->messagelinklabel);
        $this->assertSame(
            '/blocks/studyplan/message.php?courseid=' . $this->course->id . '&group=7',
            (new \moodle_url($data->messagelinkurl))->out_as_local_url(false)
        );
    }

    public function test_message_link_is_not_offered_when_nobody_is_behind(): void {
        $this->setup_class();

        $this->assertFalse($this->export_with_behind_count(0)->hasmessagelink);
    }

    public function test_message_link_is_not_offered_without_permission_to_message(): void {
        global $DB;
        $this->setup_class();
        // Core decides who may message at site level, so take the right away from everyone signed in.
        unassign_capability(
            'moodle/site:sendmessage',
            $DB->get_field('role', 'id', ['shortname' => 'user'], MUST_EXIST),
            \context_system::instance()
        );

        $this->assertFalse($this->export_with_behind_count(1)->hasmessagelink);
    }

    public function test_message_link_is_not_offered_when_messaging_is_off(): void {
        $this->setup_class();
        set_config('messaging', 0);

        $this->assertFalse($this->export_with_behind_count(1)->hasmessagelink);
    }

    public function test_export_empty_state(): void {
        global $PAGE;
        $this->setup_class();
        $url = new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $this->course->id]);
        $PAGE->set_url($url);

        $data = (new overview_page($this->course, [], 'all', $url))->export_for_template($PAGE->get_renderer('block_studyplan'));

        $this->assertFalse($data->hasrows);
        $this->assertSame([], $data->rows);
    }

    public function test_rendered_table_is_accessible(): void {
        global $PAGE;
        $this->setup_class();
        $url = new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $this->course->id, 'filter' => 'all']);
        $PAGE->set_url($url);
        $page = new overview_page($this->course, overview::rows($this->course, 'all', 0), 'all', $url);

        $html = $PAGE->get_renderer('block_studyplan')->render($page);

        $this->assertStringContainsString('class="generaltable', $html);
        $this->assertStringContainsString('<caption', $html);
        $this->assertSame(7, substr_count($html, 'scope="col"'));
        // Exactly one filter link is the current page, and the status is always words.
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString('2 tasks behind (30m)', $html);
        // Plan column: Yes / No plan yet. A learner without a plan has no status badge, only a hidden explanation.
        $this->assertStringContainsString('<td>Yes</td>', $html);
        $this->assertStringContainsString('<td>No plan yet</td>', $html);
        $this->assertSame(1, substr_count($html, 'class="badge'));
        $this->assertStringContainsString('No status until a plan is made', $html);
        $this->assertStringContainsString('Not booked', $html);
        // The message link's accessible name carries the learner's name.
        $this->assertMatchesRegularExpression('/Message\s*<span class="block-studyplan-srtext">\s*Nia Noplan/', $html);
    }

    public function test_rendered_empty_state(): void {
        global $PAGE;
        $this->setup_class();
        $url = new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $this->course->id, 'filter' => 'all']);
        $PAGE->set_url($url);

        $html = $PAGE->get_renderer('block_studyplan')->render(new overview_page($this->course, [], 'all', $url));

        $this->assertStringContainsString('No learners match this view.', $html);
        $this->assertStringNotContainsString('<table', $html);
    }

    public function test_exam_date_is_shown_in_the_learners_timezone(): void {
        global $PAGE;
        $this->setup_class();
        // Midnight on 1 March 2027 in Tokyo is still 28 February for a tutor in London.
        $tokyo = $this->getDataGenerator()->create_user(['timezone' => 'Asia/Tokyo']);
        $this->getDataGenerator()->enrol_user($tokyo->id, $this->course->id, 'student');
        $exam = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Asia/Tokyo')))->getTimestamp();
        (new plan_service($this->course))->create_or_replan((int) $tokyo->id, $exam, 300);
        $this->setTimezone('Europe/London', 'Europe/London');
        $url = new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $this->course->id]);
        $PAGE->set_url($url);

        $page = new overview_page($this->course, overview::rows($this->course, 'all', 0), 'all', $url);
        $data = $page->export_for_template($PAGE->get_renderer('block_studyplan'));

        $row = array_values(array_filter($data->rows, fn($r) => $r->fullname === fullname($tokyo)))[0];
        $this->assertSame('1 March 2027', $row->examdate);
    }
}
