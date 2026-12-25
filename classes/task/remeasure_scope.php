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
 * Adhoc task: mark the answered work of one course or group for a new measure.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\task;

use block_feedback_tracker\local\sla\graded_recomputer;
use block_feedback_tracker\local\sla\process_memos;

/**
 * Queued when a pause of one course or group changes.
 *
 * It runs {@see self::DELAY} later: a request or a cron process that had read
 * the pauses before the change may still write a row measured without it, and
 * that row carries the earlier calendar version, so it is found then. Two
 * edits are two tasks, each with the version it made, or the later edit's
 * latecomers would be missed.
 */
class remeasure_scope extends \core\task\adhoc_task {
    /** Seconds given to what was already running when the pause changed. */
    private const DELAY = 600;

    /**
     * Queue the marking of one scope.
     *
     * @param int $courseid
     * @param int $groupid 0 for the whole course.
     * @param int $calver The calendar version the change made.
     * @return void
     */
    public static function queue(int $courseid, int $groupid, int $calver): void {
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid, 'groupid' => $groupid, 'calver' => $calver]);
        $task->set_next_run_time(time() + self::DELAY);
        try {
            \core\task\manager::queue_adhoc_task($task, true);
        } catch (\Throwable $e) {
            // An observer must never fail on this.
            debugging('block_feedback_tracker: could not queue the new measure of a scope: ' . $e->getMessage());
        }
    }

    /**
     * Task display name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_remeasure_scope', 'block_feedback_tracker');
    }

    /**
     * Mark the scope's rows; the hourly task measures them.
     *
     * @return void
     */
    public function execute(): void {
        process_memos::reset();
        $data = $this->get_custom_data();
        graded_recomputer::mark_stale((int) $data->courseid, (int) $data->groupid, (int) $data->calver);
    }
}
