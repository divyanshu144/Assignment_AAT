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
 * Reads a course's activities, study times and completion for the study plan.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_source {
    /** @var int[] Default study minutes by module type. The one place to change them. */
    public const DEFAULT_MINUTES = [
        'scorm' => 45,
        'quiz' => 20,
        'resource' => 30,
        'page' => 20,
        'book' => 20,
        'url' => 10,
        'assign' => 60,
        'lesson' => 30,
        'h5pactivity' => 30,
    ];

    /** @var int Minutes for any module type not in the map. */
    private const FALLBACK_MINUTES = 15;

    /**
     * Default study minutes for a module type.
     *
     * @param string $modname Module type, e.g. "scorm".
     * @return int
     */
    public static function default_minutes(string $modname): int {
        return self::DEFAULT_MINUTES[$modname] ?? self::FALLBACK_MINUTES;
    }

    /**
     * Study minutes for an activity: the tutor's value, else the quiz time limit, else the default.
     *
     * @param \cm_info $cm The activity.
     * @param int[] $tutortimes Tutor-set minutes keyed by cmid.
     * @param int[] $quiztimelimits Quiz time limits in seconds keyed by quiz instance id.
     * @return int
     */
    public static function effective_minutes(\cm_info $cm, array $tutortimes, array $quiztimelimits): int {
        if (isset($tutortimes[$cm->id])) {
            return (int) $tutortimes[$cm->id];
        }
        if ($cm->modname === 'quiz') {
            $limit = (int) ($quiztimelimits[$cm->instance] ?? 0);
            if ($limit > 0) {
                return (int) ceil($limit / 60);
            }
        }
        return self::default_minutes($cm->modname);
    }

    /**
     * Activities in a plan for a learner, in course order.
     *
     * Included when available to the learner, not a label, completion tracked, and worth more than
     * zero minutes.
     *
     * @param \stdClass $course The course.
     * @param int $userid The learner.
     * @return activity[]
     */
    public static function for_user(\stdClass $course, int $userid): array {
        $modinfo = get_fast_modinfo($course, $userid);
        $completion = new \completion_info($course);
        $tutortimes = (new times_repository())->get((int) $course->id);
        $quizlimits = self::quiz_time_limits($course, $modinfo);
        $sectionnames = [];

        $activities = [];
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->uservisible || !self::is_trackable($cm, $completion)) {
                continue;
            }
            $minutes = self::effective_minutes($cm, $tutortimes, $quizlimits);
            if ($minutes <= 0) {
                continue;
            }
            $state = (int) $completion->get_data($cm, false, $userid)->completionstate;
            $complete = $state === COMPLETION_COMPLETE || $state === COMPLETION_COMPLETE_PASS;
            $activities[] = self::build($course, $cm, $minutes, $complete, $sectionnames);
        }
        return $activities;
    }

    /**
     * Activities the tutor can set study times for, in course order.
     *
     * Same rules as for_user() except nothing is per learner: visibility is the activity's own
     * setting, completion is never read, and activities with zero minutes are kept.
     *
     * @param \stdClass $course The course.
     * @param bool $usetutortimes False to ignore times tutors have set, so each activity's minutes
     *     are its default (what applies when a tutor leaves it blank).
     * @return activity[]
     */
    public static function trackable(\stdClass $course, bool $usetutortimes = true): array {
        $modinfo = get_fast_modinfo($course);
        $completion = new \completion_info($course);
        $tutortimes = $usetutortimes ? (new times_repository())->get((int) $course->id) : [];
        $quizlimits = self::quiz_time_limits($course, $modinfo);
        $sectionnames = [];

        $activities = [];
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->visible || !self::is_trackable($cm, $completion)) {
                continue;
            }
            $minutes = self::effective_minutes($cm, $tutortimes, $quizlimits);
            $activities[] = self::build($course, $cm, $minutes, false, $sectionnames);
        }
        return $activities;
    }

    /**
     * When the learner last completed any of the given activities.
     *
     * @param \stdClass $course The course.
     * @param int $userid The learner.
     * @param int[] $cmids Activities to look at.
     * @return int|null Timestamp, or null if none is complete.
     */
    public static function last_completed(\stdClass $course, int $userid, array $cmids): ?int {
        global $DB;

        if (!$cmids) {
            return null;
        }
        [$cminsql, $cmparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        [$statesql, $stateparams] = $DB->get_in_or_equal(
            [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS],
            SQL_PARAMS_NAMED,
            'state'
        );
        $sql = "SELECT MAX(cmc.timemodified)
                  FROM {course_modules_completion} cmc
                  JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                 WHERE cmc.userid = :userid
                   AND cm.course = :courseid
                   AND cmc.coursemoduleid $cminsql
                   AND cmc.completionstate $statesql";
        $latest = $DB->get_field_sql(
            $sql,
            ['userid' => $userid, 'courseid' => $course->id] + $cmparams + $stateparams
        );
        return $latest === null || $latest === false ? null : (int) $latest;
    }

    /**
     * Whether an activity could ever be in a plan, ignoring who is looking and its minutes.
     *
     * @param \cm_info $cm The activity.
     * @param \completion_info $completion Completion info for the activity's course.
     * @return bool
     */
    private static function is_trackable(\cm_info $cm, \completion_info $completion): bool {
        return $cm->modname !== 'label'
            && empty($cm->deletioninprogress)
            && $completion->is_enabled($cm) != COMPLETION_TRACKING_NONE;
    }

    /**
     * Quiz time limits for the course in one query, only when it has a quiz.
     *
     * @param \stdClass $course The course.
     * @param \course_modinfo $modinfo The course's modinfo.
     * @return int[] Time limit in seconds keyed by quiz instance id.
     */
    private static function quiz_time_limits(\stdClass $course, \course_modinfo $modinfo): array {
        global $DB;

        if (!$modinfo->get_instances_of('quiz')) {
            return [];
        }
        return $DB->get_records_menu('quiz', ['course' => $course->id], '', 'id, timelimit');
    }

    /**
     * Build an activity value object from an activity.
     *
     * @param \stdClass $course The course.
     * @param \cm_info $cm The activity.
     * @param int $minutes Effective minutes.
     * @param bool $complete Whether the learner completed it.
     * @param string[] $sectionnames Section display names already looked up, keyed by section number.
     * @return activity
     */
    private static function build(
        \stdClass $course,
        \cm_info $cm,
        int $minutes,
        bool $complete,
        array &$sectionnames
    ): activity {
        $sectionnum = (int) $cm->sectionnum;
        if (!isset($sectionnames[$sectionnum])) {
            $sectionnames[$sectionnum] = get_section_name($course, $sectionnum);
        }
        return new activity(
            (int) $cm->id,
            (string) $cm->name,
            (string) $cm->modname,
            (string) $cm->modfullname,
            $sectionnum,
            $sectionnames[$sectionnum],
            $cm->url ? $cm->url->out(false) : '',
            $minutes,
            (int) $cm->completion === COMPLETION_TRACKING_MANUAL,
            $complete,
        );
    }
}
