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
 * A table's sort as two native lists, for the card layout.
 *
 * On a narrow screen the report's and the dashboard's tables become cards and
 * their headers, which carry the sort buttons, are clipped; the stylesheet
 * shows this control there and only there. It drives the same state as the
 * headers.
 *
 * @module    block_feedback_tracker/components/CardSort
 * @copyright 2026 Anderson Blaine <anderson@blaine.com.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {html} from 'block_feedback_tracker/lib/preact';

/**
 * @param {object} props
 * @param {Array} props.columns      The sortable columns, as {key, label}.
 * @param {string} props.sort        The current sort key.
 * @param {string} props.order       'asc' or 'desc'.
 * @param {string} [props.defaultkey] The key of an order that is no column's; offered as "Default order".
 * @param {Function} props.onSort    Called with a column key or the default key.
 * @param {Function} props.onOrder   Called with 'asc' or 'desc'.
 * @param {object} props.i18n        Label bundle.
 * @returns {object} vnode
 */
export default function CardSort({columns, sort, order, defaultkey = '', onSort, onOrder, i18n}) {
    const bycolumn = columns.some((column) => column.key === sort);
    return html`
        <div class="bft-card-sort">
            <label class="bft-filter-label">
                <span>${i18n.block_sort_label || 'Sort by'}</span>
                <select value=${bycolumn ? sort : defaultkey}
                        onChange=${(e) => onSort(e.target.value)}>
                    ${defaultkey && html`
                        <option value=${defaultkey}>${i18n.block_sort_default || 'Default order'}</option>
                    `}
                    ${columns.map((column) => html`
                        <option value=${column.key} key=${column.key}>${column.label}</option>
                    `)}
                </select>
            </label>
            ${bycolumn && html`
                <label class="bft-filter-label">
                    <span>${i18n.sort_order || 'Order'}</span>
                    <select value=${order} onChange=${(e) => onOrder(e.target.value)}>
                        <option value="asc">${i18n.sort_ascending || 'Ascending'}</option>
                        <option value="desc">${i18n.sort_descending || 'Descending'}</option>
                    </select>
                </label>
            `}
        </div>
    `;
}
