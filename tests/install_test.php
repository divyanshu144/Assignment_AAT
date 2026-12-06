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

namespace block_studyplan;

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests that the plugin installs its tables and capabilities.
 *
 * @coversNothing
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class install_test extends \advanced_testcase {
    /**
     * The three plugin tables are created on install.
     */
    public function test_tables_exist(): void {
        global $DB;
        $this->resetAfterTest();

        $manager = $DB->get_manager();
        foreach (['block_studyplan_plan', 'block_studyplan_item', 'block_studyplan_times'] as $name) {
            $this->assertTrue($manager->table_exists($name), "Table {$name} should exist");
        }
    }

    /**
     * The four capabilities are registered.
     */
    public function test_capabilities_defined(): void {
        $this->resetAfterTest();

        foreach (['addinstance', 'plan', 'managetimes', 'viewreports'] as $cap) {
            $this->assertNotNull(
                get_capability_info("block/studyplan:{$cap}"),
                "Capability block/studyplan:{$cap} should be defined"
            );
        }
    }

    /**
     * Learners may plan, and teachers may manage times, by default.
     */
    public function test_archetype_defaults(): void {
        $this->resetAfterTest();

        $this->assertArrayHasKey('block/studyplan:plan', get_default_capabilities('student'));
        $this->assertArrayHasKey('block/studyplan:managetimes', get_default_capabilities('editingteacher'));
        $this->assertArrayNotHasKey('block/studyplan:managetimes', get_default_capabilities('student'));
    }
}
