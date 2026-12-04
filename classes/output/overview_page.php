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

/**
 * Everything the class overview template needs: the filter links and one table row per learner.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview_page implements \renderable, \templatable {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var array[] Rows from overview::rows(). */
    private array $rows;

    /** @var string The filter in use. */
    private string $filter;

    /** @var \moodle_url This page, with the current group; the filter links change only the filter. */
    private \moodle_url $url;

    /** @var int How many learners in the tutor's groups are behind, whatever the filter. */
    private int $behindcount;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param array[] $rows Rows from overview::rows().
     * @param string $filter The filter in use: all, behind or noplan.
     * @param \moodle_url $url The page's URL, including the current group.
     * @param int $behindcount How many learners in the tutor's groups are behind, for the message link.
     */
    public function __construct(\stdClass $course, array $rows, string $filter, \moodle_url $url, int $behindcount = 0) {
        $this->course = $course;
        $this->rows = $rows;
        $this->filter = $filter;
        $this->url = $url;
        $this->behindcount = $behindcount;
    }

    /**
     * Export the page for its mustache template.
     *
     * @param \renderer_base $output The renderer.
     * @return \stdClass
     */
    public function export_for_template(\renderer_base $output): \stdClass {
        global $CFG;

        $context = \context_course::instance($this->course->id);
        $dateformat = get_string('strftimedate', 'langconfig');

        $data = new \stdClass();
        $data->filters = [];
        foreach (['all', 'behind', 'noplan'] as $filter) {
            $data->filters[] = (object) [
                'label' => get_string('overview_filter_' . $filter, 'block_studyplan'),
                'url' => (new \moodle_url($this->url, ['filter' => $filter]))->out(false),
                'current' => $filter === $this->filter,
            ];
        }

        $data->hasmessaging = !empty($CFG->messaging);
        // Only worth offering when someone is behind and the tutor is allowed to message them.
        $data->hasmessagelink = $this->behindcount > 0
            && $data->hasmessaging
            && has_capability('moodle/site:sendmessage', \context_system::instance());
        if ($data->hasmessagelink) {
            $messageparams = ['courseid' => $this->course->id] + $this->url->params();
            unset($messageparams['filter']);
            $data->messagelinkurl = (new \moodle_url('/blocks/studyplan/message.php', $messageparams))->out(false);
            $data->messagelinklabel = get_string('messagebehind', 'block_studyplan', $this->behindcount);
        }
        $data->rows = [];
        foreach ($this->rows as $row) {
            $exporter = new summary_exporter($row['summary'], $context, true);
            $data->rows[] = (object) [
                'fullname' => $row['fullname'],
                'profileurl' => $row['profileurl'],
                'hasplan' => $row['hasplan'],
                'plan' => get_string($row['hasplan'] ? 'yes' : 'status_noplan', $row['hasplan'] ? 'moodle' : 'block_studyplan'),
                // The exam date is midnight in the learner's timezone, so show it in that timezone: the day they picked.
                'examdate' => $row['examdate'] === null
                    ? get_string('examnotbooked', 'block_studyplan')
                    : userdate($row['examdate'], $dateformat, $row['timezone']),
                'statustext' => $exporter->status_text(),
                'statusclass' => $exporter->status_class(),
                'progress' => get_string('overview_percent', 'block_studyplan', $row['percent']),
                'hascompleted' => $row['lastcompleted'] !== null,
                'lastcompleted' => $row['lastcompleted'] === null ? '' : userdate($row['lastcompleted'], $dateformat),
                'messageurl' => $row['messageurl'],
            ];
        }
        $data->hasrows = !empty($data->rows);
        return $data;
    }
}
