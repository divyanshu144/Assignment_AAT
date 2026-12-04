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
 * Restore structure step for the Study Plan block.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Reads the study times from a backup so the restore task can apply them once the activities exist.
 *
 * The course's blocks are restored before its activities, so the activity ids cannot be mapped yet.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_studyplan_block_structure_step extends restore_structure_step {
    /** @var string Mapping item name the times are held under until the task applies them. */
    public const MAPPING = 'block_studyplan_time';

    #[\Override]
    protected function define_structure() {
        return [
            new restore_path_element('time', '/block/studyplan/times/time'),
        ];
    }

    /**
     * Hold one study time until the activities have been restored.
     *
     * @param array $data The time as read from the backup.
     */
    public function process_time($data) {
        $data = (object) $data;
        restore_dbops::set_backup_ids_record(
            $this->get_restoreid(),
            self::MAPPING,
            (int) $data->id,
            0,
            null,
            ['cmid' => (int) $data->cmid, 'minutes' => (int) $data->minutes]
        );
    }
}
