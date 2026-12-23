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

/**
 * Status check: how far behind the recomputes are.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\check\status;

use block_feedback_tracker\local\sla\pending_recomputer;
use core\check\check;
use core\check\result;

/**
 * Whether cron keeps up with the waiting times and the class summaries.
 *
 * - WARNING when a pending submission has not been brought up to date for longer than PENDING_LIMIT, or a class
 *   summary has waited in the queue for longer than QUEUE_LIMIT. Each limit is a few turns of the task behind it.
 * - OK otherwise.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recompute_lag extends check {
    /** Seconds a pending submission may go without an update; the task runs hourly. */
    public const PENDING_LIMIT = 3 * HOURSECS;

    /** Seconds a class summary may wait in the queue; the drain runs every five minutes. */
    public const QUEUE_LIMIT = 2 * HOURSECS;

    /**
     * The check's name on the System status report.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('checkrecomputelag', 'block_feedback_tracker');
    }

    /**
     * Compare the oldest pending figure and the oldest queued summary with their limits.
     *
     * @return result
     */
    public function get_result(): result {
        global $DB;

        $now = time();
        $pending = pending_recomputer::oldest_update();
        $queued = (int) $DB->get_field_sql('SELECT MIN(timeenqueued) FROM {block_feedback_tracker_queue}');
        $late = ($pending !== null && $now - $pending > self::PENDING_LIMIT)
            || ($queued > 0 && $now - $queued > self::QUEUE_LIMIT);

        $details = get_string('checkrecomputelag_details', 'block_feedback_tracker', (object) [
            'pending' => $pending === null ? get_string('none') : format_time(max(0, $now - $pending)),
            'queued'  => $queued > 0 ? format_time(max(0, $now - $queued)) : get_string('none'),
        ]);
        return $late
            ? new result(result::WARNING, get_string('checkrecomputelag_warning', 'block_feedback_tracker'), $details)
            : new result(result::OK, get_string('checkrecomputelag_ok', 'block_feedback_tracker'), $details);
    }
}
