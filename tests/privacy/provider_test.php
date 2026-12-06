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

namespace block_studyplan\privacy;

use block_studyplan\local\plan_repository;
use block_studyplan\local\times_repository;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests for the Study Plan privacy provider.
 *
 * @covers \block_studyplan\privacy\provider
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass First course. */
    private \stdClass $course1;
    /** @var \stdClass Second course. */
    private \stdClass $course2;
    /** @var \stdClass[] Pages keyed 'c1a', 'c1b', 'c2a'. */
    private array $pages = [];
    /** @var \stdClass First learner. */
    private \stdClass $learner1;
    /** @var \stdClass Second learner. */
    private \stdClass $learner2;
    /** @var \stdClass Tutor who sets times in course 1. */
    private \stdClass $tutor;
    /** @var \stdClass Second tutor who sets times in course 2. */
    private \stdClass $tutor2;

    /**
     * Two courses, three pages, two learners with plans, two tutors with study times (one per course).
     */
    private function setup_data(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->course1 = $generator->create_course();
        $this->course2 = $generator->create_course();
        $this->pages['c1a'] = $generator->create_module('page', ['course' => $this->course1->id, 'name' => 'Page one']);
        $this->pages['c1b'] = $generator->create_module('page', ['course' => $this->course1->id, 'name' => 'Page two']);
        $this->pages['c2a'] = $generator->create_module('page', ['course' => $this->course2->id, 'name' => 'Other course page']);

        $this->learner1 = $generator->create_user();
        $this->learner2 = $generator->create_user();
        $this->tutor = $generator->create_user();
        $this->tutor2 = $generator->create_user();

        $plans = new plan_repository();
        // Learner 1 has a plan in both courses; learner 2 only in course 1.
        $plans->save(
            $this->learner1->id,
            $this->course1->id,
            1900000000,
            300,
            1800000000,
            [$this->pages['c1a']->cmid => 1, $this->pages['c1b']->cmid => 2],
            [$this->pages['c1a']->cmid => 20, $this->pages['c1b']->cmid => 25]
        );
        $plans->save(
            $this->learner1->id,
            $this->course2->id,
            null,
            150,
            1800000000,
            [$this->pages['c2a']->cmid => 1],
            [$this->pages['c2a']->cmid => 15]
        );
        $plans->save(
            $this->learner2->id,
            $this->course1->id,
            null,
            600,
            1800000000,
            [$this->pages['c1a']->cmid => 1],
            [$this->pages['c1a']->cmid => 20]
        );

        // One tutor sets times in each course.
        $times = new times_repository();
        $times->set(
            $this->course1->id,
            [$this->pages['c1a']->cmid => 40, $this->pages['c1b']->cmid => 10],
            $this->tutor->id
        );
        $times->set($this->course2->id, [$this->pages['c2a']->cmid => 50], $this->tutor2->id);
    }

    /**
     * Whether a learner still has a plan.
     *
     * @param int $userid The learner.
     * @param int|null $courseid Limit to one course.
     * @return bool
     */
    private function has_plan(int $userid, ?int $courseid = null): bool {
        global $DB;
        return $DB->record_exists('block_studyplan_plan', ['userid' => $userid] + ($courseid ? ['courseid' => $courseid] : []));
    }

    /**
     * How many study time rows carry a user's id.
     *
     * @param int $userid The tutor (0 counts anonymised rows).
     * @param int|null $courseid Limit to one course.
     * @return int
     */
    private function count_times(int $userid, ?int $courseid = null): int {
        global $DB;
        return $DB->count_records(
            'block_studyplan_times',
            ['usermodified' => $userid] + ($courseid ? ['courseid' => $courseid] : [])
        );
    }

    /**
     * The tutor-set minutes for course 1, keyed by cmid.
     *
     * @return int[]
     */
    private function course1_times(): array {
        return (new times_repository())->get($this->course1->id);
    }

    /**
     * The metadata describes all three tables.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('block_studyplan'));
        $items = $collection->get_collection();

        $this->assertCount(3, $items);
        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing(
            ['block_studyplan_plan', 'block_studyplan_item', 'block_studyplan_times'],
            $names
        );
        foreach ($items as $item) {
            $this->assertNotEmpty($item->get_privacy_fields());
        }
        $byname = array_combine($names, $items);
        $this->assertArrayHasKey('userid', $byname['block_studyplan_plan']->get_privacy_fields());
        $this->assertArrayHasKey('examdate', $byname['block_studyplan_plan']->get_privacy_fields());
        $this->assertArrayHasKey('remindweekly', $byname['block_studyplan_plan']->get_privacy_fields());
        $this->assertArrayHasKey('lastreminded', $byname['block_studyplan_plan']->get_privacy_fields());
        $this->assertArrayHasKey('usermodified', $byname['block_studyplan_times']->get_privacy_fields());
    }

    /**
     * Learners and tutors are found in the courses where they have data.
     */
    public function test_get_contexts_for_userid(): void {
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);
        $ctx2 = \context_course::instance($this->course2->id);

        $contextids = provider::get_contexts_for_userid($this->learner1->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$ctx1->id, $ctx2->id], array_map('intval', $contextids));

        $contextids = provider::get_contexts_for_userid($this->learner2->id)->get_contextids();
        $this->assertEquals([$ctx1->id], array_map('intval', $contextids));

        $contextids = provider::get_contexts_for_userid($this->tutor->id)->get_contextids();
        $this->assertEquals([$ctx1->id], array_map('intval', $contextids));

        $contextids = provider::get_contexts_for_userid($this->tutor2->id)->get_contextids();
        $this->assertEquals([$ctx2->id], array_map('intval', $contextids));

        $other = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($other->id)->get_contextids());
    }

    /**
     * A learner's plan and a tutor's study times are exported per course.
     */
    public function test_export_user_data(): void {
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);
        $ctx2 = \context_course::instance($this->course2->id);
        $base = [get_string('pluginname', 'block_studyplan')];
        $timesubcontext = [...$base, get_string('privacy:studytimes', 'block_studyplan')];

        // Learner 1: plans in both courses, no study times.
        $this->export_context_data_for_user($this->learner1->id, $ctx1, 'block_studyplan');
        $data = writer::with_context($ctx1)->get_data($base);
        $this->assertEquals(transform::date(1900000000), $data->examdate);
        $this->assertEquals(5, $data->hoursperweek);
        $this->assertEquals(transform::datetime(1800000000), $data->startdate);
        $this->assertNotEmpty($data->timecreated);
        $this->assertNotEmpty($data->timemodified);
        $this->assertCount(2, $data->items);
        $this->assertEquals('Page one', $data->items[0]['activity']);
        $this->assertEquals(1, $data->items[0]['week']);
        $this->assertEquals(20, $data->items[0]['minutes']);
        $this->assertEquals('Page two', $data->items[1]['activity']);
        $this->assertEquals(2, $data->items[1]['week']);
        $this->assertEquals(25, $data->items[1]['minutes']);
        $this->assertEmpty(writer::with_context($ctx1)->get_data($timesubcontext));

        $this->export_context_data_for_user($this->learner1->id, $ctx2, 'block_studyplan');
        $data = writer::with_context($ctx2)->get_data($base);
        $this->assertEquals(2.5, $data->hoursperweek);
        $this->assertNull($data->examdate);
        $this->assertEquals('Other course page', $data->items[0]['activity']);

        // The tutor has study times and no plan.
        writer::reset();
        $this->export_context_data_for_user($this->tutor->id, $ctx1, 'block_studyplan');
        $writer = writer::with_context($ctx1);
        $this->assertEmpty($writer->get_data($base));
        $times = $writer->get_data($timesubcontext);
        $this->assertCount(2, $times->times);
        $this->assertEquals('Page one', $times->times[0]['activity']);
        $this->assertEquals(40, $times->times[0]['minutes']);
        $this->assertEquals('Page two', $times->times[1]['activity']);
        $this->assertEquals(10, $times->times[1]['minutes']);
    }

    /**
     * The weekly reminder choice and when it was last sent are part of the export.
     */
    public function test_export_user_data_includes_the_weekly_reminder(): void {
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);
        $plans = new plan_repository();
        $plans->set_reminder($this->learner1->id, $this->course1->id, true);
        $plans->mark_reminded((int) $plans->get($this->learner1->id, $this->course1->id)->id, 1800000000);
        $base = [get_string('pluginname', 'block_studyplan')];

        $this->export_context_data_for_user($this->learner1->id, $ctx1, 'block_studyplan');
        $data = writer::with_context($ctx1)->get_data($base);
        $this->assertEquals(transform::yesno(true), $data->remindweekly);
        $this->assertEquals(transform::datetime(1800000000), $data->lastreminded);

        writer::reset();
        $this->export_context_data_for_user($this->learner2->id, $ctx1, 'block_studyplan');
        $data = writer::with_context($ctx1)->get_data($base);
        $this->assertEquals(transform::yesno(false), $data->remindweekly);
        $this->assertNull($data->lastreminded);
    }

    /**
     * A deleted activity is exported by its id instead of its name.
     */
    public function test_export_user_data_deleted_activity(): void {
        global $DB;
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);
        // Remove the module row directly: the delete API differs between Moodle versions.
        $DB->delete_records('course_modules', ['id' => $this->pages['c1b']->cmid]);
        rebuild_course_cache($this->course1->id, true);

        $this->export_context_data_for_user($this->learner1->id, $ctx1, 'block_studyplan');

        $data = writer::with_context($ctx1)->get_data([get_string('pluginname', 'block_studyplan')]);
        $this->assertEquals('Page one', $data->items[0]['activity']);
        $this->assertEquals(
            get_string('privacy:unknownactivity', 'block_studyplan', $this->pages['c1b']->cmid),
            $data->items[1]['activity']
        );
    }

    /**
     * Deleting a whole course context removes its plans and anonymises its study times.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);

        // Other context levels are ignored.
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertEquals(3, $DB->count_records('block_studyplan_plan'));

        provider::delete_data_for_all_users_in_context($ctx1);

        $this->assertEquals(1, $DB->count_records('block_studyplan_plan'));
        $this->assertTrue($this->has_plan($this->learner1->id, $this->course2->id));
        $this->assertEquals(1, $DB->count_records('block_studyplan_item'));
        // The tutor's minutes are course content, so they stay without the tutor's id.
        $this->assertEquals(2, $this->count_times(0, $this->course1->id));
        $this->assertEquals(0, $this->count_times($this->tutor->id));
        $this->assertEquals([$this->pages['c1a']->cmid => 40, $this->pages['c1b']->cmid => 10], $this->course1_times());
        // Course 2's study times still carry their tutor.
        $this->assertEquals(1, $this->count_times($this->tutor2->id, $this->course2->id));
        $this->assertEquals(1, $DB->count_records('block_studyplan_times', ['courseid' => $this->course2->id]));
    }

    /**
     * Deleting one user's data keeps everyone else's.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);
        $ctx2 = \context_course::instance($this->course2->id);

        // Learner 1, only course 1 approved.
        provider::delete_data_for_user(new approved_contextlist($this->learner1, 'block_studyplan', [$ctx1->id]));

        $this->assertFalse($this->has_plan($this->learner1->id, $this->course1->id));
        $this->assertTrue($this->has_plan($this->learner1->id, $this->course2->id));
        $this->assertTrue($this->has_plan($this->learner2->id));
        // Learner 2's item and learner 1's course 2 item remain.
        $this->assertEquals(2, $DB->count_records('block_studyplan_item'));

        // Deleting a learner leaves every tutor's rows alone.
        $this->assertEquals(2, $this->count_times($this->tutor->id, $this->course1->id));
        $this->assertEquals(1, $this->count_times($this->tutor2->id, $this->course2->id));
        $this->assertEquals(0, $this->count_times(0));

        // A tutor approved for a course where they set nothing changes nothing there or elsewhere.
        provider::delete_data_for_user(new approved_contextlist($this->tutor2, 'block_studyplan', [$ctx1->id]));
        $this->assertEquals(1, $this->count_times($this->tutor2->id, $this->course2->id));
        $this->assertEquals(2, $this->count_times($this->tutor->id, $this->course1->id));
        $this->assertEquals(0, $this->count_times(0));

        // The tutor in course 1 only loses their own id, and course 2's rows keep theirs.
        provider::delete_data_for_user(new approved_contextlist($this->tutor, 'block_studyplan', [$ctx1->id, $ctx2->id]));
        $this->assertEquals(0, $this->count_times($this->tutor->id));
        $this->assertEquals(2, $this->count_times(0, $this->course1->id));
        $this->assertEquals(1, $this->count_times($this->tutor2->id, $this->course2->id));
        $this->assertEquals(3, $DB->count_records('block_studyplan_times'));
        $this->assertEquals([$this->pages['c1a']->cmid => 40, $this->pages['c1b']->cmid => 10], $this->course1_times());
        // Plans are untouched by tutor deletes: learner 1's course 1 plan went earlier, the other two remain.
        $this->assertEquals(2, $DB->count_records('block_studyplan_plan'));
    }

    /**
     * Everyone with data in a course context is listed.
     */
    public function test_get_users_in_context(): void {
        global $DB;
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);
        $ctx2 = \context_course::instance($this->course2->id);

        $userlist = new userlist($ctx1, 'block_studyplan');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [$this->learner1->id, $this->learner2->id, $this->tutor->id],
            array_map('intval', $userlist->get_userids())
        );

        $userlist = new userlist($ctx2, 'block_studyplan');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [$this->learner1->id, $this->tutor2->id],
            array_map('intval', $userlist->get_userids())
        );

        // Once the study times are anonymised, their tutor is no longer listed.
        $DB->set_field('block_studyplan_times', 'usermodified', 0);
        $userlist = new userlist($ctx1, 'block_studyplan');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [$this->learner1->id, $this->learner2->id],
            array_map('intval', $userlist->get_userids())
        );

        // Non course contexts are ignored.
        $userlist = new userlist(\context_system::instance(), 'block_studyplan');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }

    /**
     * Only the approved users are deleted from a course.
     */
    public function test_delete_data_for_users(): void {
        global $DB;
        $this->setup_data();
        $ctx1 = \context_course::instance($this->course1->id);

        // Tutor 2 has nothing in course 1, so approving them there must not touch their course 2 row,
        // and the unapproved tutor keeps their own rows in course 1.
        $approved = [$this->learner1->id, $this->tutor2->id];
        provider::delete_data_for_users(new approved_userlist($ctx1, 'block_studyplan', $approved));

        // Learner 1 loses course 1 only; learner 2 stays.
        $this->assertFalse($this->has_plan($this->learner1->id, $this->course1->id));
        $this->assertTrue($this->has_plan($this->learner1->id, $this->course2->id));
        $this->assertTrue($this->has_plan($this->learner2->id, $this->course1->id));
        $this->assertEquals(2, $DB->count_records('block_studyplan_item'));
        $this->assertEquals(2, $this->count_times($this->tutor->id, $this->course1->id));
        $this->assertEquals(1, $this->count_times($this->tutor2->id, $this->course2->id));
        $this->assertEquals(0, $this->count_times(0));

        // Now the course 1 tutor is approved: only their own rows are anonymised.
        provider::delete_data_for_users(new approved_userlist($ctx1, 'block_studyplan', [$this->tutor->id]));
        $this->assertEquals(0, $this->count_times($this->tutor->id));
        $this->assertEquals(2, $this->count_times(0, $this->course1->id));
        $this->assertEquals(1, $this->count_times($this->tutor2->id, $this->course2->id));
        $this->assertEquals(3, $DB->count_records('block_studyplan_times'));

        // An empty list is a no-op.
        provider::delete_data_for_users(new approved_userlist($ctx1, 'block_studyplan', []));
        $this->assertEquals(2, $DB->count_records('block_studyplan_plan'));
    }
}
