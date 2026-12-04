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

use block_studyplan\local\messenger;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The form where a tutor writes one message to every learner who is behind.
 *
 * Custom data: recipients (string[], the names to list above the message box).
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $names = array_map('s', $this->_customdata['recipients']);
        $mform->addElement(
            'static',
            'recipients',
            get_string(count($names) === 1 ? 'messagerecipients_one' : 'messagerecipients', 'block_studyplan', count($names)),
            \html_writer::alist($names)
        );

        $mform->addElement(
            'textarea',
            'message',
            get_string('messagetext', 'block_studyplan'),
            ['rows' => 6, 'cols' => 60, 'maxlength' => messenger::MAX_LENGTH]
        );
        $mform->setType('message', PARAM_TEXT);
        $mform->addRule('message', null, 'required', null, 'client');

        $this->add_action_buttons(true, get_string('sendmessage', 'block_studyplan'));
    }

    /**
     * Check there is a message and that it is not too long.
     *
     * @param array $data The submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $text = trim((string) ($data['message'] ?? ''));
        if ($text === '') {
            $errors['message'] = get_string('messagerequired', 'block_studyplan');
        } else if (\core_text::strlen($text) > messenger::MAX_LENGTH) {
            $errors['message'] = get_string('messagetoolong', 'block_studyplan', messenger::MAX_LENGTH);
        }
        return $errors;
    }
}
