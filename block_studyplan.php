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
     * The block is available on course pages and on the Dashboard.
     *
     * @return array
     */
    public function applicable_formats(): array {
        return ['course-view' => true, 'my' => true];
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
        // The suggested hours belong to a course; on the Dashboard they would do nothing.
        return !$this->on_dashboard();
    }

    /**
     * Returns the block content. On the Dashboard that is the learner's courses with their progress. On a
     * course page it is the learner's plan summary, an invitation to make a plan, or the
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

        if ($this->on_dashboard()) {
            return $this->dashboard_content();
        }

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
            // The tutor is not studying the course, so the block is not "My" study plan for them.
            $this->title = get_string('blocktitle_tutor', 'block_studyplan');
            $content = new \block_studyplan\output\block_content($course, null, [
                'viewreports' => $viewreports,
                'managetimes' => $managetimes,
            ] + \block_studyplan\local\overview::plan_counts($course, (int) groups_get_course_group($course)));
        }
        $this->content->text = $this->page->get_renderer('block_studyplan')->render($content);
        return $this->content;
    }

    /**
     * Whether the block sits on a Dashboard: a user's own (user context) or the admin's default Dashboard editor
     * (a system-context page of type my-index).
     *
     * @return bool
     */
    private function on_dashboard(): bool {
        return $this->page->context->contextlevel === CONTEXT_USER || $this->page->pagetype === 'my-index';
    }

    /**
     * The Dashboard content: the signed-in user's study plans across their courses, or a line explaining
     * what the block shows when they have none. In the admin's default Dashboard editor there is no learner
     * to show, so it only has that line.
     *
     * @return stdClass
     */
    private function dashboard_content(): stdClass {
        global $USER;

        if (!isloggedin() || isguestuser()) {
            return $this->content;
        }
        $ownpage = $this->page->context->contextlevel === CONTEXT_USER;
        $rows = $ownpage ? \block_studyplan\local\dashboard::rows((int) $USER->id) : [];
        $teaching = $ownpage ? \block_studyplan\local\dashboard::teaching_rows() : [];
        if ($teaching && !$rows) {
            // Someone who only teaches has no study plan of their own.
            $this->title = get_string('blocktitle_tutor', 'block_studyplan');
        }
        $content = new \block_studyplan\output\dashboard_content($rows, $teaching);
        $this->content->text = $this->page->get_renderer('block_studyplan')->render($content);
        return $this->content;
    }
}
