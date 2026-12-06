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

use block_studyplan\output\summary_exporter;

/**
 * The tutor's class overview: one row per learner with how they are doing against their plan.
 *
 * Read-only. Each row is built from plan_service::summary(), so the overview, the block's counts and
 * the learner's own views always agree on who is behind.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class overview {
    /** @var string[] The filters a tutor can pick. */
    public const FILTERS = ['all', 'behind', 'noplan'];

    /**
     * The learners in a course, filtered and sorted for the tutor.
     *
     * Sorted behind first (most overdue tasks first), then learners with no plan, then everyone else,
     * each by name. Learners are the active enrolments holding block/studyplan:plan, so tutors and
     * suspended learners are left out.
     *
     * Group rules follow the signed-in tutor: in separate-groups mode without
     * moodle/site:accessallgroups they only ever see learners from their own groups. Asking for "all
     * participants" (0) then means all of their groups, and asking for a group they are not in gives
     * nobody. Otherwise the requested group is used as it is (0 meaning everyone).
     *
     * @param \stdClass $course The course.
     * @param string $filter One of self::FILTERS.
     * @param int $groupid Group to show, 0 for all participants.
     * @return array[] Rows: userid, fullname, profileurl, hasplan, examdate (int|null), status, behindcount,
     *                 percent, lastcompleted (int|null), messageurl, timezone (the learner's) and summary (the learner's summary).
     */
    public static function rows(\stdClass $course, string $filter, int $groupid): array {
        if (!in_array($filter, self::FILTERS, true)) {
            throw new \coding_exception('Unknown overview filter: ' . $filter);
        }
        $learners = self::learners($course, $groupid);
        $summaries = (new plan_service($course))->summaries(array_map('intval', array_keys($learners)));
        $rows = [];
        foreach ($learners as $learner) {
            $summary = $summaries[(int) $learner->id];
            if (
                ($filter === 'behind' && $summary->status !== 'behind')
                || ($filter === 'noplan' && $summary->hasplan)
            ) {
                continue;
            }
            $rows[] = [
                'userid' => (int) $learner->id,
                'fullname' => fullname($learner),
                'profileurl' => (new \moodle_url('/user/view.php', ['id' => $learner->id, 'course' => $course->id]))->out(false),
                'hasplan' => $summary->hasplan,
                'examdate' => $summary->examdate,
                'status' => $summary->status,
                'behindcount' => $summary->behindcount,
                'percent' => $summary->percent,
                'lastcompleted' => $summary->lastcompleted,
                'messageurl' => (new \moodle_url('/message/index.php', ['id' => $learner->id]))->out(false),
                'timezone' => \core_date::get_user_timezone($learner),
                'summary' => $summary,
            ];
        }
        usort($rows, [self::class, 'compare']);
        return $rows;
    }

    /**
     * The column headings of the download, matching the overview table.
     *
     * @return string[]
     */
    public static function export_columns(): array {
        return [
            get_string('overview_col_learner', 'block_studyplan'),
            get_string('overview_col_plan', 'block_studyplan'),
            get_string('examdate', 'block_studyplan'),
            get_string('overview_col_status', 'block_studyplan'),
            get_string('overview_col_progress', 'block_studyplan'),
            get_string('overview_col_lastcompleted', 'block_studyplan'),
        ];
    }

    /**
     * The overview as plain-text cells for a download: exactly the rows {@see self::rows()} gives.
     *
     * Status is the tutor's wording and is left empty for a learner with no plan, as on the page.
     *
     * @param \stdClass $course The course.
     * @param string $filter One of self::FILTERS.
     * @param int $groupid Group to export, 0 for all participants.
     * @return string[][] One list per learner: name, plan, exam date, status, progress, last completed.
     */
    public static function export_rows(\stdClass $course, string $filter, int $groupid): array {
        $context = \context_course::instance($course->id);
        $dateformat = get_string('strftimedate', 'langconfig');
        $export = [];
        foreach (self::rows($course, $filter, $groupid) as $row) {
            $export[] = [
                $row['fullname'],
                get_string($row['hasplan'] ? 'yes' : 'status_noplan', $row['hasplan'] ? 'moodle' : 'block_studyplan'),
                // The exam date is midnight in the learner's timezone, so show the day they picked.
                $row['examdate'] === null
                    ? get_string('examnotbooked', 'block_studyplan')
                    : userdate($row['examdate'], $dateformat, $row['timezone']),
                $row['hasplan'] ? (new summary_exporter($row['summary'], $context, true))->status_text() : '',
                get_string('overview_percent', 'block_studyplan', $row['percent']),
                $row['lastcompleted'] === null ? '' : userdate($row['lastcompleted'], $dateformat),
            ];
        }
        return $export;
    }

    /**
     * How many learners are in the tutor's view, how many of them have a plan, and how many of those are behind.
     *
     * Same learners and group rules as {@see self::rows()} with the "all" filter, but only learners who
     * have a plan are summarised: everyone else cannot be behind, so they cost nothing. Behind still
     * comes from plan_service::summary(), so the numbers always agree with the overview page.
     *
     * @param \stdClass $course The course.
     * @param int $groupid Group to count, 0 for all participants.
     * @return int[] The 'learners', 'plans' and 'behind' counts.
     */
    public static function plan_counts(\stdClass $course, int $groupid): array {
        $learners = self::learners($course, $groupid, 'u.id');
        $holders = array_intersect_key((new plan_repository())->get_for_course((int) $course->id), $learners);

        $behind = 0;
        foreach ((new plan_service($course))->summaries(array_keys($holders)) as $summary) {
            if ($summary->status === 'behind') {
                $behind++;
            }
        }
        return ['learners' => count($learners), 'plans' => count($holders), 'behind' => $behind];
    }

    /**
     * The learners the signed-in user may see: active enrolments holding block/studyplan:plan.
     *
     * Applies the group rules described on {@see self::rows()}.
     *
     * @param \stdClass $course The course.
     * @param int $groupid Group to show, 0 for all participants.
     * @param string $fields User fields to load.
     * @return \stdClass[] Users keyed by id.
     */
    private static function learners(\stdClass $course, int $groupid, string $fields = 'u.*'): array {
        $context = \context_course::instance($course->id);
        $groupids = self::allowed_groups($course, $context, $groupid);
        if ($groupids === []) {
            return [];
        }
        return get_enrolled_users($context, 'block/studyplan:plan', $groupids, $fields, null, 0, 0, true);
    }

    /**
     * The group (or groups) the signed-in user may see learners from.
     *
     * @param \stdClass $course The course.
     * @param \context_course $context The course context.
     * @param int $groupid The group asked for, 0 for all participants.
     * @return int|int[] A group id for get_enrolled_users(), or an empty array when there is nobody to show.
     */
    private static function allowed_groups(\stdClass $course, \context_course $context, int $groupid): int|array {
        global $USER;

        if (
            groups_get_course_groupmode($course) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return $groupid;
        }
        $mine = array_map('intval', array_keys(groups_get_all_groups($course->id, $USER->id, $course->defaultgroupingid)));
        if ($groupid === 0) {
            return $mine;
        }
        return in_array($groupid, $mine, true) ? $groupid : [];
    }

    /**
     * Sort order for rows: behind (most tasks first), then no plan, then the rest, each by name.
     *
     * @param array $a A row.
     * @param array $b Another row.
     * @return int
     */
    private static function compare(array $a, array $b): int {
        $rank = fn(array $row): int => $row['status'] === 'behind' ? 0 : ($row['hasplan'] ? 2 : 1);
        if ($rank($a) !== $rank($b)) {
            return $rank($a) <=> $rank($b);
        }
        if ($rank($a) === 0 && $a['behindcount'] !== $b['behindcount']) {
            return $b['behindcount'] <=> $a['behindcount'];
        }
        $names = strcmp(\core_text::strtolower($a['fullname']), \core_text::strtolower($b['fullname']));
        return $names !== 0 ? $names : $a['userid'] <=> $b['userid'];
    }
}
