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
 * Print my plan: the Print button, and every week opened for the printout whichever way the learner prints.
 *
 * @module     block_studyplan/print
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    PRINT: '[data-action="studyplan-print"]',
    WEEK: 'details.block-studyplan-week',
};

let initialised = false;

// The weeks that were closed before printing began, so they can be closed again afterwards.
let reopened = [];

/**
 * Open every week, remembering the ones that were closed. The list is not reset here, so a second
 * beforeprint without an afterprint in between still closes them again afterwards.
 */
const openAllWeeks = () => {
    document.querySelectorAll(SELECTORS.WEEK).forEach((week) => {
        if (!week.open) {
            week.open = true;
            reopened.push(week);
        }
    });
};

/**
 * Close the weeks that were opened only for printing.
 */
const restoreWeeks = () => {
    reopened.forEach((week) => {
        week.open = false;
    });
    reopened = [];
};

/**
 * Show and wire up the Print button. Printing by any route (Ctrl+P, the browser menu) shows every week too.
 */
export const init = () => {
    // The button is hidden in the markup because it does nothing without this script.
    document.querySelectorAll(SELECTORS.PRINT).forEach((button) => {
        button.hidden = false;
    });
    if (initialised) {
        return;
    }
    initialised = true;

    document.addEventListener('click', (e) => {
        if (e.target.closest(SELECTORS.PRINT)) {
            window.print();
        }
    });
    window.addEventListener('beforeprint', openAllWeeks);
    window.addEventListener('afterprint', restoreWeeks);
};
