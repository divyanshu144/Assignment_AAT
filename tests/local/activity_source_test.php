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

#[\PHPUnit\Framework\Attributes\CoversClass(activity_source::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(activity::class)]
/**
 * Tests for reading a course's activities and completion for the study plan.
 *
 * @covers \block_studyplan\local\activity_source
 * @covers \block_studyplan\local\activity
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_source_test extends \advanced_testcase {
    /**
     * Create a course with completion enabled and an enrolled student.
     *
     * @return array [course, student]
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        return [$course, $student];
    }

    /**
     * Create a module in a course with manual completion tracking.
     *
     * @param string $modname Module type.
     * @param \stdClass $course The course.
     * @param array $extra Extra generator fields.
     * @return \stdClass The module instance (with cmid).
     */
    private function add_module(string $modname, \stdClass $course, array $extra = []): \stdClass {
        return $this->getDataGenerator()->create_module(
            $modname,
            ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL] + $extra
        );
    }

    /**
     * Record a completion state for a learner directly, including states manual completion cannot set.
     *
     * @param \stdClass $module Module instance (with cmid).
     * @param \stdClass $user The learner.
     * @param int $state A COMPLETION_* state.
     * @param int $time The time modified.
     */
    private function set_completion(\stdClass $module, \stdClass $user, int $state, int $time = 1000): void {
        global $DB;
        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $module->cmid,
            'userid' => $user->id,
            'completionstate' => $state,
            'overrideby' => null,
            'timemodified' => $time,
        ]);
    }

    /**
     * Activities for the user, keyed by cmid for easy assertions.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The learner.
     * @return activity[]
     */
    private function for_user_by_cmid(\stdClass $course, \stdClass $user): array {
        $result = [];
        foreach (activity_source::for_user($course, (int) $user->id) as $activity) {
            $result[$activity->cmid] = $activity;
        }
        return $result;
    }

    public function test_for_user_excludes_labels_and_untracked(): void {
        [$course, $student] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $gen->create_module('label', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $gen->create_module('page', ['course' => $course->id]);
        $tracked = $this->add_module('page', $course);

        $activities = activity_source::for_user($course, (int) $student->id);

        $this->assertCount(1, $activities);
        $this->assertSame((int) $tracked->cmid, $activities[0]->cmid);
        $this->assertSame('page', $activities[0]->modname);
    }

    public function test_for_user_populates_activity_fields_in_course_order(): void {
        [$course, $student] = $this->setup_course();
        $first = $this->add_module('page', $course, ['name' => 'First page', 'section' => 1]);
        $second = $this->add_module('url', $course, [
            'name' => 'Second link',
            'externalurl' => 'https://example.com',
            'section' => 1,
        ]);

        $activities = activity_source::for_user($course, (int) $student->id);

        $this->assertSame([(int) $first->cmid, (int) $second->cmid], array_map(fn($a) => $a->cmid, $activities));
        $this->assertSame('First page', $activities[0]->name);
        $this->assertSame(20, $activities[0]->minutes);
        $this->assertSame(10, $activities[1]->minutes);
        $this->assertSame(1, $activities[0]->sectionnum);
        $this->assertNotSame('', $activities[0]->sectionname);
        $this->assertStringContainsString('/mod/page/view.php', $activities[0]->url);
        $this->assertNotSame('', $activities[0]->modfullname);
        $this->assertNull($activities[0]->plannedweek);
    }

    public function test_default_minutes_by_type(): void {
        $this->assertSame(45, activity_source::default_minutes('scorm'));
        $this->assertSame(30, activity_source::default_minutes('resource'));
        $this->assertSame(10, activity_source::default_minutes('url'));
        $this->assertSame(15, activity_source::default_minutes('forum'));
        $this->assertSame(20, activity_source::default_minutes('quiz'));
        $this->assertSame(60, activity_source::default_minutes('assign'));
    }

    public function test_default_minutes_for_scorm_module(): void {
        [$course, $student] = $this->setup_course();
        $this->setAdminUser();
        $this->add_module('scorm', $course);

        $activities = activity_source::for_user($course, (int) $student->id);

        $this->assertCount(1, $activities);
        $this->assertSame(45, $activities[0]->minutes);
    }

    public function test_quiz_time_limit_used(): void {
        [$course, $student] = $this->setup_course();
        $quiz = $this->add_module('quiz', $course, ['timelimit' => 5400]);

        $activities = $this->for_user_by_cmid($course, $student);
        $this->assertSame(90, $activities[(int) $quiz->cmid]->minutes);

        (new times_repository())->set($course->id, [(int) $quiz->cmid => 40], 2);
        $activities = $this->for_user_by_cmid($course, $student);
        $this->assertSame(40, $activities[(int) $quiz->cmid]->minutes);
    }

    public function test_trackable_can_ignore_tutor_times_to_show_defaults(): void {
        [$course] = $this->setup_course();
        $page = $this->add_module('page', $course);
        $quiz = $this->add_module('quiz', $course, ['timelimit' => 5400]);
        (new times_repository())->set($course->id, [(int) $page->cmid => 50, (int) $quiz->cmid => 0], 2);

        $withtutor = [];
        $defaults = [];
        foreach (activity_source::trackable($course) as $activity) {
            $withtutor[$activity->cmid] = $activity->minutes;
        }
        foreach (activity_source::trackable($course, false) as $activity) {
            $defaults[$activity->cmid] = $activity->minutes;
        }

        $this->assertSame([(int) $page->cmid => 50, (int) $quiz->cmid => 0], $withtutor);
        $this->assertSame([(int) $page->cmid => 20, (int) $quiz->cmid => 90], $defaults);
    }

    public function test_quiz_time_limit_rounds_up(): void {
        [$course, $student] = $this->setup_course();
        $quiz = $this->add_module('quiz', $course, ['timelimit' => 61]);

        $activities = $this->for_user_by_cmid($course, $student);

        $this->assertSame(2, $activities[(int) $quiz->cmid]->minutes);
    }

    public function test_tutor_zero_excludes_for_user_but_listed_in_trackable(): void {
        [$course, $student] = $this->setup_course();
        $page = $this->add_module('page', $course);
        $url = $this->add_module('url', $course, ['externalurl' => 'https://example.com']);
        (new times_repository())->set($course->id, [(int) $page->cmid => 0], 2);

        $forstudent = $this->for_user_by_cmid($course, $student);
        $this->assertArrayNotHasKey((int) $page->cmid, $forstudent);
        $this->assertArrayHasKey((int) $url->cmid, $forstudent);

        $trackable = [];
        foreach (activity_source::trackable($course) as $activity) {
            $trackable[$activity->cmid] = $activity;
        }
        $this->assertArrayHasKey((int) $page->cmid, $trackable);
        $this->assertSame(0, $trackable[(int) $page->cmid]->minutes);
        $this->assertArrayHasKey((int) $url->cmid, $trackable);
    }

    public function test_trackable_excludes_labels_and_untracked(): void {
        [$course] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $gen->create_module('label', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $gen->create_module('page', ['course' => $course->id]);
        $tracked = $this->add_module('page', $course);

        $trackable = activity_source::trackable($course);

        $this->assertCount(1, $trackable);
        $this->assertSame((int) $tracked->cmid, $trackable[0]->cmid);
        $this->assertFalse($trackable[0]->complete);
    }

    public function test_complete_flag_and_manual_flag(): void {
        [$course, $student] = $this->setup_course();
        $done = $this->add_module('page', $course);
        $notdone = $this->add_module('page', $course);
        $auto = $this->getDataGenerator()->create_module('page', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);

        $cm = get_coursemodule_from_id('page', $done->cmid, $course->id, false, MUST_EXIST);
        (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $student->id);

        $activities = $this->for_user_by_cmid($course, $student);

        $this->assertTrue($activities[(int) $done->cmid]->complete);
        $this->assertTrue($activities[(int) $done->cmid]->manual);
        $this->assertFalse($activities[(int) $notdone->cmid]->complete);
        $this->assertTrue($activities[(int) $notdone->cmid]->manual);
        $this->assertFalse($activities[(int) $auto->cmid]->complete);
        $this->assertFalse($activities[(int) $auto->cmid]->manual);
    }

    public function test_complete_fail_is_not_complete(): void {
        [$course, $student] = $this->setup_course();
        $page = $this->add_module('page', $course);
        $this->set_completion($page, $student, COMPLETION_COMPLETE_FAIL);

        $activities = $this->for_user_by_cmid($course, $student);

        $this->assertFalse($activities[(int) $page->cmid]->complete);
    }

    public function test_hidden_activity_excluded_for_user(): void {
        [$course, $student] = $this->setup_course();
        $visible = $this->add_module('page', $course);
        $hidden = $this->add_module('page', $course);
        set_coursemodule_visible($hidden->cmid, 0);
        rebuild_course_cache($course->id, true);

        $forstudent = $this->for_user_by_cmid($course, $student);

        $this->assertArrayHasKey((int) $visible->cmid, $forstudent);
        $this->assertArrayNotHasKey((int) $hidden->cmid, $forstudent);

        $trackable = array_map(fn($a) => $a->cmid, activity_source::trackable($course));
        $this->assertContains((int) $visible->cmid, $trackable);
        $this->assertNotContains((int) $hidden->cmid, $trackable);
    }

    public function test_completed_agrees_with_core_for_every_learner_and_state(): void {
        [$course, $student] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $other = $gen->create_user();
        $gen->enrol_user($other->id, $course->id, 'student');
        $none = $gen->create_user();
        $gen->enrol_user($none->id, $course->id, 'student');
        $states = [
            COMPLETION_INCOMPLETE,
            COMPLETION_COMPLETE,
            COMPLETION_COMPLETE_PASS,
            COMPLETION_COMPLETE_FAIL,
        ];
        $modules = [];
        foreach ($states as $state) {
            $module = $this->add_module('page', $course);
            $this->set_completion($module, $student, $state, 1000 + $state);
            // The other learner has the states the other way round, so the two cannot be mixed up.
            $this->set_completion($module, $other, $states[(count($states) - 1) - array_search($state, $states)], 5000);
            $modules[] = $module;
        }
        $elsewhere = $gen->create_course(['enablecompletion' => 1]);
        $outside = $this->add_module('page', $elsewhere);
        $this->set_completion($outside, $student, COMPLETION_COMPLETE);

        $completed = activity_source::completed($course, [(int) $student->id, (int) $other->id, (int) $none->id]);

        $this->assertSame([(int) $student->id, (int) $other->id, (int) $none->id], array_keys($completed));
        $this->assertSame([], $completed[(int) $none->id]);
        $info = new \completion_info($course);
        $modinfo = get_fast_modinfo($course);
        foreach ([$student, $other] as $user) {
            foreach ($modules as $module) {
                $cm = $modinfo->get_cm($module->cmid);
                $state = (int) $info->get_data($cm, false, (int) $user->id)->completionstate;
                $done = $state === COMPLETION_COMPLETE || $state === COMPLETION_COMPLETE_PASS;
                $this->assertSame(
                    $done,
                    isset($completed[(int) $user->id][(int) $module->cmid]),
                    "State $state for user $user->id"
                );
            }
        }
        // Only this course, and the time it was recorded.
        $this->assertSame([(int) $modules[1]->cmid => 1001, (int) $modules[2]->cmid => 1002], $completed[(int) $student->id]);
        $this->assertSame([], activity_source::completed($course, []));
    }

    public function test_for_user_with_preloaded_data_matches_loading_it_itself(): void {
        [$course, $student] = $this->setup_course();
        $done = $this->add_module('page', $course);
        $failed = $this->add_module('page', $course);
        $this->add_module('page', $course);
        $this->add_module('quiz', $course, ['timelimit' => 1500]);
        $this->set_completion($done, $student, COMPLETION_COMPLETE);
        $this->set_completion($failed, $student, COMPLETION_COMPLETE_FAIL);
        (new times_repository())->set($course->id, [(int) $done->cmid => 7], 2);
        $completed = activity_source::completed($course, [(int) $student->id])[(int) $student->id];

        $preloaded = activity_source::for_user($course, (int) $student->id, $completed, activity_source::times($course));

        $this->assertEquals(activity_source::for_user($course, (int) $student->id), $preloaded);
        $byid = array_column($preloaded, null, 'cmid');
        $this->assertTrue($byid[(int) $done->cmid]->complete);
        $this->assertFalse($byid[(int) $failed->cmid]->complete);
        $this->assertSame(7, $byid[(int) $done->cmid]->minutes);
    }

    public function test_last_completed_returns_latest_time_of_completed_cms(): void {
        [$course, $student] = $this->setup_course();
        $one = $this->add_module('page', $course);
        $two = $this->add_module('page', $course);
        $three = $this->add_module('page', $course);
        $this->set_completion($one, $student, COMPLETION_COMPLETE, 1000);
        $this->set_completion($two, $student, COMPLETION_COMPLETE_PASS, 2000);
        $this->set_completion($three, $student, COMPLETION_COMPLETE_FAIL, 3000);
        $cmids = [(int) $one->cmid, (int) $two->cmid, (int) $three->cmid];

        $completed = activity_source::completed($course, [(int) $student->id])[(int) $student->id];

        $this->assertSame(2000, activity_source::last_completed($completed, $cmids));
        $this->assertSame(1000, activity_source::last_completed($completed, [(int) $one->cmid]));
    }

    public function test_last_completed_null_when_nothing_complete(): void {
        [$course, $student] = $this->setup_course();
        $page = $this->add_module('page', $course);

        $completed = activity_source::completed($course, [(int) $student->id])[(int) $student->id];

        $this->assertNull(activity_source::last_completed($completed, []));
        $this->assertNull(activity_source::last_completed($completed, [(int) $page->cmid]));
    }

    public function test_with_week_returns_new_instance(): void {
        $activity = new activity(1, 'A', 'page', 'Page', 1, 'Topic 1', '', 20, true, false);

        $planned = $activity->with_week(3);

        $this->assertNull($activity->plannedweek);
        $this->assertSame(3, $planned->plannedweek);
        $this->assertSame(1, $planned->cmid);
        $this->assertNotSame($activity, $planned);
        $this->assertNull($planned->with_week(null)->plannedweek);
    }
}
