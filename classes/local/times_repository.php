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
    /** @var int Most study minutes a tutor can set for one activity. */
    public const MAX_MINUTES = 600;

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
     * Everything is checked before anything is written, so a bad value saves nothing.
     *
     * @param int $courseid The course.
     * @param array $values Minutes (0 to MAX_MINUTES) keyed by cmid; null removes the override so the default applies.
     * @param int $usermodified The tutor making the change.
     * @throws \coding_exception For minutes out of range, or an activity that has a time saved in another course.
     */
    public function set(int $courseid, array $values, int $usermodified): void {
        global $DB;

        if (!$values) {
            return;
        }
        foreach ($values as $minutes) {
            if ($minutes !== null && ((int) $minutes < 0 || (int) $minutes > self::MAX_MINUTES)) {
                throw new \coding_exception('Study minutes must be from 0 to ' . self::MAX_MINUTES);
            }
        }
        $existing = [];
        foreach ($DB->get_records_list('block_studyplan_times', 'cmid', array_keys($values)) as $row) {
            if ((int) $row->courseid !== $courseid) {
                throw new \coding_exception("Activity {$row->cmid} belongs to another course");
            }
            $existing[(int) $row->cmid] = $row;
        }

        $now = \core\di::get(\core\clock::class)->time();
        $transaction = $DB->start_delegated_transaction();
        foreach ($values as $cmid => $minutes) {
            $row = $existing[$cmid] ?? null;
            if ($minutes === null) {
                if ($row) {
                    $DB->delete_records('block_studyplan_times', ['id' => $row->id]);
                }
            } else if ($row) {
                $row->minutes = (int) $minutes;
                $row->usermodified = $usermodified;
                $row->timemodified = $now;
                $DB->update_record('block_studyplan_times', $row);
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
     * Delete every study time set in a course.
     *
     * @param int $courseid The course.
     */
    public function delete_for_course(int $courseid): void {
        global $DB;

        $DB->delete_records('block_studyplan_times', ['courseid' => $courseid]);
    }

    /**
     * Delete the study time set for one activity.
     *
     * @param int $cmid The course module.
     */
    public function delete_for_cm(int $cmid): void {
        global $DB;

        $DB->delete_records('block_studyplan_times', ['cmid' => $cmid]);
    }

    /**
     * Set the same study minutes for every tracked activity of one type in a course.
     *
     * Only activities a tutor can set times for (see {@see activity_source::trackable()}) are touched;
     * values already set for them are replaced.
     *
     * @param int $courseid The course.
     * @param string $modname Module type, e.g. "page".
     * @param int $minutes Minutes to set.
     * @param int $usermodified The tutor making the change.
     * @return int How many activities were updated.
     */
    public function set_for_type(int $courseid, string $modname, int $minutes, int $usermodified): int {
        $values = [];
        foreach (activity_source::trackable(get_course($courseid)) as $activity) {
            if ($activity->modname === $modname) {
                $values[$activity->cmid] = $minutes;
            }
        }
        $this->set($courseid, $values, $usermodified);
        return count($values);
    }
}
