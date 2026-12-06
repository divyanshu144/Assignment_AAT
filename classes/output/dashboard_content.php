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
 * What the Dashboard's Study Plan block shows: a list of the user's courses with their progress.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_content implements \renderable, \templatable {
    /** @var array[] The rows, from \block_studyplan\local\dashboard::rows(). */
    private array $rows;

    /** @var array[] The courses the user teaches, from \block_studyplan\local\dashboard::teaching_rows(). */
    private array $teaching;

    /**
     * Constructor.
     *
     * @param array[] $rows The rows, from \block_studyplan\local\dashboard::rows().
     * @param array[] $teaching The courses the user teaches, from \block_studyplan\local\dashboard::teaching_rows().
     */
    public function __construct(array $rows, array $teaching = []) {
        $this->rows = $rows;
        $this->teaching = $teaching;
    }

    /**
     * Export the list for its mustache template.
     *
     * @param \renderer_base $output The renderer.
     * @return \stdClass
     */
    public function export_for_template(\renderer_base $output): \stdClass {
        $data = new \stdClass();
        $data->hascourses = !empty($this->rows);
        $data->hasteaching = !empty($this->teaching);
        // A heading is only needed to tell the two lists apart.
        $data->teachingheading = $data->hascourses && $data->hasteaching;
        $data->teaching = [];
        foreach ($this->teaching as $row) {
            $data->teaching[] = [
                'name' => $row['coursename'],
                'url' => $row['url'],
            ] + block_content::class_counts_text($row);
        }
        $data->courses = [];
        foreach ($this->rows as $row) {
            $data->courses[] = [
                'name' => $row['coursename'],
                'url' => $row['url'],
                'hasplan' => $row['hasplan'],
                'percenttext' => $row['percenttext'],
                'statustext' => $row['statustext'],
                'statusclass' => $row['statusclass'],
                'hasnext' => $row['nexttext'] !== '',
                'nexttext' => get_string('dashboard_next', 'block_studyplan', $row['nexttext']),
            ];
        }
        return $data;
    }
}
