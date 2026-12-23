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
 * Brings recently graded work into line with a changed academic calendar.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use block_feedback_tracker\local\calendar\calendar;

/**
 * Recomputes the hours of graded submissions measured under an older calendar.
 *
 * A response's hours are written when it is given, so a holiday entered
 * afterwards leaves them wrong. Only responses inside the recent-stats window
 * ({@see rollup_service::window_days()}) are corrected (owner decision,
 * 2026-12-23): the block, the dashboard and the score read no older ones, and
 * older calendar rows may already have been purged.
 *
 * Two stages, both resumable by the next hourly run of `recompute_pending`:
 * the ledger rows whose `effectivecalver` is behind the calendar, each stamped
 * as it is measured; then, once none is left, the stored daily figures of the
 * window, one day at a time.
 */
class graded_recomputer {
    /**
     * Config key of the second stage: "calver/day", where day is the next
     * YYYYMMDD to do, going back in time, and 0 when that calendar version is
     * finished.
     */
    private const DAYS_PROGRESS = 'graded_days_progress';

    /**
     * Do as much of both stages as the deadline allows.
     *
     * @param int $batchsize Ledger rows read per query.
     * @param int $deadline Timestamp after which no further row or day is started.
     * @param int|null $now Override "now" for tests; defaults to time().
     * @return int Ledger rows measured again.
     */
    public static function recompute_stale(int $batchsize, int $deadline, ?int $now = null): int {
        $now = $now ?? time();
        $calver = calendar::current_version();
        $cutoff = $now - rollup_service::window_days() * DAYSECS;
        $total = 0;
        do {
            [$read, $done] = self::recompute_batch($batchsize, $deadline, $calver, $cutoff);
            $total += $done;
        } while ($done === $read && $read === $batchsize && time() < $deadline);

        if ($done === $read && $read < $batchsize) {
            self::refresh_days($deadline, $calver, $cutoff, $now);
        }
        return $total;
    }

    /**
     * Measure one batch of ledger rows again and queue their summaries.
     *
     * @param int $batchsize
     * @param int $deadline
     * @param int $calver The calendar version in force.
     * @param int $cutoff Oldest response time still corrected.
     * @return array{0:int, 1:int} Rows read and rows measured.
     */
    private static function recompute_batch(int $batchsize, int $deadline, int $calver, int $cutoff): array {
        global $DB;
        $rows = $DB->get_records_select(
            'block_feedback_tracker_sub',
            'submissionstatus = :substatus AND timegraded >= :cutoff AND timesubmitted > 0 AND effectivecalver < :calver',
            ['substatus' => submission_status::SUBMITTED, 'cutoff' => $cutoff, 'calver' => $calver],
            'timegraded DESC, id DESC',
            submission_ledger::MEASURED_FIELDS,
            0,
            $batchsize
        );

        $done = [];
        $touched = [];
        foreach ($rows as $row) {
            if (time() >= $deadline) {
                break;
            }
            $DB->update_record('block_feedback_tracker_sub', submission_ledger::measure_again($row));
            $done[] = (int) $row->id;
            $touched[(int) $row->courseid . ':' . (int) $row->groupid] = [(int) $row->courseid, (int) $row->groupid];
        }
        slot_ledger::measure_again($done);
        foreach ($touched as [$courseid, $groupid]) {
            dirty_queue::enqueue($courseid, $groupid, dirty_queue::REASON_CALENDAR);
        }
        return [count($rows), count($done)];
    }

    /**
     * Write the window's stored daily figures again, newest day first.
     *
     * @param int $deadline
     * @param int $calver The calendar version in force.
     * @param int $cutoff Oldest response time still corrected.
     * @param int $now
     * @return void
     */
    private static function refresh_days(int $deadline, int $calver, int $cutoff, int $now): void {
        global $DB;
        $tz = calendar::timezone();
        $yesterday = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0)->modify('-1 day');
        $oldest = (int) (new \DateTimeImmutable('@' . $cutoff))->setTimezone($tz)->format('Ymd');

        $progress = explode('/', (string) get_config('block_feedback_tracker', self::DAYS_PROGRESS));
        $next = (int) $progress[0] === $calver && isset($progress[1]) ? (int) $progress[1] : (int) $yesterday->format('Ymd');
        if ($next === 0) {
            return;
        }
        for ($day = $yesterday; ($ymd = (int) $day->format('Ymd')) >= $oldest; $day = $day->modify('-1 day')) {
            if ($ymd > $next) {
                continue;
            }
            if (time() >= $deadline) {
                set_config(self::DAYS_PROGRESS, $calver . '/' . $ymd, 'block_feedback_tracker');
                return;
            }
            // A day the nightly tasks never wrote, such as one before the plugin was installed, stays unwritten.
            if ($DB->record_exists('block_feedback_tracker_trend', ['day' => $ymd])) {
                trend_service::recompute_day($ymd);
            }
            if ($DB->record_exists('block_feedback_tracker_site', ['day' => $ymd])) {
                site_stats_service::recompute_for_day($ymd);
            }
        }
        set_config(self::DAYS_PROGRESS, $calver . '/0', 'block_feedback_tracker');
    }
}
