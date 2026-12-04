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
 * Stores the study times tutors set for activities.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class times_repository {
    /**
     * Tutor-set study minutes for a course.
     *
     * @param int $courseid The course.
     * @return int[] Minutes keyed by cmid.
     */
    public function get(int $courseid): array {
        global $DB;

        $times = [];
        foreach ($DB->get_records('block_studyplan_times', ['courseid' => $courseid], 'id ASC') as $row) {
            $times[(int) $row->cmid] = (int) $row->minutes;
        }
        return $times;
    }

    /**
     * Set or clear study minutes for activities.
     *
     * @param int $courseid The course.
     * @param array $values Minutes keyed by cmid; null removes the override so the default applies.
     * @param int $usermodified The tutor making the change.
     */
    public function set(int $courseid, array $values, int $usermodified): void {
        global $DB;

        $now = \core\di::get(\core\clock::class)->time();
        $transaction = $DB->start_delegated_transaction();
        foreach ($values as $cmid => $minutes) {
            $existing = $DB->get_record('block_studyplan_times', ['cmid' => $cmid]);
            if ($minutes === null) {
                if ($existing) {
                    $DB->delete_records('block_studyplan_times', ['id' => $existing->id]);
                }
            } else if ($existing) {
                $existing->courseid = $courseid;
                $existing->minutes = (int) $minutes;
                $existing->usermodified = $usermodified;
                $existing->timemodified = $now;
                $DB->update_record('block_studyplan_times', $existing);
            } else {
                $DB->insert_record('block_studyplan_times', (object) [
                    'courseid' => $courseid,
                    'cmid' => (int) $cmid,
                    'minutes' => (int) $minutes,
                    'usermodified' => $usermodified,
                    'timemodified' => $now,
                ]);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Set the same study minutes for every activity of one type in a course.
     *
     * @param int $courseid The course.
     * @param string $modname Module type, e.g. "page".
     * @param int $minutes Minutes to set.
     * @param int $usermodified The tutor making the change.
     * @return int How many activities were updated.
     */
    public function set_for_type(int $courseid, string $modname, int $minutes, int $usermodified): int {
        $values = [];
        foreach (get_fast_modinfo($courseid)->get_instances_of($modname) as $cm) {
            $values[(int) $cm->id] = $minutes;
        }
        $this->set($courseid, $values, $usermodified);
        return count($values);
    }
}
