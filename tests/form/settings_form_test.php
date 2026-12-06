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

#[\PHPUnit\Framework\Attributes\CoversClass(settings_form::class)]
/**
 * Tests for the study plan settings form validation.
 *
 * @covers \block_studyplan\form\settings_form
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings_form_test extends \advanced_testcase {
    /** @var int Frozen "now": Wed 9 Dec 2026 10:00 London time. */
    private int $now;

    /**
     * Freeze the clock and build the form.
     *
     * @return settings_form
     */
    private function make_form(): settings_form {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $this->now = (new \DateTimeImmutable('2026-12-09 10:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->mock_clock_with_frozen($this->now);
        return new settings_form('/blocks/studyplan/plan.php', ['courseid' => 2, 'defaulthours' => 5.0]);
    }

    /**
     * Midnight in London on a date.
     *
     * @param string $date Y-m-d.
     * @return int
     */
    private function midnight(string $date): int {
        return (new \DateTimeImmutable($date . ' 00:00', new \DateTimeZone('Europe/London')))->getTimestamp();
    }

    public function test_reminder_checkbox_is_only_on_the_create_form(): void {
        $form = $this->make_form();
        $this->assertStringContainsString('name="remindweekly"', $form->render());
        $this->assertStringContainsString('Send me a weekly reminder', $form->render());

        $withplan = new settings_form('/blocks/studyplan/plan.php', ['courseid' => 2, 'defaulthours' => 5.0, 'haveplan' => true]);
        $this->assertStringNotContainsString('remindweekly', $withplan->render());
    }

    public function test_validation_rejects_past_exam(): void {
        $form = $this->make_form();

        $yesterday = $form->validation(['examdate' => $this->midnight('2026-12-08'), 'nodate' => 0, 'hours' => 5], []);
        $today = $form->validation(['examdate' => $this->midnight('2026-12-09'), 'nodate' => 0, 'hours' => 5], []);
        $tomorrow = $form->validation(['examdate' => $this->midnight('2026-12-10'), 'nodate' => 0, 'hours' => 5], []);

        $this->assertArrayHasKey('examdate', $yesterday);
        $this->assertArrayHasKey('examdate', $today);
        $this->assertArrayNotHasKey('examdate', $tomorrow);
    }

    public function test_validation_rejects_hours_out_of_range(): void {
        $form = $this->make_form();

        foreach ([0, 41, 2.3, 0.5, -1] as $hours) {
            $errors = $form->validation(['examdate' => 0, 'nodate' => 1, 'hours' => $hours], []);
            $this->assertArrayHasKey('hours', $errors, "Hours $hours should be rejected");
        }
    }

    public function test_validation_accepts_nodate_and_half_hours(): void {
        $form = $this->make_form();

        $errors = $form->validation(['nodate' => 1, 'hours' => 1.5], []);

        $this->assertSame([], $errors);
        foreach ([1, 40, 6.5, '7.5'] as $hours) {
            $this->assertSame([], $form->validation(['nodate' => 1, 'hours' => $hours], []), "Hours $hours is fine");
        }
    }

    public function test_validation_ignores_exam_date_when_not_booked(): void {
        $form = $this->make_form();

        $errors = $form->validation(['examdate' => $this->midnight('2020-01-01'), 'nodate' => 1, 'hours' => 5], []);

        $this->assertSame([], $errors);
    }

    public function test_form_renders_fields_and_transparency_line(): void {
        $form = $this->make_form();
        $form->set_data(['examdate' => $this->midnight('2027-03-01'), 'nodate' => 0, 'hours' => 6.5]);

        $html = $form->render();

        $this->assertStringContainsString('name="hours"', $html);
        $this->assertStringContainsString('name="nodate"', $html);
        $this->assertStringContainsString('name="examdate[day]"', $html);
        $this->assertStringContainsString('booked my exam yet', $html);
        $this->assertStringContainsString('Your tutor can see your exam date', $html);
        $this->assertStringContainsString('You can change these at any time.', $html);
        $this->assertStringContainsString('value="6.5"', $html);
    }

    public function test_cleaned_float_and_missing_hours_are_validated(): void {
        $form = $this->make_form();

        // Submitted text is turned into a float (or false when it is not a number) before validation runs.
        $this->assertSame([], $form->validation(['nodate' => 1, 'hours' => 6.5], []));
        $this->assertArrayHasKey('hours', $form->validation(['nodate' => 1, 'hours' => false], []));
        $this->assertArrayHasKey('hours', $form->validation(['nodate' => 1, 'hours' => null], []));
        $this->assertArrayHasKey('hours', $form->validation(['nodate' => 1], []));
    }

    public function test_exam_year_choices_start_this_year(): void {
        $this->make_form();
        $form = new settings_form('/blocks/studyplan/plan.php', ['courseid' => 2, 'defaulthours' => 5.0]);

        $html = $form->render();

        $this->assertStringContainsString('<option value="2026"', $html);
        $this->assertStringNotContainsString('<option value="2025"', $html);
        $this->assertStringContainsString('<option value="2029"', $html);
    }

    public function test_exam_year_choices_include_a_saved_exam_year_in_the_past(): void {
        $this->make_form();
        $form = new settings_form('/blocks/studyplan/plan.php', [
            'courseid' => 2,
            'defaulthours' => 5.0,
            'examdate' => $this->midnight('2025-06-15'),
        ]);
        $form->set_data(['examdate' => $this->midnight('2025-06-15'), 'nodate' => 0, 'hours' => 5]);

        $html = $form->render();

        $this->assertMatchesRegularExpression('/<option value="2025"[^>]*selected/', $html);
        $this->assertStringContainsString('<option value="2026"', $html);
    }

    public function test_exam_year_choices_cover_a_saved_exam_year_far_ahead(): void {
        $this->make_form();
        $form = new settings_form('/blocks/studyplan/plan.php', [
            'courseid' => 2,
            'defaulthours' => 5.0,
            'examdate' => $this->midnight('2031-06-15'),
        ]);

        $this->assertStringContainsString('<option value="2031"', $form->render());
    }
}
