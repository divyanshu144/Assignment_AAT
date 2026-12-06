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

namespace block_studyplan\backup;

use block_studyplan\local\plan_repository;
use block_studyplan\local\plan_service;
use block_studyplan\local\times_repository;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_studyplan_block_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_studyplan_block_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_studyplan_block_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_studyplan_block_structure_step::class)]
/**
 * Tests that a course backup, restore and copy carry the tutor's study times but never learner plans.
 *
 * Course copy runs through the same backup and restore tasks, so these tests cover it too.
 *
 * @covers \backup_studyplan_block_task
 * @covers \backup_studyplan_block_structure_step
 * @covers \restore_studyplan_block_task
 * @covers \restore_studyplan_block_structure_step
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * A course with the block, two manually completed pages with study times, and a learner with a plan.
     *
     * @return array [course, [page cm ids keyed 'a'/'b'], learner]
     */
    private function make_course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $gen->create_block('studyplan', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object) ['suggestedhours' => 7.5])),
        ]);
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $cmids = [];
        foreach (['a', 'b'] as $key) {
            $page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
            $cmids[$key] = (int) $page->cmid;
        }
        (new times_repository())->set((int) $course->id, [$cmids['a'] => 25, $cmids['b'] => 40], (int) get_admin()->id);
        (new plan_service($course))->create_or_replan((int) $learner->id, null, 300);
        return [$course, $cmids, $learner];
    }

    /**
     * Back a course up and restore it into a new course.
     *
     * @param int $courseid The course to back up.
     * @param int[] $excludecmids Activities to leave out of the backup.
     * @param int $targetcourseid An existing course to import into, or 0 to restore into a new course.
     * @return int The course restored into.
     */
    private function backup_and_restore(int $courseid, array $excludecmids = [], int $targetcourseid = 0): int {
        global $USER;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        foreach ($excludecmids as $cmid) {
            $bc->get_plan()->get_setting("page_{$cmid}_included")->set_value(false);
        }
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $bc->destroy();

        $tempdir = \make_backup_temp_directory($backupid);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $tempdir);

        $newcourseid = $targetcourseid
            ?: \restore_dbops::create_new_course('Restored', 'restored', \core_course_category::get_default()->id);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            $targetcourseid ? \backup::TARGET_EXISTING_ADDING : \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int) $newcourseid;
    }

    /**
     * The restored course's pages, in the order they were created, as cm ids.
     *
     * @param int $courseid The course.
     * @return int[]
     */
    private function page_cmids(int $courseid): array {
        $cmids = array_map(fn($cm) => (int) $cm->id, array_values(get_fast_modinfo($courseid)->get_instances_of('page')));
        sort($cmids);
        return $cmids;
    }

    public function test_backup_restore_round_trip_maps_cmids(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->make_course();

        $newcourseid = $this->backup_and_restore((int) $course->id);

        $newcmids = $this->page_cmids($newcourseid);
        $this->assertCount(2, $newcmids);
        $this->assertSame([$newcmids[0] => 25, $newcmids[1] => 40], (new times_repository())->get($newcourseid));
        // The source course keeps its own times.
        $this->assertCount(2, (new times_repository())->get((int) $course->id));
    }

    public function test_import_into_a_course_that_has_the_block_brings_the_times_and_keeps_its_own(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->make_course();
        $gen = $this->getDataGenerator();
        // The target course already has the block, so core skips restoring the block itself.
        $target = $gen->create_course(['enablecompletion' => 1]);
        $gen->create_block('studyplan', ['parentcontextid' => \context_course::instance($target->id)->id]);
        $own = (int) $gen->create_module('page', ['course' => $target->id])->cmid;
        (new times_repository())->set((int) $target->id, [$own => 55], (int) get_admin()->id);

        $this->backup_and_restore((int) $course->id, [], (int) $target->id);

        $this->assertSame(1, $DB->count_records('block_instances', [
            'blockname' => 'studyplan',
            'parentcontextid' => \context_course::instance($target->id)->id,
        ]));
        $imported = array_values(array_diff($this->page_cmids((int) $target->id), [$own]));
        $this->assertCount(2, $imported);
        $this->assertSame(
            [$own => 55, $imported[0] => 25, $imported[1] => 40],
            (new times_repository())->get((int) $target->id)
        );
    }

    public function test_restored_times_are_credited_to_the_restoring_user(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $learner] = $this->make_course();
        // The source rows were last set by someone other than the user who restores.
        $DB->set_field('block_studyplan_times', 'usermodified', $learner->id, ['courseid' => $course->id]);
        $now = 1_700_000_000;
        $this->mock_clock_with_frozen($now);

        $newcourseid = $this->backup_and_restore((int) $course->id);

        $rows = $DB->get_records('block_studyplan_times', ['courseid' => $newcourseid]);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertEquals(get_admin()->id, $row->usermodified);
            $this->assertSame($now, (int) $row->timemodified);
        }
    }

    public function test_restore_drops_unmapped_activities(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $cmids] = $this->make_course();

        $newcourseid = $this->backup_and_restore((int) $course->id, [$cmids['b']]);

        $newcmids = $this->page_cmids($newcourseid);
        $this->assertCount(1, $newcmids);
        $this->assertSame([$newcmids[0] => 25], (new times_repository())->get($newcourseid));
    }

    public function test_plans_not_restored(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $learner] = $this->make_course();
        $this->assertNotNull((new plan_repository())->get((int) $learner->id, (int) $course->id));

        $newcourseid = $this->backup_and_restore((int) $course->id);

        $this->assertSame(0, $DB->count_records('block_studyplan_plan', ['courseid' => $newcourseid]));
        $this->assertSame(1, $DB->count_records('block_studyplan_plan', ['courseid' => $course->id]));
    }

    public function test_suggested_hours_carried(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->make_course();

        $newcourseid = $this->backup_and_restore((int) $course->id);

        $block = $DB->get_record('block_instances', [
            'blockname' => 'studyplan',
            'parentcontextid' => \context_course::instance($newcourseid)->id,
        ], '*', MUST_EXIST);
        $config = unserialize_object(base64_decode($block->configdata));
        $this->assertEquals(7.5, $config->suggestedhours);
    }
}
