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
 * Dirty queue helper for the drain task.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

/**
 * Wraps the {block_feedback_tracker_queue} table.
 *
 * Producers (observers, ledger writers, calendar editors, the hourly task) call enqueue() to
 * mark a (courseid, groupid) tuple as needing rollup recompute.
 * {@see \block_feedback_tracker\task\drain_queue} reads tuples with pop_batch()
 * and queues one recompute per tuple, and
 * {@see \block_feedback_tracker\task\recompute_one} retires the row after a
 * successful recompute. It deletes by tuple and enqueue time, so a row
 * re-enqueued during the recompute survives.
 *
 * Uniqueness on (courseid, groupid) collapses bursts of writes for the same
 * tuple into a single queue row; the row's `reason` reflects the most recent
 * cause, and `timeenqueued` is the most recent enqueue time. The reason decides
 * one thing, whose turn comes first ({@see self::pop_batch()}): what somebody
 * just did ({@see self::NEW_WORK}) or a pass over many tuples. Every reason is
 * recomputed the same way.
 */
class dirty_queue {
    /** Reason: submission upserted. */
    public const REASON_SUBMISSION = 'submission';
    /** Reason: submission graded. */
    public const REASON_GRADE = 'grade';
    /** Reason: calendar saved (cday/chours). */
    public const REASON_CALENDAR = 'calendar';
    /** Reason: manual pause saved. */
    public const REASON_PAUSE = 'pause';
    /** Reason: bulk re-enqueue (settings change, privacy deletion). */
    public const REASON_BULK = 'bulk';
    /** Reason: time alone moved the figures (the hourly pass over waiting times and expired windows). */
    public const REASON_WINDOW = 'window';

    /**
     * The reasons that stand for one person's hand-in, grade or move. A
     * producer that walks many tuples uses another, or runs its walk in
     * {@see self::in_bulk()}, or every row it queues competes with them.
     */
    private const NEW_WORK = [self::REASON_SUBMISSION, self::REASON_GRADE];

    /** @var bool Whether the code running now walks many tuples ({@see self::in_bulk()}). */
    private static bool $bulk = false;

    /**
     * Run a walk over many rows whose writes queue tuples as nobody's action.
     *
     * The backfill and the reconciler's repairs write through the same methods
     * as a student's hand-in does, which name its reason.
     *
     * @param callable $walk Takes nothing.
     * @return void
     */
    public static function in_bulk(callable $walk): void {
        $outer = self::$bulk;
        self::$bulk = true;
        try {
            $walk();
        } finally {
            self::$bulk = $outer;
        }
    }

    /**
     * Mark a (courseid, groupid) tuple dirty.
     *
     * @param int $courseid
     * @param int $groupid
     * @param string $reason One of self::REASON_*.
     * @return void
     */
    public static function enqueue(int $courseid, int $groupid, string $reason): void {
        global $DB;
        if (self::$bulk && in_array($reason, self::NEW_WORK, true)) {
            $reason = self::REASON_BULK;
        }
        $now = time();
        $key = ['courseid' => $courseid, 'groupid' => $groupid];
        $existing = $DB->get_record('block_feedback_tracker_queue', $key, 'id, reason');
        if ($existing && $reason === self::REASON_WINDOW) {
            /* The hourly pass reaches every waiting tuple. Sent to the back
             * each time, those the drain had not reached would never be: it
             * waits where it is, and is recomputed with what this pass wrote. */
            return;
        }
        if ($existing) {
            self::touch($existing, $reason, $now);
            return;
        }
        try {
            $DB->insert_record('block_feedback_tracker_queue', (object) [
                'courseid' => $courseid,
                'groupid' => $groupid,
                'reason' => $reason,
                'timeenqueued' => $now,
            ]);
        } catch (\dml_write_exception $e) {
            /* The read above and this insert are not atomic, so a concurrent
             * writer for the same tuple can hit `uq_course_group` here, after
             * the caller's ledger row is already written. Escaping would fail
             * the surrounding adhoc task; before Moodle 5.1.5 and 5.2.1 a task
             * that exhausts its attempts still matches the queue-time duplicate
             * check, so the same payload stays blocked until
             * task_adhoc_failed_retention purges it. The other writer's row is
             * the one we wanted; adopt it.
             *
             * Inside a transaction the failed statement has already aborted it
             * on PostgreSQL, so nothing can be read and the exception must travel. */
            if ($DB->is_transaction_started()) {
                throw $e;
            }
            $row = $DB->get_record('block_feedback_tracker_queue', $key, 'id, reason', IGNORE_MISSING);
            if (!$row) {
                throw $e;
            }
            self::touch($row, $reason, $now);
        }
    }

