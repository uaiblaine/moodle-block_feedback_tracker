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
 * Finds rollups whose windowed figures nothing has refreshed for a day.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

/**
 * Queues the rollups that time alone has made wrong.
 *
 * {@see rollup_service} computes a tuple when something happens to it: a
 * submission, a grade, a calendar change, or the hourly pass over its pending
 * work. A class with nothing pending has none of these, while the graded work
 * its figures come from keeps leaving the statistics window: without this
 * pass its last "last 30 days" figures, score and place among the peers would
 * stand for ever.
 *
 * The figures that depend on the day they are computed are numgraded30d, the
 * two compliance_pct*, the median_*, p90_* and max_* hours, the cur_median_*
 * headlines, alloc_coverage_pct, trend_pct_30d and, derived from them,
 * responsiveness_score, score_band and the comp_* terms.
 *
 * The pass settles: once a class has no work in any window its recompute
 * stores null (0 for numgraded30d) in every one of them, and the tuple no
 * longer matches. Courses the plugin no longer processes are not left out,
 * because their rows are read by the peer pool like any other.
 */
final class expired_rollups {
    /** @var int Seconds after which a rollup that still carries windowed figures is recomputed. */
    public const MAX_AGE = 86400;

    /**
     * @var int How many drains one hourly run may fill. The drain runs twelve
     * times an hour, so half of its capacity stays free for new work while the
     * first run on a large site is spread over the following hours.
     */
    public const DRAINS_FILLED = 6;

    /**
     * Queue the rollups that went longest without a recompute.
     *
     * A tuple already in the queue is left out, so the limit goes to classes
     * that are not waiting yet: counted in, the same ones would fill every run.
     *
     * @param int $limit Most tuples to queue.
     * @param int $deadline Epoch second after which no more are queued.
     * @param int|null $now Override "now" for tests; defaults to time().
     * @return int How many were queued.
     */
    public static function enqueue(int $limit, int $deadline, ?int $now = null): int {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT r.id, r.courseid, r.groupid
               FROM {block_feedback_tracker_group} r
              WHERE r.timerecomputed < :expired
                AND (r.numgraded30d > 0
                     OR r.responsiveness_score IS NOT NULL
                     OR r.trend_pct_30d IS NOT NULL
                     OR r.cur_median_eff_h IS NOT NULL)
                AND NOT EXISTS (
                    SELECT 1
                      FROM {block_feedback_tracker_queue} q
                     WHERE q.courseid = r.courseid AND q.groupid = r.groupid
                )
           ORDER BY r.timerecomputed ASC, r.id ASC",
            ['expired' => ($now ?? time()) - self::MAX_AGE],
            0,
            $limit
        );
        $count = 0;
        foreach ($rows as $row) {
            if (time() > $deadline) {
                break;
            }
            dirty_queue::enqueue((int) $row->courseid, (int) $row->groupid, dirty_queue::REASON_WINDOW);
            $count++;
        }
        return $count;
    }
}
