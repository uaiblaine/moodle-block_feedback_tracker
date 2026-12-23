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
 * Tests that windowed figures leave the rollup with the work they came from.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\task;

use block_feedback_tracker\local\sla\dirty_queue;
use block_feedback_tracker\local\sla\expired_rollups;
use block_feedback_tracker\local\sla\rollup_service;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Drives the hourly task, the drain and the recomputes it dispatches over
 * classes whose graded work has aged past the statistics window.
 *
 * The clock is moved by computing a rollup as of an earlier `$now` and running
 * the tasks at the real one: the plugin reads time() throughout, so core's
 * clock mock would not reach it.
 */
#[CoversClass(recompute_pending::class)]
#[CoversClass(expired_rollups::class)]
final class recompute_pending_window_test extends \advanced_testcase {
    /** @var string[] Every rollup column computed over the statistics window or the trend's fortnight. */
    private const WINDOWED = [
        'compliance_pct', 'compliance_pct_days', 'median_raw_h', 'p90_raw_h', 'max_raw_h',
        'median_eff_h', 'p90_eff_h', 'max_eff_h', 'cur_median_eff_h', 'cur_median_raw_h',
        'cur_median_eff_days', 'cur_median_perc_days', 'responsiveness_score', 'comp_compliance',
        'comp_median', 'comp_critical', 'comp_pending', 'comp_trend', 'trend_pct_30d',
        'median_queue_h', 'median_alloc_h', 'alloc_coverage_pct',
    ];

    /**
     * Seed the calendar every recompute reads.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator()->seed_default_platform_calendar();
    }

    /**
     * The plugin's data generator.
     *
     * @return \block_feedback_tracker_generator
     */
    private function generator(): \block_feedback_tracker_generator {
        return $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
    }

    /**
     * Grade two submissions of a class, a week apart, so that every windowed
     * column has a value when the rollup is computed just after the second.
     *
     * @param int $courseid
     * @param int $graded When the second was graded.
     * @param int $computed The "now" of the rollup.
     * @return void
     */
    private function seed_class(int $courseid, int $graded, int $computed): void {
        foreach ([$graded - 8 * DAYSECS, $graded] as $timegraded) {
            $this->generator()->create_ledger_row([
                'courseid' => $courseid,
                'timesubmitted' => $timegraded - 3 * DAYSECS,
                'timegraded' => $timegraded,
                'effectivehours' => 20.0,
                'waitinghours' => 72.0,
                'queuehours' => 4.0,
                'allochours' => 16.0,
                'slabucket' => 'excellent',
            ]);
        }
        $this->assertTrue(rollup_service::recompute_group($courseid, 0, $computed));
    }

    /**
     * The rollup row of a class.
     *
     * @param int $courseid
     * @return \stdClass
     */
    private function rollup(int $courseid): \stdClass {
        global $DB;
        return $DB->get_record('block_feedback_tracker_group', ['courseid' => $courseid, 'groupid' => 0], '*', MUST_EXIST);
    }

    /**
     * One hour of cron: the hourly task, a drain and the recomputes it queued.
     *
     * @return int How many tuples the hourly task left in the queue.
     */
    private function run_hour(): int {
        ob_start();
        (new recompute_pending())->execute();
        $queued = dirty_queue::size();
        (new drain_queue())->execute();
        $this->runAdhocTasks(recompute_one::class);
        ob_end_clean();
        return $queued;
    }

    /**
     * A class whose last graded work left the window loses every windowed
     * figure and its place among the peers, and is not queued again. The
     * controls: every figure was there before, and a class graded inside the
     * window keeps its own.
     *
     * @return void
     */
    public function test_an_emptied_class_loses_its_figures_and_settles(): void {
        global $DB;
        $now = time();
        $finished = (int) $this->generator()->create_tracked_course()->id;
        $active = (int) $this->generator()->create_tracked_course()->id;
        $this->seed_class($finished, $now - 40 * DAYSECS, $now - 39 * DAYSECS);
        $this->seed_class($active, $now - 3 * DAYSECS, $now - 2 * DAYSECS);
        foreach ([$finished, $active] as $courseid) {
            $row = $this->rollup($courseid);
            $this->assertSame(2, (int) $row->numgraded30d);
            foreach (self::WINDOWED as $column) {
                $this->assertNotNull($row->$column, "Control: $column is there first.");
            }
        }
        $this->assertSame(2, $DB->count_records_select('block_feedback_tracker_group', 'responsiveness_score IS NOT NULL'));

        $this->assertSame(2, $this->run_hour());

        $row = $this->rollup($finished);
        $this->assertSame(0, (int) $row->numgraded30d);
        foreach (self::WINDOWED as $column) {
            $this->assertNull($row->$column, $column);
        }
        $this->assertSame('nodata', $row->score_band);
        $row = $this->rollup($active);
        $this->assertSame(2, (int) $row->numgraded30d, 'Control: still inside the window.');
        $this->assertNotNull($row->responsiveness_score);
        $this->assertSame(
            [$active],
            array_map('intval', $DB->get_fieldset_select(
                'block_feedback_tracker_group',
                'courseid',
                'responsiveness_score IS NOT NULL'
            )),
            'The peer pool holds scored classes only.'
        );

        // A day later the settled class is left alone, while the active one is refreshed again.
        $DB->set_field('block_feedback_tracker_group', 'timerecomputed', $now - 2 * DAYSECS);
        $this->assertSame(1, $this->run_hour());
        $this->assertSame($now - 2 * DAYSECS, (int) $this->rollup($finished)->timerecomputed);
        $this->assertGreaterThanOrEqual($now, (int) $this->rollup($active)->timerecomputed);
        // And nothing is queued again within the day.
        $this->assertSame(0, $this->run_hour());
    }

