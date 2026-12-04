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
 * Backup structure step for the Study Plan block.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Describes the study times written to a backup.
 *
 * Times belong to the course rather than to a user, so they are included whether or not user data is.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_studyplan_block_structure_step extends backup_block_structure_step {
    #[\Override]
    protected function define_structure() {
        $studyplan = new backup_nested_element('studyplan', ['id'], null);
        $times = new backup_nested_element('times');
        $time = new backup_nested_element('time', ['id'], ['cmid', 'minutes']);

        $studyplan->add_child($times);
        $times->add_child($time);

        $studyplan->set_source_array([(object) ['id' => $this->task->get_blockid()]]);
        $time->set_source_sql(
            'SELECT id, cmid, minutes FROM {block_studyplan_times} WHERE courseid = ? ORDER BY id',
            [backup::VAR_COURSEID]
        );

        return $this->prepare_block_structure($studyplan);
    }
}
