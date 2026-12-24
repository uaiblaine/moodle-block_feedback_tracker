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
 * Tests for the drain_queue scheduled task.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\task;

use block_feedback_tracker\local\sla\dirty_queue;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The drain task pops queued (course, group) tuples and queues one
 * `recompute_one` adhoc task per tuple. The adhoc task owns the queue-row
 * lifecycle: it deletes the row after a successful recompute. Failures
 * leave the row in place for the next scheduled tick to redispatch.
 */
#[CoversClass(drain_queue::class)]
final class drain_queue_test extends \advanced_testcase {
    /**
     * Buffer the task's mtrace() output, which Moodle's PHPUnit configuration
     * (beStrictAboutOutputDuringTests) reports as a risky test.
     * test_a_refused_dispatch_is_not_counted_as_dispatched() reads it.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        ob_start();
    }

    /**
     * Tear down the per-test output buffer.
     *
     * @return void
     */
    protected function tearDown(): void {
        ob_end_clean();
        parent::tearDown();
    }

    public function test_empty_queue_is_noop(): void {
        $this->resetAfterTest();
        $this->seed_config();

        (new drain_queue())->execute();

        global $DB;
        $this->assertSame(0, (int) $DB->count_records('block_feedback_tracker_queue'));
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(recompute_one::class));
    }

    public function test_single_queued_tuple_dispatches_adhoc_task(): void {
        $this->resetAfterTest();
        $this->seed_config();
        dirty_queue::enqueue(42, 99, dirty_queue::REASON_SUBMISSION);

        (new drain_queue())->execute();

        global $DB;
        // Queue row stays in place — recompute_one removes it after success.
        $this->assertSame(1, (int) $DB->count_records('block_feedback_tracker_queue'));
        $this->assertSame(
            0,
            (int) $DB->count_records('block_feedback_tracker_group'),
            'drain_queue must not call recompute_group itself.'
        );

        $adhoc = \core\task\manager::get_adhoc_tasks(recompute_one::class);
        $this->assertCount(1, $adhoc);
        $data = (array) reset($adhoc)->get_custom_data();
        $this->assertSame(42, (int) $data['courseid']);
        $this->assertSame(99, (int) $data['groupid']);
    }

    public function test_multiple_tuples_dispatch_one_adhoc_each(): void {
        $this->resetAfterTest();
        $this->seed_config();

        $tuples = [[10, 1], [10, 2], [20, 3], [30, 0]];
        foreach ($tuples as [$c, $g]) {
            dirty_queue::enqueue($c, $g, dirty_queue::REASON_SUBMISSION);
        }

        (new drain_queue())->execute();

        global $DB;
        $this->assertSame(4, (int) $DB->count_records('block_feedback_tracker_queue'));
        $this->assertCount(4, \core\task\manager::get_adhoc_tasks(recompute_one::class));
    }

    public function test_drain_writes_audit_log_row(): void {
        $this->resetAfterTest();
        $this->seed_config();
        dirty_queue::enqueue(42, 99, dirty_queue::REASON_SUBMISSION);

        (new drain_queue())->execute();

        global $DB;
        $this->assertGreaterThan(0, (int) $DB->count_records('block_feedback_tracker_log', [
            'reason' => 'drain',
        ]));
    }

    public function test_running_dispatched_adhoc_recomputes_and_removes_queue_row(): void {
        $this->resetAfterTest();
        $this->seed_config();
        dirty_queue::enqueue(42, 99, dirty_queue::REASON_SUBMISSION);

        (new drain_queue())->execute();
        foreach (\core\task\manager::get_adhoc_tasks(recompute_one::class) as $task) {
            $task->execute();
        }

        global $DB;
        $this->assertSame(0, (int) $DB->count_records('block_feedback_tracker_queue'));
        $row = $DB->get_record('block_feedback_tracker_group', ['courseid' => 42, 'groupid' => 99]);
        $this->assertNotFalse($row);
    }

    public function test_dispatch_dedupes_against_existing_observer_adhoc(): void {
        $this->resetAfterTest();
        $this->seed_config();

        /*
         * Mirror the submission_graded observer: queue an adhoc for
         * (42, 99) before the drain task fires. The dispatcher must
         * collapse into the same adhoc (core compares the JSON-encoded
         * custom data as a string), not create a second one.
         */
        $existing = new recompute_one();
        $existing->set_custom_data(['courseid' => 42, 'groupid' => 99]);
        \core\task\manager::queue_adhoc_task($existing, true);

        dirty_queue::enqueue(42, 99, dirty_queue::REASON_GRADE);

        (new drain_queue())->execute();

        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(recompute_one::class));
    }

    /**
     * A tuple whose recompute is already pending is merged into that task and
     * counted as dispatched: on Moodle 5.3 core returns the pending task's id
     * (MDL-86422), which recomputes the tuple. Only a false return is a refusal.
     *
     * @return void
     */
    public function test_a_pending_dispatch_is_merged_and_counted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->seed_config();

        // A recompute already pending for (42, 99): core merges the duplicate into it.
        $existing = new recompute_one();
        $existing->set_custom_data(['courseid' => 42, 'groupid' => 99]);
        \core\task\manager::queue_adhoc_task($existing, true);
        dirty_queue::enqueue(42, 99, dirty_queue::REASON_GRADE);
        // Control: a tuple with nothing pending is dispatched.
        dirty_queue::enqueue(43, 1, dirty_queue::REASON_GRADE);

        (new drain_queue())->execute();

        $this->assertCount(2, \core\task\manager::get_adhoc_tasks(recompute_one::class));
        $log = $DB->get_record('block_feedback_tracker_log', ['reason' => 'drain'], '*', MUST_EXIST);
        $this->assertSame(2, (int) $log->affectedrows, 'The merged tuple counts as dispatched.');
        $details = json_decode($log->details, true);
        $this->assertSame(0, $details['refused']);
        $this->assertStringNotContainsString('were not queued', ob_get_contents());
    }

    /**
     * What somebody just did is dispatched by the next run, however long the backlog of the hourly pass is, and
     * the backlog keeps its share of the run, oldest first.
     *
     * @return void
     */
    public function test_new_work_does_not_wait_behind_the_backlog(): void {
        global $DB;
        $this->resetAfterTest();
        $this->seed_config();
        set_config('recompute_batch_size', '4', 'block_feedback_tracker');
        $now = time();
        foreach (range(1, 12) as $i) {
            dirty_queue::enqueue(100 + $i, 0, dirty_queue::REASON_WINDOW);
            $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', $now - 600 + $i, ['courseid' => 100 + $i]);
        }
        dirty_queue::enqueue(7, 1, dirty_queue::REASON_GRADE);
        dirty_queue::enqueue(8, 1, dirty_queue::REASON_SUBMISSION);
        // The hourly pass reaches one of them before the drain does.
        dirty_queue::enqueue(7, 1, dirty_queue::REASON_WINDOW);

        $this->assertSame([7, 8, 101, 102], $this->dispatched_by_a_run());

        // A flood of new work leaves the oldest rows half of the run.
        foreach (range(1, 6) as $i) {
            dirty_queue::enqueue(200 + $i, 0, dirty_queue::REASON_SUBMISSION);
            $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', $now + $i, ['courseid' => 200 + $i]);
        }
        $this->assertSame([103, 104, 205, 206], $this->dispatched_by_a_run());
    }

    /**
     * Run the drain, then every task it queued.
     *
     * @return int[] The courses it dispatched, in order of id.
     */
    private function dispatched_by_a_run(): array {
        global $DB;
        (new drain_queue())->execute();
        $courseids = [];
        foreach (\core\task\manager::get_adhoc_tasks(recompute_one::class) as $task) {
            $courseids[] = (int) $task->get_custom_data()->courseid;
        }
        $DB->delete_records('task_adhoc');
        [$insql, $params] = $DB->get_in_or_equal($courseids);
        $DB->delete_records_select('block_feedback_tracker_queue', "courseid $insql", $params);
        sort($courseids);
        return $courseids;
    }

    /**
     * Score-formula and calendar settings read by rollup_service.
     */
    private function seed_config(): void {
        set_config('calver', '1', 'block_feedback_tracker');
        set_config('timezone', 'UTC', 'block_feedback_tracker');
        set_config('sla_goal_hours', '24', 'block_feedback_tracker');
        set_config('bucket_thresholds_eff', '24,48,120', 'block_feedback_tracker');
        set_config('weight_compliance', '0.40', 'block_feedback_tracker');
        set_config('weight_median', '0.25', 'block_feedback_tracker');
        set_config('weight_critical', '0.15', 'block_feedback_tracker');
        set_config('weight_pending', '0.10', 'block_feedback_tracker');
        set_config('weight_trend', '0.10', 'block_feedback_tracker');
        set_config('trend_window_days', '30', 'block_feedback_tracker');
        set_config('recompute_batch_size', '200', 'block_feedback_tracker');
        set_config('drain_time_cap_seconds', '50', 'block_feedback_tracker');
    }
}
