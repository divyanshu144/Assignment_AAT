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

#[\PHPUnit\Framework\Attributes\CoversClass(dashboard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_block::class)]
/**
 * Tests for the Dashboard's list of the user's study plans.
 *
 * @covers \block_studyplan\local\dashboard
 * @covers \block_studyplan\local\course_block
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard_test extends \advanced_testcase {
    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /**
     * Freeze the clock on Wed 9 Dec 2026 10:00 London.
     */
    private function setup_site(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $this->clock = $this->mock_clock_with_frozen(
            (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp()
        );
    }

    /**
     * A course with a Study Plan block and two manual-completion pages.
     *
     * @param string $fullname The course full name.
     * @param array $record Other course fields.
     * @return \stdClass The course.
     */
    private function create_course(string $fullname, array $record = []): \stdClass {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => $fullname, 'enablecompletion' => 1] + $record);
        $gen->create_block('studyplan', ['parentcontextid' => \context_course::instance($course->id)->id]);
        foreach (['First notes', 'Second notes'] as $name) {
            $gen->create_module('page', [
                'course' => $course->id,
                'name' => $name,
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        return $course;
    }

    /**
     * Give a learner a plan, made a number of weeks ago.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The learner.
     * @param int $weeksago How many weeks ago the plan was made.
     * @param int|null $examdate Exam date.
     */
    private function create_plan(\stdClass $course, \stdClass $user, int $weeksago = 0, ?int $examdate = null): void {
        $this->getDataGenerator()->get_plugin_generator('block_studyplan')->create_plan([
            'courseid' => $course->id,
            'userid' => $user->id,
            'weeksago' => $weeksago,
            'examdate' => $examdate,
        ]);
    }

    public function test_dashboard_lists_only_learner_courses(): void {
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $taught = $this->create_course('Taught course');
        $studied = $this->create_course('Studied course');
        $gen->enrol_user($user->id, $taught->id, 'editingteacher');
        $gen->enrol_user($user->id, $studied->id, 'student');

        $rows = dashboard::rows((int) $user->id);

        $this->assertCount(1, $rows);
        $this->assertSame((int) $studied->id, $rows[0]['courseid']);
        $this->assertSame('Studied course', $rows[0]['coursename']);
        $this->assertStringContainsString('/blocks/studyplan/plan.php?courseid=' . $studied->id, $rows[0]['url']);
    }

    public function test_row_without_a_plan_invites_one(): void {
        $this->setup_site();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->create_course('Studied course');
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');

        $row = dashboard::rows((int) $user->id)[0];

        $this->assertFalse($row['hasplan']);
        $this->assertSame('', $row['nexttext']);
        $this->assertFalse($row['behind']);
        $this->assertNull($row['examdate']);
    }

    public function test_row_with_a_plan_has_progress_status_and_next_item(): void {
        $this->setup_site();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->create_course('Studied course');
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $exam = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->create_plan($course, $user, 0, $exam);

        $row = dashboard::rows((int) $user->id)[0];

        $this->assertTrue($row['hasplan']);
        $this->assertSame(0, $row['percent']);
        $this->assertSame('0% of your study time done', $row['percenttext']);
        $this->assertSame('On track', $row['statustext']);
        $this->assertNotSame('', $row['statusclass']);
        $this->assertSame('First notes', $row['nexttext']);
        $this->assertSame($exam, $row['examdate']);
        $this->assertFalse($row['behind']);
    }

    public function test_skips_hidden_block_and_hidden_course(): void {
        global $DB;
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $shown = $this->create_course('Shown course');
        $hiddenblock = $this->create_course('Hidden block course');
        $hiddencourse = $this->create_course('Hidden course', ['visible' => 0]);
        $noblock = $gen->create_course(['fullname' => 'No block course']);
        foreach ([$shown, $hiddenblock, $hiddencourse, $noblock] as $course) {
            $gen->enrol_user($user->id, $course->id, 'student');
        }
        $instance = $DB->get_record('block_instances', [
            'blockname' => 'studyplan',
            'parentcontextid' => \context_course::instance($hiddenblock->id)->id,
        ]);
        $DB->insert_record('block_positions', [
            'blockinstanceid' => $instance->id,
            'contextid' => $instance->parentcontextid,
            'pagetype' => 'course-view-topics',
            'subpage' => '',
            'visible' => 0,
            'region' => 'side-pre',
            'weight' => 0,
        ]);

        $rows = dashboard::rows((int) $user->id);

        $this->assertSame(['Shown course'], array_column($rows, 'coursename'));
    }

    public function test_hidden_course_still_listed_for_someone_who_can_view_it(): void {
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $course = $this->create_course('Hidden course', ['visible' => 0]);
        $gen->enrol_user($user->id, $course->id, 'student');
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_course::instance($course->id)->id);

        $this->assertSame(['Hidden course'], array_column(dashboard::rows((int) $user->id), 'coursename'));
    }

    public function test_ended_but_visible_course_is_listed(): void {
        $this->setup_site();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->create_course('Finished course', [
            'startdate' => $this->clock->time() - 200 * DAYSECS,
            'enddate' => $this->clock->time() - 30 * DAYSECS,
        ]);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');

        $this->assertSame(['Finished course'], array_column(dashboard::rows((int) $user->id), 'coursename'));
    }

    public function test_skips_suspended_enrolment(): void {
        $this->setup_site();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->create_course('Studied course');
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->assertSame([], dashboard::rows((int) $user->id));
    }

    public function test_order_behind_then_exam_then_name(): void {
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $exam = fn(string $date) => (new \DateTimeImmutable($date, new \DateTimeZone('Europe/London')))->getTimestamp();

        $behind = $this->create_course('Zebra behind');
        $lateexam = $this->create_course('Alpha late exam');
        $earlyexam = $this->create_course('Mango early exam');
        $noexam = $this->create_course('Bravo no exam');
        $noplan = $this->create_course('Aardvark no plan');
        foreach ([$behind, $lateexam, $earlyexam, $noexam, $noplan] as $course) {
            $gen->enrol_user($user->id, $course->id, 'student');
        }
        $this->create_plan($behind, $user, 3, $exam('2027-06-01'));
        $this->create_plan($lateexam, $user, 0, $exam('2027-06-01'));
        $this->create_plan($earlyexam, $user, 0, $exam('2027-02-01'));
        $this->create_plan($noexam, $user, 0);

        $rows = dashboard::rows((int) $user->id);

        $this->assertSame(
            ['Zebra behind', 'Mango early exam', 'Alpha late exam', 'Aardvark no plan', 'Bravo no exam'],
            array_column($rows, 'coursename')
        );
        $this->assertTrue($rows[0]['behind']);
        $this->assertStringContainsString('behind', $rows[0]['statustext']);
    }

    public function test_rows_only_for_given_user(): void {
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $alice = $gen->create_user();
        $ben = $gen->create_user();
        $course = $this->create_course('Shared course');
        $other = $this->create_course('Ben only');
        $gen->enrol_user($alice->id, $course->id, 'student');
        $gen->enrol_user($ben->id, $course->id, 'student');
        $gen->enrol_user($ben->id, $other->id, 'student');
        $this->create_plan($course, $ben, 2);

        $this->setUser($alice);
        $rows = dashboard::rows((int) $alice->id);

        $this->assertCount(1, $rows);
        $this->assertSame('Shared course', $rows[0]['coursename']);
        $this->assertFalse($rows[0]['hasplan'], "Ben's plan must not show for Alice");
        $this->assertFalse($rows[0]['behind']);
    }

    public function test_no_courses_gives_no_rows(): void {
        $this->setup_site();
        $user = $this->getDataGenerator()->create_user();

        $this->assertSame([], dashboard::rows((int) $user->id));
    }

    public function test_teaching_rows_list_taught_courses_with_class_counts(): void {
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $tutor = $gen->create_user();
        $quiet = $this->create_course('B quiet course');
        $busy = $this->create_course('A busy course');
        $studied = $this->create_course('Studied course');
        $gen->enrol_user($tutor->id, $quiet->id, 'editingteacher');
        $gen->enrol_user($tutor->id, $busy->id, 'teacher');
        $gen->enrol_user($tutor->id, $studied->id, 'student');
        foreach (['ontrack' => 0, 'behind' => 2] as $weeksago) {
            $learner = $gen->create_user();
            $gen->enrol_user($learner->id, $busy->id, 'student');
            $this->create_plan($busy, $learner, $weeksago);
        }
        $this->setUser($tutor);

        $rows = dashboard::teaching_rows();

        // The course with someone behind comes first; the course they study is not listed.
        $this->assertSame(['A busy course', 'B quiet course'], array_column($rows, 'coursename'));
        $this->assertSame(2, $rows[0]['learners']);
        $this->assertSame(2, $rows[0]['plans']);
        $this->assertSame(1, $rows[0]['behind']);
        $this->assertStringContainsString('/blocks/studyplan/overview.php?courseid=' . $busy->id, $rows[0]['url']);
        $this->assertSame(0, $rows[1]['learners']);
        $this->assertSame(0, $rows[1]['plans']);
        $this->assertSame(0, $rows[1]['behind']);
    }

    public function test_teaching_rows_skip_a_hidden_block_and_learners(): void {
        global $DB;
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $tutor = $gen->create_user();
        $course = $this->create_course('Hidden block course');
        $gen->enrol_user($tutor->id, $course->id, 'editingteacher');
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $instance = $DB->get_record('block_instances', [
            'blockname' => 'studyplan',
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);

        $this->setUser($learner);
        $this->assertSame([], dashboard::teaching_rows());

        $this->setUser($tutor);
        $this->assertCount(1, dashboard::teaching_rows());
        $DB->insert_record('block_positions', [
            'blockinstanceid' => $instance->id,
            'contextid' => $instance->parentcontextid,
            'pagetype' => 'course-view-topics',
            'subpage' => '',
            'visible' => 0,
            'region' => 'side-pre',
            'weight' => 0,
        ]);
        $this->assertSame([], dashboard::teaching_rows());
    }

    public function test_teaching_rows_count_only_the_tutors_groups_in_separate_groups(): void {
        $this->setup_site();
        $gen = $this->getDataGenerator();
        $course = $this->create_course('Grouped course', ['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $mine = $gen->create_group(['courseid' => $course->id]);
        $other = $gen->create_group(['courseid' => $course->id]);
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $course->id, 'teacher');
        $gen->create_group_member(['groupid' => $mine->id, 'userid' => $tutor->id]);
        foreach ([$mine, $other] as $group) {
            $learner = $gen->create_user();
            $gen->enrol_user($learner->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $learner->id]);
            $this->create_plan($course, $learner, 2);
        }
        $this->setUser($tutor);

        $row = dashboard::teaching_rows()[0];

        $this->assertSame(1, $row['learners']);
        $this->assertSame(1, $row['plans']);
        $this->assertSame(1, $row['behind']);
    }
}
