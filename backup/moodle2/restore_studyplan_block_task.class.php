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
 * Restore task for the Study Plan block.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/blocks/studyplan/backup/moodle2/restore_studyplan_stepslib.php');

/**
 * Restores the study times a tutor has set for a course.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_studyplan_block_task extends restore_block_task {
    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
        $this->add_step(new restore_studyplan_block_structure_step('studyplan_structure', 'studyplan.xml'));
    }

    #[\Override]
    public function get_fileareas() {
        return [];
    }

    #[\Override]
    public function get_configdata_encoded_attributes() {
        return [];
    }

    /**
     * Apply the study times to the restored activities.
     *
     * Runs after every task in the plan, because the course's blocks are restored before its activities.
     * Times for activities that were not restored are skipped, as are activities that already have one. It
     * must not depend on the block itself being restored: core skips a single-instance block when the target
     * course already has one, and an import into that course must still bring the times of its new activities.
     */
    public function after_restore() {
        global $DB;

        $restoreid = $this->get_restoreid();
        $itemname = restore_studyplan_block_structure_step::MAPPING;
        $courseid = $this->get_courseid();
        $now = \core\di::get(\core\clock::class)->time();
        $stashed = $DB->get_records(
            'backup_ids_temp',
            ['backupid' => $restoreid, 'itemname' => $itemname],
            'itemid',
            'itemid'
        );
        foreach ($stashed as $item) {
            $time = restore_dbops::get_backup_ids_record($restoreid, $itemname, $item->itemid);
            $mapping = restore_dbops::get_backup_ids_record($restoreid, 'course_module', $time->info['cmid']);
            if (!$mapping || $DB->record_exists('block_studyplan_times', ['cmid' => $mapping->newitemid])) {
                continue;
            }
            $DB->insert_record('block_studyplan_times', (object) [
                'courseid' => $courseid,
                'cmid' => $mapping->newitemid,
                'minutes' => $time->info['minutes'],
                'usermodified' => $this->get_userid(),
                'timemodified' => $now,
            ]);
        }
    }

    #[\Override]
    public static function define_decode_contents() {
        return [];
    }

    #[\Override]
    public static function define_decode_rules() {
        return [];
    }
}
