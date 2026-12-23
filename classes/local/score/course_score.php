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
 * One course's score out of the scores of its groups.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\score;

/**
 * The mean of the group scores, each weighted by its pending count.
 *
 * A group with nothing pending weighs 1, and a group with no score counts in
 * neither sum. The block's banner and the dashboard's table both read it, and
 * aggregate() in amd/src/lib/aggregate.js applies the same rule in the course
 * report, so one course shows one score everywhere.
 */
final class course_score {
    /**
     * The two SQL sums the score is made of, over {block_feedback_tracker_group} rows.
     *
     * @param string $alias Table alias, without the dot; '' for none.
     * @return string Two aggregate columns: scoresum and scoreweight.
     */
    public static function sql_sums(string $alias = ''): string {
        $dot = $alias === '' ? '' : $alias . '.';
        $weight = "CASE WHEN {$dot}pending > 1 THEN {$dot}pending ELSE 1 END";
        return "SUM({$dot}responsiveness_score * ($weight)) AS scoresum,
                SUM(CASE WHEN {$dot}responsiveness_score IS NULL THEN 0 ELSE $weight END) AS scoreweight";
    }

    /**
     * The score from the row those sums came back in.
     *
     * @param \stdClass $row A row with scoresum and scoreweight.
     * @return float|null Null when no group has a score.
     */
    public static function from_row(\stdClass $row): ?float {
        $weight = (float) ($row->scoreweight ?? 0);
        return $weight > 0 ? (float) $row->scoresum / $weight : null;
    }
}
