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
 * Tests for "pending for me" in the Grade Now list (owner decision D3).
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\external;

use block_feedback_tracker\local\sla\course_access;
use block_feedback_tracker\local\sla\dashboard_scope;
use block_feedback_tracker\local\sla\group_resolver;
use block_feedback_tracker\local\sla\marking_progress;
use block_feedback_tracker\local\sla\submission_ledger;
use block_feedback_tracker\local\sla\submission_status;
use core_external\external_api;

/**
 * "Pending for me" in the Grade Now list on Moodle 5.2.
 *
 * Allocations go through assign::update_allocated_markers(), marks through
 * assign::update_mark() and final grades through assign::update_grade(), so
 * the rows the SQL reads are the ones core writes. The agreed-grade method is
 * manual unless a test says otherwise, so the row stays pending at course
 * level while individual markers finish, and `release_stops_clock` is on, so a
 * row with an agreed grade stays pending until its release: that is the state
 * in which only the agreed-grade clause hides it.
 *
 * The class-level covers docblock is kept, not attributes: this branch family
 * still supports Moodle 4.5, whose moodle-cs leg cannot read attributes.
 *
 * @covers \block_feedback_tracker\external\get_grader_priority_list
 * @covers \block_feedback_tracker\local\sla\marking_progress
 */
