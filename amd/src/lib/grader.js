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
 * The one builder of grade links, so every surface sends a teacher to the
 * same student.
 *
 * mod_assign's grader opens the first student of its filtered list when the
 * linked one is filtered out. A link therefore goes through
 * pages/open_grader.php, which clears what hides the student, whenever the
 * viewer may carry such state (`config.grader_gate`, from
 * local\grading\grader_filters::viewer_has_saved_state()) or the row says the
 * grader starts on one of the viewer's groups (`gradergate`). Every other link
 * goes straight to the grader and costs nothing extra.
 *
 * The address never carries the session key. components/GradeLink draws the
 * link and posts the key; followed without that (the browser's own "open in a
 * new tab" menu), the page still opens the grader but clears nothing.
 *
 * @module    block_feedback_tracker/lib/grader
 * @copyright 2026 Anderson Blaine <anderson@blaine.com.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Whether a row's grade link passes through pages/open_grader.php.
 *
 * @param {object} row Row with gradergate.
 * @param {object} [config] Config bundle (grader_gate).
 * @returns {boolean}
 */
export const needsGate = (row, config = {}) =>
    Boolean(config && config.grader_gate) || Number(row && row.gradergate) === 1;

/**
 * Grade link for one submission row.
 *
 * A student who is anonymous to the viewer is named by the activity's
 * participant number (`blindid`), and the row then carries no user id.
 *
 * @param {object} row Row with cmid, userid or blindid, and gradergate.
 * @param {object} [config] Config bundle (grader_gate).
 * @returns {string} The URL, or '#' when the row names no activity or student.
 */
export const graderUrl = (row, config = {}) => {
    const cmid = Number(row && row.cmid) || 0;
    const blindid = Number(row && row.blindid) || 0;
    const userid = Number(row && row.userid) || 0;
    if (cmid <= 0 || (blindid <= 0 && userid <= 0)) {
        return '#';
    }
    const cfg = (typeof M !== 'undefined' && M.cfg) || {};
    const wwwroot = cfg.wwwroot || '';
    const student = blindid > 0
        ? '&blindid=' + encodeURIComponent(String(blindid))
        : '&userid=' + encodeURIComponent(String(userid));
    const query = 'id=' + encodeURIComponent(String(cmid)) + student;
    if (needsGate(row, config)) {
        return wwwroot + '/blocks/feedback_tracker/pages/open_grader.php?' + query;
    }
    return wwwroot + '/mod/assign/view.php?' + query + '&action=grader';
};

/**
 * Follow a gated link by posting the session key to its address.
 *
 * Handles click (Enter included, which the browser reports as a click) and
 * auxclick, the middle button. The gestures that open a link in a new tab open
 * the post in one.
 *
 * @param {MouseEvent} event From the link.
 */
export const postToGate = (event) => {
    const link = event.currentTarget;
    if (event.button > 1 || event.altKey || link.getAttribute('href') === '#') {
        return;
    }
    event.preventDefault();
    const form = document.createElement('form');
    form.method = 'post';
    form.action = link.href;
    form.hidden = true;
    if (event.button === 1 || event.ctrlKey || event.metaKey || event.shiftKey) {
        form.target = '_blank';
        form.setAttribute('rel', 'noopener');
    }
    const key = document.createElement('input');
    key.type = 'hidden';
    key.name = 'sesskey';
    key.value = M.cfg.sesskey;
    form.appendChild(key);
    document.body.appendChild(form);
    form.submit();
    form.remove();
};
