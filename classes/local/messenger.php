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
 * Messages the learners who are behind: who they are, and sending them the tutor's note.
 *
 * The recipients are always the overview's "behind" learners for the tutor's groups, worked out again
 * when sending, so the page a tutor looked at never decides who gets a message.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger {
    /** @var int Most characters in one message. */
    public const MAX_LENGTH = 2000;

    /**
     * The learners who are behind, as the signed-in tutor sees them (group rules included).
     *
     * @param \stdClass $course The course.
     * @param int $groupid Group to message, 0 for all participants.
     * @return string[] Full names keyed by user id, most overdue first.
     */
    public static function recipients(\stdClass $course, int $groupid): array {
        $names = [];
        foreach (overview::rows($course, 'behind', $groupid) as $row) {
            $names[$row['userid']] = $row['fullname'];
        }
        return $names;
    }

    /**
     * Send a private message to every learner who is behind right now.
     *
     * It is an ordinary message from the tutor, so replies come back to them. Anyone who cannot be
     * messaged (blocked the tutor, messaging privacy) is counted, never an error.
     *
     * @param \stdClass $course The course.
     * @param int $groupid Group to message, 0 for all participants.
     * @param string $text The message, plain text.
     * @param \stdClass $from The tutor sending it.
     * @return int[] The number of learners 'sent' to and 'failed'.
     */
    public static function send(\stdClass $course, int $groupid, string $text, \stdClass $from): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/message/lib.php');

        $userids = array_keys(self::recipients($course, $groupid));
        $users = $userids ? $DB->get_records_list('user', 'id', $userids) : [];
        $sent = 0;
        $failed = 0;
        foreach ($userids as $userid) {
            $to = $users[$userid] ?? null;
            if ($to && self::deliver($from, $to, $text)) {
                $sent++;
            } else {
                $failed++;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Send one message, if the tutor is allowed to message this learner.
     *
     * @param \stdClass $from The tutor.
     * @param \stdClass $to The learner.
     * @param string $text The message, plain text.
     * @return bool Whether it was sent; an error while sending counts as not sent.
     */
    private static function deliver(\stdClass $from, \stdClass $to, string $text): bool {
        if (!\core_message\api::can_send_message((int) $to->id, (int) $from->id)) {
            return false;
        }
        try {
            return (bool) message_post_message($from, $to, $text, FORMAT_PLAIN);
        } catch (\Throwable $e) {
            debugging($e->getMessage(), DEBUG_DEVELOPER, $e->getTrace());
            return false;
        }
    }
}
