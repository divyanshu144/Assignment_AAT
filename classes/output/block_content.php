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

namespace block_studyplan\output;

use block_studyplan\local\summary;

/**
 * Everything the compact block template needs: the learner's summary, an invitation to make a plan,
 * or the teacher's one-line overview.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_content implements \renderable, \templatable {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var summary|null The learner's summary, or null in the teacher view. */
    private ?summary $summary;

    /** @var array|null Teacher view data (learners, plans, behind, viewreports, managetimes), or null for learners. */
    private ?array $teacher;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param summary|null $summary The learner's summary; null for the teacher view.
     * @param array|null $teacher For the teacher view: 'learners', 'plans' and 'behind' counts, and the
     *                            'viewreports' and 'managetimes' flags for the links to show.
     */
    public function __construct(\stdClass $course, ?summary $summary, ?array $teacher = null) {
        $this->course = $course;
        $this->summary = $summary;
        $this->teacher = $teacher;
    }

    /**
     * Export the block for its mustache template.
     *
     * @param \renderer_base $output The renderer.
     * @return \stdClass
     */
    public function export_for_template(\renderer_base $output): \stdClass {
        $courseid = (int) $this->course->id;
        $data = new \stdClass();
        $data->isteacher = $this->teacher !== null;
        $data->courseid = $courseid;
        $data->hasplan = $this->summary !== null && $this->summary->hasplan;
        $data->noplan = !$data->isteacher && !$data->hasplan;
        $data->planurl = (new \moodle_url('/blocks/studyplan/plan.php', ['courseid' => $courseid]))->out(false);

        if ($data->isteacher) {
            $this->export_teacher($data, $courseid);
        } else if ($data->hasplan) {
            $this->export_plan($data);
        }
        return $data;
    }

    /**
     * Add the teacher view's counts and links.
     *
     * @param \stdClass $data The template data.
     * @param int $courseid The course id.
     */
    private function export_teacher(\stdClass $data, int $courseid): void {
        $teacher = $this->teacher;
        foreach (self::class_counts_text($teacher) as $key => $value) {
            $data->$key = $value;
        }
        $data->canviewreports = !empty($teacher['viewreports']);
        $data->overviewurl = (new \moodle_url('/blocks/studyplan/overview.php', ['courseid' => $courseid]))->out(false);
        $data->canmanagetimes = !empty($teacher['managetimes']);
        $data->timesurl = (new \moodle_url('/blocks/studyplan/times.php', ['courseid' => $courseid]))->out(false);
    }

    /**
     * The tutor's one-line class summary, for the course page block and the Dashboard: "2 of 3 learners have a
     * plan · 1 is behind", or "No learners yet" (with no behind part) when there is nobody to count.
     *
     * @param array $counts The 'learners', 'plans' and 'behind' counts, from overview::plan_counts().
     * @return array The template values: plans (text), behind (text) and showbehind.
     */
    public static function class_counts_text(array $counts): array {
        $learners = (int) $counts['learners'];
        $behind = (int) $counts['behind'];
        if ($learners === 0) {
            return ['plans' => get_string('teacher_nolearners', 'block_studyplan'), 'behind' => '', 'showbehind' => false];
        }
        $a = (object) ['plans' => (int) $counts['plans'], 'learners' => $learners];
        return [
            'plans' => get_string($learners === 1 ? 'teacher_plansof_one' : 'teacher_plansof', 'block_studyplan', $a),
            'behind' => get_string($behind === 1 ? 'teacher_behind_one' : 'teacher_behind', 'block_studyplan', $behind),
            'showbehind' => true,
        ];
    }

    /**
     * Add the learner's ring, status, catch-up help, exam line, load and up-next list.
     *
     * @param \stdClass $data The template data.
     */
    private function export_plan(\stdClass $data): void {
        $summary = $this->summary;
        $exporter = new summary_exporter($summary, \context_course::instance($this->course->id));

        $data->hasactivities = $summary->hasactivities;
        $data->complete = $summary->hasactivities && $summary->status === 'complete';
        $data->percent = $summary->percent;
        $data->percenttext = $exporter->percent_text();
        $data->statustext = $exporter->status_text();
        $data->statusclass = $exporter->status_class();
        $data->examline = $this->exam_line($exporter);
        $data->thisweekload = $exporter->this_week_text();
        $data->catchuptext = $exporter->catch_up_text();
        $data->replanaction = 'replan';
        $data->actionurl = (new \moodle_url('/blocks/studyplan/plan.php'))->out(false);
        $data->sesskey = sesskey();
        $data->upnext = $exporter->items(array_slice($summary->upnext, 0, 3), 'studyplan-tick-block-');
        $data->hasupnext = !empty($data->upnext);
    }

    /**
     * The one-line exam message: weeks to go, a passed exam, or when the learner will finish at this pace.
     *
     * @param summary_exporter $exporter The shared exporter.
     * @return string
     */
    private function exam_line(summary_exporter $exporter): string {
        $summary = $this->summary;
        if ($summary->examstate === 'passed') {
            return get_string('exampassed', 'block_studyplan');
        }
        if ($summary->examdate !== null && $summary->examweeksleft !== null) {
            $weeks = $summary->examweeksleft;
            if ($weeks <= 0) {
                return get_string('examweeks_this', 'block_studyplan');
            }
            return get_string($weeks === 1 ? 'examweeks_one' : 'examweeks', 'block_studyplan', $weeks);
        }
        $finish = $exporter->finish_date();
        return $finish === '' ? '' : get_string('blockfinish', 'block_studyplan', $finish);
    }
}