final class get_grader_priority_list_pending_for_me_test extends \advanced_testcase {
    /**
     * Flush per-request statics that survive resetAfterTest().
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        submission_ledger::reset_memos();
        group_resolver::reset_memo();
    }

    /**
     * The owner's example: two required markers, three teachers, two
     * allocated. Each allocated marker sees the row until their own mark is
     * complete; the third teacher never does, even once both marks are in.
     *
     * @return void
     */
    public function test_owner_example(): void {
        $env = $this->build_environment(2);
        [$a, $b, $c] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b));
        $this->assertFalse($this->listed($env, $c), 'The third teacher is not allocated.');

        $this->mark($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'A finished marker drops it from their own list.');
        $this->assertTrue($this->listed($env, $b), 'The other marker is still marking.');
        $this->assertFalse($this->listed($env, $c));

        $this->mark($env, $b, 80);
        $this->assertFalse($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b));
        $this->assertFalse($this->listed($env, $c));
        $row = $this->row($env);
        $this->assertNull($row->timegraded, 'Control: still pending at course level.');
        $this->assertSame(
            marking_progress::WAIT_AGREED,
            marking_progress::for_rows([$row])[(int) $row->id]['wait'],
            'Control: the row waits for the manual agreed grade.'
        );
    }

    /**
     * A mark saved "In marking" is not the marker's completion, though 5.2
     * core already counts the row: the marker keeps seeing it until they set
     * "Marking completed" with a mark.
     *
     * @return void
     */
    public function test_a_marker_sees_it_until_their_own_mark_is_complete(): void {
        $env = $this->build_environment(2);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);

        $this->mark($env, $a, 60, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);
        $this->assertTrue($this->listed($env, $a));

        $this->mark($env, $a, 60);
        $this->assertFalse($this->listed($env, $a));
    }

    /**
     * "Marking completed" saved with no mark is not a complete mark, as the
     * marker's own state reads it: the marker keeps the row.
     *
     * @return void
     */
    public function test_a_completed_state_without_a_mark_stays_listed(): void {
        global $DB;
        $env = $this->build_environment(2);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);
        $this->mark($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'Control: complete with a mark.');

        $DB->set_field('assign_mark', 'mark', null, ['marker' => $a->id]);
        $this->assertTrue($this->listed($env, $a));
        $DB->set_field('assign_mark', 'mark', -1, ['marker' => $a->id]);
        $this->assertTrue($this->listed($env, $a), 'A negative mark is no mark.');
    }

    /**
     * Once the agreed grade exists, the remaining wait (the release) belongs
     * to no marker: the marker still in marking loses the row too.
     *
     * @return void
     */
    public function test_an_agreed_grade_hides_it_from_every_marker(): void {
        $env = $this->build_environment(2);
        [$a, $b, $c] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);
        $this->mark($env, $a, 60);
        $this->mark($env, $b, 70, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);
        $this->assertTrue($this->listed($env, $b), 'Control: B is still marking.');

        $this->save_grade($env, $env->student, $c, 65.0);

        $this->assertNull($this->row($env)->timegraded, 'Control: still pending at course level, awaiting release.');
        $this->assertFalse($this->listed($env, $b));
        $this->assertFalse($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $c));
    }

    /**
     * A single-marker activity with allocation on is listed only for its
     * allocated marker, until the grade exists.
     *
     * @return void
     */
    public function test_single_marker_allocated_activity_lists_only_its_marker(): void {
        $env = $this->build_environment(1);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a]);
        $this->assertFalse($env->assign->is_using_multiple_marking(), 'Control: core does not call this multiple marking.');

        $this->assertTrue($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b), 'A teacher who is not allocated does not see it.');

        $this->save_grade($env, $env->student, $a, 70.0);
        $this->assertNull($this->row($env)->timegraded, 'Control: still pending at course level, awaiting release.');
        $this->assertFalse($this->listed($env, $a), 'Graded: no marker waits on it.');
    }

    /**
     * An unallocated submission is the coordinator's queue: every teacher sees
     * it, on a multi-marker and on a single-marker activity, until someone is
     * allocated.
     *
     * @return void
     */
    public function test_an_unallocated_submission_is_listed_for_everyone(): void {
        foreach ([2, 1] as $required) {
            $env = $this->build_environment($required);
            foreach ($env->teachers as $teacher) {
                $this->assertTrue($this->listed($env, $teacher), "Unallocated, markercount $required.");
            }
            $this->allocate($env, $env->student, [$env->teachers[0]]);
            $this->assertFalse($this->listed($env, $env->teachers[1]), "Control: allocated, markercount $required.");
        }
    }

    /**
     * Control: on an activity without marker allocation every teacher sees the
     * row, even with an allocation row left behind from when it was on.
     *
     * @return void
     */
    public function test_an_activity_without_allocation_is_unchanged(): void {
        global $DB;
        $env = $this->build_environment(2, 0);
        [$a, $b] = $env->teachers;
        $DB->insert_record('assign_allocated_marker', (object) [
            'assignment' => $env->assign->get_instance()->id,
            'student' => $env->student->id,
            'marker' => $a->id,
        ]);

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b), 'Allocation is off: the left-over row restricts nothing.');
    }

    /**
     * The limit applies to the viewer's own queue, not to a list filtered
     * afterwards: rows hidden from the viewer do not use up the limit.
     *
     * @return void
     */
    public function test_limit_counts_only_the_viewers_rows(): void {
        $env = $this->build_environment(2);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);
        // The hidden row waits longest; a limit of 1 must still return the visible one.
        $this->mark($env, $a, 60);
        $second = $this->add_student($env, 1.0);
        $this->allocate($env, $second, [$a]);

        $result = $this->run_as($a, 1);
        $this->assertSame(1, $result['returned']);
        $this->assertSame((int) $second->id, (int) $result['submissions'][0]['userid']);
    }

    /**
     * Work handed in again after its grade waits for the allocated marker once
     * more, until that marker grades it again. The activity keeps the clock
     * running until the release, so only the grade itself takes the row off.
     *
     * @return void
     */
    public function test_work_handed_in_again_returns_to_its_marker(): void {
        $env = $this->build_environment(1);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a]);
        $this->save_grade($env, $env->student, $a, 60.0);
        $this->assertFalse($this->listed($env, $a), 'Control: a graded hand-in waits for no marker.');

        $this->hand_in_again($env);
        $this->assertSame(1, (int) $this->row($env)->cycle, 'Control: the ledger opened a cycle for the new hand-in.');
        $this->assertNull($this->row($env)->timegraded, 'Control: the new hand-in is waiting.');
        $this->assertTrue($this->listed($env, $a), 'The old grade does not answer the new hand-in.');
        $this->assertFalse($this->listed($env, $b), 'The student is still allocated to somebody else.');

        $this->allocate($env, $env->student, [$b]);
        $this->assertTrue($this->listed($env, $b), 'A new marker has it to mark.');
        $this->assertFalse($this->listed($env, $a), 'It is no longer the first marker\'s.');

        $this->save_grade($env, $env->student, $b, 70.0);
        $this->assertSame(1, (int) $this->row($env)->cycle);
        $this->assertNull($this->row($env)->timegraded, 'Control: the row is still open, waiting for the release.');
        $this->assertFalse($this->listed($env, $b));
    }

    /**
     * An attempt already graded when the plugin first recorded it has no
     * earlier cycle to say so; its grade is still older than the hand-in. A
     * grade of the same second is not an answer, as in core's needs-grading count.
     *
     * @return void
     */
    public function test_a_mark_older_than_the_first_recorded_hand_in_is_no_answer(): void {
        global $DB;
        $env = $this->build_environment(1);
        $a = $env->teachers[0];
        $this->allocate($env, $env->student, [$a]);
        $this->save_grade($env, $env->student, $a, 60.0);
        submission_ledger::delete_for_cm((int) $env->cm->id);
        $handin = $this->hand_in_again($env, false);

        $this->assertSame(0, (int) $this->row($env)->cycle, 'Control: the ledger knows no earlier cycle.');
        $this->assertTrue($this->listed($env, $a));

        $where = ['assignment' => $env->assign->get_instance()->id];
        $DB->set_field('assign_grades', 'timemodified', $handin, $where);
        $this->assertTrue($this->listed($env, $a), 'A grade of the same second leaves it waiting.');
        $DB->set_field('assign_grades', 'timemodified', $handin + 1, $where);
        $this->assertTrue($this->listed($env, $a), 'Nor does the same mark with a later date: it is the one the hand-in found.');

        // Where no earlier mark is known the date is all there is, compared as core does.
        $DB->set_field('block_feedback_tracker_sub', 'markvalue', null, ['cmid' => $env->cm->id]);
        $this->assertFalse($this->listed($env, $a), 'Control: a later mark answers it.');
        $DB->set_field('assign_grades', 'timemodified', $handin, $where);
        $this->assertTrue($this->listed($env, $a), 'A mark of the same second leaves it waiting.');
    }

    /**
     * Under anonymous marking core reports no grading until the identities are
     * revealed, so the ledger learns of a first grade hours later, and the
     * marker's list does not wait for it. On work handed in again only the
     * ledger tells a new grade from the old one with a new date, which quick
     * grading gives it as it saves another marker.
     *
     * @return void
     */
    public function test_marks_core_does_not_report(): void {
        global $DB;
        $env = $this->build_environment(1);
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $env->assign->get_instance()->id]);
        $env->assign = new \assign(\context_module::instance($env->cm->id), $env->cm, $env->course);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a]);
        $this->assertSame(1, $this->run_as($a)['returned'], 'Control: listed until it is graded.');

        $this->save_grade($env, $env->student, $a, 60.0);
        $this->assertNull($this->row($env)->timemarked, 'Control: the ledger has not heard of the grade.');
        $this->assertSame(0, $this->run_as($a)['returned']);

        $handin = $this->hand_in_again($env);
        $env->assign->update_grade($env->assign->get_user_grade((int) $env->student->id, false));
        $this->allocate($env, $env->student, [$b]);
        $this->assertGreaterThan(
            $handin,
            (int) $DB->get_field('assign_grades', 'timemodified', ['assignment' => $env->assign->get_instance()->id]),
            'Control: core gave the old grade a new date.'
        );
        $this->assertSame(1, (int) $this->row($env)->cycle);
        $this->assertNull($this->row($env)->timemarked, 'Control: and told nobody.');
        $this->assertSame(1, $this->run_as($b)['returned']);
        $this->assertSame(0, $this->run_as($a)['returned']);
    }

    /**
     * On a multi-marking activity every marker has the new hand-in to mark
     * again, whatever they completed on the earlier one, and each drops it by
     * completing it again.
     *
     * @return void
     */
    public function test_multi_marking_work_handed_in_again_returns_to_every_marker(): void {
        global $DB;
        $env = $this->build_environment(2);
        [$a, $b, $c] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);
        $this->mark($env, $a, 60);
        $this->mark($env, $b, 80);
        $this->save_grade($env, $env->student, $c, 70.0);
        $this->assertSame([false, false, false], $this->listed_for($env, $env->student, [$a, $b, $c]), 'Control: answered.');

        $handin = $this->hand_in_again($env);
        $this->assertNull($this->row($env)->timegraded, 'Control: the new hand-in is waiting.');
        $this->assertSame([true, true, false], $this->listed_for($env, $env->student, [$a, $b, $c]));

        // A new date on the old agreed grade, as core gives it without a word under anonymous marking.
        $where = ['assignment' => $env->assign->get_instance()->id];
        $DB->set_field('assign_grades', 'timemodified', time(), $where);
        $this->assertSame([true, true, false], $this->listed_for($env, $env->student, [$a, $b, $c]));

        $this->mark($env, $a, 65);
        $grade = $DB->get_record('assign_grades', $where, '*', MUST_EXIST);
        $this->assertEquals(70, $grade->grade, 'Control: the agreed grade is still the old one.');
        $this->assertSame([false, true, false], $this->listed_for($env, $env->student, [$a, $b, $c]));

        // A mark of the same second as the hand-in is for it, as the slot sweep of the reconciler reads it.
        $mark = ['gradeid' => $grade->id, 'marker' => $a->id];
        $DB->set_field('assign_mark', 'timemodified', $handin, $mark);
        $this->assertSame([false, true, false], $this->listed_for($env, $env->student, [$a, $b, $c]));
        $DB->set_field('assign_mark', 'timemodified', $handin - 1, $mark);
        $this->assertSame([true, true, false], $this->listed_for($env, $env->student, [$a, $b, $c]));
    }

    /**
     * A grade the ledger has not heard of yet ends the wait on the first
     * hand-in for the course views too, unless it is of the same second.
     *
     * @return void
     */
    public function test_an_agreed_grade_the_ledger_has_not_heard_of(): void {
        global $DB;
        $env = $this->build_environment(2);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, [$a, $b]);
        $this->mark($env, $a, 60);
        $this->assertSame([false, true], $this->listed_for($env, $env->student, [$a, $b]));

        // Written straight to the table: the grade event would also tell the ledger.
        $where = ['assignment' => $env->assign->get_instance()->id];
        $handin = (int) $this->row($env)->timesubmitted;
        $DB->set_field('assign_grades', 'grade', 65, $where);
        $DB->set_field('assign_grades', 'timemodified', $handin + 1, $where);
        $this->assertNull($this->row($env)->timemarked, 'Control: the ledger has not heard of it.');
        $this->assertSame([false, false], $this->listed_for($env, $env->student, [$a, $b]));

        $DB->set_field('assign_grades', 'timemodified', $handin, $where);
        $this->assertSame([false, true], $this->listed_for($env, $env->student, [$a, $b]));
    }

    /**
     * The SQL rule agrees with marking_progress::for_rows() across the states
     * a row can be in: listed for V exactly when the entry has no slot, or V
     * holds a slot whose state is not complete and no agreed grade exists.
     *
     * @return void
     */
    public function test_sql_agrees_with_for_rows(): void {
        $env = $this->build_environment(2);
        [$a, $b, $c, $d] = $env->teachers;
        $students = [
            'marking' => $env->student,
            'unallocated' => $this->add_student($env, 2.0),
            'agreed' => $this->add_student($env, 1.0),
        ];
        $this->allocate($env, $students['marking'], [$a, $b]);
        $this->mark($env, $a, 60);
        $this->mark($env, $b, 70, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);
        $this->allocate($env, $students['agreed'], [$c, $d]);
        $this->mark($env, $c, 60, ASSIGN_MARKING_WORKFLOW_STATE_READYFORREVIEW, $students['agreed']);
        $this->save_grade($env, $students['agreed'], $a, 60.0);

        $seen = [];
        foreach ($students as $label => $student) {
            $seen[$label] = $this->listed_for($env, $student, [$a, $b, $c, $d]);
        }
        $this->assertSame([
            'marking' => [false, true, false, false],
            'unallocated' => [true, true, true, true],
            'agreed' => [false, false, false, false],
        ], $seen, 'Control: the fixture covers every arm.');
    }

    /**
     * Build a course with one assign under marking workflow, one submitted
     * student with a ledger row and four editing teachers.
     *
     * Core's generator leaves markercount at 0, so it is always set here.
     *
     * @param int $required The activity's markercount.
     * @param int $allocation The activity's markingallocation.
     * @return \stdClass course, cm, assign, student, teachers.
     */
    private function build_environment(int $required, int $allocation = 1): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->setAdminUser();
        set_config('enablebusinesshours', 0, 'block_feedback_tracker');
        set_config('enable_admin_view_all', 1, 'block_feedback_tracker');
        set_config('release_stops_clock', 1, 'block_feedback_tracker');

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_block('feedback_tracker', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);
        course_access::reset_memo();

        $inst = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'markingworkflow' => 1,
            'markingallocation' => $allocation,
            'markercount' => $required,
            'multimarkmethod' => 'manual',
            'grade' => 100,
        ]);
        $cm = get_coursemodule_from_instance('assign', $inst->id);
        $env = (object) [
            'course' => $course,
            'cm' => $cm,
            'assign' => new \assign(\context_module::instance($cm->id), $cm, $course),
        ];
        $env->student = $this->add_student($env, 3.0);
        $env->teachers = [];
        for ($i = 0; $i < 4; $i++) {
            $env->teachers[] = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        }
        return $env;
    }

    /**
     * Enrol a student with a submitted attempt and a ledger row.
     *
     * @param \stdClass $env
     * @param float $days How long ago it was submitted.
     * @return \stdClass The student.
     */
    private function add_student(\stdClass $env, float $days): \stdClass {
        global $DB;
        $student = $this->getDataGenerator()->create_and_enrol($env->course, 'student');
        $time = time() - (int) ($days * DAYSECS);
        $DB->insert_record('assign_submission', (object) [
            'assignment' => $env->assign->get_instance()->id, 'userid' => $student->id, 'attemptnumber' => 0,
            'timecreated' => $time, 'timemodified' => $time,
            'status' => submission_status::SUBMITTED, 'groupid' => 0, 'latest' => 1,
        ]);
        submission_ledger::upsert_for_cm_user_attempt((int) $env->cm->id, (int) $student->id, 0);
        return $student;
    }

    /**
     * Allocate markers to a student through core.
     *
     * @param \stdClass $env
     * @param \stdClass $student
     * @param array $markers User records, in position order.
     * @return void
     */
    private function allocate(\stdClass $env, \stdClass $student, array $markers): void {
        $env->assign->update_allocated_markers((int) $student->id, array_map(fn($m) => (int) $m->id, $markers));
    }

    /**
     * Record one marker's mark, as the marker's own grading form does.
     *
     * @param \stdClass $env
     * @param \stdClass $marker
     * @param float $mark
     * @param string $state The marker's own workflow state; "Marking completed" by default.
     * @param \stdClass|null $student The student; the environment's first by default.
     * @return void
     */
    private function mark(
        \stdClass $env,
        \stdClass $marker,
        float $mark,
        string $state = 'readyforreview',
        ?\stdClass $student = null
    ): void {
        $grade = $env->assign->get_user_grade((int) ($student ?? $env->student)->id, true);
        $grade->grader = (int) $marker->id;
        $env->assign->update_mark($grade, $mark, $state);
    }

    /**
     * Save the final grade as a teacher, the way apply_grade_to_user() ends:
     * grader set to the saving user, then update_grade().
     *
     * @param \stdClass $env
     * @param \stdClass $student
     * @param \stdClass $teacher
     * @param float $value
     * @return void
     */
    private function save_grade(\stdClass $env, \stdClass $student, \stdClass $teacher, float $value): void {
        $grade = $env->assign->get_user_grade((int) $student->id, true);
        $grade->grade = $value;
        $grade->grader = (int) $teacher->id;
        $this->assertTrue($env->assign->update_grade($grade));
    }

    /**
     * Move everything done so far two days into the past, then hand the work
     * in again within the same attempt, a day ago. The ledger is built again
     * from those instants by its own writer.
     *
     * @param \stdClass $env
     * @param bool $recorded Whether the ledger saw the earlier hand-in and its grade.
     * @return int When the work was handed in again.
     */
    private function hand_in_again(\stdClass $env, bool $recorded = true): int {
        global $DB;
        $where = ['assignment' => $env->assign->get_instance()->id];
        $DB->set_field('assign_grades', 'timemodified', time() - 2 * DAYSECS, $where);
        $DB->set_field('assign_mark', 'timemodified', time() - 2 * DAYSECS, $where);
        if ($recorded) {
            submission_ledger::delete_for_cm((int) $env->cm->id);
            submission_ledger::upsert_for_cm_user_attempt((int) $env->cm->id, (int) $env->student->id, 0);
        }
        $handin = time() - DAYSECS;
        $DB->set_field('assign_submission', 'timemodified', $handin, $where + ['userid' => $env->student->id]);
        submission_ledger::upsert_for_cm_user_attempt((int) $env->cm->id, (int) $env->student->id, 0);
        return $handin;
    }

    /**
     * Whether a student's row is on each teacher's list, checked against the
     * progress entry: it is there when the entry has no slot, or the teacher
     * holds a slot whose state is not complete and no agreed grade exists.
     *
     * @param \stdClass $env A multi-marking activity.
     * @param \stdClass $student
     * @param array $teachers
     * @return array One bool per teacher.
     */
    private function listed_for(\stdClass $env, \stdClass $student, array $teachers): array {
        $row = $this->row($env, $student);
        $progress = marking_progress::for_rows([$row])[(int) $row->id];
        $out = [];
        foreach ($teachers as $i => $teacher) {
            $expected = empty($progress['slots']);
            foreach ($progress['slots'] as $slot) {
                if (
                    $slot['marker'] === (int) $teacher->id
                    && $slot['state'] !== marking_progress::MARK_COMPLETE
                    && $progress['wait'] !== marking_progress::WAIT_NONE
                ) {
                    $expected = true;
                }
            }
            $out[$i] = $this->listed($env, $teacher, $student);
            $this->assertSame($expected, $out[$i], "The list and the progress entry disagree on teacher $i.");
        }
        return $out;
    }

    /**
     * A student's current ledger row.
     *
     * @param \stdClass $env
     * @param \stdClass|null $student The environment's first student by default.
     * @return \stdClass
     */
    private function row(\stdClass $env, ?\stdClass $student = null): \stdClass {
        global $DB;
        return $DB->get_record(
            'block_feedback_tracker_sub',
            ['cmid' => $env->cm->id, 'userid' => ($student ?? $env->student)->id, 'iscurrent' => 1],
            '*',
            MUST_EXIST
        );
    }

    /**
     * Run the web service as a user.
     *
     * @param \stdClass $user
     * @param int $limit
     * @return array The cleaned response.
     */
    private function run_as(\stdClass $user, int $limit = 50): array {
        $this->setUser($user);
        dashboard_scope::reset_memo();
        return external_api::clean_returnvalue(
            get_grader_priority_list::execute_returns(),
            get_grader_priority_list::execute($limit, '')
        );
    }

    /**
     * Whether a student's row is on this teacher's Grade Now list.
     *
     * @param \stdClass $env
     * @param \stdClass $teacher
     * @param \stdClass|null $student The environment's first student by default.
     * @return bool
     */
    private function listed(\stdClass $env, \stdClass $teacher, ?\stdClass $student = null): bool {
        $studentid = (int) ($student ?? $env->student)->id;
        foreach ($this->run_as($teacher)['submissions'] as $s) {
            if ((int) $s['userid'] === $studentid) {
                return true;
            }
        }
        return false;
    }
}
