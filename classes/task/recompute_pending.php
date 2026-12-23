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
 * Scheduled task: re-compute stale pending submissions.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\task;

use block_feedback_tracker\local\audit\recompute_log;
use block_feedback_tracker\local\sla\expired_rollups;
use block_feedback_tracker\local\sla\graded_recomputer;
use block_feedback_tracker\local\sla\pending_recomputer;
use block_feedback_tracker\local\sla\process_memos;

/**
 * Hourly pass over the figures that change by time alone.
 *
 * First it queues the rollups not recomputed for a day that still carry
 * figures of the statistics window, so a class with nothing pending loses
 * them as its graded work leaves the window; see {@see expired_rollups}.
 *
 * Next it measures recently graded work again where the academic calendar has
 * changed since; see {@see graded_recomputer}.
 *
 * Then it moves pending submissions between SLA buckets as their effective
 * waiting time accrues. Without it, a pending submission banded excellent
 * (under 24 h by default) would still read excellent at hour 25. It targets
 * pending rows whose `effectivecalver` is older than the current
 * calendar version, or whose `effectiveasof` is missing or more than an hour
 * old; see {@see pending_recomputer::recompute_stale()}.
 */
class recompute_pending extends \core\task\scheduled_task {
    /** Default soft time cap (seconds). */
    public const DEFAULT_TIME_CAP = 50;
    /** Default size of one batch of pending rows. */
    public const DEFAULT_BATCH_SIZE = 1000;

    /**
     * Task display name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_recompute_pending', 'block_feedback_tracker');
    }

    /**
     * Queue one batch of expired rollups, then re-compute the graded rows a
     * calendar change left behind and the stale pending rows, batch after batch
     * until none is left or the time cap is reached.
     *
     * @return void
     */
    public function execute(): void {
        process_memos::reset();
        $started = time();
        $timecap = (int) (get_config('block_feedback_tracker', 'drain_time_cap_seconds') ?: self::DEFAULT_TIME_CAP);
        $batchsize = max(1, (int) (get_config('block_feedback_tracker', 'pending_batch_size') ?: self::DEFAULT_BATCH_SIZE));

        /* First, because it only queues: after a pending pass that used up the
         * time cap it would never run. */
        $drain = (int) (get_config('block_feedback_tracker', 'recompute_batch_size') ?: drain_queue::DEFAULT_BATCH_SIZE);
        $expired = expired_rollups::enqueue($drain * expired_rollups::DRAINS_FILLED, $started + $timecap);

        /* At most half of what is left, so a changed calendar cannot starve the
         * waiting times: what it does not reach, the next hour does. */
        $regraded = graded_recomputer::recompute_stale(
            $batchsize,
            time() + intdiv(max(2, $timecap - (time() - $started)), 2)
        );

        $count = 0;
        $tuples = 0;
        do {
            $result = pending_recomputer::recompute_stale($batchsize, max(1, $timecap - (time() - $started)));
            $count += $result['count'];
            $tuples += $result['tuples'];
        } while ($result['count'] >= $batchsize && time() - $started < $timecap);

        if ($count > 0 || $expired > 0 || $regraded > 0) {
            recompute_log::record(
                recompute_log::REASON_DAILY_PENDING,
                $count,
                null,
                [
                    'tuples_enqueued' => $tuples,
                    'expired_enqueued' => $expired,
                    'graded_recomputed' => $regraded,
                    'took_ms' => (time() - $started) * 1000,
                ],
                $started,
                time()
            );
        }
    }
}