    /**
     * Refresh an existing queue row's reason and enqueue time.
     *
     * The refresh is what keeps fresh dirt from being lost:
     * {@see \block_feedback_tracker\task\recompute_one} retires the row only
     * when `timeenqueued` is not later than the moment its recompute started,
     * so a tuple dirtied again during the recompute keeps its row. The cost is
     * that under a backlog a tuple dirtied again and again moves to the back of
     * the FIFO each time; keeping the first enqueue time instead would let the
     * recompute retire dirt it never read.
     *
     * New work stays new work when a pass over many tuples reaches its row
     * before the drain does, or an hourly pass would bury it.
     *
     * @param \stdClass $row Queue row with id and reason.
     * @param string $reason One of self::REASON_*.
     * @param int $now Epoch seconds to stamp.
     * @return void
     */
    private static function touch(\stdClass $row, string $reason, int $now): void {
        global $DB;
        if (in_array($row->reason, self::NEW_WORK, true) && !in_array($reason, self::NEW_WORK, true)) {
            $reason = $row->reason;
        }
        $DB->update_record('block_feedback_tracker_queue', (object) [
            'id' => (int) $row->id,
            'reason' => $reason,
            'timeenqueued' => $now,
        ]);
    }

    /**
     * Read up to $batchsize queued tuples: up to half of them the newest of
     * {@see self::NEW_WORK}, and the rest the oldest of the whole queue.
     *
     * A pass over the site can queue thousands of tuples at once, which take
     * many runs to drain; what a person has just done is dispatched by the
     * next run all the same. The oldest keep the other half, so nothing waits
     * for ever. The two take turns, so a run cut short by its time cap serves
     * both, and a batch of one is read as two for the same reason.
     *
     * Does not remove them: {@see \block_feedback_tracker\task\recompute_one}
     * retires each row once its recompute succeeds.
     *
     * @param int $batchsize
     * @return array<int, \stdClass>
     */
    public static function pop_batch(int $batchsize): array {
        global $DB;
        $batchsize = max(2, $batchsize);
        $share = intdiv($batchsize, 2);
        [$insql, $params] = $DB->get_in_or_equal(self::NEW_WORK);
        $new = $DB->get_records_select(
            'block_feedback_tracker_queue',
            "reason $insql",
            $params,
            'timeenqueued DESC, id DESC',
            '*',
            0,
            $share
        );
        $oldest = $DB->get_records(
            'block_feedback_tracker_queue',
            null,
            'timeenqueued ASC, id ASC',
            '*',
            0,
            $batchsize
        );
        $oldest = array_slice(array_diff_key($oldest, $new), 0, $batchsize - count($new), true);
        $batch = [];
        while ($new || $oldest) {
            foreach ([&$new, &$oldest] as &$line) {
                if ($line) {
                    $id = array_key_first($line);
                    $batch[$id] = $line[$id];
                    unset($line[$id]);
                }
            }
            unset($line);
        }
        return $batch;
    }

    /**
     * Total pending queue length.
     *
     * @return int
     */
    public static function size(): int {
        global $DB;
        return (int) $DB->count_records('block_feedback_tracker_queue');
    }
}
