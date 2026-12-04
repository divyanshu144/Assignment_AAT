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

namespace block_studyplan\form;

use block_studyplan\local\activity;
use block_studyplan\local\times_repository;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The form where a tutor sets study minutes for each activity, grouped by course section.
 *
 * Custom data: courseid (int) and activities (activity[], in course order, as returned by
 * activity_source::trackable() ignoring tutor times so the defaults can be shown). Each activity gets a
 * text box minutes[cmid]: blank uses the default, 0 leaves the activity out of plans.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class times_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $context = \context_course::instance($this->_customdata['courseid']);

        $section = null;
        foreach ($this->_customdata['activities'] as $activity) {
            if ($activity->sectionnum !== $section) {
                $section = $activity->sectionnum;
                $mform->addElement('header', 'section' . $section, $activity->sectionname);
                $mform->setExpanded('section' . $section, true);
            }
            $name = 'minutes[' . $activity->cmid . ']';
            $label = get_string('timeslabel', 'block_studyplan', [
                'name' => format_string($activity->name, true, ['context' => $context]),
                'type' => $activity->modfullname,
                'minutes' => $activity->minutes,
            ]);
            $mform->addElement(
                'text',
                $name,
                $label,
                ['size' => 4, 'inputmode' => 'numeric', 'placeholder' => (string) $activity->minutes]
            );
            // Raw text, so a blank box stays blank (default) and is not turned into 0 (leave out).
            $mform->setType($name, PARAM_RAW_TRIMMED);
        }

        $this->add_action_buttons(false, get_string('savechanges'));
    }

    /**
     * Check every minutes box is blank or a whole number from 0 to the maximum.
     *
     * @param array $data The submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach ((array) ($data['minutes'] ?? []) as $cmid => $value) {
            if (self::parse_minutes($value) === false) {
                $errors["minutes[$cmid]"] = get_string('invalidminutes', 'block_studyplan', times_repository::MAX_MINUTES);
            }
        }
        return $errors;
    }

    /**
     * Read what was typed in a minutes box.
     *
     * @param mixed $value The submitted text.
     * @return int|null|false Minutes, null when left blank (use the default), or false when not a
     *     whole number from 0 to the maximum.
     */
    public static function parse_minutes(mixed $value): int|null|false {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (!ctype_digit($value) || (int) $value > times_repository::MAX_MINUTES) {
            return false;
        }
        return (int) $value;
    }

    /**
     * Turn submitted boxes into values for the repository.
     *
     * Only activities in the given list are kept, so a cmid from elsewhere in a tampered request is
     * dropped. Blank becomes null (use the default); a number, including 0, is kept.
     *
     * @param array $submitted Typed text keyed by cmid.
     * @param activity[] $activities The activities the tutor can set times for.
     * @return array Minutes or null keyed by cmid, as times_repository::set() takes.
     */
    public static function to_values(array $submitted, array $activities): array {
        $values = [];
        foreach ($activities as $activity) {
            if (array_key_exists($activity->cmid, $submitted)) {
                $minutes = self::parse_minutes($submitted[$activity->cmid]);
                if ($minutes !== false) {
                    $values[$activity->cmid] = $minutes;
                }
            }
        }
        return $values;
    }
}
