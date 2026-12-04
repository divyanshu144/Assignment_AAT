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
 * Data generator for the Study Plan block.
 *
 * @package    block_studyplan
 * @category   test
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Data generator for the Study Plan block.
 *
 * @package    block_studyplan
 * @category   test
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_studyplan_generator extends testing_block_generator {
    /**
     * Create a study plan for a learner, as if they had made it some weeks ago.
     *
     * The plan is built from today in the normal way, then its start is moved back by weeksago whole
     * weeks. Anything planned for the weeks that have passed since is overdue, which lets tests
     * (including Behat, which cannot change the clock) have a learner who is behind.
     *
     * @param array|stdClass $record Fields: userid and courseid (required); hours (per week, default 5);
     *     weeksago (default 0); examdate (timestamp, optional).
     * @return stdClass The plan row.
     */
    public function create_plan($record): stdClass {
        global $DB;

        $record = (object) $record;
        $hours = isset($record->hours) ? (float) $record->hours : 5.0;
        $weeksago = (int) ($record->weeksago ?? 0);
        $examdate = empty($record->examdate) ? null : (int) $record->examdate;

        $course = get_course($record->courseid);
        (new \block_studyplan\local\plan_service($course))
            ->create_or_replan((int) $record->userid, $examdate, (int) round($hours * 60));

        $plan = (new \block_studyplan\local\plan_repository())->get((int) $record->userid, (int) $record->courseid);
        if ($weeksago > 0) {
            $user = \core_user::get_user((int) $record->userid, 'id, timezone', MUST_EXIST);
            $start = (new DateTimeImmutable('@' . $plan->startdate))
                ->setTimezone(\core_date::get_user_timezone_object($user))
                ->modify("-{$weeksago} weeks");
            $plan->startdate = $start->getTimestamp();
            $DB->set_field('block_studyplan_plan', 'startdate', $plan->startdate, ['id' => $plan->id]);
        }
        return $plan;
    }
}
