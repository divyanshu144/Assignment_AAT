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

use block_studyplan\local\plan_repository;
use block_studyplan\local\times_repository;

/**
 * Keeps the block's tables tidy when courses and activities are deleted or a course is reset.
 *
 * Removing the block from a course does not call these: learners keep their plans, which show again if
 * the block is added back.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A course was deleted: remove its plans, their items and its study times.
     *
     * @param \core\event\course_deleted $event The event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        (new plan_repository())->delete_for_course((int) $event->objectid);
        (new times_repository())->delete_for_course((int) $event->objectid);
    }

    /**
     * A course was reset: when the reset deleted completion data or unenrolled users, plans no longer match
     * the course, so remove them. Study times are course content and stay.
     *
     * Moodle passes the reset form's values as an array, where `reset_completion` is set by its checkbox and
     * `unenrol_users` lists the role ids whose users are unenrolled.
     *
     * @param \core\event\course_reset_ended $event The event.
     */
    public static function course_reset_ended(\core\event\course_reset_ended $event): void {
        $options = $event->other['reset_options'];
        if (!empty($options['reset_completion']) || !empty($options['unenrol_users'])) {
            (new plan_repository())->delete_for_course((int) $event->courseid);
        }
    }

    /**
     * An activity was deleted: take it out of every plan and remove its study time.
     *
     * @param \core\event\course_module_deleted $event The event.
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        (new plan_repository())->delete_items_for_cm((int) $event->objectid);
        (new times_repository())->delete_for_cm((int) $event->objectid);
    }
}