    /**
     * A class is cleared whether or not the plugin still processes its
     * course: the block is gone, or the course is hidden.
     *
     * @return void
     */
    public function test_a_course_no_longer_processed_is_cleared_too(): void {
        $now = time();
        $without = (int) $this->getDataGenerator()->create_course()->id;
        $hidden = (int) $this->generator()->create_tracked_course(['visible' => 0])->id;
        foreach ([$without, $hidden] as $courseid) {
            $this->seed_class($courseid, $now - 40 * DAYSECS, $now - 39 * DAYSECS);
            $this->assertNotNull($this->rollup($courseid)->responsiveness_score);
        }

        $this->run_hour();

        foreach ([$without, $hidden] as $courseid) {
            $this->assertNull($this->rollup($courseid)->responsiveness_score);
        }
    }

    /**
     * One run queues a bounded number of classes, the longest unrefreshed
     * first, and the next runs carry on from there.
     *
     * @return void
     */
    public function test_a_run_is_bounded_and_the_next_carries_on(): void {
        global $DB;
        $now = time();
        set_config('recompute_batch_size', 1, 'block_feedback_tracker');
        $bound = expired_rollups::DRAINS_FILLED;
        for ($i = 1; $i <= $bound + 2; $i++) {
            $this->generator()->create_rollup_row([
                'courseid' => 1000 + $i,
                'numgraded30d' => 1,
                'timerecomputed' => $now - 2 * DAYSECS - $i,
            ]);
        }
        $queued = static fn(): array => array_map('intval', $DB->get_fieldset_select(
            'block_feedback_tracker_queue',
            'courseid',
            '1 = 1 ORDER BY courseid'
        ));

        (new recompute_pending())->execute();
        $this->assertSame(range(1003, 1000 + $bound + 2), $queued());
        (new recompute_pending())->execute();
        $this->assertSame(range(1001, 1000 + $bound + 2), $queued());
    }

    /**
     * A class already waiting in the queue keeps its place there, and one
     * refreshed within the day is not queued.
     *
     * @return void
     */
    public function test_a_queued_or_fresh_class_is_left_alone(): void {
        global $DB;
        $now = time();
        $this->generator()->create_rollup_row(['courseid' => 1001, 'timerecomputed' => $now - 2 * DAYSECS]);
        $this->generator()->create_rollup_row(['courseid' => 1002, 'timerecomputed' => $now - HOURSECS]);
        $this->generator()->create_rollup_row(['courseid' => 1003, 'timerecomputed' => $now - 2 * DAYSECS]);
        $DB->insert_record('block_feedback_tracker_queue', (object) [
            'courseid' => 1001, 'groupid' => 0, 'reason' => dirty_queue::REASON_GRADE, 'timeenqueued' => $now - 600,
        ]);

        (new recompute_pending())->execute();

        $this->assertSame(
            [1001 => $now - 600, 1003 => 0],
            array_map(
                static fn($time) => (int) $time === $now - 600 ? $now - 600 : 0,
                $DB->get_records_menu('block_feedback_tracker_queue', null, 'courseid', 'courseid, timeenqueued')
            )
        );
        $this->assertSame(
            dirty_queue::REASON_WINDOW,
            $DB->get_field('block_feedback_tracker_queue', 'reason', ['courseid' => 1003])
        );
    }

    /**
     * One run brings every stale waiting time up to date, however small the
     * batch, and a hand-in without a date does not keep it going.
     *
     * @return void
     */
    public function test_one_run_works_through_more_than_a_batch(): void {
        global $DB;
        set_config('pending_batch_size', '2', 'block_feedback_tracker');
        $old = time() - DAYSECS;
        foreach (range(1, 5) as $courseid) {
            $this->generator()->create_ledger_row(['courseid' => 9100 + $courseid, 'effectiveasof' => $old]);
        }
        foreach (range(1, 2) as $i) {
            $undated = $this->generator()->create_ledger_row([
                'courseid' => 9200,
                'timesubmitted' => 0,
                'effectiveasof' => $old - 60,
            ]);
        }

        ob_start();
        (new recompute_pending())->execute();
        ob_end_clean();

        $this->assertSame(
            [$undated - 1, $undated],
            array_map('intval', $DB->get_fieldset_select(
                'block_feedback_tracker_sub',
                'id',
                'effectiveasof <= :old ORDER BY id',
                ['old' => $old]
            ))
        );
        $this->assertSame(5, dirty_queue::size());
        $this->assertSame(
            5,
            $DB->count_records('block_feedback_tracker_queue', ['reason' => dirty_queue::REASON_WINDOW]),
            'Time alone moved these figures: they are not new work.'
        );
    }
}
