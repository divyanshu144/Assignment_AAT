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
    RING: '[data-region="studyplan-ring"]',
    PERCENT: '[data-region="studyplan-percent"]',
    PERCENT_TEXT: '[data-region="studyplan-percenttext"]',
    BAR: '[data-region="studyplan-bar"]',
    STATUS: '[data-region="studyplan-status"]',
    THIS_WEEK: '[data-region="studyplan-thisweek"]',
    READINESS: '[data-region="studyplan-readiness"]',
    CATCH_UP: '[data-region="studyplan-catchup"]',
    CATCH_UP_TEXT: '[data-region="studyplan-catchuptext"]',
    WEEK_PROGRESS: '[data-region="studyplan-weekprogress"]',
};

const DONE_CLASS = 'block-studyplan-done';

let initialised = false;

// Progress requests are numbered as they are sent. Two ticks in quick succession can have their answers
// arrive in either order, so an answer older than one already shown is ignored.
let lastRequested = 0;
let lastApplied = 0;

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
 * Ask Moodle how the learner is doing now.
 *
 * @param {HTMLElement} box The checkbox that was clicked.
 * @returns {Promise<Object|null>} The progress figures, or null when they could not be fetched or a newer
 *     answer has already been shown. The tick has already been saved by then, so a failure here is not an
 *     error for the learner.
 */
const fetchProgress = async(box) => {
    const root = box.closest(SELECTORS.ROOT);
    if (!root || !root.dataset.courseid) {
        return null;
    }
    const sequence = ++lastRequested;
    let progress;
    try {
        progress = await Ajax.call([{
            methodname: 'block_studyplan_get_progress',
            args: {courseid: Number(root.dataset.courseid)},
        }])[0];
    } catch (error) {
        return null;
    }
    if (sequence < lastApplied) {
        return null;
    }
    lastApplied = sequence;
    return progress;
};

/**
 * Update the ring, percentage, progress bar, status pill, "still to do this week", exam readiness and catch-up
 * help and each week's "N of M done" in place, wherever they are on the page.
 * The ticked checkbox itself is never touched, so focus stays where it is.
 *
 * @param {Object} progress What block_studyplan_get_progress returned.
 */
const showProgress = (progress) => {
    document.querySelectorAll(SELECTORS.RING).forEach((ring) => {
        ring.style.setProperty('--pct', progress.percent);
    });
    document.querySelectorAll(SELECTORS.PERCENT).forEach((el) => {
        el.textContent = progress.percent + '%';
    });
    document.querySelectorAll(SELECTORS.PERCENT_TEXT).forEach((el) => {
        el.textContent = progress.percenttext;
    });
    document.querySelectorAll(SELECTORS.BAR).forEach((bar) => {
        bar.style.width = progress.percent + '%';
    });
    document.querySelectorAll(SELECTORS.STATUS).forEach((pill) => {
        // Colour only backs up the wording, but keep it in step with it.
        (pill.dataset.statusclass || '').split(' ').filter(Boolean).forEach((name) => pill.classList.remove(name));
        progress.statusclass.split(' ').filter(Boolean).forEach((name) => pill.classList.add(name));
        pill.dataset.statusclass = progress.statusclass;
        pill.textContent = progress.statustext;
    });
    document.querySelectorAll(SELECTORS.THIS_WEEK).forEach((el) => {
        // Shown only while there is something to say, as when the page is rendered.
        el.textContent = progress.thisweektext;
        el.hidden = progress.thisweektext === '';
    });
    document.querySelectorAll(SELECTORS.READINESS).forEach((el) => {
        el.textContent = progress.readinesstext;
        el.hidden = progress.readinesstext === '';
    });
    document.querySelectorAll(SELECTORS.CATCH_UP).forEach((region) => {
        // The wording and its re-plan button (in the block) are shown only while the learner is behind.
        region.querySelectorAll(SELECTORS.CATCH_UP_TEXT).forEach((el) => {
            el.textContent = progress.catchuptext;
        });
        region.hidden = progress.catchuptext === '';
    });
    progress.weeks.forEach((week) => {
        document.querySelectorAll(SELECTORS.WEEK_PROGRESS).forEach((el) => {
            if (el.dataset.week === String(week.week)) {
                el.textContent = week.progresstext;
            }
        });
    });
};

/**
 * Announce a string in the live region. The announcement is a courtesy: if the string cannot be loaded
 * the page is still correct, so a failure here is ignored rather than allowed to disturb the tick boxes.
 *
 * @param {HTMLElement} box The checkbox that was clicked.
 * @param {String} key The language string identifier.
 * @param {String|Object} [param] Value for the string's placeholder.
 * @returns {Promise} Resolves once the announcement has been made, or skipped.
 */
const announceString = async(box, key, param) => {
    try {
        announce(box, await getString(key, 'block_studyplan', param));
    } catch (error) {
        // Nothing to do: see above.
    }
};

/**
 * Handle a change on a tick box: ask Moodle to complete (or un-complete) the activity.
 *
 * The boxes for this activity stay disabled while the request runs. On success the page is updated,
 * focus returns to the box, the progress figures are refreshed and the result is announced. On failure
 * the boxes go back to how they were and focus is left alone so the error dialog keeps it.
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
    } catch (error) {
        syncBoxes(cmid, !completed);
        setDisabled(cmid, false);
        Notification.exception(error);
        await announceString(box, 'tickfailed');
        return;
    }

    syncBoxes(cmid, completed);
    setDisabled(cmid, false);
    box.focus();

    // The save worked. If the fresh figures cannot be fetched the tick stays and only the short message
    // is read out.
    const progress = await fetchProgress(box);
    const prefix = completed ? 'tickdone' : 'tickundone';
    if (!progress) {
        await announceString(box, prefix, box.dataset.name);
        return;
    }
    showProgress(progress);
    let suffix = '_left';
    if (progress.remaining === 0) {
        suffix = '_left_none';
    } else if (progress.remaining === 1) {
        suffix = '_left_one';
    }
    await announceString(box, prefix + suffix, {name: box.dataset.name, left: progress.remaining});
};

/**
 * Enable the study plan tick boxes and listen for changes on them. Safe to call more than once per page.
 *
 * The boxes are rendered disabled so that nothing can be ticked before this script is ready; they are
 * enabled here every time, even when the listener is already in place.
 */
export const init = () => {
    document.querySelectorAll(SELECTORS.TICK).forEach((box) => {
        box.disabled = false;
    });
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
