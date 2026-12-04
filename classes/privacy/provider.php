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

namespace block_studyplan\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the Study Plan block.
 *
 * Plans and items belong to the learner; the tutor id on a study time row is the tutor's data, but the
 * minutes themselves are course content and are kept (without the tutor's id) when the tutor is deleted.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data the block stores.
     *
     * @param collection $collection The collection to add to.
     * @return collection The updated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('block_studyplan_plan', [
            'userid' => 'privacy:metadata:block_studyplan_plan:userid',
            'courseid' => 'privacy:metadata:block_studyplan_plan:courseid',
            'examdate' => 'privacy:metadata:block_studyplan_plan:examdate',
            'minutesperweek' => 'privacy:metadata:block_studyplan_plan:minutesperweek',
            'startdate' => 'privacy:metadata:block_studyplan_plan:startdate',
            'remindweekly' => 'privacy:metadata:block_studyplan_plan:remindweekly',
            'lastreminded' => 'privacy:metadata:block_studyplan_plan:lastreminded',
            'timecreated' => 'privacy:metadata:block_studyplan_plan:timecreated',
            'timemodified' => 'privacy:metadata:block_studyplan_plan:timemodified',
        ], 'privacy:metadata:block_studyplan_plan');

        $collection->add_database_table('block_studyplan_item', [
            'planid' => 'privacy:metadata:block_studyplan_item:planid',
            'cmid' => 'privacy:metadata:block_studyplan_item:cmid',
            'week' => 'privacy:metadata:block_studyplan_item:week',
            'minutes' => 'privacy:metadata:block_studyplan_item:minutes',
        ], 'privacy:metadata:block_studyplan_item');

        $collection->add_database_table('block_studyplan_times', [
            'courseid' => 'privacy:metadata:block_studyplan_times:courseid',
            'cmid' => 'privacy:metadata:block_studyplan_times:cmid',
            'minutes' => 'privacy:metadata:block_studyplan_times:minutes',
            'usermodified' => 'privacy:metadata:block_studyplan_times:usermodified',
            'timemodified' => 'privacy:metadata:block_studyplan_times:timemodified',
        ], 'privacy:metadata:block_studyplan_times');

        return $collection;
    }

    /**
     * The course contexts where a user has a plan or has set study times.
     *
     * @param int $userid The user.
     * @return contextlist The contexts.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {block_studyplan_plan} p ON p.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :courselevel1 AND p.userid = :userid1
                 UNION
                SELECT ctx.id
                  FROM {context} ctx
                  JOIN {block_studyplan_times} t ON t.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :courselevel2 AND t.usermodified = :userid2";
        $contextlist->add_from_sql($sql, [
            'courselevel1' => CONTEXT_COURSE,
            'userid1' => $userid,
            'courselevel2' => CONTEXT_COURSE,
            'userid2' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Everyone with data in a course context.
     *
     * @param userlist $userlist The userlist to add to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }

        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql('userid', "SELECT userid FROM {block_studyplan_plan} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {block_studyplan_times} WHERE courseid = :courseid AND usermodified <> 0",
            $params
        );
    }

    /**
     * Export a user's plans and the study times they set.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = $contextlist->get_user()->id;
        $base = [get_string('pluginname', 'block_studyplan')];

        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            $courseid = $context->instanceid;
            $cms = get_fast_modinfo($courseid, $userid)->cms;
            $name = static fn(int $cmid): string => isset($cms[$cmid])
                ? format_string($cms[$cmid]->name, true, ['context' => $context])
                : get_string('privacy:unknownactivity', 'block_studyplan', $cmid);

            $plan = $DB->get_record('block_studyplan_plan', ['userid' => $userid, 'courseid' => $courseid]);
            if ($plan) {
                $items = [];
                $rows = $DB->get_records('block_studyplan_item', ['planid' => $plan->id], 'week ASC, id ASC');
                foreach ($rows as $row) {
                    $items[] = [
                        'activity' => $name((int) $row->cmid),
                        'week' => (int) $row->week,
                        'minutes' => (int) $row->minutes,
                    ];
                }
                writer::with_context($context)->export_data($base, (object) [
                    'examdate' => $plan->examdate === null ? null : transform::date((int) $plan->examdate),
                    'hoursperweek' => $plan->minutesperweek / 60,
                    'startdate' => transform::datetime((int) $plan->startdate),
                    'remindweekly' => transform::yesno((bool) $plan->remindweekly),
                    'lastreminded' => $plan->lastreminded ? transform::datetime((int) $plan->lastreminded) : null,
                    'timecreated' => transform::datetime((int) $plan->timecreated),
                    'timemodified' => transform::datetime((int) $plan->timemodified),
                    'items' => $items,
                ]);
            }

            $times = [];
            $rows = $DB->get_records('block_studyplan_times', ['courseid' => $courseid, 'usermodified' => $userid], 'id ASC');
            foreach ($rows as $row) {
                $times[] = [
                    'activity' => $name((int) $row->cmid),
                    'minutes' => (int) $row->minutes,
                    'timemodified' => transform::datetime((int) $row->timemodified),
                ];
            }
            if ($times) {
                writer::with_context($context)->export_data(
                    [...$base, get_string('privacy:studytimes', 'block_studyplan')],
                    (object) ['times' => $times]
                );
            }
        }
    }

    /**
     * Delete all plans in a course context and anonymise its study times.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        $courseid = $context->instanceid;

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records_select(
            'block_studyplan_item',
            "planid IN (SELECT id FROM {block_studyplan_plan} WHERE courseid = :courseid)",
            ['courseid' => $courseid]
        );
        $DB->delete_records('block_studyplan_plan', ['courseid' => $courseid]);
        $DB->set_field('block_studyplan_times', 'usermodified', 0, ['courseid' => $courseid]);
        $transaction->allow_commit();
    }

    /**
     * Delete one user's plans and anonymise the study times they set, in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_COURSE) {
                self::delete_users_in_course($context->instanceid, [$userid]);
            }
        }
    }

    /**
     * Delete several users' plans and anonymise the study times they set, in one context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        self::delete_users_in_course($context->instanceid, $userlist->get_userids());
    }

    /**
     * Delete users' plans in a course and clear their id from study times they set.
     *
     * Uses set-based SQL so many users are handled in a few queries.
     *
     * @param int $courseid The course.
     * @param int[] $userids The users.
     */
    private static function delete_users_in_course(int $courseid, array $userids): void {
        global $DB;

        if (!$userids) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'user');
        $params = ['courseid' => $courseid] + $inparams;

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records_select(
            'block_studyplan_item',
            "planid IN (SELECT id FROM {block_studyplan_plan} WHERE courseid = :courseid AND userid $insql)",
            $params
        );
        $DB->delete_records_select('block_studyplan_plan', "courseid = :courseid AND userid $insql", $params);
        $DB->set_field_select('block_studyplan_times', 'usermodified', 0, "courseid = :courseid AND usermodified $insql", $params);
        $transaction->allow_commit();
    }
}
