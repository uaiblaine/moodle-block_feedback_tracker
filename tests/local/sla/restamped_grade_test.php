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
 * batch actions), so the events and the date are core's. Moodle 5.2 dates the
 * grade again when quick grading allocates a marker or takes a marker's own
 * mark; its batch allocation and its marking page leave the date alone.
 *
 * @covers \block_feedback_tracker\local\sla\submission_ledger
 * @covers \block_feedback_tracker\local\sla\grading_state
 * @covers \block_feedback_tracker\local\sla\marking_progress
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
     * What only gives the old mark a new date.
     *
     * @return array
     */
    public static function acts_that_mark_nothing(): array {
        return [
            'another marker is allocated' => ['allocate'],
            'another marker is allocated, the work being in review' => ['allocate', [], 'inreview'],
            'one of two markers is replaced' => ['allocate', ['markercount' => 2]],
            'one of two markers marks' => ['one_marker', ['markercount' => 2]],
            'one of two markers completes their marking, in a batch' => ['own_state', ['markercount' => 2]],
            'one of two markers starts their marking, in a batch, under the maximum method' => [
                'own_state', ['markercount' => 2, 'multimarkmethod' => 'maximum'], 'inmarking', 'inmarking',
            ],
            'the state goes back to in marking, in a batch' => ['batch', [], 'released', 'inmarking'],
            'the state goes back to in marking, in quick grading' => ['quick', [], 'released', 'inmarking'],
            'the state goes back to in marking, in the form' => ['form', [], 'released', 'inmarking'],
            'the state goes back to in review, in a batch' => ['batch', [], 'released', 'inreview'],
            'the state goes back to in review, in quick grading' => ['quick', [], 'released', 'inreview'],
            'the marking starts, in a batch' => ['batch', [], 'notmarked', 'inmarking'],
            'the marking starts, in quick grading' => ['quick', [], 'notmarked', 'inmarking'],
            'a batch sets the state the work is in already' => ['batch', [], 'inmarking', 'inmarking'],
        ];
    }

    /**
     * Work handed in again waits until it is marked again, whatever moves the date of the mark it had.
     *
     * @dataProvider acts_that_mark_nothing
     * @param string $act
     * @param array $settings Activity settings.
     * @param string $before The workflow state the work was handed in again under.
     * @param string $after The state the act sets.
     * @return void
     */
    public function test_an_old_mark_with_a_new_date_answers_nothing(
        string $act,
        array $settings = [],
        string $before = 'inmarking',
        string $after = ''
    ): void {
        $this->handed_in_again($settings, $before);

        $this->act($act, $after);

        $this->assert_only_the_date_moved();
        $this->write();
        $row = $this->row();
        $this->assertSame(
            [1, null, null, null, null],
            [(int) $row->cycle, $row->timemarked, $row->timegraded, $row->timeclosed, $row->allocattrib]
        );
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
            'the same mark is saved with another marker, in the form' => ['form_allocate', 'inmarking', 'inmarking'],
            'the work moves on with another marker, in quick grading' => ['quick_both', 'inmarking', 'inreview'],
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
     * @dataProvider acts_that_stand_by_the_mark
     * @param string $act
     * @param string $before
     * @param string $after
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
     * @dataProvider new_maximums
     * @param float $grade The old mark under the new maximum.
     * @return void
     */
    public function test_a_new_maximum_is_no_new_mark(float $grade): void {
        global $DB;
        $this->handed_in_again();
        $this->act('allocate');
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
        $this->act('allocate');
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
        $this->act('allocate');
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
     * An empty grade row is nobody's answer, whatever its date: opening the grading form dates it by the student's last
     * edit, which can be later than the hand-in, and a batch action by the clock.
     *
     * @return void
     */
    public function test_grade_type_none_takes_no_empty_row_for_an_answer(): void {
        global $DB;
        $this->build(['grade' => 0]);
        $this->write();
        $submission = ['assignment' => $this->cm->instance, 'userid' => $this->student->id];
        $DB->set_field('assign_submission', 'timemodified', time() - HOURSECS, $submission);
        $this->write();
        $this->activity()->get_user_grade((int) $this->student->id, true);
        $grade = $DB->get_record('assign_grades', $submission, '*', MUST_EXIST);
        $this->assertGreaterThan((int) $this->row()->timesubmitted, (int) $grade->timemodified, 'Precondition.');
        $this->write();
        $this->assertNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());

        $this->act('batch', 'inmarking');
        $this->assertNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());

        // An answer an earlier version took from such a row stays as it was recorded.
        $row = ['id' => $this->row()->id];
        foreach (['timemarked', 'timegraded', 'timeclosed'] as $field) {
            $DB->set_field('block_feedback_tracker_sub', $field, time(), $row);
        }
        $this->write();
        $this->assertNotNull($this->row()->timegraded);
        foreach (['timemarked', 'timegraded', 'timeclosed', 'markvalue', 'markmax'] as $field) {
            $DB->set_field('block_feedback_tracker_sub', $field, null, $row);
        }
        $this->write();

        // The teacher's save, which core signs; the event is lost.
        $DB->set_field('assign_grades', 'grader', $this->teachers[0]->id, $submission);
        $this->assertSame(1, $this->repairs());
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Waiting work is the new marker's from the moment quick grading allocates them, and the mark they keep answers it.
     *
     * @return void
     */
    public function test_the_marker_allocated_in_quick_grading_answers_with_the_same_mark(): void {
        $this->handed_in_again();
        $this->act('allocate');
        $this->assertNull($this->row()->timegraded, 'Control: the allocation answered nothing.');
        $this->assertSame((int) $this->teachers[2]->id, (int) $this->row()->allocmarkerid);

        $this->in_a_new_request();
        $this->act('form_other', 'inmarking');

        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * What answers with the same mark, once core has already given that mark a new date for nothing.
     *
     * @return array
     */
    public static function answers_after_the_date_moved(): array {
        return [
            'saved in the form' => ['form', 'inmarking'],
            'released in the form' => ['form', 'released'],
            'released in quick grading' => ['quick', 'released'],
            'released in a batch' => ['batch', 'released'],
            'moved on to in review in quick grading' => ['quick', 'inreview'],
            'moved on with another marker, in quick grading' => ['quick_both', 'inreview'],
            'released with another marker, in the form' => ['form_allocate', 'released'],
        ];
    }

    /**
     * The answer is dated when somebody gives it, not when core last dated the old mark: the form and quick grading
     * report the state before they save. An allocation in the same save takes nothing back.
     *
     * @dataProvider answers_after_the_date_moved
     * @param string $act
     * @param string $state
     * @return void
     */
    public function test_the_answer_is_dated_when_it_is_given(string $act, string $state): void {
        global $DB;
        foreach ([0, 1] as $blind) {
            if ($blind && $state === 'inmarking') {
                continue;
            }
            $this->handed_in_again(['blindmarking' => $blind]);
            $grade = ['assignment' => $this->cm->instance, 'userid' => $this->student->id];
            $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, $grade);
            $this->write();
            $this->assertNull($this->row()->timegraded, 'Precondition: the new date answered nothing.');
            $before = time();

            $this->act($act, $state);

            $row = $this->row();
            $this->assertGreaterThanOrEqual($before, (int) $row->timemarked, "Anonymous: $blind.");
            $this->assertGreaterThanOrEqual($before, (int) $row->timegraded, "Anonymous: $blind.");
            $this->assertSame(0, $this->repairs());
            $this->write();
            $this->assertGreaterThanOrEqual($before, (int) $this->row()->timegraded);
            $this->in_a_new_request();
        }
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
     * Without a numeric grade a batch that releases work nobody ever graded ends its wait, though core leaves the grade
     * row it creates unsigned.
     *
     * @return void
     */
    public function test_grade_type_none_is_answered_by_a_release_in_a_batch(): void {
        global $DB;
        $this->build(['grade' => 0]);
        $this->write();
        $this->act('batch', 'inmarking');
        $this->assertNull($this->row()->timegraded, 'Control: that state answers nothing.');
        $this->assertEquals(grading_state::NO_GRADER, $DB->get_field('assign_grades', 'grader', ['userid' => $this->student->id]));
        $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, ['userid' => $this->student->id]);
        $before = time();

        $this->in_a_new_request();
        $this->act('batch', 'released');

        $this->assertGreaterThanOrEqual($before, (int) $this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertNotNull($this->row()->timegraded);

        // The same in the form with no comment written, where core saves nothing: the state is all that is reported.
        $this->build(['grade' => 0]);
        $this->write();
        $this->activity()->get_user_grade((int) $this->student->id, true);
        $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, ['userid' => $this->student->id]);
        $before = time();
        $this->save_form($this->teachers[0], $this->student, 0.0, 'released', '');
        $this->assertGreaterThanOrEqual($before, (int) $this->row()->timegraded);
        $this->in_a_new_request();

        // Sent back after the release and before any answer, such a row answers nothing.
        $this->build(['grade' => 0]);
        $this->write();
        $DB->set_field('block_feedback_tracker_sub', 'gradestate', 'released', ['userid' => $this->student->id]);
        $this->act('batch', 'inreview');
        $this->assertNull($this->row()->timegraded);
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
     * With several markers, a teacher who is not one of them stands by the agreed grade when they save it.
     *
     * @return void
     */
    public function test_a_teacher_who_marks_nothing_stands_by_the_agreed_grade(): void {
        $this->handed_in_again(['markercount' => 2]);

        $this->act('form_other', 'inmarking');

        $this->assert_only_the_date_moved();
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Under the manual method a marker's own mark or state is not the agreed grade, not even the last one's. Once every
     * mark was in, the marker who saves the same agreed grade answers.
     *
     * @return void
     */
    public function test_the_agreed_grade_stands_once_every_mark_is_in(): void {
        global $DB;
        $this->handed_in_again(['markercount' => 2]);
        [$a, $b] = $this->teachers;
        $waits = function (string $why): void {
            $this->write();
            $this->assertNull($this->row()->timegraded, $why);
            $this->assertSame(0, $this->repairs(), $why);
            $this->in_a_new_request();
        };
        $longago = fn(\stdClass $marker) => $DB->set_field(
            'assign_mark',
            'timemodified',
            $this->handin + HOURSECS,
            ['marker' => $marker->id]
        );

        $this->quick_mark($a, 65.0);
        $waits('The first mark.');
        $longago($a);
        $this->act('form', 'inmarking');
        $waits('The other mark is missing.');
        $this->quick_mark($b, 75.0);
        $waits('The last mark, saved after the grade.');
        $this->own_state($b, 'readyforreview');
        $waits('The last state, saved before the grade.');

        $longago($b);
        $this->act('form', 'inmarking');
        $this->assertNotNull($this->row()->timegraded, 'Both had marked: this is the agreed grade.');
    }

    /**
     * Under the maximum method core makes a new agreed grade at the first new mark, though its value is the old one. A
     * mark from which core calculates none answers nothing.
     *
     * @return void
     */
    public function test_a_calculated_grade_answers_with_the_marks_own_save(): void {
        global $DB;
        foreach ([true, false] as $calculates) {
            $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum']);
            if (!$calculates) {
                $DB->delete_records('assign_mark', ['marker' => $this->teachers[1]->id]);
            }

            $this->quick_mark($this->teachers[0], 65.0);

            $this->assert_only_the_date_moved();
            $this->assertSame($calculates, $this->row()->timegraded !== null);
            $this->in_a_new_request();
        }

        // A marker who keeps the agreed grade stands by it, once every marker has a mark.
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum']);
        $this->act('form', 'inmarking');
        $this->assertNotNull($this->row()->timegraded);
        $this->in_a_new_request();

        // Nor does a marker who corrects that mark answer, the other one still missing.
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum']);
        $DB->delete_records('assign_mark', ['marker' => $this->teachers[1]->id]);
        $this->quick_mark($this->teachers[0], 65.0);
        $this->in_a_new_request();
        $DB->set_field('assign_mark', 'timemodified', $this->handin + HOURSECS, ['marker' => $this->teachers[0]->id]);
        $this->quick_mark($this->teachers[0], 60.0);
        $this->assertNull($this->row()->timegraded);
    }

    /**
     * The same from the marker's own page. A mark the marker saves as still in marking takes the state of the work back,
     * and an agreed grade that kept its value then waits: a marker who only sets that state sends the same events.
     *
     * @return void
     */
    public function test_a_calculated_grade_answers_from_the_markers_page(): void {
        foreach (['inmarking' => false, 'readyforreview' => true] as $state => $answers) {
            $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum'], 'readyforreview');

            $this->mark_on_page($this->teachers[0], 65.0, $state);

            $this->assert_only_the_date_moved();
            $this->assertSame($answers, $this->row()->timegraded !== null, $state);
            $this->assertSame(0, $this->repairs());
            $this->in_a_new_request();
        }
    }

    /**
     * A marker who only sets their own state has given no mark, though core dates their row again: neither the work sent
     * back later nor another marker's first mark is then an answer.
     *
     * @return void
     */
    public function test_a_markers_own_state_is_no_mark(): void {
        global $DB;
        foreach (['maximum', 'manual'] as $method) {
            $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => $method], 'readyforreview');
            foreach ([0, 1] as $i) {
                $this->own_state($this->teachers[$i], 'inmarking');
                $this->write();
                $this->assertNull($this->row()->timegraded, "$method: marker $i starts.");
                $this->in_a_new_request();
            }
            $longago = ['assignment' => $this->cm->instance];
            $DB->set_field('assign_mark', 'timemodified', $this->handin + HOURSECS, $longago);
            $DB->set_field('assign_user_flags', 'workflowstate', 'readyforreview', $longago);
            $this->write();

            $this->act('batch', 'inmarking');
            $this->assertNull($this->row()->timegraded, "$method: sent back.");
            $this->in_a_new_request();
        }

        // Under the manual method, the last one: a first mark after both had only started.
        $this->quick_mark($this->teachers[0], 65.0);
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
        $this->act('allocate');
        $this->assertNull($this->row()->timegraded, 'Control.');

        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->cm->instance,
            'itemnumber' => 0]);
        $item->update_final_grade($this->student->id, 90, 'gradebook');

        $this->assertSame(gradebook_response::SOURCE_GRADEBOOK, $this->row()->closedsource);
    }

    /**
     * Work whose earlier mark is from before the plugin's first record keeps its place in the lists too: its label, and
     * its line of progress.
     *
     * @return void
     */
    public function test_the_first_cycle_remembers_an_earlier_mark(): void {
        $this->marked(['markercount' => 2]);
        submission_ledger::delete_for_cm((int) $this->cm->id);
        $this->hand_in_again();
        $row = $this->row();
        $this->assertSame(0, (int) $row->cycle, 'Precondition: the ledger knows no earlier cycle.');
        $this->assertArrayHasKey((int) $row->id, resubmission::previous_marks([$row]), 'Control.');

        $this->act('one_marker');
        $this->write();

        $row = $this->row();
        $this->assertNull($row->timegraded);
        $this->assertArrayHasKey((int) $row->id, resubmission::previous_marks([$row]));
        $this->assertSame(marking_progress::WAIT_MARKERS, marking_progress::for_rows([$row])[(int) $row->id]['wait']);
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
            'course' => $this->course->id, 'markingworkflow' => 1, 'markingallocation' => 1, 'markercount' => 1,
            'multimarkmethod' => 'manual', 'grade' => 100, 'assignfeedback_comments_enabled' => 1,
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
     * @return void
     */
    private function marked(array $settings = []): void {
        $this->build($settings);
        $assign = $this->activity();
        $markers = $this->activity()->get_instance()->markingallocation ? (int) $assign->get_instance()->markercount : 0;
        if ($markers > 0) {
            $assign->update_allocated_markers(
                (int) $this->student->id,
                array_map(static fn(\stdClass $teacher): int => (int) $teacher->id, array_slice($this->teachers, 0, $markers))
            );
        }
        if ($markers > 1) {
            $this->own_mark($this->teachers[0], 60.0);
            $this->own_mark($this->teachers[1], 70.0);
        }
        if ($markers < 2 || $assign->get_instance()->multimarkmethod === 'manual') {
            $this->mark_in_form($this->teachers[0], 70.0, 'readyforreview', 'Read');
        }
        $this->to_the_past();
    }

    /**
     * The first hand-in marked 70 two days ago, and the work handed in again a day ago, with the ledger told of both.
     *
     * @param array $settings Activity settings.
     * @param string $state The workflow state the work is in when it is handed in again.
     * @return void
     */
    private function handed_in_again(array $settings = [], string $state = 'inmarking'): void {
        global $DB;
        $this->marked($settings);
        if (!empty($this->activity()->get_instance()->markingworkflow)) {
            $this->activity()->get_user_flags((int) $this->student->id, true);
            $DB->set_field('assign_user_flags', 'workflowstate', $state, ['userid' => $this->student->id]);
        }
        $this->write();
        $this->hand_in_again();
        $row = $this->row();
        $this->assertSame([1, null], [(int) $row->cycle, $row->timegraded], 'Precondition: the new hand-in is waiting.');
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
        $DB->set_field('assign_mark', 'timemodified', $then, $here);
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
     * @param string $state The workflow state it sets, where it sets one.
     * @return void
     */
    private function act(string $act, string $state = ''): void {
        $studentid = (int) $this->student->id;
        switch ($act) {
            case 'allocate':
            case 'quick_both':
                $this->quick_grade($state, (int) $this->teachers[2]->id);
                $this->assertTrue($this->activity()->is_user_allocated_marker((int) $this->teachers[2]->id, $studentid));
                break;
            case 'one_marker':
                $this->quick_mark($this->teachers[0], 65.0);
                break;
            case 'own_state':
                $this->own_state($this->teachers[0], $state ?: 'readyforreview');
                break;
            case 'batch':
                $this->setAdminUser();
                $this->batch_state($state, 'grade');
                $flags = $this->activity()->get_user_flags($studentid, false);
                $this->assertSame($state, $flags->workflowstate, 'Precondition: the state was stored.');
                break;
            case 'quick':
                $this->quick_grade($state);
                break;
            case 'form':
                $this->mark_in_form($this->teachers[0], 70.0, $state, 'Read');
                break;
            case 'form_other':
                $this->mark_in_form($this->teachers[2], 70.0, $state, 'Read');
                break;
            case 'form_allocate':
                $this->save_form($this->teachers[0], $this->student, 70.0, $state, 'Read', [(int) $this->teachers[2]->id]);
                break;
        }
        $this->setAdminUser();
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
     * @param int[] $markers The markers chosen in the form, empty to leave the field out.
     * @return void
     */
    private function save_form(
        \stdClass $teacher,
        \stdClass $student,
        float $grade,
        string $state,
        string $comment = 'Read',
        array $markers = []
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
        if ($markers) {
            $data['allocatedmarker'] = $markers;
        }
        $this->activity()->save_grade((int) $student->id, (object) $data);
        $this->setAdminUser();
    }

    /**
     * Save the quick grading table with the grade untouched, as the administrator.
     *
     * @param string $state The workflow state, empty to leave the column out.
     * @param int $marker The marker to put in the first place, 0 to change none.
     * @return void
     */
    private function quick_grade(string $state = '', int $marker = 0): void {
        $this->setAdminUser();
        $this->save_table($state !== '' ? ['quickgrade_' . $this->student->id . '_workflowstate' => $state] : [], $marker);
    }

    /**
     * Enter a marker's own mark in the quick grading table, as that marker.
     *
     * @param \stdClass $marker
     * @param float $mark
     * @return void
     */
    private function quick_mark(\stdClass $marker, float $mark): void {
        global $DB;
        $this->setUser($marker);
        $this->save_table(['quickmark_' . $this->student->id . '_' . $marker->id => format_float($mark, 2)]);
        $this->setAdminUser();
        $stored = $DB->get_record('assign_mark', ['marker' => $marker->id], '*', MUST_EXIST);
        $this->assertEquals($mark, $stored->mark, 'Precondition: the mark was stored.');
        $this->assertGreaterThan($this->handin, (int) $stored->timemodified, 'Precondition: for this hand-in.');
    }

    /**
     * Save the quick grading table, the grade and the markers as they are but for what the caller changes.
     *
     * @param array $changes Posted fields.
     * @param int $marker The marker to put in the first place, 0 to change none.
     * @return void
     */
    private function save_table(array $changes, int $marker = 0): void {
        global $DB;
        $id = (int) $this->student->id;
        $grade = $DB->get_record('assign_grades', ['userid' => $id], '*', MUST_EXIST);
        $post = $changes + ['sesskey' => sesskey(), "grademodified_$id" => $grade->timemodified, "gradeattempt_$id" => 0];
        if ($grade->grade !== null && $grade->grade >= 0) {
            $post["quickgrade_$id"] = format_float($grade->grade, 2);
        }
        $markers = array_column($this->activity()->get_allocated_markers($id), 'marker');
        if ($marker) {
            $markers[0] = $marker;
        }
        foreach ($markers as $i => $allocated) {
            $post["quickgrade_{$id}_allocatedmarker_" . ($i + 1)] = (int) $allocated;
        }
        $result = $this->activity()->testable_process_save_quick_grades($post);
        $_POST = [];
        $this->assertSame(get_string('quickgradingchangessaved', 'assign'), $result, 'Precondition: the table was saved.');
    }

    /**
     * Save a marker's own mark on their marking page.
     *
     * @param \stdClass $marker
     * @param float $mark
     * @param string $state The state of the marker's own mark.
     * @return void
     */
    private function mark_on_page(\stdClass $marker, float $mark, string $state): void {
        $this->setUser($marker);
        $assign = $this->activity();
        $assign->set_is_marking(true);
        $assign->save_grade((int) $this->student->id, (object) [
            'attemptnumber' => 0, 'mark' => $mark, 'workflowstate' => $state,
            'assignfeedbackcomments_editor' => ['text' => 'Read', 'format' => FORMAT_HTML],
        ]);
        $this->setAdminUser();
    }

    /**
     * Set the workflow state of a marker's own mark in the batch action, as that marker.
     *
     * @param \stdClass $marker
     * @param string $state
     * @return void
     */
    private function own_state(\stdClass $marker, string $state): void {
        global $DB;
        $this->setUser($marker);
        $this->batch_state($state, 'mark');
        $this->setAdminUser();
        $stored = $DB->get_record('assign_mark', ['marker' => $marker->id], '*', MUST_EXIST);
        $this->assertSame($state, $stored->workflowstate, 'Precondition: the state was stored.');
        $this->assertGreaterThan($this->handin, (int) $stored->timemodified, 'Precondition: for this hand-in.');
    }

    /**
     * Set a workflow state in the batch action, as the current user. Core's own test helper leaves out whose state it is,
     * and with several markers the form then does nothing.
     *
     * @param string $state
     * @param string $context `grade` for the state of the work, `mark` for that of the marker's own mark.
     * @return void
     */
    private function batch_state(string $state, string $context): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/batchsetmarkingworkflowstateform.php');
        \mod_assign_batch_set_marking_workflow_state_form::mock_submit([
            'id' => $this->cm->id, 'selectedusers' => $this->student->id, 'markingworkflowstate' => $state,
            'workflowcontext' => $context, 'action' => 'setbatchmarkingworkflowstate',
        ]);
        (new \ReflectionMethod(\assign::class, 'process_set_batch_marking_workflow_state'))->invoke($this->activity());
        $_POST = [];
    }

    /**
     * Record one marker's own mark, as the marker's grading page does. No event is fired and no date moves.
     *
     * @param \stdClass $marker
     * @param float $mark
     * @return void
     */
    private function own_mark(\stdClass $marker, float $mark): void {
        $assign = $this->activity();
        $grade = $assign->get_user_grade((int) $this->student->id, true);
        $grade->grader = (int) $marker->id;
        $assign->update_mark($grade, $mark, 'readyforreview');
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
