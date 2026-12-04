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
 * Renderer for the Study Plan block's pages.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /**
     * Render the full-plan page.
     *
     * @param plan_page $page The page.
     * @return string HTML.
     */
    public function render_plan_page(plan_page $page): string {
        return $this->render_from_template('block_studyplan/plan_page', $page->export_for_template($this));
    }

    /**
     * Render the class overview page.
     *
     * @param overview_page $page The page.
     * @return string HTML.
     */
    public function render_overview_page(overview_page $page): string {
        return $this->render_from_template('block_studyplan/overview_page', $page->export_for_template($this));
    }

    /**
     * Render the compact block on the course page.
     *
     * @param block_content $content The block content.
     * @return string HTML.
     */
    public function render_block_content(block_content $content): string {
        return $this->render_from_template('block_studyplan/block', $content->export_for_template($this));
    }

    /**
     * Render the list of courses on the Dashboard.
     *
     * @param dashboard_content $content The Dashboard content.
     * @return string HTML.
     */
    public function render_dashboard_content(dashboard_content $content): string {
        return $this->render_from_template('block_studyplan/dashboard', $content->export_for_template($this));
    }

    /**
     * Study minutes as people say them: "45m", "1h", "1h 30m".
     *
     * @param int $minutes Minutes.
     * @return string
     */
    public static function format_minutes(int $minutes): string {
        $hours = intdiv(max(0, $minutes), 60);
        $rest = max(0, $minutes) % 60;
        if ($hours === 0) {
            return get_string('duration_m', 'block_studyplan', $rest);
        }
        if ($rest === 0) {
            return get_string('duration_h', 'block_studyplan', $hours);
        }
        return get_string('duration_hm', 'block_studyplan', ['hours' => $hours, 'minutes' => $rest]);
    }
}
