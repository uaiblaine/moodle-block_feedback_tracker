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
 * The two lists of the calendar editor page.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\calendar;

/**
 * One page of calendar days or manual pauses for pages/calendar_editor.php.
 *
 * What is still to come or running comes first, soonest first, then what is
 * past, most recent first: an administrator opens the page for the current
 * year, and the rows of the years before stay for as long as the purge keeps
 * them ({@see \block_feedback_tracker\task\purge_calendar_cache}).
 */
final class editor_lists {
    /** @var int Rows on one page of either list. */
    public const PER_PAGE = 50;

    /**
     * One page of {block_feedback_tracker_cday}.
     *
     * @param int $page Zero-based; past the end means the last page.
     * @param int|null $today YYYYMMDD in the plugin's calendar time zone, for tests.
     * @return array{total:int, page:int, rows:array}
     */
    public static function days(int $page, ?int $today = null): array {
        $today ??= (int) (new \DateTimeImmutable('now', calendar::timezone()))->format('Ymd');
        return self::page(
            'block_feedback_tracker_cday',
            'CASE WHEN daydate >= :today THEN 0 ELSE 1 END ASC,
             CASE WHEN daydate >= :todaytoo THEN daydate ELSE -daydate END ASC',
            ['today' => $today, 'todaytoo' => $today],
            $page
        );
    }

    /**
     * One page of {block_feedback_tracker_cpause}.
     *
     * @param int $page Zero-based; past the end means the last page.
     * @param int|null $now Epoch seconds, for tests.
     * @return array{total:int, page:int, rows:array}
     */
    public static function pauses(int $page, ?int $now = null): array {
        $now ??= time();
        return self::page(
            'block_feedback_tracker_cpause',
            'CASE WHEN timeend IS NULL OR timeend >= :now THEN 0 ELSE 1 END ASC,
             CASE WHEN timeend IS NULL OR timeend >= :nowtoo THEN timestart ELSE -timestart END ASC, id ASC',
            ['now' => $now, 'nowtoo' => $now],
            $page
        );
    }

    /**
     * Read one page of a table.
     *
     * @param string $table
     * @param string $orderby
     * @param array $params The parameters of the order.
     * @param int $page
     * @return array{total:int, page:int, rows:array}
     */
    private static function page(string $table, string $orderby, array $params, int $page): array {
        global $DB;
        $total = $DB->count_records($table);
        $last = max(0, (int) ceil($total / self::PER_PAGE) - 1);
        $page = max(0, min($page, $last));
        return [
            'total' => $total,
            'page' => $page,
            'rows' => $DB->get_records_sql(
                "SELECT * FROM {{$table}} ORDER BY $orderby",
                $params,
                $page * self::PER_PAGE,
                self::PER_PAGE
            ),
        ];
    }
}
