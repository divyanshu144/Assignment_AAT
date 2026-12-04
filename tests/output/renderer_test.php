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
 * Tests for the study plan renderer helpers.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(renderer::class)]
final class renderer_test extends \advanced_testcase {
    /**
     * Minutes and how they should read.
     *
     * @return array
     */
    public static function minutes_provider(): array {
        return [
            'zero' => [0, '0m'],
            'under an hour' => [45, '45m'],
            'one hour' => [60, '1h'],
            'hour and a half' => [90, '1h 30m'],
            'five hours' => [300, '5h'],
            'six and a half hours' => [390, '6h 30m'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('minutes_provider')]
    public function test_format_minutes(int $minutes, string $expected): void {
        $this->assertSame($expected, renderer::format_minutes($minutes));
    }
}
