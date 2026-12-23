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
 * Two stages share the time of a `recompute_pending` run, and each carries on
 * where the last run left it, so both get through whatever the calendar does
 * meanwhile:
 *
 * - The ledger rows measured under an earlier {@see calendar::site_version()},
 *   or marked by {@see self::mark_stale()}, those measured longest ago first. A
 *   change made halfway puts the rows already done behind the ones that wait.
 * - The stored daily figures, one day at a time from yesterday back to the
 *   start of the window. A round never waits for the last row; rows measured
 *   while it runs ask for another round after it.
 */
class graded_recomputer {
    /**
     * Config key of the second stage: "day/again". The day is the next YYYYMMDD
     * of the round under way, 0 when there is none; again is 1 when rows were
     * measured since that round began.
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
        $cutoff = $now - rollup_service::window_days() * DAYSECS;
        $started = self::clock();
        $total = self::measure_rows($batchsize, $started + intdiv(max(0, $deadline - $started), 2), $cutoff);
        self::refresh_days($deadline, $cutoff, $now);
        // Whatever the days left of their half.
        return $total + self::measure_rows($batchsize, $deadline, $cutoff);
    }

    /**
     * Mark the recent answered rows of one course or group for a new measure.
     *
     * @param int $courseid
     * @param int $groupid 0 for the whole course.
     * @param int $calver Rows measured under this calendar version or a later one are right already.
     * @return void
     */
    public static function mark_stale(int $courseid, int $groupid, int $calver): void {
        global $DB;
        $where = 'courseid = :courseid AND timegraded >= :cutoff AND effectivecalver > 0 AND effectivecalver < :calver';
        $params = [
            'courseid' => $courseid,
            'cutoff' => time() - rollup_service::window_days() * DAYSECS,
            'calver' => $calver,
        ];
        if ($groupid > 0) {
            $where .= ' AND groupid = :groupid';
            $params['groupid'] = $groupid;
        }
        $DB->set_field_select('block_feedback_tracker_sub', 'effectivecalver', 0, $where, $params);
    }

    /**
     * The time the deadlines are compared with.
     *
     * @return int
     */
    private static function clock(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Measure stale rows, batch after batch, until none is left or the deadline passes.
     *
     * @param int $batchsize
     * @param int $deadline
     * @param int $cutoff Oldest response time still corrected.
     * @return int Rows measured.
     */
    private static function measure_rows(int $batchsize, int $deadline, int $cutoff): int {
        $total = 0;
        do {
            [$read, $done] = self::recompute_batch($batchsize, $deadline, $cutoff);
            $total += $done;
        } while ($done === $read && $read === $batchsize && self::clock() < $deadline);
        return $total;
    }

    /**
     * Measure one batch of ledger rows again and queue their summaries.
     *
     * @param int $batchsize
     * @param int $deadline
     * @param int $cutoff Oldest response time still corrected.
     * @return array{0:int, 1:int} Rows read and rows measured.
     */
    private static function recompute_batch(int $batchsize, int $deadline, int $cutoff): array {
        global $DB;
        $rows = $DB->get_records_select(
            'block_feedback_tracker_sub',
            'submissionstatus = :substatus AND timegraded >= :cutoff AND timesubmitted > 0 AND effectivecalver < :calver',
            ['substatus' => submission_status::SUBMITTED, 'cutoff' => $cutoff, 'calver' => calendar::site_version()],
            'COALESCE(effectiveasof, 0) ASC, id ASC',
            submission_ledger::MEASURED_FIELDS,
            0,
            $batchsize
        );

        $done = [];
        $touched = [];
        foreach ($rows as $row) {
            if (self::clock() >= $deadline) {
                break;
            }
            if (!$done) {
                // Before the first write, so a process that dies here still owes the days another round.
                self::store_progress(self::progress()[0], true);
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
     * Carry on with the round of stored daily figures, or start one when rows were measured since the last.
     *
     * @param int $deadline
     * @param int $cutoff Oldest response time still corrected.
     * @param int $now
     * @return void
     */
    private static function refresh_days(int $deadline, int $cutoff, int $now): void {
        global $DB;
        $tz = calendar::timezone();
        $yesterday = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0)->modify('-1 day');
        $oldest = (int) (new \DateTimeImmutable('@' . $cutoff))->setTimezone($tz)->format('Ymd');

        [$next, $again] = self::progress();
        if ($next === 0) {
            if (!$again) {
                return;
            }
            $next = (int) $yesterday->format('Ymd');
            $again = false;
        }
        for ($day = $yesterday; ($ymd = (int) $day->format('Ymd')) >= $oldest; $day = $day->modify('-1 day')) {
            if ($ymd > $next) {
                continue;
            }
            if (self::clock() >= $deadline) {
                self::store_progress($ymd, $again);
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
        self::store_progress(0, $again);
    }

    /**
     * Where the round of days stands.
     *
     * @return array{0:int, 1:bool} The next day, 0 for none, and whether another round is owed.
     */
    private static function progress(): array {
        $stored = explode('/', (string) get_config('block_feedback_tracker', self::DAYS_PROGRESS));
        return [(int) $stored[0], !empty($stored[1])];
    }

    /**
     * Store where the round of days stands, when it moved.
     *
     * @param int $next
     * @param bool $again
     * @return void
     */
    private static function store_progress(int $next, bool $again): void {
        if ([$next, $again] !== self::progress()) {
            set_config(self::DAYS_PROGRESS, $next . '/' . (int) $again, 'block_feedback_tracker');
        }
    }
}
