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

/**
 * Whether a course is really using the Study Plan block.
 *
 * Shared by the weekly reminders and the Dashboard, so both treat a course whose teacher has hidden
 * or removed the block as one that does not use the Study Plan.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_block {
    /**
     * Whether the course has a Study Plan block that is not hidden.
     *
     * @param int $courseid The course.
     * @return bool
     */
    public static function is_visible(int $courseid): bool {
        global $DB;

        $sql = "SELECT 1
                  FROM {block_instances} bi
                 WHERE bi.blockname = :blockname
                   AND bi.parentcontextid = :contextid
                   AND NOT EXISTS (
                       SELECT 1 FROM {block_positions} bp WHERE bp.blockinstanceid = bi.id AND bp.visible = 0
                   )";
        return $DB->record_exists_sql($sql, [
            'blockname' => 'studyplan',
            'contextid' => \context_course::instance($courseid)->id,
        ]);
    }
}
