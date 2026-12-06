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

#[\PHPUnit\Framework\Attributes\CoversClass(renderer::class)]
/**
 * Tests for the study plan renderer helpers.
 *
 * @covers \block_studyplan\output\renderer
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class renderer_test extends \advanced_testcase {
    /**
     * Minutes read as hours and minutes.
     *
     * Plain loop rather than a data provider so the test runs the same on PHPUnit 9 (Moodle 4.5) and 11 (Moodle 5.x).
     */
    public function test_format_minutes(): void {
        $expected = [
            0 => '0m',
            45 => '45m',
            60 => '1h',
            90 => '1h 30m',
            300 => '5h',
            390 => '6h 30m',
        ];
        foreach ($expected as $minutes => $text) {
            $this->assertSame($text, renderer::format_minutes($minutes), "{$minutes} minutes");
        }
    }
}
