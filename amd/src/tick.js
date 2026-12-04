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
 * Tick boxes for the study plan: ticking an activity performs Moodle's own manual completion.
 *
 * @module     block_studyplan/tick
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString} from 'core/str';

const SELECTORS = {
    TICK: '.block-studyplan-tick',
    ROOT: '[data-region="studyplan-root"]',
    LIVE: '[data-region="studyplan-live"]',
    ITEM: '.block-studyplan-item',
};

const DONE_CLASS = 'block-studyplan-done';

let initialised = false;

/**
 * Set every checkbox on the page for this activity to the given state, with matching row styling.
 *
 * The same activity can appear several times on one page (under "Catch up" and in its week).
 *
 * @param {String} cmid The course module id.
 * @param {Boolean} checked Whether the activity is done.
 */
const syncBoxes = (cmid, checked) => {
    document.querySelectorAll(SELECTORS.TICK).forEach((box) => {
        if (box.dataset.cmid !== cmid) {
            return;
        }
        box.checked = checked;
        const row = box.closest(SELECTORS.ITEM);
        if (row) {
            row.classList.toggle(DONE_CLASS, checked);
        }
    });
};

/**
 * Enable or disable every checkbox on the page for this activity.
 *
 * @param {String} cmid The course module id.
 * @param {Boolean} disabled Whether the boxes should be disabled.
 */
const setDisabled = (cmid, disabled) => {
    document.querySelectorAll(SELECTORS.TICK).forEach((box) => {
        if (box.dataset.cmid === cmid) {
            box.disabled = disabled;
        }
    });
};

/**
 * Announce a message in the live region nearest to the box that was clicked.
 *
 * @param {HTMLElement} box The checkbox that was clicked.
 * @param {String} message The text to announce.
 */
const announce = (box, message) => {
    const root = box.closest(SELECTORS.ROOT);
    const region = (root && root.querySelector(SELECTORS.LIVE)) || document.querySelector(SELECTORS.LIVE);
    if (region) {
        region.textContent = message;
    }
};

/**
 * Handle a change on a tick box: ask Moodle to complete (or un-complete) the activity.
 *
 * @param {HTMLInputElement} box The checkbox that changed.
 * @returns {Promise} Resolves when the request has finished and the page has been updated.
 */
const handleChange = async(box) => {
    const cmid = box.dataset.cmid;
    const completed = box.checked;

    setDisabled(cmid, true);
    try {
        await Ajax.call([{
            methodname: 'core_completion_update_activity_completion_status_manually',
            args: {cmid: Number(cmid), completed},
        }])[0];
        syncBoxes(cmid, completed);
        const message = await getString(completed ? 'tickdone' : 'tickundone', 'block_studyplan', box.dataset.name);
        announce(box, message);
    } catch (error) {
        syncBoxes(cmid, !completed);
        Notification.exception(error);
    } finally {
        setDisabled(cmid, false);
        box.focus();
    }
};

/**
 * Listen for changes on the study plan tick boxes. Safe to call more than once per page.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;

    document.addEventListener('change', (e) => {
        const box = e.target.closest(SELECTORS.TICK);
        if (box) {
            handleChange(box);
        }
    });
};
