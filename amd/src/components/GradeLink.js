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
 * The link that opens mod_assign's grader on one student.
 *
 * A plain link where nothing can hide the student. Otherwise it leads through
 * pages/open_grader.php, which takes the session key in a post
 * ({@link module:block_feedback_tracker/lib/grader}).
 *
 * @module    block_feedback_tracker/components/GradeLink
 * @copyright 2026 Anderson Blaine <anderson@blaine.com.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {html} from 'block_feedback_tracker/lib/preact';
import {graderUrl, needsGate, postToGate} from 'block_feedback_tracker/lib/grader';

/**
 * @param {object} props
 * @param {object} props.row          Row with cmid, userid or blindid, and gradergate.
 * @param {object} [props.config]     Config bundle (grader_gate).
 * @param {string} props.classname    The link's CSS class.
 * @param {string} props.label        The link's text.
 * @returns {object} vnode
 */
export default function GradeLink({row, config, classname, label}) {
    const url = graderUrl(row, config);
    if (!needsGate(row, config)) {
        return html`<a class=${classname} href=${url}>${label}</a>`;
    }
    return html`
        <a class=${classname} href=${url}
           onClick=${postToGate}
           onAuxClick=${postToGate}>${label}</a>
    `;
}
