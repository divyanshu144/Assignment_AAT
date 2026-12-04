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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The form where a learner sets their exam date and weekly study time.
 *
 * Custom data: courseid (int), defaulthours (float, the hours shown when there is nothing saved yet),
 * haveplan (bool, whether the learner already has a plan, which changes the button label and removes the
 * weekly reminder box, as that has its own control on the plan page) and optionally
 * examdate (int, the exam date already saved, so the date picker can still show it when it is in a past year).
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_form extends \moodleform {
    /** @var float Fewest hours a week. */
    public const MIN_HOURS = 1;

    /** @var float Most hours a week. */
    public const MAX_HOURS = 40;

    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $now = \core\di::get(\core\clock::class)->time();
        $year = (int) userdate($now, '%Y');
        $savedyear = empty($this->_customdata['examdate']) ? $year : (int) userdate($this->_customdata['examdate'], '%Y');

        $mform->addElement('hidden', 'courseid', $this->_customdata['courseid']);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement(
            'date_selector',
            'examdate',
            get_string('examdate', 'block_studyplan'),
            ['startyear' => min($year, $savedyear), 'stopyear' => max($year + 3, $savedyear)]
        );
        $mform->addElement('advcheckbox', 'nodate', '', get_string('noexambooked', 'block_studyplan'));
        $mform->disabledIf('examdate', 'nodate', 'checked');

        $mform->addElement(
            'text',
            'hours',
            get_string('hoursperweek', 'block_studyplan'),
            ['size' => 4, 'inputmode' => 'decimal']
        );
        $mform->setType('hours', PARAM_LOCALISEDFLOAT);
        $mform->setDefault('hours', format_float((float) ($this->_customdata['defaulthours'] ?? 5), -1));
        $mform->addRule('hours', null, 'required', null, 'client');

        if (empty($this->_customdata['haveplan'])) {
            // Only when making a plan: afterwards the reminder has its own control, because saving this form re-plans.
            $mform->addElement('advcheckbox', 'remindweekly', '', get_string('reminderchoice', 'block_studyplan'));
        }

        $mform->addElement('static', 'settingshelp', '', get_string('settingshelp', 'block_studyplan'));
        $mform->addElement('static', 'transparency', '', get_string('transparency', 'block_studyplan'));

        $label = empty($this->_customdata['haveplan']) ? 'createplan' : 'saveplan';
        $this->add_action_buttons(false, get_string($label, 'block_studyplan'));
    }

    /**
     * Check the exam date is in the future and the hours are sensible.
     *
     * @param array $data The submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        if (empty($data['nodate'])) {
            $today = usergetmidnight(\core\di::get(\core\clock::class)->time());
            if (empty($data['examdate']) || (int) $data['examdate'] <= $today) {
                $errors['examdate'] = get_string('invalidexamdate', 'block_studyplan');
            }
        }

        // Submitted text is already turned into a number (or false) by the PARAM_LOCALISEDFLOAT cleaning.
        $hours = $data['hours'] ?? null;
        if (is_string($hours)) {
            $hours = unformat_float($hours, true);
        }
        if (
            $hours === null
            || !is_numeric($hours)
            || $hours < self::MIN_HOURS
            || $hours > self::MAX_HOURS
            || fmod($hours * 2, 1) != 0
        ) {
            $errors['hours'] = get_string('invalidhours', 'block_studyplan');
        }
        return $errors;
    }
}
