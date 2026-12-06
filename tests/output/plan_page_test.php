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

#[\PHPUnit\Framework\Attributes\CoversClass(plan_page::class)]
/**
 * Tests for the data the full-plan page hands to its template.
 *
 * @covers \block_studyplan\output\plan_page
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plan_page_test extends \advanced_testcase {
    /**
     * A London student in a course with a few manually completed activities, clock frozen on Wed 9 Dec 2026.
     *
     * @return array [course, student, plan_service]
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->mock_clock_with_frozen($now);

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $student = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($student->id, $course->id, 'student');
        foreach (['page', 'page', 'url'] as $modname) {
            $gen->create_module($modname, ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        return [$course, $student, new plan_service($course)];
    }

    /**
     * Build the page data for a learner.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $student The learner.
     * @param plan_service $service The service.
     * @return \stdClass
     */
    private function export(\stdClass $course, \stdClass $student, plan_service $service): \stdClass {
        global $PAGE;
        $page = new plan_page($course, $service->summary($student->id), '<form id="settings"></form>');
        $PAGE->set_url('/blocks/studyplan/plan.php');
        return $page->export_for_template($PAGE->get_renderer('block_studyplan'));
    }

    public function test_export_for_template_with_plan(): void {
        [$course, $student, $service] = $this->setup_course();
        $examdate = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service->create_or_replan($student->id, $examdate, 300);

        $data = $this->export($course, $student, $service);

        $this->assertTrue($data->hasplan);
        $this->assertNotEmpty($data->readiness);
        $this->assertStringContainsString('finish by', $data->readiness);
        $this->assertCount(1, $data->weeks);
        $week = $data->weeks[0];
        $this->assertTrue($week->current);
        $this->assertSame('This week', $week->label);
        $this->assertCount(3, $week->items);
        $this->assertSame('50m', $week->minutes);
        $this->assertFalse($data->hasnewactivities);
        $this->assertSame('<form id="settings"></form>', $data->formhtml);
        $this->assertTrue($data->canreplan);
        $this->assertSame('replan', $data->replanaction);
        $this->assertNotEmpty($data->sesskey);
    }

    public function test_export_for_template_without_plan(): void {
        [$course, $student, $service] = $this->setup_course();

        $data = $this->export($course, $student, $service);

        $this->assertFalse($data->hasplan);
        $this->assertSame('', $data->readiness);
        $this->assertSame([], $data->weeks);
        $this->assertFalse($data->canreplan);
    }

    public function test_export_has_the_reminder_control_for_a_learner_with_a_plan(): void {
        global $PAGE;
        [$course, $student, $service] = $this->setup_course();

        $nothing = $this->export($course, $student, $service);
        $this->assertFalse($nothing->canremind);

        $service->create_or_replan($student->id, null, 300);
        foreach ([false, true] as $on) {
            $page = new plan_page($course, $service->summary($student->id), '', $on);
            $PAGE->set_url('/blocks/studyplan/plan.php');
            $data = $page->export_for_template($PAGE->get_renderer('block_studyplan'));
            $this->assertTrue($data->canremind);
            $this->assertSame($on, $data->remindweekly);
            $this->assertSame('reminder', $data->reminderaction);
        }
    }

    public function test_readiness_when_exam_is_too_soon(): void {
        [$course, $student, $service] = $this->setup_course();
        for ($i = 0; $i < 6; $i++) {
            $this->getDataGenerator()->create_module(
                'assign',
                ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]
            );
        }
        $examdate = (new \DateTimeImmutable('2026-12-16', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service->create_or_replan($student->id, $examdate, 60);

        $data = $this->export($course, $student, $service);

        $this->assertStringContainsString('you\'d finish after your exam', $data->readiness);
    }

    public function test_catch_up_text_is_only_for_a_learner_who_is_behind(): void {
        [$course, $student, $service] = $this->setup_course();
        $service->create_or_replan($student->id, null, 300);
        $this->assertSame('', $this->export($course, $student, $service)->catchuptext);

        \core\di::get(\core\clock::class)->bump(8 * DAYSECS);
        $this->assertSame('To catch up, re-plan from today.', $this->export($course, $student, $service)->catchuptext);
    }

    public function test_export_has_print_header(): void {
        [$course, $student, $service] = $this->setup_course();
        $this->setUser($student);
        $examdate = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service->create_or_replan($student->id, $examdate, 330);

        $header = $this->export($course, $student, $service)->printheader;

        $this->assertSame(fullname($student), $header->learner);
        $this->assertSame($course->fullname, $header->course);
        $this->assertSame('Monday, 1 March 2027', $header->exam);
        $this->assertSame('5h 30m', $header->hours);
        $this->assertSame('Printed on Wednesday, 9 December 2026', $header->printedon);
    }

    public function test_print_header_says_not_booked_without_an_exam_date(): void {
        [$course, $student, $service] = $this->setup_course();
        $this->setUser($student);
        $service->create_or_replan($student->id, null, 300);

        $this->assertSame('Not booked', $this->export($course, $student, $service)->printheader->exam);
    }

    public function test_rendered_page_has_print_button_and_print_only_header(): void {
        global $PAGE;
        [$course, $student, $service] = $this->setup_course();
        $service->create_or_replan($student->id, null, 300);
        $this->setUser($student);
        $PAGE->set_url('/blocks/studyplan/plan.php');

        $page = new plan_page($course, $service->summary($student->id), '<form id="settings"></form>');
        $html = $PAGE->get_renderer('block_studyplan')->render($page);

        $this->assertStringContainsString('data-action="studyplan-print"', $html);
        $this->assertStringContainsString('Print my plan', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="[^"]*d-none d-print-block[^"]*"[^>]*data-region="studyplan-printheader"/',
            $html
        );
        $this->assertStringContainsString('Printed on Wednesday, 9 December 2026', $html);
        $this->assertStringContainsString('block-studyplan-settings', $html);
    }

    public function test_print_header_does_not_escape_the_course_name_twice(): void {
        global $PAGE;
        [$course, $student, $service] = $this->setup_course();
        $course->fullname = 'Bookkeeping & Accounts';
        $service->create_or_replan($student->id, null, 300);
        $this->setUser($student);
        $PAGE->set_url('/blocks/studyplan/plan.php');

        $page = new plan_page($course, $service->summary($student->id), '<form id="settings"></form>');
        $html = $PAGE->get_renderer('block_studyplan')->render($page);

        $this->assertStringContainsString('<p class="mb-1">Bookkeeping &amp; Accounts</p>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_done_manual_item_has_a_printed_done_marker(): void {
        global $PAGE;
        [$course, $student, $service] = $this->setup_course();
        $service->create_or_replan($student->id, null, 300);
        $cm = get_fast_modinfo($course, $student->id)->get_cms();
        (new \completion_info($course))->update_state(reset($cm), COMPLETION_COMPLETE, $student->id);
        $this->setUser($student);
        $PAGE->set_url('/blocks/studyplan/plan.php');

        $page = new plan_page($course, $service->summary($student->id), '<form id="settings"></form>');
        $html = $PAGE->get_renderer('block_studyplan')->render($page);

        $this->assertSame(1, preg_match_all('/<div class="[^"]*\\bblock-studyplan-done\\b[^"]*"/', $html));
        $this->assertSame(3, substr_count($html, '<span class="block-studyplan-printdone">Done</span>'));
    }

    public function test_page_without_a_plan_has_no_print_button(): void {
        global $PAGE;
        [$course, $student, $service] = $this->setup_course();
        $this->setUser($student);
        $PAGE->set_url('/blocks/studyplan/plan.php');

        $page = new plan_page($course, $service->summary($student->id), '<form id="settings"></form>');
        $html = $PAGE->get_renderer('block_studyplan')->render($page);

        $this->assertStringNotContainsString('studyplan-print', $html);
    }

    public function test_readiness_when_no_exam_booked(): void {
        [$course, $student, $service] = $this->setup_course();
        $service->create_or_replan($student->id, null, 300);

        $data = $this->export($course, $student, $service);

        $this->assertStringContainsString('you\'ll finish around', $data->readiness);
    }

    public function test_rendered_page_has_labelled_tick_boxes_and_open_current_week(): void {
        global $PAGE;
        [$course, $student, $service] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $gen->create_module('page', [
            'course' => $course->id,
            'name' => 'Tom & Jerry',
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => COMPLETION_VIEW_REQUIRED,
        ]);
        $service->create_or_replan($student->id, null, 300);
        $this->setUser($student);
        $PAGE->set_url('/blocks/studyplan/plan.php');

        $page = new plan_page($course, $service->summary($student->id), '<form id="settings"></form>');
        $html = $PAGE->get_renderer('block_studyplan')->render($page);

        $this->assertStringContainsString('<details class="block-studyplan-week mb-2 border rounded p-2" open', $html);
        $this->assertStringContainsString('This week', $html);
        $this->assertSame(3, substr_count($html, 'class="form-check-input block-studyplan-tick"'));
        $this->assertSame(3, substr_count($html, 'for="studyplan-tick-'));
        $this->assertSame(3, preg_match_all('/<input[^>]*block-studyplan-tick[^>]* disabled>/s', $html));
        $this->assertStringContainsString('data-courseid="' . $course->id . '"', $html);
        foreach (['percenttext', 'bar', 'status'] as $region) {
            $this->assertStringContainsString('data-region="studyplan-' . $region . '"', $html);
        }
        $this->assertStringContainsString('Completes automatically', $html);
        $this->assertStringContainsString('Tom &amp; Jerry', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('name="action" value="replan"', $html);
        $this->assertStringContainsString('data-region="studyplan-live"', $html);
        $this->assertStringContainsString('<form id="settings"></form>', $html);
    }
}
