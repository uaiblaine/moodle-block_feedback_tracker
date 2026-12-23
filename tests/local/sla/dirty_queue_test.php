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
 * Tests for the dirty queue.
 *
 * @package    block_feedback_tracker
 * @category   test
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The queue collapses a burst of writes for one (courseid, groupid) tuple into
 * a single row. `enqueue()` is called after the ledger row is written, so an
 * exception escaping it fails the calling write path over a row already stored.
 */
#[CoversClass(dirty_queue::class)]
final class dirty_queue_test extends \advanced_testcase {
    /**
     * A second enqueue for the same tuple refreshes the row rather than adding
     * one, and carries the newer reason.
     *
     * @return void
     */
    public function test_a_repeat_enqueue_refreshes_the_same_row(): void {
        global $DB;
        $this->resetAfterTest();

        dirty_queue::enqueue(42, 7, dirty_queue::REASON_SUBMISSION);
        $first = $DB->get_record('block_feedback_tracker_queue', ['courseid' => 42, 'groupid' => 7]);
        $this->assertNotEmpty($first);
        $this->assertSame(dirty_queue::REASON_SUBMISSION, $first->reason);

        // Rewind the stamp so the refresh is observable without waiting a second.
        $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', 100, ['id' => $first->id]);

        dirty_queue::enqueue(42, 7, dirty_queue::REASON_GRADE);

        $this->assertSame(1, $DB->count_records('block_feedback_tracker_queue'));
        $second = $DB->get_record('block_feedback_tracker_queue', ['courseid' => 42, 'groupid' => 7]);
        $this->assertSame((int) $first->id, (int) $second->id, 'The row is refreshed in place.');
        $this->assertSame(dirty_queue::REASON_GRADE, $second->reason, 'The newer cause wins.');
        $this->assertGreaterThan(100, (int) $second->timeenqueued, 'And the enqueue time moves forward.');
    }

    /**
     * Distinct tuples stay distinct — including groupid 0, which is a real
     * scope ("ungrouped"), not a missing value.
     *
     * @return void
     */
    public function test_distinct_tuples_get_distinct_rows(): void {
        global $DB;
        $this->resetAfterTest();

        dirty_queue::enqueue(42, 0, dirty_queue::REASON_SUBMISSION);
        dirty_queue::enqueue(42, 7, dirty_queue::REASON_SUBMISSION);
        dirty_queue::enqueue(43, 0, dirty_queue::REASON_SUBMISSION);

        $this->assertSame(3, $DB->count_records('block_feedback_tracker_queue'));
        $this->assertSame(3, dirty_queue::size());
    }

    /**
     * The tuple is unique at the database level, so a concurrent writer that
     * inserts between `enqueue()`'s read and its insert makes the insert throw,
     * which is what the recovery in `enqueue()` handles.
     *
     * This pins the precondition; concurrent_insert_test drives the recovery
     * itself. Without the unique index the recovery code guards nothing, and
     * this test fails.
     *
     * @return void
     */
    public function test_the_tuple_is_unique_at_the_database_level(): void {
        global $DB;
        $this->resetAfterTest();

        dirty_queue::enqueue(42, 7, dirty_queue::REASON_SUBMISSION);

        $this->expectException(\dml_write_exception::class);
        $DB->insert_record('block_feedback_tracker_queue', (object) [
            'courseid' => 42,
            'groupid' => 7,
            'reason' => dirty_queue::REASON_GRADE,
            'timeenqueued' => time(),
        ]);
    }

    /**
     * A bulk pass over a tuple that somebody's action dirtied refreshes its time, and it stays new work; new work
     * over a bulk row makes it new work.
     *
     * @return void
     */
    public function test_a_bulk_pass_does_not_hide_new_work(): void {
        global $DB;
        $this->resetAfterTest();

        dirty_queue::enqueue(42, 7, dirty_queue::REASON_GRADE);
        $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', 100, ['courseid' => 42]);
        dirty_queue::enqueue(42, 7, dirty_queue::REASON_CALENDAR);
        dirty_queue::enqueue(43, 7, dirty_queue::REASON_CALENDAR);

        $rows = $DB->get_records_menu('block_feedback_tracker_queue', null, 'courseid', 'courseid, reason');
        $this->assertSame([42 => dirty_queue::REASON_GRADE, 43 => dirty_queue::REASON_CALENDAR], $rows);
        $this->assertGreaterThan(100, (int) $DB->get_field('block_feedback_tracker_queue', 'timeenqueued', ['courseid' => 42]));

        dirty_queue::enqueue(43, 7, dirty_queue::REASON_SUBMISSION);
        $this->assertSame(
            dirty_queue::REASON_SUBMISSION,
            $DB->get_field('block_feedback_tracker_queue', 'reason', ['courseid' => 43])
        );
    }

