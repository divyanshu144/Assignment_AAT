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

use block_studyplan\form\settings_form;

/**
 * The Study Plan block's settings form: the suggested hours per week for this course.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_studyplan_edit_form extends block_edit_form {
    /**
     * Add the block's own settings.
     *
     * @param MoodleQuickForm $mform The form.
     */
    protected function specific_definition($mform) {
        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $mform->addElement(
            'text',
            'config_suggestedhours',
            get_string('suggestedhours', 'block_studyplan'),
            ['size' => 4, 'inputmode' => 'decimal']
        );
        $mform->setType('config_suggestedhours', PARAM_LOCALISEDFLOAT);
        $mform->addHelpButton('config_suggestedhours', 'suggestedhours', 'block_studyplan');
    }

    /**
     * Check the suggested hours, when given, are from 1 to 40 in steps of half an hour.
     *
     * @param array $data The submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $hours = $data['config_suggestedhours'] ?? null;
        if (is_string($hours)) {
            $hours = unformat_float($hours, true);
        }
        // Blank (null) is fine; false is what cleaning gives to text that is not a number.
        if (
            $hours !== null
            && (
                !is_numeric($hours)
                || $hours < settings_form::MIN_HOURS
                || $hours > settings_form::MAX_HOURS
                || fmod($hours * 2, 1) != 0
            )
        ) {
            $errors['config_suggestedhours'] = get_string('invalidsuggestedhours', 'block_studyplan');
        }
        return $errors;
    }
}
