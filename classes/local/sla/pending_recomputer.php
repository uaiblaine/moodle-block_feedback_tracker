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
 * Pending submission re-computer.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use block_feedback_tracker\local\calendar\academic_time;
use block_feedback_tracker\local\calendar\calendar;
use block_feedback_tracker\local\calendar\day_counter;

/**
 * Keeps the elapsed time of ungraded submissions current: without it a
 * pending submission would keep the bucket it had when last written (still
 * "excellent" at hour 25).
 *
 * Run hourly by the `recompute_pending` scheduled task. For each pending
 * ledger row whose `effectivecalver` is behind the current calver, or whose
 * `effectiveasof` is older than one hour, re-runs the academic-time engine
 * against `now` and updates the waiting/effective hours, effective days and
 * slabucket in place; then enqueues each touched (course, group) tuple for
 * rollup recompute.
 *
 * It skips the cm/assign/grade reads of
 * `submission_ledger::upsert_for_cm_user_attempt()`: the source fields
 * (timesubmitted etc.) do not change while a row waits.
 */
class pending_recomputer {
    /**
     * Seconds after which a waiting time is taken again: half the task's hour.
     *
     * A run stamps its rows some way into itself, later the more it had to do
     * before them, so an hour here would leave the rows of a slow run for the
     * run after the next.
     */
    private const STALE_AFTER = 1800;

    /**
     * The rows this class keeps current: the live hand-ins still waiting. One
     * with no submission date has no waiting time to compute.
     */
    private const PENDING_WHERE = "timegraded IS NULL
                AND submissionstatus = :substatus
                AND islatest = 1
                AND iscurrent = 1
                AND timesubmitted > 0";

    /**
     * When the pending row left longest without an update was last brought up to date.
     *
     * @return int|null Null when nothing is pending.
     */
    public static function oldest_update(): ?int {
        global $DB;
        $oldest = $DB->get_field_sql(
            "SELECT MIN(COALESCE(effectiveasof, timecreated))
               FROM {block_feedback_tracker_sub}
              WHERE " . self::PENDING_WHERE,
            ['substatus' => submission_status::SUBMITTED]
        );
        return $oldest === null || $oldest === false ? null : (int) $oldest;
    }

    /**
     * Recompute the effective hours of stale pending ledger rows.
     *
     * @param int $batchsize Maximum rows to process this run.
     * @param int $timecap Soft time cap in seconds.
     * @param int|null $now Override "now" for tests; defaults to time().
     * @return array{count:int, tuples:int}
     */
    public static function recompute_stale(int $batchsize, int $timecap, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $calver = calendar::current_version();
        $deadline = $now + $timecap;
        $stalecutoff = $now - self::STALE_AFTER;

        $rows = $DB->get_records_sql(
            "SELECT id, courseid, groupid, timesubmitted
               FROM {block_feedback_tracker_sub}
              WHERE " . self::PENDING_WHERE . "
                AND (effectivecalver < :calver OR effectiveasof IS NULL OR effectiveasof < :asof)
              ORDER BY COALESCE(effectiveasof, 0) ASC, id ASC",
            ['substatus' => submission_status::SUBMITTED, 'calver' => $calver, 'asof' => $stalecutoff],
            0,
            $batchsize
        );

        $count = 0;
        $touched = [];

        foreach ($rows as $r) {
            if (time() > $deadline) {
                break;
            }

            $timesubmitted = (int) $r->timesubmitted;

            $effective = academic_time::elapsed_effective_hours(
                (int) $r->courseid,
                (int) $r->groupid,
                $timesubmitted,
                $now
            );
            $waiting = round(max(0.0, ($now - $timesubmitted) / 3600.0), 2);

            $DB->update_record('block_feedback_tracker_sub', (object) [
                'id'              => (int) $r->id,
                'waitinghours'    => $waiting,
                'effectivehours'  => $effective,
                'effectivedays'   => day_counter::business_days($timesubmitted, $now),
                'effectiveasof'   => $now,
                'effectivecalver' => $calver,
                'slabucket'       => bucket::for_effective($effective),
                'timemodified'    => $now,
            ]);

            $touched[(int) $r->courseid . ':' . (int) $r->groupid] = [
                (int) $r->courseid, (int) $r->groupid,
            ];
            $count++;
        }

        foreach ($touched as [$courseid, $groupid]) {
            // Nobody did anything: the hourly pass must not queue ahead of those who did.
            dirty_queue::enqueue($courseid, $groupid, dirty_queue::REASON_WINDOW);
        }

        return ['count' => $count, 'tuples' => count($touched)];
    }
}
