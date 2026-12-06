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

use block_studyplan\local\plan_service;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_studyplan::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\block_content::class)]
/**
 * Tests for what the block shows on the course page.
 *
 * @covers \block_studyplan
 * @covers \block_studyplan\output\block_content
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class block_test extends \advanced_testcase {
    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /**
     * A course with three manually completed activities and a London student, clock frozen on Wed 9 Dec 2026.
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
        foreach (['page', 'page', 'url'] as $modname) {
            $gen->create_module($modname, ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        return [$course, $student];
    }

    /**
     * Build the block as it would appear on a course page.
     *
     * @param \stdClass $course The course.
     * @return \block_studyplan
     */
    private function create_block(\stdClass $course): \block_studyplan {
        global $DB;
        $context = \context_course::instance($course->id);
        $instance = $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*',
        ]);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_pagetype('course-view-topics');
        return block_instance('studyplan', $DB->get_record('block_instances', ['id' => $instance->id]), $page);
    }

    /**
     * The block's HTML for the current user.
     *
     * @param \stdClass $course The course.
     * @return string
     */
    private function content(\stdClass $course): string {
        return $this->create_block($course)->get_content()->text;
    }

    public function test_content_for_learner_without_plan_has_create_link(): void {
        [$course, $student] = $this->setup_course();
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('Create my plan', $html);
        $this->assertStringContainsString('/blocks/studyplan/plan.php?courseid=' . $course->id, $html);
        $this->assertStringNotContainsString('block-studyplan-ring', $html);
    }

    public function test_content_for_learner_with_plan_shows_status(): void {
        [$course, $student] = $this->setup_course();
        $examdate = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        (new plan_service($course))->create_or_replan((int) $student->id, $examdate, 300);
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('block-studyplan-ring', $html);
        $this->assertStringContainsString('--pct: 0', $html);
        $this->assertStringContainsString('0% of your study time done', $html);
        $this->assertStringContainsString('On track', $html);
        $this->assertStringContainsString('Exam in 12 weeks', $html);
        $this->assertStringContainsString('About 50m still to do this week', $html);
        $this->assertSame(3, substr_count($html, 'class="form-check-input block-studyplan-tick"'));
        $this->assertSame(3, substr_count($html, 'id="studyplan-tick-block-'));
        $this->assertSame(3, preg_match_all('/<input[^>]*data-cmid="\d+"/s', $html));
        // Boxes start disabled until the tick script is ready, and the script can find what to update.
        $this->assertSame(3, preg_match_all('/<input[^>]*block-studyplan-tick[^>]* disabled>/s', $html));
        $this->assertStringContainsString('data-courseid="' . $course->id . '"', $html);
        foreach (['ring', 'percent', 'percenttext', 'status'] as $region) {
            $this->assertStringContainsString('data-region="studyplan-' . $region . '"', $html);
        }
        $this->assertStringContainsString('data-region="studyplan-live"', $html);
        $this->assertStringContainsString('Open my full plan', $html);
        $this->assertStringContainsString('/blocks/studyplan/plan.php?courseid=' . $course->id, $html);
        $this->assertStringNotContainsString('Create my plan', $html);
    }

    public function test_content_without_exam_shows_projected_finish(): void {
        [$course, $student] = $this->setup_course();
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('finish around', $html);
        $this->assertStringContainsString('At this pace', $html);
        $this->assertStringNotContainsString('Exam in', $html);
    }

    public function test_content_shows_overdue_and_behind(): void {
        [$course, $student] = $this->setup_course();
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $this->clock->bump(8 * DAYSECS);
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('3 tasks behind', $html);
        $this->assertStringContainsString('Overdue', $html);
    }

    public function test_content_shows_catch_up_help_and_replan_button_only_when_behind(): void {
        [$course, $student] = $this->setup_course();
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $this->setUser($student);

        // On track: the region is there for the tick script but hidden, with no wording yet.
        $html = $this->content($course);
        $this->assertMatchesRegularExpression('/data-region="studyplan-catchup"\s+hidden/', $html);
        $this->assertStringNotContainsString('To catch up', $html);

        $this->clock->bump(8 * DAYSECS);
        $html = $this->content($course);

        $this->assertDoesNotMatchRegularExpression('/data-region="studyplan-catchup"\s+hidden/', $html);
        $this->assertStringContainsString('To catch up, re-plan from today.', $html);
        $this->assertStringContainsString('Re-plan from today', $html);
        // The button posts to the plan page's own re-plan action, with a session key.
        $this->assertMatchesRegularExpression('~<form[^>]*method="post"[^>]*action="[^"]*/blocks/studyplan/plan\.php"~', $html);
        $this->assertStringContainsString('name="action" value="replan"', $html);
        $this->assertStringContainsString('name="sesskey" value="' . sesskey() . '"', $html);
        $this->assertStringContainsString('name="courseid" value="' . $course->id . '"', $html);
    }

    public function test_content_for_learner_with_nothing_to_plan(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('There is nothing to plan yet', $html);
        $this->assertStringNotContainsString('Up next', $html);
    }

    public function test_content_when_everything_is_done(): void {
        [$course, $student] = $this->setup_course();
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        foreach (get_fast_modinfo($course, $student->id)->get_cms() as $cm) {
            (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $student->id);
        }
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('All done. Brilliant work!', $html);
        $this->assertStringContainsString('100% of your study time done', $html);
        $this->assertStringNotContainsString('Up next', $html);
    }

    public function test_content_for_teacher_shows_links(): void {
        [$course, $student] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $other = $gen->create_user(['timezone' => 'Europe/London']);
        $gen->enrol_user($other->id, $course->id, 'student');
        $service = new plan_service($course);
        $service->create_or_replan((int) $student->id, null, 300);
        $service->create_or_replan((int) $other->id, null, 300);
        $this->clock->bump(8 * DAYSECS);
        // One learner catches up completely, the other stays behind.
        foreach (get_fast_modinfo($course, $other->id)->get_cms() as $cm) {
            (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $other->id);
        }
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $html = $this->content($course);

        $this->assertStringContainsString('2 of 2 learners have a plan', $html);
        $this->assertStringContainsString('1 is behind', $html);
        $this->assertStringContainsString('Class overview', $html);
        $this->assertStringContainsString('/blocks/studyplan/overview.php?courseid=' . $course->id, $html);
        $this->assertStringContainsString('Set study times', $html);
        $this->assertStringContainsString('/blocks/studyplan/times.php?courseid=' . $course->id, $html);
        $this->assertStringNotContainsString('Create my plan', $html);
    }

    public function test_title_is_my_study_plan_for_learners_and_class_study_plans_for_tutors(): void {
        [$course, $student] = $this->setup_course();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($student);
        $block = $this->create_block($course);
        $block->get_content();
        $this->assertSame('My Study Plan', $block->title);

        $this->setUser($teacher);
        $block = $this->create_block($course);
        $block->get_content();
        $this->assertSame('Class Study Plans', $block->title);
    }

    public function test_teacher_counts_follow_the_overview_group_rules(): void {
        $this->resetAfterTest();
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $clock = $this->mock_clock_with_frozen($now);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $groupa = $gen->create_group(['courseid' => $course->id]);
        $groupb = $gen->create_group(['courseid' => $course->id]);
        $service = new plan_service($course);
        // Group A: two learners with plans. Group B: one learner with a plan. Everyone with a plan is a week behind.
        foreach ([$groupa, $groupa, $groupb] as $group) {
            $learner = $gen->create_user();
            $gen->enrol_user($learner->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $learner->id]);
            $service->create_or_replan((int) $learner->id, null, 300);
        }
        $clock->bump(8 * DAYSECS);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $gen->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);

        $html = $this->content($course);

        // Only group A's two learners count: the class size follows the same group rules.
        $this->assertStringContainsString('2 of 2 learners have a plan', $html);
        $this->assertStringContainsString('2 are behind', $html);
    }

    public function test_teacher_without_managetimes_sees_only_the_overview_link(): void {
        [$course] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $html = $this->content($course);

        $this->assertStringContainsString('0 of 1 learner has a plan', $html);
        $this->assertStringContainsString('Class overview', $html);
        $this->assertStringNotContainsString('Set study times', $html);
    }

    public function test_content_for_admin_not_enrolled_shows_teacher_view(): void {
        [$course] = $this->setup_course();
        $this->setAdminUser();

        $html = $this->content($course);

        $this->assertStringContainsString('Class overview', $html);
        $this->assertStringContainsString('Set study times', $html);
        $this->assertStringNotContainsString('Create my plan', $html);
    }

    public function test_content_for_suspended_learner_is_not_the_learner_view(): void {
        [$course] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $suspended = $gen->create_user();
        $gen->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->setUser($suspended);

        $this->assertSame('', $this->content($course));
    }

    public function test_content_empty_for_guest(): void {
        [$course] = $this->setup_course();
        $this->setGuestUser();

        $this->assertSame('', $this->content($course));
    }

    public function test_content_empty_for_user_with_no_capability(): void {
        [$course] = $this->setup_course();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertSame('', $this->content($course));
    }

    public function test_content_empty_when_not_on_a_course_page(): void {
        global $DB;
        [$course, $student] = $this->setup_course();
        $instance = $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);
        $page = new \moodle_page();
        $page->set_course(get_site());
        $this->setUser($student);

        $block = block_instance('studyplan', $DB->get_record('block_instances', ['id' => $instance->id]), $page);

        $this->assertSame('', $block->get_content()->text);
    }

    public function test_block_declares_its_capabilities(): void {
        [$course] = $this->setup_course();
        $block = $this->create_block($course);

        $this->assertSame(['course-view' => true, 'my' => true], $block->applicable_formats());
        $this->assertFalse($block->instance_allow_multiple());
        $this->assertFalse($block->has_config());
        $this->assertTrue($block->instance_allow_config());
        $this->assertFalse($this->create_dashboard_block($this->getDataGenerator()->create_user())->instance_allow_config());
    }

    /**
     * Build the block as it would appear on the user's Dashboard.
     *
     * @param \stdClass $user The user whose Dashboard it is.
     * @return \block_studyplan
     */
    private function create_dashboard_block(\stdClass $user): \block_studyplan {
        global $DB;
        $context = \context_user::instance($user->id);
        $instance = $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'my-index',
        ]);
        $page = new \moodle_page();
        $page->set_course(get_site());
        $page->set_context($context);
        $page->set_pagetype('my-index');
        return block_instance('studyplan', $DB->get_record('block_instances', ['id' => $instance->id]), $page);
    }

    public function test_dashboard_lists_the_learners_courses(): void {
        [$course, $student] = $this->setup_course();
        $this->getDataGenerator()->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $this->clock->bump(8 * DAYSECS);
        $this->setUser($student);

        $html = $this->create_dashboard_block($student)->get_content()->text;

        $this->assertStringContainsString('<ul', $html);
        $this->assertStringContainsString(format_string($course->fullname), $html);
        $this->assertStringContainsString('/blocks/studyplan/plan.php?courseid=' . $course->id, $html);
        $this->assertStringContainsString('3 tasks behind', $html);
        $this->assertStringContainsString('0% of your study time done', $html);
        $this->assertStringContainsString('Next: ', $html);
        $this->assertStringNotContainsString('Create my plan', $html);
        $this->assertStringNotContainsString('block-studyplan-tick', $html);
        $this->assertStringNotContainsString('type="checkbox"', $html);
    }

    public function test_dashboard_for_a_tutor_shows_class_study_plans(): void {
        [$course, $student] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $gen->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $this->clock->bump(8 * DAYSECS);
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $course->id, 'editingteacher');
        $this->setUser($tutor);

        $block = $this->create_dashboard_block($tutor);
        $html = $block->get_content()->text;

        $this->assertSame('Class Study Plans', $block->title);
        $this->assertStringContainsString(format_string($course->fullname), $html);
        $this->assertStringContainsString('/blocks/studyplan/overview.php?courseid=' . $course->id, $html);
        $this->assertStringContainsString('1 of 1 learner has a plan', $html);
        $this->assertStringContainsString('1 is behind', $html);
        $this->assertStringNotContainsString('Courses you teach', $html);
        $this->assertStringNotContainsString("courses you're studying", $html);
    }

    public function test_dashboard_for_someone_who_studies_and_teaches_shows_both_lists(): void {
        [$studied, $student] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $taught = $gen->create_course(['fullname' => 'Taught course', 'enablecompletion' => 1]);
        foreach ([$studied, $taught] as $course) {
            $gen->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        }
        $gen->enrol_user($student->id, $taught->id, 'editingteacher');
        $this->setUser($student);

        $block = $this->create_dashboard_block($student);
        $html = $block->get_content()->text;

        $this->assertSame('My Study Plan', $block->title);
        $this->assertStringContainsString('Create my plan', $html);
        $this->assertStringContainsString('Courses you teach', $html);
        $this->assertStringContainsString('Taught course', $html);
        // Nobody is enrolled to learn in the taught course yet.
        $this->assertStringContainsString('No learners yet', $html);
        $this->assertStringNotContainsString('are behind', $html);
    }

    public function test_dashboard_invites_a_plan_for_a_course_without_one(): void {
        [$course, $student] = $this->setup_course();
        $this->getDataGenerator()->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $this->setUser($student);

        $html = $this->create_dashboard_block($student)->get_content()->text;

        $this->assertStringContainsString('Create my plan', $html);
        $this->assertStringNotContainsString('Next: ', $html);
    }

    public function test_dashboard_explains_itself_when_there_is_nothing_to_show(): void {
        $this->resetAfterTest();
        $teacher = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $html = $this->create_dashboard_block($teacher)->get_content()->text;

        $this->assertStringContainsString("This shows your study plans for courses you're studying.", $html);
        $this->assertStringNotContainsString('<ul', $html);
    }

    public function test_dashboard_is_empty_for_guest(): void {
        $this->resetAfterTest();
        $this->setGuestUser();

        $this->assertSame('', $this->create_dashboard_block(\core_user::get_user(guest_user()->id))->get_content()->text);
    }

    public function test_course_page_is_unchanged_by_the_dashboard_view(): void {
        [$course, $student] = $this->setup_course();
        $this->setUser($student);

        $html = $this->content($course);

        $this->assertStringContainsString('Know exactly what to study each week', $html);
        $this->assertStringNotContainsString("This shows your study plans", $html);
    }

    public function test_dashboard_shows_the_signed_in_users_courses_not_the_page_owners(): void {
        [$course, $student] = $this->setup_course();
        $this->getDataGenerator()->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $owner = $this->getDataGenerator()->create_user();
        $block = $this->create_dashboard_block($owner);
        $this->setUser($student);

        $html = $block->get_content()->text;

        $this->assertStringContainsString(format_string($course->fullname), $html);
        $this->assertStringContainsString("/blocks/studyplan/plan.php?courseid={$course->id}", $html);
    }

    public function test_default_dashboard_editor_only_explains_the_block(): void {
        global $DB;
        [$course, $student] = $this->setup_course();
        $this->getDataGenerator()->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $instance = $this->getDataGenerator()->create_block('studyplan', [
            'parentcontextid' => \context_system::instance()->id,
            'pagetypepattern' => 'my-index',
        ]);
        $page = new \moodle_page();
        $page->set_course(get_site());
        $page->set_context(\context_system::instance());
        $page->set_pagetype('my-index');
        $block = block_instance('studyplan', $DB->get_record('block_instances', ['id' => $instance->id]), $page);
        $this->setUser($student);

        $html = $block->get_content()->text;

        $this->assertStringContainsString("This shows your study plans for courses you're studying.", $html);
        $this->assertStringNotContainsString(format_string($course->fullname), $html);
        $this->assertFalse($block->instance_allow_config());
    }

    public function test_dashboard_escapes_course_and_activity_names_once(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $student = $gen->create_user();
        $course = $gen->create_course(['fullname' => 'Tax & VAT', 'enablecompletion' => 1]);
        $gen->enrol_user($student->id, $course->id, 'student');
        $gen->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $gen->create_module('page', [
            'course' => $course->id,
            'name' => 'Sales & purchases',
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $this->setUser($student);

        $noplan = $this->create_dashboard_block($student)->get_content()->text;
        (new plan_service($course))->create_or_replan((int) $student->id, null, 300);
        $withplan = $this->create_dashboard_block($student)->get_content()->text;

        $this->assertStringContainsString('Tax &amp; VAT', $noplan);
        $this->assertStringNotContainsString('&amp;amp;', $noplan);
        $this->assertStringContainsString('Tax &amp; VAT', $withplan);
        $this->assertStringContainsString('Next: Sales &amp; purchases', $withplan);
        $this->assertStringNotContainsString('&amp;amp;', $withplan);
    }

    public function test_dashboard_create_plan_link_names_the_course_for_screen_readers(): void {
        [$course, $student] = $this->setup_course();
        $this->getDataGenerator()->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $this->setUser($student);

        $html = $this->create_dashboard_block($student)->get_content()->text;

        $name = preg_quote(format_string($course->fullname), '~');
        $link = 'Create my plan<span class="block-studyplan-srtext"> ' . $name . '</span></a>';
        $this->assertMatchesRegularExpression('~' . $link . '~', $html);
    }
}
