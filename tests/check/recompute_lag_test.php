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
 * Tests for the recompute lag status check.
 *
 * @package    block_feedback_tracker
 * @category   test
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\check\status;

use advanced_testcase;
use block_feedback_tracker\local\sla\dirty_queue;
use core\check\manager;
use core\check\result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * The check warns about work cron has left behind, and only about that.
 *
 * @package    block_feedback_tracker
 * @category   test
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(recompute_lag::class)]
#[CoversFunction('block_feedback_tracker_status_checks')]
final class recompute_lag_test extends advanced_testcase {
    /**
     * The status the check gives now.
     *
     * @return string
     */
    private function verdict(): string {
        return (new recompute_lag())->get_result()->get_status();
    }

    /**
     * Seed one ledger row.
     *
     * @param array $overrides
     * @return int
     */
    private function row(array $overrides): int {
        return $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker')->create_ledger_row($overrides);
    }

    /**
     * A waiting time nobody updated for hours is a warning; the same age on a graded row, or on a hand-in without a
     * date, which no task updates, is not.
     *
     * @return void
     */
    public function test_an_old_waiting_time_warns(): void {
        global $DB;
        $this->resetAfterTest();
        $old = time() - recompute_lag::PENDING_LIMIT - 60;
        $this->assertSame(result::OK, $this->verdict());

        $this->row(['effectiveasof' => $old, 'timegraded' => $old]);
        $this->row(['effectiveasof' => $old, 'timesubmitted' => 0]);
        $late = $this->row(['effectiveasof' => time() - HOURSECS]);
        $this->assertSame(result::OK, $this->verdict());

        $DB->set_field('block_feedback_tracker_sub', 'effectiveasof', $old, ['id' => $late]);
        $this->assertSame(result::WARNING, $this->verdict());
    }

    /**
     * A row that was never brought up to date is as old as the row itself.
     *
     * @return void
     */
    public function test_a_waiting_time_never_computed_ages_from_its_creation(): void {
        global $DB;
        $this->resetAfterTest();
        $id = $this->row(['effectiveasof' => null]);
        $this->assertSame(result::OK, $this->verdict());

        $DB->set_field('block_feedback_tracker_sub', 'timecreated', time() - recompute_lag::PENDING_LIMIT - 60, ['id' => $id]);
        $this->assertSame(result::WARNING, $this->verdict());
    }

    /**
     * A class summary waiting in the queue for hours is a warning.
     *
     * @return void
     */
    public function test_an_old_queue_row_warns(): void {
        global $DB;
        $this->resetAfterTest();
        dirty_queue::enqueue(1, 0, dirty_queue::REASON_SUBMISSION);
        $this->assertSame(result::OK, $this->verdict());

        $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', time() - recompute_lag::QUEUE_LIMIT - 60);
        $this->assertSame(result::WARNING, $this->verdict());
    }

    /**
     * Core's System status report lists the check under the block's component.
     *
     * @return void
     */
    public function test_core_collects_the_check(): void {
        $refs = array_map(static fn($check): string => $check->get_ref(), manager::get_status_checks());

        $this->assertContains('block_feedback_tracker_recompute_lag', $refs);
    }
}
