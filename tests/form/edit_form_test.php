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

use block_studyplan\local\plan_service;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_studyplan_edit_form::class)]
/**
 * Tests for the block settings form (suggested hours per week).
 *
 * @covers \block_studyplan_edit_form
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class edit_form_test extends \advanced_testcase {
    /**
     * Build the block settings form for a Study Plan block on a course page.
     *
     * @return array [form, course, block instance record]
     */
    private function make_form(): array {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/blocks/edit_form.php');
        require_once($CFG->dirroot . '/blocks/studyplan/edit_form.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $instance = $this->getDataGenerator()->create_block('studyplan', ['parentcontextid' => $context->id]);

        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_context($context);
        $PAGE->set_course($course);
        $PAGE->set_pagetype('course-view-topics');
        $block = block_instance_by_id($instance->id);
        // The block manager sets these on a real page; the form reads them for its "where this block appears" fields.
        $block->instance->region = 'side-pre';
        $block->instance->weight = 0;
        $form = new \block_studyplan_edit_form(new \moodle_url('/course/view.php'), ['block' => $block, 'page' => $PAGE]);
        return [$form, $course, $instance];
    }

    public function test_form_has_suggested_hours_field(): void {
        [$form] = $this->make_form();

        $html = $form->render();

        $this->assertStringContainsString('name="config_suggestedhours"', $html);
        $this->assertStringContainsString('Suggested hours per week', $html);
    }

    public function test_suggested_hours_is_optional_and_limited_to_1_to_40_in_half_hours(): void {
        [$form] = $this->make_form();

        foreach ([null, '', 1, 40, 6.5, '7.5', '2.5'] as $hours) {
            $this->assertSame(
                [],
                $form->validation(['config_suggestedhours' => $hours], []),
                'Suggested hours ' . var_export($hours, true) . ' is fine'
            );
        }
        foreach ([0, 0.5, 41, -2, 2.3, false, 'abc'] as $hours) {
            $this->assertArrayHasKey(
                'config_suggestedhours',
                $form->validation(['config_suggestedhours' => $hours], []),
                'Suggested hours ' . var_export($hours, true) . ' should be rejected'
            );
        }
    }

    public function test_saved_config_is_read_back_as_suggested_hours(): void {
        [, $course, $instance] = $this->make_form();
        $service = new plan_service($course);
        $this->assertNull($service->suggested_hours());

        // Moodle saves each config_* form field in the block's config with the prefix removed.
        block_instance_by_id($instance->id)->instance_config_save((object) ['suggestedhours' => 6.5]);
        $this->assertSame(6.5, $service->suggested_hours());

        // A blank box saves nothing, so learners get the 5 hour default again.
        block_instance_by_id($instance->id)->instance_config_save((object) ['suggestedhours' => null]);
        $this->assertNull($service->suggested_hours());
    }
}
