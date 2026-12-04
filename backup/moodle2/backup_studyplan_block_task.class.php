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
 * Backup task for the Study Plan block.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/blocks/studyplan/backup/moodle2/backup_studyplan_stepslib.php');

/**
 * Backs up the study times a tutor has set for a course.
 *
 * Learner plans are personal and are never backed up. Suggested hours live in the block configuration,
 * which Moodle backs up itself.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_studyplan_block_task extends backup_block_task {
    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
        $this->add_step(new backup_studyplan_block_structure_step('studyplan_structure', 'studyplan.xml'));
    }

    #[\Override]
    public function get_fileareas() {
        return [];
    }

    #[\Override]
    public function get_configdata_encoded_attributes() {
        return [];
    }

    #[\Override]
    public static function encode_content_links($content) {
        return $content;
    }
}
