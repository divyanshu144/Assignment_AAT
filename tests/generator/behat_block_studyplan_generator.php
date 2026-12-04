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
 * Behat data generator for the Study Plan block.
 *
 * @package    block_studyplan
 * @category   test
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Behat data generator for the Study Plan block.
 *
 * Usage:
 *   Given the following "block_studyplan > plans" exist:
 *     | course | user     | hours | weeksago |
 *     | C1     | student1 | 5     | 2        |
 *
 * @package    block_studyplan
 * @category   test
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_studyplan_generator extends behat_generator_base {
    /**
     * The entities Behat can create with the generator step.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'plans' => [
                'singular' => 'plan',
                'datagenerator' => 'plan',
                'required' => ['course', 'user'],
                'switchids' => ['course' => 'courseid', 'user' => 'userid'],
            ],
        ];
    }
}
