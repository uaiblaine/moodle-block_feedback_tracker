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
 * An old mark with a new date does not answer work handed in again.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use block_feedback_tracker\task\backfill_one_submission;
use block_feedback_tracker\task\reconcile_ledger;

/**
 * Work marked 70 and handed in again within the attempt, and then each thing core does to the grade row.
 *
 * Every act goes through core's own door (the grading form, quick grading, the
 * batch actions, the offline worksheet), so the events and the date are core's.
 *
 * Class-level covers docblock because this branch keeps 4.5-style metadata.
 *
 * @covers \block_feedback_tracker\local\sla\submission_ledger
 * @covers \block_feedback_tracker\local\sla\grading_state
 * @covers \block_feedback_tracker\local\sla\observer
 * @covers \block_feedback_tracker\task\reconcile_ledger
 */
final class restamped_grade_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The course module. */
    private \stdClass $cm;

    /** @var \stdClass The student. */
    private \stdClass $student;

    /** @var \stdClass[] Three teachers; the first is the allocated marker and gave the 70. */
    private array $teachers;

    /** @var int When the work was handed in again. */
    private int $handin;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/assign/tests/fixtures/testable_assign.php');
        $this->resetAfterTest();
        submission_ledger::reset_memos();
        group_resolver::reset_memo();
        course_access::reset_memo();
    }

    /**
     * What only gives the old mark a new date. The number is the teacher the act allocates: -1 takes the marker off.
     *
     * @return array
     */
    public static function acts_that_mark_nothing(): array {
        return [
            'another marker is allocated in quick grading' => ['quick', 'inmarking', 'inmarking', 2],
            'another marker is allocated in the form' => ['form', 'inmarking', 'inmarking', 2],
            'the marker is taken off in quick grading' => ['quick', 'inmarking', 'inmarking', -1],
            'the marker is taken off in the form' => ['form', 'inmarking', 'inmarking', -1],
            'another marker is allocated as the marking starts' => ['quick', 'notmarked', 'inmarking', 2],
            'another marker is allocated and the state goes back' => ['quick', 'released', 'inmarking', 2],
            'another marker is allocated to marking said to be completed' => ['quick', 'inmarking', 'readyforreview', 2],
            'the state goes back to in marking, in a batch' => ['batch', 'released', 'inmarking'],
            'the state goes back to in marking, in quick grading' => ['quick', 'released', 'inmarking'],
            'the state goes back to in marking, in the form' => ['form', 'released', 'inmarking'],
            'the state goes back to in review, in a batch' => ['batch', 'released', 'inreview'],
            'the state goes back to in review, in quick grading' => ['quick', 'released', 'inreview'],
            'the marking starts, in a batch' => ['batch', 'notmarked', 'inmarking'],
            'the marking starts, in quick grading' => ['quick', 'notmarked', 'inmarking'],
            'a batch sets the state the work is in already' => ['batch', 'inmarking', 'inmarking'],
        ];
    }

    /**
     * Work handed in again waits until it is marked again, whatever moves the date of the mark it had.
     *
     * @param string $act
     * @param string $before The workflow state the work was handed in again under.
     * @param string $after The state the act sets.
     * @param int|null $marker The teacher it allocates, null to leave the marker as it is.
     * @dataProvider acts_that_mark_nothing
     * @return void
     */
    public function test_an_old_mark_with_a_new_date_answers_nothing(
        string $act,
        string $before,
        string $after,
        ?int $marker = null
    ): void {
        $this->handed_in_again([], $before);

        $this->act($act, $after, $marker);

        $this->assert_only_the_date_moved();
        $this->write();
        $row = $this->row();
        $this->assertSame([1, null, null, null], [(int) $row->cycle, $row->timemarked, $row->timegraded, $row->timeclosed]);
        $this->assertSame(0, $this->repairs(), 'The reconciler asks for no repair the writer would not make.');

        // The control: the teacher marks it.
        $this->in_a_new_request();
        $this->mark_in_form($this->teachers[2], 85.0, 'readyforreview');
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * What answers work handed in again although the mark is the same.
     *
     * @return array
     */
    public static function acts_that_stand_by_the_mark(): array {
        return [
            'the same teacher saves the same mark' => ['form', 'readyforreview', 'readyforreview'],
            'the same teacher saves the same mark, the state left at in marking' => ['form', 'inmarking', 'inmarking'],
            'another teacher saves the same mark' => ['form_other', 'inmarking', 'inmarking'],
            'the marking is completed with the same mark' => ['form', 'inmarking', 'readyforreview'],
            'a batch says again that the marking is completed' => ['batch', 'readyforreview', 'readyforreview'],
            'the mark is released again in a batch' => ['batch', 'readyforreview', 'released'],
            'the mark is released again in quick grading' => ['quick', 'readyforreview', 'released'],
            'the mark is released again in the form' => ['form', 'readyforrelease', 'released'],
        ];
    }

    /**
     * A teacher who saves the same mark again, or releases it, has answered.
     *
     * @param string $act
     * @param string $before
     * @param string $after
     * @dataProvider acts_that_stand_by_the_mark
     * @return void
     */
    public function test_a_mark_somebody_stands_by_answers(string $act, string $before, string $after): void {
        $this->handed_in_again([], $before);
        $since = time();

        $this->act($act, $after);

        $this->assert_only_the_date_moved();
        $row = $this->row();
        $this->assertSame(1, (int) $row->cycle);
        // The form reports a release before it saves, and the save may fall in the next second: the report is the answer.
        $this->assertGreaterThanOrEqual($since, (int) $row->timegraded, 'Answered now, not when core last dated the mark.');
        $this->assertLessThanOrEqual((int) $row->timemarked, (int) $row->timegraded);
        $this->assertSame(0, $this->repairs());

        $this->write();
        $this->assertNotNull($this->row()->timegraded, 'Answered work stays answered when it is read again.');
    }

    /**
     * Who says that the old mark stands, after core had already given it a new date.
     *
     * @return array
     */
    public static function answers_after_a_new_date(): array {
        return [
            'released in the form' => ['form', 'released'],
            'released in quick grading' => ['quick', 'released'],
            'released in a batch' => ['batch', 'released'],
            'in review in the form' => ['form', 'inreview'],
            'in review in quick grading' => ['quick', 'inreview'],
            'in review in a batch' => ['batch', 'inreview'],
            'saved in the form' => ['form', 'inmarking'],
        ];
    }

    /**
     * An answer is dated when it was given, not when core last dated the old mark. The form and quick grading report the
     * state while the grade row still has that earlier date.
     *
     * @dataProvider answers_after_a_new_date
     * @param string $act
     * @param string $state
     * @return void
     */
    public function test_an_answer_is_dated_when_it_was_given(string $act, string $state): void {
        global $DB;
        $this->handed_in_again();
        $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, ['userid' => $this->student->id]);
        $this->write();
        $this->assertNull($this->row()->timemarked, 'Precondition: the new date answered nothing.');
        $before = time();

        $this->act($act, $state);

        $row = $this->row();
        $this->assertGreaterThanOrEqual($before, (int) $row->timemarked);
        $this->assertGreaterThanOrEqual($before, (int) $row->timegraded);
        $this->write();
        $this->assertSame($row->timegraded, $this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * The marker allocated a while ago who saves the same mark answers: the ledger learned of them at the allocation,
     * with no help from the reconciler, and does not take the save for one more.
     *
     * @return void
     */
    public function test_the_new_marker_who_saves_the_same_mark_answers(): void {
        foreach (['quick', 'form'] as $act) {
            $this->handed_in_again();
            $this->act($act, 'inmarking', 2);
            $row = $this->row();
            $this->assertNull($row->timegraded, 'Control: the allocation answered nothing.');
            $this->assertSame((int) $this->teachers[2]->id, (int) $row->allocmarkerid);
            $this->assertSame(submission_ledger::ALLOC_SOURCE_OBSERVED, $row->allocsource);
            $this->assertNotNull($row->timeallocmarker);

            $this->in_a_new_request();
            $this->mark_in_form($this->teachers[2], 70.0, 'inmarking');

            $this->assertNotNull($this->row()->timegraded, $act);
        }
    }

    /**
     * Work nobody was allocated to: its first marker is an allocation, and the save after it an answer.
     *
     * @return void
     */
    public function test_a_first_marker_answers_nothing(): void {
        $this->handed_in_again([], 'inmarking', false);
        $this->assertSame(0, (int) $this->row()->allocmarkerid, 'Precondition.');

        $this->act('quick', 'inmarking', 2);
        $this->assert_only_the_date_moved();
        $this->assertNull($this->row()->timegraded);

        $this->in_a_new_request();
        $this->mark_in_form($this->teachers[2], 70.0, 'inmarking');
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * What else may come in the save that allocates another marker, and answers.
     *
     * @return array
     */
    public static function answers_that_come_with_a_marker(): array {
        return [
            'a new mark' => ['inmarking', 85.0],
            'the mark moved on to in review' => ['inreview', 70.0],
            'the mark released again' => ['released', 70.0],
        ];
    }

    /**
     * A new mark, or a state past the marking, answers although the same save allocates another marker. The answered work
     * keeps the marker it had, and no measure, as when no save told of the marker.
     *
     * @dataProvider answers_that_come_with_a_marker
     * @param string $state
     * @param float $grade
     * @return void
     */
    public function test_a_save_may_allocate_and_answer(string $state, float $grade): void {
        $this->handed_in_again();

        $this->quick_grade($state, 2, $grade);

        $row = $this->row();
        $this->assertNotNull($row->timegraded);
        $this->assertSame([(int) $this->teachers[0]->id, null], [(int) $row->allocmarkerid, $row->timeallocated]);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * A teacher's save is the first the ledger hears of the new hand-in, and the marker changed after the earlier answer:
     * what the ledger knows is who had the earlier work, so the save is no allocation.
     *
     * @return void
     */
    public function test_a_hand_in_first_heard_of_at_its_save_is_answered(): void {
        global $DB;
        $this->marked();
        $DB->set_field('assign_user_flags', 'workflowstate', 'inmarking', ['userid' => $this->student->id]);
        $this->write();
        $this->activity()->testable_process_set_batch_marking_allocation(
            (string) $this->student->id,
            (int) $this->teachers[2]->id
        );
        $DB->set_field('assign_submission', 'timemodified', $this->handin, ['userid' => $this->student->id]);
        $this->assertSame(
            [0, (int) $this->teachers[0]->id],
            [(int) $this->row()->cycle, (int) $this->row()->allocmarkerid],
            'Precondition: the ledger knows only the earlier work and its marker.'
        );

        $this->mark_in_form($this->teachers[2], 70.0, 'inmarking');

        $this->assertSame(1, (int) $this->row()->cycle);
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Without an earlier mark there is nothing to mistake for an answer: another marker allocated in quick grading is
     * left to the reconciler, and no measure of a first hand-in changes.
     *
     * @return void
     */
    public function test_an_allocation_on_a_first_hand_in_changes_no_measure(): void {
        global $DB;
        $this->build();
        $this->activity()->get_user_grade((int) $this->student->id, true);
        $this->activity()->testable_process_set_batch_marking_allocation(
            (string) $this->student->id,
            (int) $this->teachers[0]->id
        );
        $this->write();
        submission_ledger::stamp_allocation_for_user((int) $this->cm->id, (int) $this->student->id, time() - DAYSECS);
        $before = $this->row();
        $this->assertNotNull($before->timeallocated, 'Precondition.');

        $this->act('quick', 'notmarked', 2);

        $this->assertSame(
            (int) $this->teachers[2]->id,
            (int) $DB->get_field('assign_user_flags', 'allocatedmarker', ['userid' => $this->student->id]),
            'Precondition: core has the new marker.'
        );
        $after = $this->row();
        $this->assertSame(
            [$before->allocmarkerid, $before->timeallocmarker, $before->queuehours, null],
            [$after->allocmarkerid, $after->timeallocmarker, $after->queuehours, $after->timegraded]
        );
    }

    /**
     * A new hand-in knows its marker from the start, so that a save made before any reconciler run is heard, and it is
     * known without a measure: the reconciler still dates the allocation, as for work whose marker it finds itself.
     *
     * @return void
     */
    public function test_a_new_hand_in_knows_its_marker_and_no_measure(): void {
        global $DB;
        $this->handed_in_again();
        $row = $this->row();
        $this->assertSame((int) $this->teachers[0]->id, (int) $row->allocmarkerid);
        $this->assertSame(
            [null, null, null, null],
            [$row->timeallocated, $row->timeallocmarker, $row->queuehours, $row->allocsource]
        );
        $when = $this->handin + HOURSECS;
        $stamp = function () use ($when): array {
            submission_ledger::stamp_allocation_for_user(
                (int) $this->cm->id,
                (int) $this->student->id,
                $when,
                submission_ledger::ALLOC_SOURCE_RECONCILED
            );
            $row = $this->row();
            return [(int) $row->timeallocated, (int) $row->timeallocmarker, $row->queuehours, $row->allocsource];
        };

        $known = $stamp();

        $this->assertSame([$when, $when], array_slice($known, 0, 2));
        $this->assertNotNull($known[2]);
        // The control: a row that did not name its marker, as before.
        $DB->set_field('block_feedback_tracker_sub', 'allocmarkerid', 0, ['id' => $row->id]);
        $DB->set_field('block_feedback_tracker_sub', 'timeallocated', null, ['id' => $row->id]);
        $DB->set_field('block_feedback_tracker_sub', 'timeallocmarker', null, ['id' => $row->id]);
        $this->assertSame($known, $stamp());
    }

    /**
     * What a change of state says of the marking. A row older than the activity's marking workflow has no state to
     * compare with, and its next save counts.
     *
     * @return void
     */
    public function test_which_changes_of_state_leave_the_marking_open(): void {
        $order = ['notmarked', 'inmarking', 'readyforreview', 'inreview', 'readyforrelease', 'released'];
        $open = [];
        foreach (array_merge([null, 'graded'], $order) as $before) {
            foreach ($order as $after) {
                if (grading_state::leaves_marking_open($before, $after)) {
                    $open[$before][] = $after;
                }
            }
        }
        $this->assertSame([
            'notmarked' => ['inmarking'],
            'inmarking' => ['notmarked'],
            'readyforreview' => ['notmarked', 'inmarking'],
            'inreview' => ['notmarked', 'inmarking', 'readyforreview'],
            'readyforrelease' => ['notmarked', 'inmarking', 'readyforreview', 'inreview'],
            'released' => ['notmarked', 'inmarking', 'readyforreview', 'inreview', 'readyforrelease'],
        ], $open);
    }

    /**
     * A new mark is an answer whatever a batch action says of its state right after it, in the same request.
     *
     * @return void
     */
    public function test_a_state_set_after_a_new_mark_takes_nothing_back(): void {
        $this->handed_in_again();
        $this->mark_in_form($this->teachers[0], 85.0, 'inmarking');
        $this->assertNotNull($this->row()->timegraded, 'Precondition.');

        $this->act('batch', 'inmarking');

        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * After the state went back, marking the work with the same mark answers it.
     *
     * @return void
     */
    public function test_the_same_mark_after_the_state_went_back_answers(): void {
        $this->handed_in_again([], 'released');
        $this->act('batch', 'inmarking');
        $this->assertNull($this->row()->timegraded, 'Control: it was only sent back.');

        $this->in_a_new_request();
        $this->mark_in_form($this->teachers[0], 70.0, 'inmarking');

        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Where the event was lost, the reconciler finds a new mark by its value, and leaves an old one.
     *
     * @return void
     */
    public function test_the_reconciler_tells_a_new_mark_by_its_value(): void {
        global $DB;
        $this->handed_in_again();
        $DB->set_field('assign_grades', 'timemodified', time(), ['userid' => $this->student->id]);
        $this->assertSame(0, $this->repairs());

        $DB->set_field('assign_grades', 'grade', 71, ['userid' => $this->student->id]);
        $this->assertSame(1, $this->repairs());
        $this->assertNotNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs(), 'One repair is enough.');
    }

    /**
     * Without marking workflow core moves the date only when a grader saves, so the date is enough, event or not.
     *
     * @return void
     */
    public function test_without_marking_workflow_the_date_answers(): void {
        global $DB;
        $this->handed_in_again(['markingworkflow' => 0, 'markingallocation' => 0]);
        $DB->set_field('assign_grades', 'timemodified', time(), ['userid' => $this->student->id]);

        $this->assertSame(1, $this->repairs());

        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * How the maximum of the activity may change under an old mark.
     *
     * @return array
     */
    public static function new_maximums(): array {
        return ['the mark is rescaled' => [140.0], 'the mark is kept' => [70.0]];
    }

    /**
     * A new maximum is not a new mark, whether core rescales the old one or not.
     *
     * @param float $grade The old mark under the new maximum.
     * @dataProvider new_maximums
     * @return void
     */
    public function test_a_new_maximum_is_no_new_mark(float $grade): void {
        global $DB;
        $this->handed_in_again();
        $this->allocate_another();
        $DB->set_field('assign', 'grade', 200, ['id' => $this->cm->instance]);
        $DB->set_field('assign_grades', 'grade', $grade, ['userid' => $this->student->id]);

        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertNull($this->row()->timegraded);
        $this->write();
        $this->assertNull($this->row()->timegraded, 'Nor once the row holds the mark under the new maximum.');

        $DB->set_field('assign_grades', 'grade', 100, ['userid' => $this->student->id]);
        $this->assertSame(1, $this->repairs(), 'Control: another mark.');
    }

    /**
     * A hand-in the plugin learns of late, when the old mark already has its new date: the closed cycle knows the mark.
     *
     * @return void
     */
    public function test_a_hand_in_heard_of_late_is_not_answered_by_the_old_mark(): void {
        global $DB;
        $this->marked();
        $DB->set_field('assign_submission', 'timemodified', $this->handin, ['userid' => $this->student->id]);
        $DB->set_field('assign_grades', 'timemodified', time(), ['userid' => $this->student->id]);

        $this->write();

        $this->assertSame([1, null], [(int) $this->row()->cycle, $this->row()->timegraded]);
    }

    /**
     * A mark taken away leaves nothing to compare with: the same value given again is a mark.
     *
     * @return void
     */
    public function test_a_mark_taken_away_and_given_again_answers(): void {
        global $DB;
        $this->handed_in_again();
        $grade = ['userid' => $this->student->id];
        $DB->set_field('assign_grades', 'grade', -1, $grade);
        $this->write();
        $DB->set_field('assign_grades', 'grade', 70, $grade);
        $DB->set_field('assign_grades', 'timemodified', time(), $grade);

        $this->write();

        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Under anonymous marking core reports no save. A new mark is told by its value; the same one waits for a state
     * that says it stands.
     *
     * @return void
     */
    public function test_anonymous_marking_waits_for_a_state_that_says_the_mark_stands(): void {
        $this->handed_in_again(['blindmarking' => 1], 'inmarking');
        $this->allocate_another();
        $this->assertSame(0, $this->repairs());

        $this->in_a_new_request();
        $this->act('form', 'readyforreview');
        $this->assertSame(0, $this->repairs());
        $this->assertNull($this->row()->timegraded, 'Core says neither that it was saved nor by whom.');

        $this->in_a_new_request();
        $this->act('quick', 'inreview');
        $this->repairs();
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Under anonymous marking the release of the old mark is told by the state alone, and core gives the mark its new
     * date only after it reported the state. The work is answered then, not when the reconciler finds that date.
     *
     * @return void
     */
    public function test_anonymous_marking_takes_a_release_for_an_answer(): void {
        $this->handed_in_again(['blindmarking' => 1], 'readyforrelease');
        $since = time();

        $this->act('quick', 'released');

        $this->assert_only_the_date_moved();
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * A first mark of zero is a mark: a row that knows of no earlier one has nothing to take it for.
     *
     * @return void
     */
    public function test_a_first_mark_of_zero_answers(): void {
        $this->build(['blindmarking' => 1]);
        $this->write();
        $this->mark_in_form($this->teachers[0], 0.0, 'inmarking');
        $this->assertNull($this->row()->timegraded, 'Control: core reported nothing.');

        $this->assertSame(1, $this->repairs());
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Under anonymous marking a new value is a new mark, found by the reconciler.
     *
     * @return void
     */
    public function test_anonymous_marking_tells_a_new_mark_by_its_value(): void {
        $this->handed_in_again(['blindmarking' => 1], 'inmarking');
        $this->mark_in_form($this->teachers[0], 71.0, 'inmarking');
        $this->assertNull($this->row()->timegraded, 'Control: core reported nothing.');

        $this->assertSame(1, $this->repairs());
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * In an activity without a numeric grade there is no value to compare: an allocation answers nothing there either,
     * and a saved comment answers.
     *
     * @return void
     */
    public function test_grade_type_none_follows_the_same_rule(): void {
        global $DB;
        $this->handed_in_again(['grade' => 0]);
        $this->allocate_another();
        $this->assertGreaterThan(
            $this->handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $this->student->id]),
            'Precondition.'
        );
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertNull($this->row()->timegraded);

        $this->in_a_new_request();
        $this->mark_in_form($this->teachers[2], 0.0, 'inmarking', 'Read again');
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Opening the grading form on a first hand-in creates an empty grade row, which is nobody's answer when a batch
     * action on the state gives it a date.
     *
     * @return void
     */
    public function test_grade_type_none_takes_no_empty_row_for_an_earlier_answer(): void {
        global $DB;
        $this->build(['grade' => 0]);
        $this->activity()->get_user_grade((int) $this->student->id, true);
        $this->write();
        $this->act('batch', 'inmarking');
        $this->assertGreaterThan(
            $this->handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $this->student->id]),
            'Precondition: core gave the empty row a new date.'
        );
        $this->assertNull($this->row()->timegraded);
        $this->assertNull($this->row()->markvalue);
        $this->assertSame(0, $this->repairs());

        // The teacher's save, which core signs; the event is lost.
        $DB->set_field('assign_grades', 'grader', $this->teachers[0]->id, ['userid' => $this->student->id]);
        $this->assertSame(1, $this->repairs());
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * A state past its marking answers such work, though core leaves the empty row unsigned: the batch action dates that
     * row, and the form, where no comment is written, not even that. A batch that only starts the marking, and the form
     * opened for the work, answer nothing.
     *
     * @return void
     */
    public function test_grade_type_none_is_answered_by_a_state_past_marking(): void {
        global $DB;
        foreach (['inreview' => 'batch', 'readyforrelease' => 'form', 'released' => 'batch'] as $state => $act) {
            $this->build(['grade' => 0]);
            $this->write();
            $this->activity()->get_user_grade((int) $this->student->id, true);
            $this->write();
            $this->assertNull($this->row()->timegraded, 'Control: the form was only opened.');
            $this->act('batch', 'inmarking');
            $this->assertNull($this->row()->timegraded, 'Control: a state that is not past marking.');
            $this->in_a_new_request();
            // The date core gave the row then is not that of the answer.
            $grade = ['assignment' => $this->cm->instance];
            $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, $grade);
            $before = time();

            if ($act === 'batch') {
                $this->act('batch', $state);
            } else {
                $this->save_form($this->teachers[0], $this->student, 0.0, $state, '');
            }

            $this->assertSame(-1, (int) $DB->get_field('assign_grades', 'grader', $grade), 'Precondition: nobody signed it.');
            $row = $this->row();
            $this->assertGreaterThanOrEqual($before, (int) $row->timemarked, $state);
            $this->assertGreaterThanOrEqual($before, (int) $row->timegraded, $state);
            $this->write();
            $this->assertSame($row->timegraded, $this->row()->timegraded, $state);
            $this->assertSame(0, $this->repairs());
        }
    }

    /**
     * The grading form of such an activity saves no grade when the comment did not change. On a first hand-in that leaves
     * the empty row, dated as the work, and a state set there answers nothing, as for core. It is not answered by the event
     * and waiting again at the next write.
     *
     * @return void
     */
    public function test_grade_type_none_waits_where_core_saved_nothing(): void {
        global $DB;
        $this->build(['grade' => 0]);
        $this->write();

        $this->save_form($this->teachers[0], $this->student, 0.0, 'released', '');

        $this->assertLessThan(
            $this->handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $this->student->id]),
            'Precondition: an empty row, dated as the work.'
        );
        $this->assertNull($this->row()->timegraded);
        $this->write();
        $this->assertNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * A new mark whose event was lost keeps its own date when the work moves on later.
     *
     * @return void
     */
    public function test_a_new_mark_keeps_its_date_when_the_work_moves_on(): void {
        global $DB;
        $this->handed_in_again();
        $grade = ['userid' => $this->student->id];
        $DB->set_field('assign_grades', 'grade', 80, $grade);
        $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, $grade);

        $this->act('quick', 'inreview');

        $this->assertSame($this->handin + HOURSECS, (int) $this->row()->timegraded);
    }

    /**
     * Released in the form with the comment untouched, an activity without a numeric grade saves no grade: the state is all
     * that answers, and the old date of the grade row takes nothing back.
     *
     * @return void
     */
    public function test_a_release_that_saves_no_grade_answers_for_good(): void {
        global $DB;
        $this->handed_in_again(['grade' => 0], 'readyforreview');
        $since = time();

        $this->act('form', 'released');

        $this->assertLessThan(
            $this->handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $this->student->id]),
            'Precondition: core saved no grade.'
        );
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded, 'It stays answered.');

        // The control: the student hands in again, and that waits.
        $DB->set_field('assign_submission', 'timemodified', time() + 10, ['userid' => $this->student->id]);
        $this->write();
        $this->assertSame([2, null], [(int) $this->row()->cycle, $this->row()->timegraded]);
    }

    /**
     * An answer the state alone gave goes with the grade row, which core deletes when an attempt is removed.
     *
     * @return void
     */
    public function test_an_answer_of_the_state_goes_with_its_grade_row(): void {
        global $DB;
        $this->handed_in_again(['grade' => 0], 'readyforreview');
        // Not released: what the student has already been given stays recorded, whatever becomes of the grade.
        $this->act('form', 'inreview');
        $this->assertNotNull($this->row()->timegraded, 'Precondition.');

        $DB->delete_records('assign_grades', ['userid' => $this->student->id]);

        $this->assertSame(1, $this->repairs());
        $this->assertNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * Activities whose comments come with the offline grading worksheet.
     *
     * @return array
     */
    public static function worksheet_activities(): array {
        return [
            'without marking workflow' => [['markingworkflow' => 0, 'markingallocation' => 0]],
            'with marking workflow' => [[]],
        ];
    }

    /**
     * Comments imported with the offline grading worksheet answer an activity without a numeric grade, although core
     * leaves the grade row unsigned.
     *
     * @dataProvider worksheet_activities
     * @param array $settings
     * @return void
     */
    public function test_comments_from_the_offline_worksheet_answer(array $settings): void {
        global $DB;
        $this->build($settings + ['grade' => 0, 'assignfeedback_offline_enabled' => 1]);
        $this->activity()->get_user_grade((int) $this->student->id, true);
        $this->write();
        $this->assertNull($this->row()->timegraded, 'Control: opening the grading form answers nothing.');

        $this->import_comment('Read');

        $grade = $DB->get_record('assign_grades', ['userid' => $this->student->id], '*', MUST_EXIST);
        $this->assertSame('Read', $DB->get_field('assignfeedback_comments', 'commenttext', ['grade' => $grade->id]));
        $this->assertSame(grading_state::NO_GRADER, (int) $grade->grader, 'Precondition: core left it unsigned.');
        $this->assertNotNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertNotNull($this->row()->timegraded, 'It stays answered.');
    }

    /**
     * A batch that names the state the work is in already saves the unsigned row of ungraded work, and answers nothing.
     *
     * @return void
     */
    public function test_a_batch_state_answers_no_ungraded_work(): void {
        $this->build(['grade' => 0]);
        $this->act('batch', 'inmarking');
        $this->assertNull($this->row()->timegraded);
        $this->in_a_new_request();

        $this->act('batch', 'inmarking');

        $this->assertNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * A grade typed in the gradebook after the old mark got its new date answers at once, not at the next reconcile.
     *
     * @return void
     */
    public function test_a_gradebook_grade_answers_past_an_old_mark(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->handed_in_again();
        $this->allocate_another();
        $this->assertNull($this->row()->timegraded, 'Control.');

        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->cm->instance,
            'itemnumber' => 0]);
        $item->update_final_grade($this->student->id, 90, 'gradebook');

        $this->assertSame(gradebook_response::SOURCE_GRADEBOOK, $this->row()->closedsource);
    }

    /**
     * Work whose earlier mark is from before the plugin's first record keeps its label too.
     *
     * @return void
     */
    public function test_the_first_cycle_remembers_an_earlier_mark(): void {
        $this->marked();
        submission_ledger::delete_for_cm((int) $this->cm->id);
        $this->hand_in_again();
        $row = $this->row();
        $this->assertSame(0, (int) $row->cycle, 'Precondition: the ledger knows no earlier cycle.');
        $this->assertArrayHasKey((int) $row->id, resubmission::previous_marks([$row]), 'Control.');

        $this->allocate_another();
        $this->assert_only_the_date_moved();
        $this->write();

        $row = $this->row();
        $this->assertNull($row->timegraded);
        $this->assertArrayHasKey((int) $row->id, resubmission::previous_marks([$row]));
    }

    /**
     * A teacher who saves one member's mark again has not answered the other members of the team.
     *
     * @return void
     */
    public function test_standing_by_one_members_mark_answers_that_member_only(): void {
        global $DB;
        $this->build(['teamsubmission' => 1, 'markingallocation' => 0]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        groups_add_member($group, $this->student);
        groups_add_member($group, $other);
        $DB->insert_record('assign_submission', (object) [
            'assignment' => $this->cm->instance, 'userid' => 0, 'groupid' => $group->id, 'attemptnumber' => 0, 'latest' => 1,
            'timecreated' => time() - 3 * DAYSECS, 'timemodified' => time() - 3 * DAYSECS,
            'status' => submission_status::SUBMITTED,
        ]);
        foreach ([$this->student, $other] as $member) {
            $this->save_form($this->teachers[0], $member, 70.0, 'inmarking');
        }
        $this->to_the_past();
        $this->hand_in_again();
        // Core gives both marks a new date.
        $DB->set_field('assign_grades', 'timemodified', time(), ['assignment' => $this->cm->instance]);
        $this->in_a_new_request();

        $this->save_form($this->teachers[0], $this->student, 70.0, 'inmarking');

        $this->assertNotNull($this->row()->timegraded);
        $this->assertNull($this->row((int) $other->id)->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * The row keeps the mark it was answered with, or the one that does not answer it, and nothing without a mark.
     *
     * @return void
     */
    public function test_the_row_keeps_the_mark_and_its_maximum(): void {
        global $DB;
        $this->build();
        $this->write();
        $this->assertSame([null, null], [$this->row()->markvalue, $this->row()->markmax]);

        $this->mark_in_form($this->teachers[0], 70.0, 'inmarking');
        $this->assertEquals([70, 100], [$this->row()->markvalue, $this->row()->markmax]);

        $this->to_the_past();
        $this->hand_in_again();
        $this->assertNull($this->row()->timemarked, 'Control: the new hand-in is open.');
        $this->assertEquals([70, 100], [$this->row()->markvalue, $this->row()->markmax]);

        $DB->set_field('assign_grades', 'grade', null, ['userid' => $this->student->id]);
        $this->write();
        $this->assertSame([null, null], [$this->row()->markvalue, $this->row()->markmax]);
    }

    /**
     * Build a course with the block, one activity with marking workflow and marker allocation, a student who handed in
     * three days ago and three teachers.
     *
     * @param array $settings Activity settings over the defaults.
     * @return void
     */
    private function build(array $settings = []): void {
        global $DB;
        $this->setAdminUser();
        set_config('enablebusinesshours', 0, 'block_feedback_tracker');
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $generator->create_block('feedback_tracker', [
            'parentcontextid' => \context_course::instance($this->course->id)->id,
        ]);
        course_access::reset_memo();
        $instance = $generator->create_module('assign', $settings + [
            'course' => $this->course->id, 'markingworkflow' => 1, 'markingallocation' => 1, 'grade' => 100,
            'assignfeedback_comments_enabled' => 1,
        ]);
        $this->cm = get_coursemodule_from_instance('assign', $instance->id, 0, false, MUST_EXIST);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->teachers = [];
        for ($i = 0; $i < 3; $i++) {
            $this->teachers[] = $generator->create_and_enrol($this->course, 'editingteacher');
        }
        $this->handin = time() - DAYSECS;
        if (empty($settings['teamsubmission'])) {
            $DB->insert_record('assign_submission', (object) [
                'assignment' => $instance->id, 'userid' => $this->student->id, 'groupid' => 0, 'attemptnumber' => 0,
                'latest' => 1, 'timecreated' => time() - 3 * DAYSECS, 'timemodified' => time() - 3 * DAYSECS,
                'status' => submission_status::SUBMITTED,
            ]);
        }
    }

    /**
     * Mark the first hand-in 70, two days ago.
     *
     * @param array $settings Activity settings.
     * @param bool $allocated Whether the teacher who marks is allocated first.
     * @return void
     */
    private function marked(array $settings = [], bool $allocated = true): void {
        $this->build($settings);
        if ($allocated && $this->activity()->get_instance()->markingallocation) {
            $this->activity()->testable_process_set_batch_marking_allocation(
                (string) $this->student->id,
                (int) $this->teachers[0]->id
            );
        }
        $this->mark_in_form($this->teachers[0], 70.0, 'readyforreview', 'Read');
        $this->to_the_past();
    }

    /**
     * The first hand-in marked 70 two days ago, and the work handed in again a day ago, with the ledger told of both.
     *
     * @param array $settings Activity settings.
     * @param string $state The workflow state the work is in when it is handed in again.
     * @param bool $allocated Whether the first teacher is its marker.
     * @return void
     */
    private function handed_in_again(array $settings = [], string $state = 'inmarking', bool $allocated = true): void {
        global $DB;
        $this->marked($settings, $allocated);
        if (!empty($this->activity()->get_instance()->markingworkflow)) {
            $DB->set_field('assign_user_flags', 'workflowstate', $state, ['userid' => $this->student->id]);
        }
        $this->write();
        $this->hand_in_again();
        $row = $this->row();
        $this->assertSame(
            [1, null, null],
            [(int) $row->cycle, $row->timegraded, $row->timeallocated],
            'Precondition: the new hand-in is waiting, and the reconciler has not looked for its marker.'
        );
    }

    /**
     * Move every mark given so far, and what the gradebook and the ledger hold of it, two days into the past.
     *
     * @return void
     */
    private function to_the_past(): void {
        global $DB;
        $then = time() - 2 * DAYSECS;
        $here = ['assignment' => $this->cm->instance];
        $DB->set_field('assign_grades', 'timemodified', $then, $here);
        $DB->set_field_select('grade_grades', 'timemodified', $then, 'timemodified IS NOT NULL');
        $DB->set_field('grade_grades_history', 'timemodified', $then, []);
        submission_ledger::delete_for_cm((int) $this->cm->id);
        $this->write();
        $this->in_a_new_request();
    }

    /**
     * The student saves the work again, a day ago, and the ledger hears of it.
     *
     * @return void
     */
    private function hand_in_again(): void {
        global $DB;
        $DB->set_field('assign_submission', 'timemodified', $this->handin, ['assignment' => $this->cm->instance]);
        $this->write();
        $this->in_a_new_request();
    }

    /**
     * Do one of the acts of the data providers.
     *
     * @param string $act
     * @param string $state The workflow state it sets.
     * @param int|null $marker The teacher it allocates, -1 for none, null to leave the marker as it is.
     * @return void
     */
    private function act(string $act, string $state, ?int $marker = null): void {
        global $DB;
        switch ($act) {
            case 'batch':
                $this->setAdminUser();
                $before = time();
                $this->activity()->testable_process_set_batch_marking_workflow_state((int) $this->student->id, $state);
                // Core's form drops what it does not accept without a word.
                $who = ['userid' => $this->student->id];
                $this->assertSame($state, $DB->get_field('assign_user_flags', 'workflowstate', $who), 'Precondition.');
                $dated = (int) $DB->get_field('assign_grades', 'timemodified', $who);
                $this->assertGreaterThanOrEqual($before, $dated, 'Precondition: core saved the grade.');
                break;
            case 'quick':
                $this->quick_grade($state, $marker);
                break;
            case 'form':
                $this->save_form($this->teachers[0], $this->student, 70.0, $state, 'Read', $marker);
                break;
            case 'form_other':
                $this->mark_in_form($this->teachers[2], 70.0, $state, 'Read');
                break;
        }
        $this->setAdminUser();
    }

    /**
     * Allocate another marker in quick grading, which saves the row's mark again as it stands: one way core gives an old
     * mark a new date.
     *
     * @return void
     */
    private function allocate_another(): void {
        global $DB;
        $state = $DB->get_field('assign_user_flags', 'workflowstate', ['userid' => $this->student->id]);
        $this->act('quick', (string) $state, 2);
    }

    /**
     * The id of a teacher to allocate.
     *
     * @param int $marker As {@see self::act()} takes it.
     * @return int
     */
    private function marker_id(int $marker): int {
        return $marker < 0 ? 0 : (int) $this->teachers[$marker]->id;
    }

    /**
     * Save the student's grade in the grading form.
     *
     * @param \stdClass $teacher
     * @param float $grade
     * @param string $state The workflow state chosen in the form.
     * @param string $comment
     * @return void
     */
    private function mark_in_form(\stdClass $teacher, float $grade, string $state, string $comment = 'Read'): void {
        $this->save_form($teacher, $this->student, $grade, $state, $comment);
    }

    /**
     * Save a student's grade in the grading form.
     *
     * @param \stdClass $teacher
     * @param \stdClass $student
     * @param float $grade
     * @param string $state
     * @param string $comment
     * @param int|null $marker As {@see self::act()} takes it.
     * @return void
     */
    private function save_form(
        \stdClass $teacher,
        \stdClass $student,
        float $grade,
        string $state,
        string $comment = 'Read',
        ?int $marker = null
    ): void {
        $this->setUser($teacher);
        $data = [
            'attemptnumber' => 0,
            'assignfeedbackcomments_editor' => ['text' => $comment, 'format' => FORMAT_HTML],
        ];
        $settings = $this->activity()->get_instance();
        if ((float) $settings->grade !== 0.0) {
            $data['grade'] = (string) $grade;
        }
        if ($settings->markingworkflow) {
            $data['workflowstate'] = $state;
        }
        if ($settings->markingworkflow && $settings->markingallocation) {
            $flags = $this->activity()->get_user_flags((int) $student->id, true);
            $data['allocatedmarker'] = $marker === null ? (int) $flags->allocatedmarker : $this->marker_id($marker);
        }
        $this->activity()->save_grade((int) $student->id, (object) $data);
        $this->setAdminUser();
    }

    /**
     * Save the quick grading table, as the administrator.
     *
     * @param string $state
     * @param int|null $marker As {@see self::act()} takes it.
     * @param float|null $value The mark, null to leave it untouched.
     * @return void
     */
    private function quick_grade(string $state, ?int $marker = null, ?float $value = null): void {
        global $DB;
        $this->setAdminUser();
        $id = (int) $this->student->id;
        $grade = $DB->get_record('assign_grades', ['userid' => $id], '*', MUST_EXIST);
        $post = [
            'sesskey' => sesskey(),
            "grademodified_$id" => $grade->timemodified,
            "gradeattempt_$id" => 0,
            "quickgrade_$id" => format_float($value ?? $grade->grade, 2),
            "quickgrade_{$id}_workflowstate" => $state,
            "quickgrade_{$id}_allocatedmarker" => $marker === null
                ? (int) $this->activity()->get_user_flags($id, true)->allocatedmarker
                : $this->marker_id($marker),
        ];
        $result = $this->activity()->testable_process_save_quick_grades($post);
        $_POST = [];
        $this->assertSame(get_string('quickgradingchangessaved', 'assign'), $result, 'Precondition: the table was saved.');
    }

    /**
     * Import a worksheet that holds a comment for the student, as the offline grading page does.
     *
     * @param string $comment
     * @return void
     */
    private function import_comment(string $comment): void {
        global $CFG, $PAGE, $USER;
        require_once($CFG->dirroot . '/mod/assign/feedback/offline/importgradeslib.php');
        require_once($CFG->libdir . '/csvlib.class.php');
        $assign = $this->activity();
        $headers = [
            get_string('recordid', 'assign'), get_string('gradenoun'), get_string('lastmodifiedgrade', 'assign'),
            get_string('pluginname', 'assignfeedback_comments'),
        ];
        $row = [
            get_string('hiddenuser', 'assign') . $assign->get_uniqueid_for_user((int) $this->student->id), '',
            userdate(time()), $comment,
        ];
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draft, 'filepath' => '/', 'filename' => 'worksheet.csv',
        ], '"' . implode('","', $headers) . "\"\n\"" . implode('","', $row) . "\"\n");
        $_POST['sesskey'] = sesskey();
        $PAGE->set_url('/mod/assign/view.php', ['id' => $this->cm->id]);
        $assign->get_feedback_plugin_by_type('offline')->process_import_grades(
            $draft,
            \csv_import_reader::get_new_iid('assignfeedback_offline'),
            true
        );
        unset($_POST['sesskey']);
    }

    /**
     * The activity, read afresh as each request reads it.
     *
     * @return \mod_assign_testable_assign
     */
    private function activity(): \mod_assign_testable_assign {
        return new \mod_assign_testable_assign(\context_module::instance($this->cm->id), $this->cm, $this->course);
    }

    /**
     * Forget what the plugin remembers for the length of one request.
     *
     * @return void
     */
    private function in_a_new_request(): void {
        process_memos::reset();
    }

    /**
     * Have the ledger read the student's work again, as any event about it does.
     *
     * @return void
     */
    private function write(): void {
        submission_ledger::upsert_for_cm_user_attempt((int) $this->cm->id, (int) $this->student->id, 0);
    }

    /**
     * A student's live row.
     *
     * @param int $userid 0 for the first student.
     * @return \stdClass
     */
    private function row(int $userid = 0): \stdClass {
        global $DB;
        return $DB->get_record(
            'block_feedback_tracker_sub',
            ['cmid' => $this->cm->id, 'userid' => $userid ?: $this->student->id, 'iscurrent' => 1],
            '*',
            MUST_EXIST
        );
    }

    /**
     * Assert that core gave the old mark a new date and nothing else.
     *
     * @return void
     */
    private function assert_only_the_date_moved(): void {
        global $DB;
        $grade = $DB->get_record('assign_grades', ['userid' => $this->student->id], '*', MUST_EXIST);
        $this->assertEquals(70, $grade->grade, 'Precondition: nobody gave another mark.');
        $this->assertGreaterThan($this->handin, (int) $grade->timemodified, 'Precondition: core moved the date.');
    }

    /**
     * Run the reconciler's sweep of grades and the repairs it queued.
     *
     * @return int The rows it asked a repair for.
     */
    private function repairs(): int {
        ob_start();
        $found = (int) (new \ReflectionMethod(reconcile_ledger::class, 'sweep_grade_divergence'))
            ->invoke(new reconcile_ledger(), [(int) $this->course->id], 1000, 'test');
        $this->runAdhocTasks(backfill_one_submission::class);
        ob_end_clean();
        return $found;
    }
}
