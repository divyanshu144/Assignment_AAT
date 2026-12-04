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
 * Creates study plans and works out how a learner is doing against them.
 *
 * Joins the pure planner, the activity source and the repositories. Nothing is stored beyond
 * the plan itself: progress is recomputed from live completion on every call.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_service {
    /** @var int How many "up next" items to offer. */
    private const UP_NEXT_LIMIT = 3;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var plan_repository Plan storage. */
    private plan_repository $plans;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course the plans belong to.
     */
    public function __construct(\stdClass $course) {
        $this->course = $course;
        $this->plans = new plan_repository();
    }

    /**
     * Build a plan from today, replacing any existing one.
     *
     * Only activities the learner has not completed are scheduled, in course order.
     *
     * @param int $userid The learner.
     * @param int|null $examdate Exam date, or null when not booked.
     * @param int $minutesperweek Study minutes per week.
     * @param bool $remindweekly Whether to send the weekly reminder. Only used when the learner has no plan yet;
     *                           a re-plan never changes the reminder choice.
     */
    public function create_or_replan(int $userid, ?int $examdate, int $minutesperweek, bool $remindweekly = false): void {
        $now = $this->now();
        $items = [];
        $minutes = [];
        foreach (activity_source::for_user($this->course, $userid) as $activity) {
            if ($activity->complete) {
                continue;
            }
            $items[] = ['cmid' => $activity->cmid, 'minutes' => $activity->minutes];
            $minutes[$activity->cmid] = $activity->minutes;
        }
        $weeks = planner::build($items, $minutesperweek, $now, $this->timezone($userid));
        $this->plans->save(
            $userid,
            (int) $this->course->id,
            $examdate,
            $minutesperweek,
            $now,
            $weeks,
            $minutes,
            $remindweekly
        );
    }

    /**
     * How a learner is doing, right now.
     *
     * @param int $userid The learner.
     * @return summary
     */
    public function summary(int $userid): summary {
        return $this->summaries([$userid])[$userid];
    }

    /**
     * How each of several learners is doing, right now.
     *
     * Gives exactly what summary() gives for each learner, but loads completion for all of them in one
     * query and the course's study times once, so the cost does not grow with learners times activities.
     *
     * @param int[] $userids The learners.
     * @return summary[] Keyed by user id.
     */
    public function summaries(array $userids): array {
        if (!$userids) {
            return [];
        }
        $completed = activity_source::completed($this->course, $userids);
        $times = activity_source::times($this->course);
        $summaries = [];
        foreach ($userids as $userid) {
            $summaries[$userid] = $this->build_summary($userid, $completed[$userid], $times);
        }
        return $summaries;
    }

    /**
     * Work out how one learner is doing.
     *
     * @param int $userid The learner.
     * @param int[] $done The learner's done activities (cmid => time), from activity_source::completed().
     * @param array $times The course's minutes inputs, from activity_source::times().
     * @return summary
     */
    private function build_summary(int $userid, array $done, array $times): summary {
        $now = $this->now();
        $tz = $this->timezone($userid);

        $activities = [];
        foreach (activity_source::for_user($this->course, $userid, $done, $times) as $activity) {
            $activities[$activity->cmid] = $activity;
        }
        $totalminutes = 0;
        $doneminutes = 0;
        $completed = [];
        foreach ($activities as $activity) {
            $totalminutes += $activity->minutes;
            if ($activity->complete) {
                $doneminutes += $activity->minutes;
                $completed[] = $activity->cmid;
            }
        }
        $remainingcount = count($activities) - count($completed);
        $percent = $totalminutes > 0 ? min(100, max(0, (int) round(100 * $doneminutes / $totalminutes))) : 0;
        $lastcompleted = activity_source::last_completed($done, array_keys($activities));

        $plan = $this->plans->get($userid, (int) $this->course->id);
        if (!$plan) {
            return new summary(
                hasactivities: (bool) $activities,
                percent: $percent,
                remaining: $remainingcount,
                lastcompleted: $lastcompleted
            );
        }

        // Plan order, minus anything that is no longer an included activity.
        $planned = [];
        foreach ($this->plans->get_items((int) $plan->id) as $cmid => $item) {
            if (isset($activities[$cmid])) {
                $planned[$cmid] = $item;
            }
        }

        $currentweek = planner::current_week((int) $plan->startdate, $now, $tz);
        $track = planner::track($planned, $completed, $currentweek);

        $catchup = [];
        $newactivities = [];
        $remaining = [];
        $remainingminutes = 0;
        foreach ($activities as $cmid => $activity) {
            if ($activity->complete) {
                continue;
            }
            $remaining[] = ['cmid' => $cmid, 'minutes' => $activity->minutes];
            $remainingminutes += $activity->minutes;
            if (!isset($planned[$cmid])) {
                $newactivities[] = $activity;
            }
        }
        foreach ($planned as $cmid => $item) {
            if (!isset($done[$cmid]) && $item['week'] < $currentweek) {
                $catchup[] = $activities[$cmid]->with_week($item['week']);
            }
        }
        $upnext = [];
        foreach (planner::up_next($planned, $completed, self::UP_NEXT_LIMIT) as $cmid) {
            $upnext[] = $activities[$cmid]->with_week($planned[$cmid]['week']);
        }

        $status = $track['status'];
        if (!$activities) {
            $status = 'ontrack';
        } else if ($status === 'complete' && $newactivities) {
            // Everything planned is done, but there is something new to pick up.
            $status = 'ontrack';
        }

        $minutesperweek = (int) $plan->minutesperweek;
        $projectedfinish = planner::projected_finish($remaining, $minutesperweek, $now, $tz);
        $examdate = $plan->examdate === null ? null : (int) $plan->examdate;
        [$examstate, $examweeksleft, $requiredminutes] = $this->exam(
            $examdate,
            $remainingminutes,
            $projectedfinish,
            $now,
            $tz
        );

        return new summary(
            hasplan: true,
            hasactivities: (bool) $activities,
            status: $status,
            percent: $percent,
            remaining: $remainingcount,
            behindcount: $track['behindcount'],
            behindminutes: $track['behindminutes'],
            aheadcount: $track['aheadcount'],
            currentweek: $currentweek,
            thisweekminutes: $track['thisweekminutes'],
            examdate: $examdate,
            examstate: $examstate,
            examweeksleft: $examweeksleft,
            projectedfinish: $projectedfinish,
            requiredminutes: $requiredminutes,
            minutesperweek: $minutesperweek,
            startdate: (int) $plan->startdate,
            weeks: $this->weeks($planned, $activities, (int) $plan->startdate, $currentweek, $tz),
            upnext: $upnext,
            catchup: $catchup,
            newactivities: $newactivities,
            lastcompleted: $lastcompleted
        );
    }

    /**
     * The course's suggested hours per week, from the course's Study Plan block settings.
     *
     * @return float|null Hours, or null when the tutor has not set any.
     */
    public function suggested_hours(): ?float {
        global $DB;

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'studyplan',
            'parentcontextid' => \context_course::instance($this->course->id)->id,
        ]);
        if (!$instance || empty($instance->configdata)) {
            return null;
        }
        $config = unserialize_object(base64_decode($instance->configdata));
        $hours = isset($config->suggestedhours) ? (float) $config->suggestedhours : 0.0;
        return $hours > 0 ? $hours : null;
    }

    /**
     * Compare the exam date with how long the remaining work will take.
     *
     * @param int|null $examdate Exam date.
     * @param int $remainingminutes Minutes of work left.
     * @param int $projectedfinish Start of the week the work would finish in.
     * @param int $now Current time.
     * @param \DateTimeZone $tz The learner's timezone.
     * @return array [examstate, examweeksleft, requiredminutes]
     */
    private function exam(?int $examdate, int $remainingminutes, int $projectedfinish, int $now, \DateTimeZone $tz): array {
        if ($examdate === null) {
            return ['none', null, null];
        }
        $examweek = planner::week_start($examdate, $tz);
        $weeksleft = (int) round(($examweek - planner::week_start($now, $tz)) / WEEKSECS);

        $required = planner::required_minutes_per_week($remainingminutes, $now, $examdate, $tz);
        if ($required === null) {
            return ['passed', $weeksleft, null];
        }
        if ($projectedfinish <= $examweek) {
            return ['oncourse', $weeksleft, null];
        }
        return ['short', $weeksleft, $required];
    }

    /**
     * One entry per week from week 1 to the last planned week.
     *
     * @param array $planned Plan in order: cmid => ['week' => int, 'minutes' => int].
     * @param activity[] $activities Included activities keyed by cmid.
     * @param int $startdate Plan start date.
     * @param int $currentweek Current week number.
     * @param \DateTimeZone $tz The learner's timezone.
     * @return array
     */
    private function weeks(array $planned, array $activities, int $startdate, int $currentweek, \DateTimeZone $tz): array {
        if (!$planned) {
            return [];
        }
        $lastweek = max(array_column($planned, 'week'));
        $firststart = (new \DateTimeImmutable('@' . planner::week_start($startdate, $tz)))->setTimezone($tz);

        $weeks = [];
        for ($week = 1; $week <= $lastweek; $week++) {
            $weeks[$week] = [
                'week' => $week,
                'start' => $firststart->modify('+' . ($week - 1) . ' weeks')->getTimestamp(),
                'minutes' => 0,
                'items' => [],
                'current' => $week === $currentweek,
                'past' => $week < $currentweek,
                'donecount' => 0,
            ];
        }
        foreach ($planned as $cmid => $item) {
            $week = $item['week'];
            $weeks[$week]['minutes'] += $item['minutes'];
            $weeks[$week]['items'][] = $activities[$cmid]->with_week($week);
            if ($activities[$cmid]->complete) {
                $weeks[$week]['donecount']++;
            }
        }
        return array_values($weeks);
    }

    /**
     * The current time, from the clock so tests can freeze it.
     *
     * @return int
     */
    private function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * The timezone a learner's weeks are read in.
     *
     * @param int $userid The learner.
     * @return \DateTimeZone
     */
    private function timezone(int $userid): \DateTimeZone {
        $user = \core_user::get_user($userid, 'id, timezone', MUST_EXIST);
        return \core_date::get_user_timezone_object($user);
    }
}
