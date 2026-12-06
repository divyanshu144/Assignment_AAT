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

#[\PHPUnit\Framework\Attributes\CoversClass(overview::class)]
/**
 * Tests for the class overview rows.
 *
 * @covers \block_studyplan\local\overview
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class overview_test extends \advanced_testcase {
    /** @var \core\clock Frozen clock. */
    private \core\clock $clock;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass[] Learners by first name: ann, dan, bob, abe, cat. */
    private array $learners;

    /**
     * A course with three manually completed activities and five learners, clock frozen on Wed 9 Dec 2026.
     *
     * Ann (all three overdue) and Dan (two overdue) are behind, Bob and Abe have no plan, and Cat made her plan
     * a week late so is on track.
     */
    private function setup_class(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->clock = $this->mock_clock_with_frozen($now);

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1]);
        foreach (['page', 'page', 'url'] as $modname) {
            $gen->create_module($modname, ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $names = [
            'ann' => ['Ann', 'Anders'],
            'dan' => ['Dan', 'Dunn'],
            'bob' => ['Bob', 'Brown'],
            'abe' => ['Abe', 'Adams'],
            'cat' => ['Cat', 'Cole'],
        ];
        foreach ($names as $key => [$first, $last]) {
            $user = $gen->create_user(['firstname' => $first, 'lastname' => $last, 'timezone' => 'Europe/London']);
            $gen->enrol_user($user->id, $this->course->id, 'student');
            $this->learners[$key] = $user;
        }

        $service = new plan_service($this->course);
        $service->create_or_replan((int) $this->learners['ann']->id, null, 300);
        $service->create_or_replan((int) $this->learners['dan']->id, null, 300);
        $this->complete_first_activity($this->learners['dan']);
        $this->clock->bump(8 * DAYSECS);
        $exam = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $service->create_or_replan((int) $this->learners['cat']->id, $exam, 300);

        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->course->id, 'teacher');
        $this->setUser($teacher);
    }

    /**
     * Mark the first activity in the course done for a learner.
     *
     * @param \stdClass $user The learner.
     */
    private function complete_first_activity(\stdClass $user): void {
        $cm = array_values(get_fast_modinfo($this->course, $user->id)->get_cms())[0];
        (new \completion_info($this->course))->update_state($cm, COMPLETION_COMPLETE, $user->id);
    }

    /**
     * The first names in a set of rows, in order.
     *
     * @param array $rows Overview rows.
     * @return string[]
     */
    private function first_names(array $rows): array {
        return array_map(fn(array $row) => explode(' ', $row['fullname'])[0], $rows);
    }

    public function test_rows_sorted_behind_first(): void {
        $this->setup_class();

        $rows = overview::rows($this->course, 'all', 0);

        // Behind (most tasks first), then no plan, then everyone else, each by name.
        $this->assertSame(['Ann', 'Dan', 'Abe', 'Bob', 'Cat'], $this->first_names($rows));
    }

    public function test_row_for_a_learner_who_is_behind(): void {
        $this->setup_class();
        $ann = $this->learners['ann'];

        $row = overview::rows($this->course, 'all', 0)[0];

        $this->assertSame((int) $ann->id, $row['userid']);
        $this->assertSame('Ann Anders', $row['fullname']);
        $this->assertSame(
            '/user/view.php?id=' . $ann->id . '&course=' . $this->course->id,
            (new \moodle_url($row['profileurl']))->out_as_local_url(false)
        );
        $this->assertTrue($row['hasplan']);
        $this->assertNull($row['examdate']);
        $this->assertSame('behind', $row['status']);
        $this->assertSame(3, $row['behindcount']);
        $this->assertSame(0, $row['percent']);
        $this->assertNull($row['lastcompleted']);
        $this->assertSame(
            '/message/index.php?id=' . $ann->id,
            (new \moodle_url($row['messageurl']))->out_as_local_url(false)
        );
        $this->assertSame('behind', $row['summary']->status);
    }

    public function test_row_shows_exam_date_and_last_completed(): void {
        $this->setup_class();
        $rows = array_column(overview::rows($this->course, 'all', 0), null, 'userid');

        $cat = $rows[(int) $this->learners['cat']->id];
        $exam = (new \DateTimeImmutable('2027-03-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->assertSame($exam, $cat['examdate']);
        $this->assertSame('ontrack', $cat['status']);

        $dan = $rows[(int) $this->learners['dan']->id];
        $this->assertSame(2, $dan['behindcount']);
        $this->assertSame(40, $dan['percent']);
        $this->assertNotNull($dan['lastcompleted']);
    }

    public function test_row_for_a_learner_without_a_plan(): void {
        $this->setup_class();
        $rows = array_column(overview::rows($this->course, 'all', 0), null, 'userid');

        $bob = $rows[(int) $this->learners['bob']->id];

        $this->assertFalse($bob['hasplan']);
        $this->assertSame('noplan', $bob['status']);
        $this->assertNull($bob['examdate']);
        $this->assertSame(0, $bob['behindcount']);
    }

    public function test_filter_behind(): void {
        $this->setup_class();

        $this->assertSame(['Ann', 'Dan'], $this->first_names(overview::rows($this->course, 'behind', 0)));
    }

    public function test_filter_noplan(): void {
        $this->setup_class();

        $this->assertSame(['Abe', 'Bob'], $this->first_names(overview::rows($this->course, 'noplan', 0)));
    }

    public function test_unknown_filter_is_refused(): void {
        $this->setup_class();

        $this->expectException(\coding_exception::class);
        overview::rows($this->course, 'everyone', 0);
    }

    public function test_only_active_learners_are_listed(): void {
        $this->setup_class();
        $gen = $this->getDataGenerator();
        $suspended = $gen->create_user();
        $gen->enrol_user($suspended->id, $this->course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $rows = overview::rows($this->course, 'all', 0);

        // The teacher and the suspended learner are not in the list.
        $this->assertCount(5, $rows);
        $this->assertNotContains((int) $suspended->id, array_column($rows, 'userid'));
    }

    public function test_no_learners_gives_no_rows(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->setAdminUser();

        $this->assertSame([], overview::rows($course, 'all', 0));
    }

    /**
     * A course with two groups of two learners (one with a plan, one without) and the given group mode.
     *
     * @param int $groupmode Course group mode, forced.
     * @return array [course, groupa, groupb, learners by group (a1, a2, b1, b2)]
     */
    private function setup_groups(int $groupmode): array {
        $this->resetAfterTest();
        $now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->mock_clock_with_frozen($now);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'groupmode' => $groupmode, 'groupmodeforce' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $groupa = $gen->create_group(['courseid' => $course->id]);
        $groupb = $gen->create_group(['courseid' => $course->id]);
        $service = new plan_service($course);
        $learners = [];
        foreach (['a1' => $groupa, 'a2' => $groupa, 'b1' => $groupb, 'b2' => $groupb] as $key => $group) {
            $user = $gen->create_user(['firstname' => $key, 'lastname' => 'Learner']);
            $gen->enrol_user($user->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $learners[$key] = (int) $user->id;
        }
        $service->create_or_replan($learners['a1'], null, 300);
        $service->create_or_replan($learners['b1'], null, 300);
        return [$course, $groupa, $groupb, $learners];
    }

    /**
     * Enrol a user as a teacher in the course and in a group, and log them in.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $group The group to join.
     * @param string $role Role shortname.
     */
    private function login_teacher_in_group(\stdClass $course, \stdClass $group, string $role): void {
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, $role);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);
    }

    public function test_separate_groups_limits_rows(): void {
        [$course, $groupa, $groupb, $learners] = $this->setup_groups(SEPARATEGROUPS);
        $this->login_teacher_in_group($course, $groupa, 'teacher');

        // All participants means all of the teacher's own groups.
        $rows = overview::rows($course, 'all', 0);
        $this->assertEqualsCanonicalizing([$learners['a1'], $learners['a2']], array_column($rows, 'userid'));

        $rows = overview::rows($course, 'all', (int) $groupa->id);
        $this->assertEqualsCanonicalizing([$learners['a1'], $learners['a2']], array_column($rows, 'userid'));

        // Another group's learners stay hidden, however the group is asked for.
        $this->assertSame([], overview::rows($course, 'all', (int) $groupb->id));
    }

    public function test_separate_groups_teacher_in_no_group_sees_nobody(): void {
        [$course, , , ] = $this->setup_groups(SEPARATEGROUPS);
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $this->assertSame([], overview::rows($course, 'all', 0));
    }

    public function test_separate_groups_with_accessallgroups_sees_everyone(): void {
        [$course, $groupa, $groupb, $learners] = $this->setup_groups(SEPARATEGROUPS);
        $this->login_teacher_in_group($course, $groupa, 'editingteacher');

        $this->assertCount(4, overview::rows($course, 'all', 0));
        $rows = overview::rows($course, 'all', (int) $groupb->id);
        $this->assertEqualsCanonicalizing([$learners['b1'], $learners['b2']], array_column($rows, 'userid'));
    }

    public function test_visible_groups_allow_any_group(): void {
        [$course, $groupa, $groupb, $learners] = $this->setup_groups(VISIBLEGROUPS);
        $this->login_teacher_in_group($course, $groupa, 'teacher');

        $this->assertCount(4, overview::rows($course, 'all', 0));
        $rows = overview::rows($course, 'all', (int) $groupb->id);
        $this->assertEqualsCanonicalizing([$learners['b1'], $learners['b2']], array_column($rows, 'userid'));
    }

    public function test_group_filter_combines_with_status_filter(): void {
        [$course, $groupa, , $learners] = $this->setup_groups(VISIBLEGROUPS);
        $this->login_teacher_in_group($course, $groupa, 'teacher');

        $rows = overview::rows($course, 'noplan', (int) $groupa->id);

        $this->assertSame([$learners['a2']], array_column($rows, 'userid'));
    }

    public function test_export_columns_match_the_table_headings(): void {
        $this->assertSame(
            ['Learner', 'Plan', 'Exam date', 'Status', 'Progress', 'Last completed'],
            overview::export_columns()
        );
    }

    public function test_export_rows_match_visible_rows(): void {
        $this->setup_class();

        $export = overview::export_rows($this->course, 'behind', 0);

        // Only the learners who are behind, in the order of the page, with the tutor's wording and plain text cells.
        $this->assertSame(['Ann Anders', 'Dan Dunn'], array_column($export, 0));
        $this->assertSame(['Yes', 'Not booked', '3 tasks behind (50m)', '0%', ''], array_slice($export[0], 1));
        $this->assertSame('2 tasks behind (30m)', $export[1][3]);
        $this->assertSame('40%', $export[1][4]);
        $this->assertSame(userdate(
            overview::rows($this->course, 'behind', 0)[1]['lastcompleted'],
            get_string('strftimedate', 'langconfig')
        ), $export[1][5]);
        foreach ($export as $row) {
            $this->assertCount(6, $row);
        }
    }

    public function test_export_rows_for_learners_who_are_not_behind(): void {
        $this->setup_class();

        $export = array_column(overview::export_rows($this->course, 'all', 0), null, 0);

        // The exam date is shown as the day the learner picked, and no plan means no status.
        $this->assertSame('1 March 2027', $export['Cat Cole'][2]);
        $this->assertSame('On track', $export['Cat Cole'][3]);
        $this->assertSame(['No plan yet', 'Not booked', '', '0%', ''], array_slice($export['Bob Brown'], 1));
    }

    public function test_export_rows_use_the_tutor_wording(): void {
        $this->setup_class();
        // Cat finishes everything, which a tutor reads as "All done" rather than the learner's cheer.
        foreach (get_fast_modinfo($this->course, $this->learners['cat']->id)->get_cms() as $cm) {
            (new \completion_info($this->course))->update_state($cm, COMPLETION_COMPLETE, $this->learners['cat']->id);
        }

        $export = array_column(overview::export_rows($this->course, 'all', 0), null, 0);

        $this->assertSame('All done', $export['Cat Cole'][3]);
    }

    public function test_export_rows_respect_groups(): void {
        [$course, $groupa, $groupb, $learners] = $this->setup_groups(SEPARATEGROUPS);
        $this->login_teacher_in_group($course, $groupa, 'teacher');

        // Group A only: the learner with no plan sorts before the one on track.
        $this->assertSame(['a2 Learner', 'a1 Learner'], array_column(overview::export_rows($course, 'all', 0), 0));
        $this->assertSame(['a2 Learner', 'a1 Learner'], array_column(
            overview::export_rows($course, 'all', (int) $groupa->id),
            0
        ));
        $this->assertSame([], overview::export_rows($course, 'all', (int) $groupb->id));
    }

    public function test_plan_counts_agree_with_the_rows(): void {
        $this->setup_class();
        $rows = overview::rows($this->course, 'all', 0);

        $counts = overview::plan_counts($this->course, 0);

        $this->assertSame(count($rows), $counts['learners']);
        $this->assertSame(3, $counts['plans']);
        $this->assertSame(2, $counts['behind']);
        $this->assertSame(count(array_filter($rows, fn(array $row) => $row['hasplan'])), $counts['plans']);
        $this->assertSame(count(array_filter($rows, fn(array $row) => $row['status'] === 'behind')), $counts['behind']);
    }

    public function test_plan_counts_ignore_plans_of_people_who_are_not_active_learners(): void {
        global $DB;
        $this->setup_class();
        $service = new plan_service($this->course);
        $gen = $this->getDataGenerator();
        $suspended = $gen->create_user();
        $gen->enrol_user($suspended->id, $this->course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $service->create_or_replan((int) $suspended->id, null, 300);
        $gone = $gen->create_user();
        $service->create_or_replan((int) $gone->id, null, 300);
        $this->assertSame(5, $DB->count_records('block_studyplan_plan', ['courseid' => $this->course->id]));

        $counts = overview::plan_counts($this->course, 0);

        $this->assertSame(3, $counts['plans']);
        $this->assertSame(2, $counts['behind']);
    }

    public function test_plan_counts_follow_the_group_rules(): void {
        [$course, $groupa, $groupb] = $this->setup_groups(SEPARATEGROUPS);
        $this->login_teacher_in_group($course, $groupa, 'teacher');

        // Group A has two learners, one with a plan. Group B is not the teacher's, so nobody there is counted.
        $this->assertSame(['learners' => 2, 'plans' => 1, 'behind' => 0], overview::plan_counts($course, 0));
        $this->assertSame(['learners' => 2, 'plans' => 1, 'behind' => 0], overview::plan_counts($course, (int) $groupa->id));
        $this->assertSame(['learners' => 0, 'plans' => 0, 'behind' => 0], overview::plan_counts($course, (int) $groupb->id));
    }

    public function test_plan_counts_do_no_summary_work_for_learners_without_a_plan(): void {
        global $DB;
        $this->setup_class();
        $gen = $this->getDataGenerator();
        $measure = function () use ($DB): int {
            overview::plan_counts($this->course, 0);
            $before = $DB->perf_get_reads();
            overview::plan_counts($this->course, 0);
            return $DB->perf_get_reads() - $before;
        };
        $readswithfewlearners = $measure();

        // Ten more learners with no plan add no database reads, because none of them is summarised.
        for ($i = 0; $i < 10; $i++) {
            $user = $gen->create_user();
            $gen->enrol_user($user->id, $this->course->id, 'student');
        }
        $readswithmanylearners = $measure();

        $this->assertSame($readswithfewlearners, $readswithmanylearners);
    }

    /**
     * The statements that read from the database while some work runs.
     *
     * Moodle's cache flag lookups are left out: when run from the command line, as PHPUnit does,
     * core checks them again for every capability check on someone else's behalf, once per activity,
     * which a web request never does.
     *
     * @param callable $work What to run.
     * @return string[] The SQL of each read.
     */
    private function reads_during(callable $work): array {
        global $DB;
        ob_start();
        $DB->set_debug(true);
        try {
            $work();
        } finally {
            $DB->set_debug(false);
            $output = ob_get_clean();
        }
        $reads = [];
        foreach (preg_split('/^-{32}\R/m', $output) as $chunk) {
            $chunk = trim($chunk);
            if (preg_match('/^(SELECT|DECLARE)\b/', $chunk) && !str_contains($chunk, 'cache_flags')) {
                $reads[] = $chunk;
            }
        }
        return $reads;
    }

    /**
     * Add learners to the class, each with some activity done.
     *
     * @param int $count How many learners.
     */
    private function add_learners(int $count): void {
        $gen = $this->getDataGenerator();
        for ($i = 0; $i < $count; $i++) {
            $user = $gen->create_user();
            $gen->enrol_user($user->id, $this->course->id, 'student');
            $this->complete_first_activity($user);
        }
    }

    public function test_rows_read_completion_once_however_many_learners_and_activities(): void {
        $this->setup_class();
        $gen = $this->getDataGenerator();
        for ($i = 0; $i < 9; $i++) {
            $gen->create_module('page', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $this->add_learners(6);

        $reads = $this->reads_during(fn() => overview::rows($this->course, 'all', 0));

        // Eleven learners and twelve activities, one read of completion: not one per learner per activity.
        $this->assertCount(1, array_filter($reads, fn(string $sql) => str_contains($sql, 'course_modules_completion')));
    }

    public function test_rows_reads_grow_by_a_few_per_learner_not_per_activity(): void {
        $this->setup_class();
        $gen = $this->getDataGenerator();
        for ($i = 0; $i < 12; $i++) {
            $gen->create_module('page', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $count = fn() => count($this->reads_during(fn() => overview::rows($this->course, 'all', 0)));
        $count();
        $fewlearners = $count();
        $extra = 4;
        $this->add_learners($extra);

        $count();
        $manylearners = $count();

        // Each extra learner costs a few reads (their timezone and plan), where asking core for each
        // learner's completion would cost one per activity: fifteen here.
        $this->assertLessThanOrEqual($fewlearners + $extra * 5, $manylearners);
    }
}
