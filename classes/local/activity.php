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

namespace block_studyplan\local;

/**
 * One course activity as it appears in a study plan.
 *
 * Immutable: with_week() returns a changed copy.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity {
    /**
     * Constructor.
     *
     * @param int $cmid Course module id.
     * @param string $name Activity name.
     * @param string $modname Module type, e.g. "page".
     * @param string $modfullname Module type's display name, e.g. "Page".
     * @param int $sectionnum Number of the course section it is in.
     * @param string $sectionname Display name of that section.
     * @param string $url Link to the activity, or an empty string when it has none.
     * @param int $minutes Effective study minutes.
     * @param bool $manual Whether the learner ticks it off themselves (manual completion).
     * @param bool $complete Whether the learner has completed it (complete or complete-pass).
     * @param int|null $plannedweek Planned week number, when known.
     */
    public function __construct(
        /** @var int Course module id. */
        public readonly int $cmid,
        /** @var string Activity name. */
        public readonly string $name,
        /** @var string Module type, e.g. "page". */
        public readonly string $modname,
        /** @var string Module type's display name. */
        public readonly string $modfullname,
        /** @var int Number of the course section it is in. */
        public readonly int $sectionnum,
        /** @var string Display name of that section. */
        public readonly string $sectionname,
        /** @var string Link to the activity, or empty. */
        public readonly string $url,
        /** @var int Effective study minutes. */
        public readonly int $minutes,
        /** @var bool Whether completion is ticked manually by the learner. */
        public readonly bool $manual,
        /** @var bool Whether the learner has completed it. */
        public readonly bool $complete,
        /** @var int|null Planned week number, when known. */
        public readonly ?int $plannedweek = null,
    ) {
    }

    /**
     * A copy of this activity placed in a planned week.
     *
     * @param int|null $week Week number, or null for none.
     * @return activity
     */
    public function with_week(?int $week): activity {
        return new activity(
            $this->cmid,
            $this->name,
            $this->modname,
            $this->modfullname,
            $this->sectionnum,
            $this->sectionname,
            $this->url,
            $this->minutes,
            $this->manual,
            $this->complete,
            $week,
        );
    }
}
