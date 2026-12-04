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
 * Stores each learner's study plan and its scheduled activities.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_repository {
    /**
     * A learner's plan for a course.
     *
     * @param int $userid The learner.
     * @param int $courseid The course.
     * @return \stdClass|null The plan row, or null if they have none.
     */
    public function get(int $userid, int $courseid): ?\stdClass {
        global $DB;

        $plan = $DB->get_record('block_studyplan_plan', ['userid' => $userid, 'courseid' => $courseid]);
        return $plan ?: null;
    }

    /**
     * Create or update a plan and replace all its items, in one transaction.
     *
     * Items are inserted in the iteration order of $weeks, so callers should pass course order.
     * The weekly reminder fields belong to the learner's reminder choice, not to the plan's schedule:
     * updating an existing plan never touches them.
     *
     * @param int $userid The learner.
     * @param int $courseid The course.
     * @param int|null $examdate Optional exam date.
     * @param int $minutesperweek Planned study minutes per week.
     * @param int $startdate Start of week 1.
     * @param int[] $weeks Planned week number keyed by cmid.
     * @param int[] $minutes Minutes snapshot keyed by cmid.
     * @param bool $remindweekly Whether to send a weekly reminder. Only used when the plan is created.
     * @return int The plan id.
     */
    public function save(
        int $userid,
        int $courseid,
        ?int $examdate,
        int $minutesperweek,
        int $startdate,
        array $weeks,
        array $minutes,
        bool $remindweekly = false
    ): int {
        global $DB;

        $now = \core\di::get(\core\clock::class)->time();
        $transaction = $DB->start_delegated_transaction();

        $plan = $this->get($userid, $courseid);
        if ($plan) {
            $planid = (int) $plan->id;
            $DB->update_record('block_studyplan_plan', (object) [
                'id' => $planid,
                'examdate' => $examdate,
                'minutesperweek' => $minutesperweek,
                'startdate' => $startdate,
                'timemodified' => $now,
            ]);
            $DB->delete_records('block_studyplan_item', ['planid' => $planid]);
        } else {
            $planid = (int) $DB->insert_record('block_studyplan_plan', (object) [
                'userid' => $userid,
                'courseid' => $courseid,
                'examdate' => $examdate,
                'minutesperweek' => $minutesperweek,
                'startdate' => $startdate,
                'remindweekly' => (int) $remindweekly,
                'lastreminded' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }

        $items = [];
        foreach ($weeks as $cmid => $week) {
            $items[] = (object) [
                'planid' => $planid,
                'cmid' => (int) $cmid,
                'week' => (int) $week,
                'minutes' => (int) ($minutes[$cmid] ?? 0),
            ];
        }
        if ($items) {
            $DB->insert_records('block_studyplan_item', $items);
        }

        $transaction->allow_commit();
        return $planid;
    }

    /**
     * Turn a learner's weekly reminder on or off, leaving the plan itself as it is.
     *
     * @param int $userid The learner.
     * @param int $courseid The course.
     * @param bool $on Whether they want the reminder.
     */
    public function set_reminder(int $userid, int $courseid, bool $on): void {
        global $DB;

        $DB->set_field('block_studyplan_plan', 'remindweekly', (int) $on, ['userid' => $userid, 'courseid' => $courseid]);
    }

    /**
     * Record that a plan's weekly reminder has been sent.
     *
     * @param int $planid The plan.
     * @param int $time When it was sent.
     */
    public function mark_reminded(int $planid, int $time): void {
        global $DB;

        $DB->set_field('block_studyplan_plan', 'lastreminded', $time, ['id' => $planid]);
    }

    /**
     * The scheduled items of a plan, in plan order.
     *
     * @param int $planid The plan.
     * @return array[] ['week' => int, 'minutes' => int] keyed by cmid, ordered by week then insertion.
     */
    public function get_items(int $planid): array {
        global $DB;

        $items = [];
        $rows = $DB->get_records('block_studyplan_item', ['planid' => $planid], 'week ASC, id ASC');
        foreach ($rows as $row) {
            $items[(int) $row->cmid] = ['week' => (int) $row->week, 'minutes' => (int) $row->minutes];
        }
        return $items;
    }

    /**
     * Delete every plan in a course, with its items.
     *
     * @param int $courseid The course.
     */
    public function delete_for_course(int $courseid): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records_select(
            'block_studyplan_item',
            'planid IN (SELECT id FROM {block_studyplan_plan} WHERE courseid = :courseid)',
            ['courseid' => $courseid]
        );
        $DB->delete_records('block_studyplan_plan', ['courseid' => $courseid]);
        $transaction->allow_commit();
    }

    /**
     * Take an activity out of every plan that schedules it. The plans themselves stay.
     *
     * @param int $cmid The course module.
     */
    public function delete_items_for_cm(int $cmid): void {
        global $DB;

        $DB->delete_records('block_studyplan_item', ['cmid' => $cmid]);
    }

    /**
     * Every learner's plan in a course.
     *
     * @param int $courseid The course.
     * @return \stdClass[] Plan rows keyed by userid.
     */
    public function get_for_course(int $courseid): array {
        global $DB;

        $plans = [];
        foreach ($DB->get_records('block_studyplan_plan', ['courseid' => $courseid], 'id ASC') as $plan) {
            $plans[(int) $plan->userid] = $plan;
        }
        return $plans;
    }
}
