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
 * The form where a tutor sets the same study minutes for every activity of one type.
 *
 * Custom data: activities (activity[], the ones a tutor can set times for).
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class type_form extends \moodleform {
    /**
     * The activity types to choose from.
     *
     * @param activity[] $activities The activities a tutor can set times for.
     * @return string[] Labels such as "Page (3)", keyed by module name, only for types in the list.
     */
    public static function type_options(array $activities): array {
        $counts = [];
        $names = [];
        foreach ($activities as $activity) {
            $counts[$activity->modname] = ($counts[$activity->modname] ?? 0) + 1;
            $names[$activity->modname] = $activity->modfullname;
        }
        $options = [];
        foreach ($counts as $modname => $count) {
            $options[$modname] = get_string('typeoption', 'block_studyplan', [
                'type' => $names[$modname],
                'count' => $count,
            ]);
        }
        return $options;
    }

    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement(
            'select',
            'modname',
            get_string('activitytype', 'block_studyplan'),
            self::type_options($this->_customdata['activities'])
        );
        $mform->addElement(
            'text',
            'minutes',
            get_string('typeminutes', 'block_studyplan'),
            ['size' => 4, 'inputmode' => 'numeric']
        );
        $mform->setType('minutes', PARAM_RAW_TRIMMED);
        $mform->addRule('minutes', null, 'required', null, 'client');

        // Shown before the button so the tutor reads it before applying; no pop-up needed.
        $mform->addElement('static', 'applywarning', '', get_string('applytoallwarning', 'block_studyplan'));
        $this->add_action_buttons(false, get_string('applytoall', 'block_studyplan'));
    }

    /**
     * Check the type is one of the course's and the minutes are a whole number from 0 to the maximum.
     *
     * @param array $data The submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $modname = (string) ($data['modname'] ?? '');
        if (!array_key_exists($modname, self::type_options($this->_customdata['activities']))) {
            $errors['modname'] = get_string('invalidtype', 'block_studyplan');
        }
        if (!is_int(times_form::parse_minutes($data['minutes'] ?? ''))) {
            $errors['minutes'] = get_string('invalidtypeminutes', 'block_studyplan', times_repository::MAX_MINUTES);
        }
        return $errors;
    }
}
