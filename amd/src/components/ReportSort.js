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
 * The report's sort as two native lists, for the card layout.
 *
 * On a narrow screen the table's headers, which carry the sort buttons, are
 * clipped; the stylesheet shows this control there and only there. It drives
 * the same state as the headers.
 *
 * @module    block_feedback_tracker/components/ReportSort
 * @copyright 2026 Anderson Blaine <anderson@blaine.com.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {html} from 'block_feedback_tracker/lib/preact';

/**
 * @param {object} props
 * @param {Array} props.columns      The sortable columns, as {key, label}.
 * @param {string} props.sort        The current sort key; one that is no column is the default order.
 * @param {string} props.order       'asc' or 'desc'.
 * @param {Function} props.onSort    Called with a column key, or 'longestwait' for the default order.
 * @param {Function} props.onOrder   Called with 'asc' or 'desc'.
 * @param {object} props.i18n        Label bundle.
 * @returns {object} vnode
 */
export default function ReportSort({columns, sort, order, onSort, onOrder, i18n}) {
    const bycolumn = columns.some((column) => column.key === sort);
    return html`
        <div class="bft-report-sort">
            <label class="bft-filter-label">
                <span>${i18n.block_sort_label || 'Sort by'}</span>
                <select value=${bycolumn ? sort : 'longestwait'}
                        onChange=${(e) => onSort(e.target.value)}>
                    <option value="longestwait">${i18n.block_sort_default || 'Default order'}</option>
                    ${columns.map((column) => html`
                        <option value=${column.key} key=${column.key}>${column.label}</option>
                    `)}
                </select>
            </label>
            ${bycolumn && html`
                <label class="bft-filter-label">
                    <span>${i18n.pendingreport_sort_order || 'Order'}</span>
                    <select value=${order} onChange=${(e) => onOrder(e.target.value)}>
                        <option value="asc">${i18n.pendingreport_sort_asc || 'Ascending'}</option>
                        <option value="desc">${i18n.pendingreport_sort_desc || 'Descending'}</option>
                    </select>
                </label>
            `}
        </div>
    `;
}