    /**
     * The hourly pass leaves a queued tuple in its place, so that a queue longer than an hour of drains is served whole;
     * anything somebody did still refreshes it.
     *
     * @return void
     */
    public function test_the_hourly_pass_leaves_a_queued_tuple_where_it_is(): void {
        global $DB;
        $this->resetAfterTest();
        $stamp = fn(int $courseid): int => (int) $DB->get_field(
            'block_feedback_tracker_queue',
            'timeenqueued',
            ['courseid' => $courseid]
        );
        dirty_queue::enqueue(1, 0, dirty_queue::REASON_WINDOW);
        $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', 100, ['courseid' => 1]);
        dirty_queue::enqueue(1, 0, dirty_queue::REASON_WINDOW);
        $this->assertSame(100, $stamp(1));
        dirty_queue::enqueue(1, 0, dirty_queue::REASON_GRADE);
        $this->assertGreaterThan(100, $stamp(1), 'Control.');
        $DB->delete_records('block_feedback_tracker_queue');

        // Ten classes, three hours of passes, two runs an hour of two each.
        $served = [];
        for ($hour = 0; $hour < 3; $hour++) {
            for ($courseid = 1; $courseid <= 10; $courseid++) {
                dirty_queue::enqueue($courseid, 0, dirty_queue::REASON_WINDOW);
            }
            for ($run = 0; $run < 2; $run++) {
                foreach (dirty_queue::pop_batch(2) as $row) {
                    $served[(int) $row->courseid] = true;
                    $DB->delete_records('block_feedback_tracker_queue', ['id' => $row->id]);
                }
            }
            $DB->execute('UPDATE {block_feedback_tracker_queue} SET timeenqueued = timeenqueued - 3600');
        }
        $this->assertCount(10, $served);
    }

    /**
     * Deleting an activity queues its classes as a walk over many rows, not as somebody's hand-in.
     *
     * @return void
     */
    public function test_deleting_an_activity_is_not_new_work(): void {
        global $DB;
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker')->create_ledger_row(['cmid' => 77001]);
        $DB->delete_records('block_feedback_tracker_queue');

        submission_ledger::delete_for_cm(77001);

        $this->assertSame(
            [dirty_queue::REASON_BULK],
            $DB->get_fieldset_select('block_feedback_tracker_queue', 'reason', '1 = 1')
        );
    }

    /**
     * A run cut short serves new work and the backlog in turns, and a batch of one is read as two so that it can. A walk
     * over many rows queues nobody's action, also when it ends in an exception.
     *
     * @return void
     */
    public function test_new_work_and_the_backlog_take_turns(): void {
        global $DB;
        $this->resetAfterTest();
        foreach ([1, 2, 3] as $courseid) {
            dirty_queue::enqueue($courseid, 0, dirty_queue::REASON_WINDOW);
        }
        dirty_queue::enqueue(8, 0, dirty_queue::REASON_SUBMISSION);
        dirty_queue::enqueue(9, 0, dirty_queue::REASON_GRADE);
        $order = static fn(int $size): array => array_map('intval', array_column(dirty_queue::pop_batch($size), 'courseid'));
        $this->assertSame([9, 1, 8, 2], $order(4));
        $this->assertSame([9, 1], $order(1));
        $this->assertSame([9, 1, 8, 2, 3], $order(50));

        try {
            dirty_queue::in_bulk(static function (): void {
                dirty_queue::enqueue(10, 0, dirty_queue::REASON_SUBMISSION);
                throw new \coding_exception('stop');
            });
            $this->fail('The exception travels.');
        } catch (\coding_exception $e) {
            dirty_queue::enqueue(11, 0, dirty_queue::REASON_SUBMISSION);
        }
        $reasons = $DB->get_records_menu('block_feedback_tracker_queue', null, '', 'courseid, reason');
        $this->assertSame(dirty_queue::REASON_BULK, $reasons[10]);
        $this->assertSame(dirty_queue::REASON_SUBMISSION, $reasons[11]);
    }

    /**
     * Reading a batch of the backlog returns the oldest tuples first and consumes nothing:
     * a tuple leaves the queue only when its row is deleted, as recompute_one
     * does after a successful recompute.
     *
     * @return void
     */
    public function test_the_batch_is_fifo_and_leaves_the_rows_in_place(): void {
        global $DB;
        $this->resetAfterTest();

        dirty_queue::enqueue(1, 0, dirty_queue::REASON_BULK);
        dirty_queue::enqueue(2, 0, dirty_queue::REASON_BULK);
        $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', 100, ['courseid' => 1]);
        $DB->set_field('block_feedback_tracker_queue', 'timeenqueued', 200, ['courseid' => 2]);

        $batch = array_values(dirty_queue::pop_batch(10));
        $this->assertCount(2, $batch);
        $this->assertSame(1, (int) $batch[0]->courseid, 'Oldest first.');

        $this->assertSame(2, dirty_queue::size(), 'Reading a batch removes nothing.');
        $DB->delete_records('block_feedback_tracker_queue', ['id' => $batch[0]->id]);

        $this->assertSame(1, dirty_queue::size());
        $remaining = array_values(dirty_queue::pop_batch(10));
        $this->assertSame(2, (int) $remaining[0]->courseid);
    }
}
