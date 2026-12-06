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

namespace block_studyplan\form;

use block_studyplan\local\activity_source;
use block_studyplan\local\times_repository;

#[\PHPUnit\Framework\Attributes\CoversClass(times_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(type_form::class)]
/**
 * Tests for the study times forms.
 *
 * @covers \block_studyplan\form\times_form
 * @covers \block_studyplan\form\type_form
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class times_form_test extends \advanced_testcase {
    /**
     * A course with a mix of tracked and untracked activities.
     *
     * @return array [course, activities keyed by a short name]
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'numsections' => 2]);
        $tracked = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $mods = [
            'page1' => $gen->create_module('page', $tracked + ['name' => 'Intro page', 'section' => 1]),
            'page2' => $gen->create_module('page', $tracked + ['name' => 'Second page', 'section' => 2]),
            'url' => $gen->create_module('url', $tracked + ['externalurl' => 'https://example.com', 'section' => 2]),
            'untracked' => $gen->create_module('book', ['course' => $course->id]),
        ];
        return [$course, $mods];
    }

    /**
     * Build the per-activity form for a course.
     *
     * @param \stdClass $course The course.
     * @return times_form
     */
    private function make_times_form(\stdClass $course): times_form {
        return new times_form('/blocks/studyplan/times.php', [
            'courseid' => $course->id,
            'activities' => activity_source::trackable($course, false),
        ]);
    }

    public function test_times_form_validation_rejects_negative_and_non_numbers(): void {
        [$course, $mods] = $this->setup_course();
        $form = $this->make_times_form($course);
        $bad = ['-5', 'abc', '20.5', '601', '1e2', ' -1', '2,5'];
        $good = ['', '0', '45', '600', ' 30 '];
        $cmids = array_map(static fn($mod) => (int) $mod->cmid, [$mods['page1'], $mods['page2'], $mods['url']]);

        foreach ($bad as $value) {
            $errors = $form->validation(['minutes' => [$cmids[0] => $value, $cmids[1] => '10']], []);
            $this->assertSame(["minutes[{$cmids[0]}]"], array_keys($errors), "'$value' should be rejected");
        }
        foreach ($good as $value) {
            $errors = $form->validation(['minutes' => [$cmids[0] => $value, $cmids[1] => $value]], []);
            $this->assertSame([], $errors, "'$value' should be accepted");
        }
    }

    public function test_blank_means_default(): void {
        [$course, $mods] = $this->setup_course();
        $activities = activity_source::trackable($course, false);
        $page1 = (int) $mods['page1']->cmid;
        $page2 = (int) $mods['page2']->cmid;
        $url = (int) $mods['url']->cmid;

        $values = times_form::to_values([$page1 => '', $page2 => '0', $url => ' 15 '], $activities);

        // Blank is null (use the default); "0" is a real zero (leave it out of plans).
        $this->assertSame([$page1 => null, $page2 => 0, $url => 15], $values);
    }

    public function test_blank_clears_a_saved_time(): void {
        [$course, $mods] = $this->setup_course();
        $page1 = (int) $mods['page1']->cmid;
        $repo = new times_repository();
        $repo->set($course->id, [$page1 => 50], 2);

        $values = times_form::to_values([$page1 => ''], activity_source::trackable($course, false));
        $repo->set($course->id, $values, 2);

        $this->assertSame([], $repo->get($course->id));
    }

    public function test_only_activities_in_this_course_can_be_saved(): void {
        [$course, $mods] = $this->setup_course();
        $other = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $foreign = $this->getDataGenerator()->create_module(
            'page',
            ['course' => $other->id, 'completion' => COMPLETION_TRACKING_MANUAL]
        );
        $page1 = (int) $mods['page1']->cmid;
        $untracked = (int) $mods['untracked']->cmid;

        $values = times_form::to_values(
            [$page1 => '25', (int) $foreign->cmid => '25', $untracked => '25', 999999 => '25'],
            activity_source::trackable($course, false)
        );

        $this->assertSame([$page1 => 25], $values);
    }

    public function test_form_shows_defaults_as_placeholders_and_saved_values(): void {
        [$course, $mods] = $this->setup_course();
        $page1 = (int) $mods['page1']->cmid;
        $form = $this->make_times_form($course);
        $form->set_data(['minutes' => [$page1 => '50']]);

        $html = $form->render();

        $this->assertStringContainsString("name=\"minutes[$page1]\"", $html);
        $this->assertStringContainsString('value="50"', $html);
        $this->assertStringContainsString('placeholder="20"', $html);
        $this->assertStringContainsString('Intro page (Page, default 20 min)', $html);
        $this->assertStringContainsString('placeholder="10"', $html);
        $this->assertStringNotContainsString('name="minutes[' . (int) $mods['untracked']->cmid . ']"', $html);
    }

    public function test_type_form_lists_only_present_types(): void {
        [$course] = $this->setup_course();

        $options = type_form::type_options(activity_source::trackable($course, false));

        // The untracked book is not offered; types that do not exist in the course are not offered.
        $this->assertSame(['page' => 'Page (2)', 'url' => 'URL (1)'], $options);
    }

    public function test_type_form_validation(): void {
        [$course] = $this->setup_course();
        $form = new type_form('/blocks/studyplan/times.php', ['activities' => activity_source::trackable($course, false)]);

        $this->assertSame([], $form->validation(['modname' => 'page', 'minutes' => '40'], []));
        $this->assertSame([], $form->validation(['modname' => 'url', 'minutes' => '0'], []));
        foreach (['', '-1', 'abc', '601', '2.5'] as $minutes) {
            $this->assertArrayHasKey('minutes', $form->validation(['modname' => 'page', 'minutes' => $minutes], []), "'$minutes'");
        }
        $this->assertArrayHasKey('modname', $form->validation(['modname' => 'book', 'minutes' => '40'], []));
        $this->assertArrayHasKey('modname', $form->validation(['modname' => '', 'minutes' => '40'], []));
    }

    public function test_type_form_says_it_replaces_existing_values(): void {
        [$course] = $this->setup_course();
        $form = new type_form('/blocks/studyplan/times.php', ['activities' => activity_source::trackable($course, false)]);

        $html = $form->render();

        $this->assertStringContainsString('replaces any study times already set', $html);
        $this->assertStringContainsString('Apply to all', $html);
        $this->assertStringContainsString('Page (2)', $html);
    }

    public function test_tutor_times_reach_the_learner_plan_minutes(): void {
        [$course, $mods] = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        $repo = new times_repository();
        $page2 = (int) $mods['page2']->cmid;

        $repo->set_for_type($course->id, 'page', 50, 2);
        $repo->set($course->id, times_form::to_values([$page2 => '5'], activity_source::trackable($course, false)), 2);

        $minutes = [];
        foreach (activity_source::for_user($course, (int) $learner->id) as $activity) {
            $minutes[$activity->cmid] = $activity->minutes;
        }
        $this->assertSame(
            [(int) $mods['page1']->cmid => 50, $page2 => 5, (int) $mods['url']->cmid => 10],
            $minutes
        );
    }
}
