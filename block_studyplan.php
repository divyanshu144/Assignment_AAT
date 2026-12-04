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

/**
 * Study Plan block: a per-course personal study plan for learners.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_studyplan extends block_base {
    /**
     * Sets the block title.
     */
    public function init(): void {
        $this->title = get_string('blocktitle', 'block_studyplan');
    }

    /**
     * The block is only available on course pages.
     *
     * @return array
     */
    public function applicable_formats(): array {
        return ['course-view' => true];
    }

    /**
     * Only one Study Plan block per course.
     *
     * @return bool
     */
    public function instance_allow_multiple(): bool {
        return false;
    }

    /**
     * The block has no site-wide settings.
     *
     * @return bool
     */
    public function has_config(): bool {
        return false;
    }

    /**
     * Each block instance has its own settings (the suggested hours).
     *
     * @return bool
     */
    public function instance_allow_config(): bool {
        return true;
    }

    /**
     * Returns the block content: the learner's plan summary, an invitation to make a plan, or the
     * teacher's overview. Empty (so Moodle hides the block) for anyone else.
     *
     * @return stdClass
     */
    public function get_content(): stdClass {
        global $USER;

        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        $course = $this->page->course;
        if ((int) $course->id === SITEID || !isloggedin() || isguestuser()) {
            return $this->content;
        }
        $context = context_course::instance($course->id);
        $service = new \block_studyplan\local\plan_service($course);

        if (is_enrolled($context, $USER, 'block/studyplan:plan', true)) {
            $summary = $service->summary((int) $USER->id);
            $content = new \block_studyplan\output\block_content($course, $summary);
        } else {
            $viewreports = has_capability('block/studyplan:viewreports', $context);
            $managetimes = has_capability('block/studyplan:managetimes', $context);
            if (!$viewreports && !$managetimes) {
                return $this->content;
            }
            $content = new \block_studyplan\output\block_content($course, null, [
                'viewreports' => $viewreports,
                'managetimes' => $managetimes,
            ] + $this->count_plans($course));
        }
        $this->content->text = $this->page->get_renderer('block_studyplan')->render($content);
        return $this->content;
    }

    /**
     * How many learners in the tutor's view have a plan, and how many of them are behind.
     *
     * Uses the same rows as the class overview page (and its group rules), so the two always agree.
     *
     * @param stdClass $course The course.
     * @return array The 'plans' and 'behind' counts.
     */
    private function count_plans(stdClass $course): array {
        $rows = \block_studyplan\local\overview::rows($course, 'all', (int) groups_get_course_group($course));
        return [
            'plans' => count(array_filter($rows, fn(array $row) => $row['hasplan'])),
            'behind' => count(array_filter($rows, fn(array $row) => $row['status'] === 'behind')),
        ];
    }
}
