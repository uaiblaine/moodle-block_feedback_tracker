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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Work marked 70 and handed in again within the attempt, and then each thing core does to the grade row.
 *
 * Every act goes through core's own door (the grading form, quick grading, the
 * batch actions, the allocation), so the events and the date are core's.
 */
#[CoversClass(submission_ledger::class)]
#[CoversClass(grading_state::class)]
#[CoversClass(observer::class)]
#[CoversClass(reconcile_ledger::class)]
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
            'another marker is allocated in quick grading' => ['quick_allocate'],
            'one of two markers marks' => ['one_marker', ['markercount' => 2]],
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
     * @param string $act
     * @param array $settings Activity settings.
     * @param string $before The workflow state the work was handed in again under.
     * @param string $after The state the act sets.
     * @return void
     */
    #[DataProvider('acts_that_mark_nothing')]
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
     * @return void
     */
    #[DataProvider('acts_that_stand_by_the_mark')]
    public function test_a_mark_somebody_stands_by_answers(string $act, string $before, string $after): void {
        $this->handed_in_again([], $before);
        $this->dated_again_an_hour_after_the_hand_in();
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
     * How a state past the marking is set, and which one.
     *
     * @return array
     */
    public static function ways_past_the_marking(): array {
        return [
            'released in a batch' => ['batch', 'released'],
            'released in quick grading' => ['quick', 'released'],
            'put in review in a batch' => ['batch', 'inreview'],
        ];
    }

    /**
     * Releasing an agreed grade core had calculated answers the work, though nobody signed that grade and no marker
     * marked the new hand-in.
     *
     * @param string $act
     * @param string $state
     * @return void
     */
    #[DataProvider('ways_past_the_marking')]
    public function test_a_calculated_grade_that_moves_on_answers(string $act, string $state): void {
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum'], 'readyforreview');
        $this->dated_again_an_hour_after_the_hand_in();
        $since = time();

        $this->act($act, $state);

        $this->assert_only_the_date_moved();
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded, 'It stays answered.');
    }

    /**
     * An activity without a numeric grade can be released with nobody having saved the grading form.
     *
     * @return void
     */
    public function test_grade_type_none_is_answered_by_its_release(): void {
        $this->build(['grade' => 0]);
        $this->write();
        $since = time();

        $this->act('batch', 'released');

        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded, 'It stays answered.');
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
     * Under a method that calculates, a marker's mark still in marking takes the agreed grade away, so the work waits. It
     * is answered once every marker is done, though the grade that comes out is the old one.
     *
     * @return void
     */
    public function test_a_calculated_grade_waits_for_the_marker_still_marking(): void {
        global $DB;
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum'], 'readyforreview');

        $this->own_mark($this->teachers[0], 65.0, 'inmarking');
        $this->assertEquals(-1, $DB->get_field('assign_grades', 'grade', ['userid' => $this->student->id]), 'Precondition.');
        $this->assertNull($this->row()->timegraded);

        $this->own_mark($this->teachers[0], 65.0);
        $this->assertEquals(70, $DB->get_field('assign_grades', 'grade', ['userid' => $this->student->id]), 'Precondition.');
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
     * @return void
     */
    #[DataProvider('new_maximums')]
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
     * Whether the old mark carries a date after the hand-in when it is released.
     *
     * @return array
     */
    public static function whether_core_had_dated_the_mark_again(): array {
        return ['dated before the hand-in' => [false], 'dated again since' => [true]];
    }

    /**
     * Under anonymous marking the release of the old mark is told by the state alone, and core gives the mark its new
     * date only after it reported the state.
     *
     * @param bool $datedagain Whether core had already dated the mark after the hand-in.
     * @return void
     */
    #[DataProvider('whether_core_had_dated_the_mark_again')]
    public function test_anonymous_marking_takes_a_release_for_an_answer(bool $datedagain): void {
        $this->handed_in_again(['blindmarking' => 1], 'readyforrelease');
        if ($datedagain) {
            $this->dated_again_an_hour_after_the_hand_in();
        }
        $since = time();

        $this->act('quick', 'released');

        $this->assert_only_the_date_moved();
        $this->repairs();
        $this->assertGreaterThanOrEqual($since, (int) $this->row()->timegraded);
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
     * What has core calculate the agreed grade again from the marks of the earlier hand-in, 60 and 70 under the maximum
     * method, and the grade that comes out.
     *
     * @return array
     */
    public static function calculations_from_old_marks(): array {
        return [
            'the markers change places' => ['places', 70.0],
            'the grades are cleared and calculated again' => ['missing', 70.0],
            'the method changes' => ['method', 65.0],
        ];
    }

    /**
     * An agreed grade core calculates again from the marks it had is not a mark, whatever its value. With a marker's new
     * mark it is, though the result is the same.
     *
     * @param string $act
     * @param float $result
     * @return void
     */
    #[DataProvider('calculations_from_old_marks')]
    public function test_an_agreed_grade_calculated_from_old_marks_answers_nothing(string $act, float $result): void {
        global $DB;
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum']);
        [$a, $b] = $this->teachers;

        if ($act === 'places') {
            $this->activity()->update_marker_allocations((int) $this->student->id, [
                1 => [(int) $b->id, null],
                2 => [(int) $a->id, null],
            ]);
        } else if ($act === 'missing') {
            $this->activity()->recalculate_agreed_grades(ASSIGN_MULTIMARKING_ACTION_CLEAR);
            $this->assertNull($this->row()->markvalue, 'Control: the grade is gone.');
            $this->activity()->recalculate_agreed_grades(ASSIGN_MULTIMARKING_ACTION_CALCULATE_MISSING);
        } else {
            $DB->set_field('assign', 'multimarkmethod', 'average', ['id' => $this->cm->instance]);
            $this->activity()->recalculate_agreed_grades(ASSIGN_MULTIMARKING_ACTION_RECALCULATE);
        }

        $grade = $DB->get_record('assign_grades', ['userid' => $this->student->id], '*', MUST_EXIST);
        $this->assertEquals($result, $grade->grade, 'Precondition.');
        $this->assertGreaterThan($this->handin, (int) $grade->timemodified, 'Precondition: it carries a new date.');
        $row = $this->row();
        $this->assertNull($row->timegraded);
        $this->assertEquals($result, $row->markvalue, 'The row knows it as an old mark.');
        $this->assertSame(marking_progress::WAIT_MARKERS, marking_progress::for_rows([$row])[(int) $row->id]['wait']);
        $this->assertSame(0, $this->repairs());
        $this->write();
        $this->assertNull($this->row()->timegraded);

        // The control: a marker marks this hand-in, and core calculates the same grade.
        $this->in_a_new_request();
        $DB->set_field('assign', 'multimarkmethod', 'maximum', ['id' => $this->cm->instance]);
        $DB->set_field('assign_grades', 'grade', 70, ['userid' => $this->student->id]);
        $this->own_mark($a, 65.0);
        $this->assertEquals(70, $DB->get_field('assign_grades', 'grade', ['userid' => $this->student->id]));
        $this->assertNotNull($this->row()->timegraded);
    }

    /**
     * Work answered stays answered when core calculates its agreed grade again: a teacher gave it, with no marker's
     * mark for this hand-in.
     *
     * @return void
     */
    public function test_a_calculation_reopens_no_answered_work(): void {
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum']);
        $this->mark_in_form($this->teachers[2], 90.0, 'readyforreview');
        $this->assertNotNull($this->row()->timegraded, 'Precondition: answered.');

        $this->in_a_new_request();
        $this->activity()->recalculate_agreed_grades(ASSIGN_MULTIMARKING_ACTION_RECALCULATE);

        $this->assertNotNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());
    }

    /**
     * The calculation a lost event left unheard is found by the reconciler where a marker marked, and only there.
     *
     * @return void
     */
    public function test_the_reconciler_tells_a_calculation_by_its_marks(): void {
        global $DB;
        $this->handed_in_again(['markercount' => 2, 'multimarkmethod' => 'maximum']);
        $DB->set_field('assign_grades', 'timemodified', time(), ['userid' => $this->student->id]);
        $DB->set_field('assign_grades', 'grade', 65, ['userid' => $this->student->id]);
        $this->assertSame(0, $this->repairs());

        $DB->set_field('assign_mark', 'timemodified', $this->handin, ['marker' => $this->teachers[0]->id]);
        $this->assertSame(1, $this->repairs(), 'A mark of the same second as the hand-in is for it.');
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
     * Opening the grading form on a first hand-in creates an empty grade row, which is nobody's earlier answer.
     *
     * @return void
     */
    public function test_grade_type_none_takes_no_empty_row_for_an_earlier_answer(): void {
        global $DB;
        $this->build(['grade' => 0]);
        $this->activity()->get_user_grade((int) $this->student->id, true);
        $this->write();
        $this->act('allocate');
        $this->assertGreaterThan(
            $this->handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $this->student->id]),
            'Precondition: core gave the empty row a new date.'
        );
        $this->assertSame(0, $this->repairs());

        // The teacher's save, which core signs; the event is lost.
        $DB->set_field('assign_grades', 'grader', $this->teachers[0]->id, ['userid' => $this->student->id]);
        $this->assertSame(1, $this->repairs());
        $this->assertNotNull($this->row()->timegraded);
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
     * @param array $settings
     * @return void
     */
    #[DataProvider('worksheet_activities')]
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
     * Core dates the empty row it creates by the student's last save, which may come after the hand-in the clock started
     * at. A teacher who only opened the grading form has not answered, with marking workflow or without.
     *
     * @param array $settings
     * @return void
     */
    #[DataProvider('worksheet_activities')]
    public function test_opening_work_edited_since_its_hand_in_answers_nothing(array $settings): void {
        global $DB;
        $this->build($settings + ['grade' => 0]);
        $this->write();
        $this->hand_in_again();
        $this->assertLessThan($this->handin, (int) $this->row()->timesubmitted, 'Precondition: one hand-in, edited later.');

        $this->activity()->get_user_grade((int) $this->student->id, true);

        $this->assertSame(
            $this->handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $this->student->id]),
            'Precondition: core dated the empty row by the edit.'
        );
        $this->write();
        $this->assertNull($this->row()->timegraded);
        $this->assertSame(0, $this->repairs());

        $this->mark_in_form($this->teachers[0], 0.0, 'inmarking', 'Read');
        $this->assertNotNull($this->row()->timegraded, 'Control: a comment answers.');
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
            'optionalmarkercount' => 0, 'multimarkmethod' => 'manual', 'grade' => 100, 'assignfeedback_comments_enabled' => 1,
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
            $slots = [];
            for ($i = 1; $i <= $markers; $i++) {
                $slots[$i] = [(int) $this->teachers[$i - 1]->id, null];
            }
            $assign->update_marker_allocations((int) $this->student->id, $slots);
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
     * Have core date the old mark again an hour after the work was handed in, as an allocation does.
     *
     * @return void
     */
    private function dated_again_an_hour_after_the_hand_in(): void {
        global $DB;
        $DB->set_field('assign_grades', 'timemodified', $this->handin + HOURSECS, ['userid' => $this->student->id]);
        $this->write();
        $this->assertNull($this->row()->timemarked, 'Precondition: the work still waits.');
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
                $this->activity()->update_marker_allocations($studentid, [1 => [(int) $this->teachers[2]->id, null]]);
                break;
            case 'quick_allocate':
                $this->quick_grade('inmarking', (int) $this->teachers[2]->id);
                break;
            case 'one_marker':
                $this->own_mark($this->teachers[0], 65.0);
                break;
            case 'batch':
                $this->set_state_in_a_batch($state);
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
        }
        $this->setAdminUser();
    }

    /**
     * Set the state of the student's grade with the batch action, as the administrator.
     *
     * With several markers its form also asks whose state it is, the grade's or the marker's own, which core's own test
     * double leaves out: the action then does nothing.
     *
     * @param string $state
     * @return void
     */
    private function set_state_in_a_batch(string $state): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/batchsetmarkingworkflowstateform.php');
        $this->setAdminUser();
        $assign = $this->activity();
        \mod_assign_batch_set_marking_workflow_state_form::mock_submit([
            'id' => $this->cm->id,
            'selectedusers' => $this->student->id,
            'markingworkflowstate' => $state,
            'action' => 'setbatchmarkingworkflowstate',
        ] + ($assign->is_using_multiple_marking() ? ['workflowcontext' => 'grade'] : []));
        (new \ReflectionMethod($assign, 'process_set_batch_marking_workflow_state'))->invoke($assign);
        $this->assertSame(
            $state,
            $DB->get_field('assign_user_flags', 'workflowstate', ['userid' => $this->student->id]),
            'Precondition: the state was set.'
        );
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
     * @return void
     */
    private function save_form(
        \stdClass $teacher,
        \stdClass $student,
        float $grade,
        string $state,
        string $comment = 'Read'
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
        $this->activity()->save_grade((int) $student->id, (object) $data);
        $this->setAdminUser();
    }

    /**
     * Save the quick grading table with the mark untouched, as the administrator.
     *
     * @param string $state
     * @param int $marker The marker to allocate, 0 to leave the column out.
     * @return void
     */
    private function quick_grade(string $state, int $marker = 0): void {
        global $DB;
        $this->setAdminUser();
        $id = (int) $this->student->id;
        $grade = $DB->get_record('assign_grades', ['userid' => $id], '*', MUST_EXIST);
        $post = [
            'sesskey' => sesskey(),
            "grademodified_$id" => $grade->timemodified,
            "gradeattempt_$id" => 0,
            "quickgrade_$id" => format_float($grade->grade, 2),
            "quickgrade_{$id}_workflowstate" => $state,
            "quickgrade_{$id}_allocatedmarker" => [1 => $marker ?: (int) $this->teachers[0]->id],
        ];
        $result = $this->activity()->testable_process_save_quick_grades($post);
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
     * Record one marker's own mark, as the marker's grading page does.
     *
     * @param \stdClass $marker
     * @param float $mark
     * @param string $state The marker's own workflow state; "Marking completed" by default.
     * @return void
     */
    private function own_mark(\stdClass $marker, float $mark, string $state = 'readyforreview'): void {
        $assign = $this->activity();
        $grade = $assign->get_user_grade((int) $this->student->id, true);
        $grade->grader = (int) $marker->id;
        $assign->update_mark($grade, $mark, $state);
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
