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
 * Tests for the "pending for me" rule of the Grade Now list.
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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * "Pending for me" in the Grade Now list on an activity with marker allocation (Moodle 5.3, owner decision D3).
 *
 * Allocations go through assign::update_marker_allocations() and marks through
 * assign::update_mark(), so the rows the SQL reads are the ones core writes.
 * The agreed-grade method is manual throughout, so the row stays pending at
 * course level while individual markers finish.
 */
#[CoversClass(get_grader_priority_list::class)]
#[CoversClass(marking_progress::class)]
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
     * The owner's example: two required markers, three teachers, two allocated.
     * Each allocated marker sees the row until their own mark is complete; the
     * third teacher never does, even once both marks are in.
     *
     * @return void
     */
    public function test_owner_example(): void {
        $env = $this->build_environment(2, 0);
        [$a, $b, $c] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
        ]);

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b));
        $this->assertFalse($this->listed($env, $c), 'The third teacher holds no slot.');

        $this->mark($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'A finished marker drops it from their own list.');
        $this->assertTrue($this->listed($env, $b), 'The other marker is still marking.');
        $this->assertFalse($this->listed($env, $c));

        $this->mark($env, $b, 80);
        $this->assertFalse($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b));
        $this->assertFalse($this->listed($env, $c));
        $this->assertSame(
            marking_progress::WAIT_AGREED,
            $this->wait($env),
            'Control: the row is still pending at course level, waiting for the manual agreed grade.'
        );
    }

    /**
     * A mark saved without "Marking completed" has not completed the slot:
     * the row stays listed for its marker.
     *
     * @return void
     */
    public function test_a_mark_in_marking_stays_listed(): void {
        $env = $this->build_environment(2, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
        ]);

        $this->mark($env, $a, 60, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);

        $this->assertTrue($this->listed($env, $a));
    }

    /**
     * An enabled optional slot keeps the row listed for its marker until that
     * marker completes, mirroring expected_marker_count(); a disabled one does not.
     *
     * @return void
     */
    public function test_enabled_optional_slot(): void {
        $env = $this->build_environment(2, 1);
        [$a, $b, $c] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
            3 => [(int) $c->id, 1],
        ]);
        $this->mark($env, $a, 60);
        $this->mark($env, $b, 70);
        $this->assertSame(3, $env->assign->expected_marker_count((int) $env->student->id), 'Control: core waits for the third.');

        $this->assertTrue($this->listed($env, $c), 'The enabled optional marker is still to mark.');
        $this->assertFalse($this->listed($env, $a));

        $env->assign->update_marker_allocations((int) $env->student->id, [3 => [(int) $c->id, 0]]);
        $this->assertFalse($this->listed($env, $c), 'A disabled optional slot is not a slot.');

        $env->assign->update_marker_allocations((int) $env->student->id, [3 => [(int) $c->id, 1]]);
        $this->assertTrue($this->listed($env, $c));
        $this->mark($env, $c, 90);
        $this->assertFalse($this->listed($env, $c), 'Completing the optional mark ends it.');
    }

    /**
     * A required slot left empty: nobody can complete it, so it is the
     * allocated marker's row while they have not marked, and nobody else's.
     *
     * @return void
     */
    public function test_unallocated_slot_belongs_to_no_unallocated_teacher(): void {
        $env = $this->build_environment(2, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);

        $this->assertTrue($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b));
        $this->mark($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'Awaiting allocation is the coordinator\'s, not the marker\'s.');
    }

    /**
     * A single-marker activity with marker allocation: only the allocated marker
     * is listed; an unallocated student of the same activity is every teacher's.
     * A single marker grades through update_grade, and the grade row leaves it.
     *
     * @return void
     */
    public function test_single_marker_allocated_activity(): void {
        $env = $this->build_environment(1, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);
        $other = $this->add_student($env, 2.0);
        $this->assertFalse($env->assign->is_using_multiple_marking(), 'Control: core does not call this multiple marking.');

        $this->assertTrue($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b), 'A teacher with no slot does not see an allocated student.');
        $this->assertTrue($this->listed($env, $b, $other), 'Control: the unallocated student is listed for everyone.');
        $this->assertTrue($this->listed($env, $a, $other));

        $this->grade($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'Once graded it is not pending for marking.');
        $this->assertFalse($this->listed($env, $b));
    }

    /**
     * An activity that does not use marker allocation is every teacher's, even
     * with a stale allocation row left behind by a setting that was switched off.
     *
     * @return void
     */
    public function test_activity_without_marker_allocation_is_unchanged(): void {
        global $DB;
        $env = $this->build_environment(1, 0, 0);
        [$a, $b] = $env->teachers;
        $DB->insert_record('assign_allocated_marker', (object) [
            'assignment' => $env->assign->get_instance()->id, 'student' => $env->student->id,
            'marker' => $a->id, 'optional' => 0, 'enabled' => 1,
        ]);

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b), 'Without marker allocation nobody is the marker.');
    }

    /**
     * A multi-marking student with no allocation is the coordinator's queue:
     * every teacher sees it.
     *
     * @return void
     */
    public function test_multi_marking_without_allocation_is_listed_for_everyone(): void {
        $env = $this->build_environment(2, 0);
        foreach ($env->teachers as $teacher) {
            $this->assertTrue($this->listed($env, $teacher));
        }
    }

    /**
     * Once the agreed grade exists on a multi-marking row, no marker has it
     * left to mark, even one whose own mark is still in marking.
     *
     * @return void
     */
    public function test_agreed_grade_ends_pending_for_a_marker(): void {
        global $DB;
        $env = $this->build_environment(2, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
        ]);
        $this->mark($env, $a, 60);
        $this->assertTrue($this->listed($env, $b));

        // Written straight to the table: the grade event would also close the ledger row, which hides it anyway.
        $DB->set_field('assign_grades', 'grade', 65, [
            'assignment' => $env->assign->get_instance()->id,
            'userid' => $env->student->id,
        ]);
        $this->assertSame(0, (int) $DB->get_field('block_feedback_tracker_sub', 'timegraded', ['id' => $this->row($env)->id]));
        $this->assertFalse($this->listed($env, $b), 'Awaiting release belongs to no marker.');
        $this->assertSame(marking_progress::WAIT_NONE, $this->wait($env));

        // A grade of the same second as the hand-in is not an answer, as in core's needs-grading count.
        $DB->set_field('assign_grades', 'timemodified', $this->row($env)->timesubmitted, [
            'assignment' => $env->assign->get_instance()->id,
        ]);
        $this->assertTrue($this->listed($env, $b));
        $this->assertSame(marking_progress::WAIT_MARKERS, $this->wait($env));
    }

    /**
     * The limit applies to the viewer's own queue, not to a list filtered
     * afterwards: rows hidden from the viewer do not use up the limit.
     *
     * @return void
     */
    public function test_limit_counts_only_the_viewers_rows(): void {
        $env = $this->build_environment(2, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
        ]);
        // The hidden row waits longest; a limit of 1 must still return the visible one.
        $this->mark($env, $a, 60);
        $second = $this->add_student($env, 1.0);
        $env->assign->update_marker_allocations((int) $second->id, [1 => [(int) $a->id, null]]);

        $result = $this->run_as($a, 1);
        $this->assertSame(1, $result['returned']);
        $this->assertSame((int) $second->id, (int) $result['submissions'][0]['userid']);
    }

    /**
     * The SQL rule agrees with marking_progress::for_rows() across the states a
     * slot can be in: listed for V exactly when V holds an active slot whose
     * state is not complete.
     *
     * @return void
     */
    public function test_sql_agrees_with_for_rows(): void {
        $env = $this->build_environment(2, 1);
        [$a, $b, $c, $d] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
            3 => [(int) $c->id, 1],
        ]);
        $this->mark($env, $a, 60);
        $this->mark($env, $b, 70, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);

        $listed = $this->listed_for($env, [$a, $b, $c, $d]);
        $states = array_combine(['complete', 'inmarking', 'none', 'noslot'], $listed);
        $this->assertSame(['complete' => false, 'inmarking' => true, 'none' => true, 'noslot' => false], $states);
    }

    /**
     * Work handed in again after its mark waits for the allocated marker once
     * more, until that marker grades it again. A teacher with no slot still
     * does not see it.
     *
     * @return void
     */
    public function test_work_handed_in_again_returns_to_its_marker(): void {
        $env = $this->build_environment(1, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);
        $this->grade($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'Control: a graded hand-in waits for nobody.');

        $this->hand_in_again($env);
        $this->assertSame(1, (int) $this->row($env)->cycle, 'Control: the ledger opened a cycle for the new hand-in.');
        $this->assertNull($this->row($env)->timegraded, 'Control: the new hand-in is waiting.');
        $this->assertTrue($this->listed($env, $a), 'The old mark does not answer the new hand-in.');
        $this->assertFalse($this->listed($env, $b), 'The student is still allocated to somebody else.');

        $this->grade($env, $a, 70);
        $this->assertFalse($this->listed($env, $a));
    }

    /**
     * With the clock stopping at release, a new mark not released yet leaves
     * the row open, but its marker has answered the new hand-in.
     *
     * @return void
     */
    public function test_a_new_mark_awaiting_release_is_off_the_list(): void {
        set_config('release_stops_clock', 1, 'block_feedback_tracker');
        $env = $this->build_environment(1, 0);
        $a = $env->teachers[0];
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);
        $this->grade($env, $a, 60);
        $this->assertFalse($this->listed($env, $a), 'The first mark awaits release, which is not the marker\'s.');
        $this->hand_in_again($env);
        $this->assertTrue($this->listed($env, $a), 'Control: the new hand-in is the marker\'s.');

        $this->grade($env, $a, 70);
        $this->assertSame(1, (int) $this->row($env)->cycle);
        $this->assertNull($this->row($env)->timegraded, 'Control: the row is still open, waiting for the release.');
        $this->assertFalse($this->listed($env, $a));
    }

    /**
     * Allocating another marker to work handed in again gives it to that
     * marker, although core restamps the old mark as it does so.
     *
     * @return void
     */
    public function test_work_handed_in_again_follows_a_new_allocation(): void {
        global $DB;
        $env = $this->build_environment(1, 0);
        [$a, $b] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);
        $this->grade($env, $a, 60);
        $this->hand_in_again($env);

        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $b->id, null]]);

        $grade = $DB->get_record('assign_grades', ['assignment' => $env->assign->get_instance()->id], '*', MUST_EXIST);
        $this->assertGreaterThan(
            (int) $this->row($env)->timesubmitted,
            (int) $grade->timemodified,
            'Control: core restamped the mark.'
        );
        $this->assertEquals(60, $grade->grade, 'Control: nobody gave a new mark.');
        $this->assertTrue($this->listed($env, $b), 'The new marker has it to mark.');
        $this->assertFalse($this->listed($env, $a), 'It is no longer the first marker\'s.');
    }

    /**
     * An attempt already marked when the plugin first recorded it has no
     * earlier cycle to say so; its mark is still older than the hand-in. A mark
     * of the same second is not an answer, as in core's needs-grading count.
     *
     * @return void
     */
    public function test_a_mark_older_than_the_first_recorded_hand_in_is_no_answer(): void {
        global $DB;
        $env = $this->build_environment(1, 0);
        $a = $env->teachers[0];
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);
        $this->grade($env, $a, 60);
        submission_ledger::delete_for_cm((int) $env->cm->id);
        $handin = $this->hand_in_again($env, false);

        $this->assertSame(0, (int) $this->row($env)->cycle, 'Control: the ledger knows no earlier cycle.');
        $this->assertTrue($this->listed($env, $a));

        $where = ['assignment' => $env->assign->get_instance()->id];
        $DB->set_field('assign_grades', 'timemodified', $handin, $where);
        $this->assertTrue($this->listed($env, $a), 'A mark of the same second leaves it waiting.');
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
     * revealed, so the ledger row stays open for hours after the mark. The
     * marker's list does not wait for it.
     *
     * @return void
     */
    public function test_a_first_mark_the_ledger_has_not_heard_of_ends_pending(): void {
        global $DB;
        $env = $this->build_environment(1, 0);
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $env->assign->get_instance()->id]);
        $env->assign = new \assign(\context_module::instance($env->cm->id), $env->cm, $env->course);
        $a = $env->teachers[0];
        $env->assign->update_marker_allocations((int) $env->student->id, [1 => [(int) $a->id, null]]);
        $this->assertSame(1, $this->run_as($a)['returned'], 'Control: listed until it is marked.');

        $this->grade($env, $a, 60);

        $this->assertNull($this->row($env)->timemarked, 'Control: the ledger has not heard of the mark.');
        $this->assertSame(0, $this->run_as($a)['returned']);
    }

    /**
     * On a multi-marking activity every marker has the new hand-in to mark
     * again, whatever they completed on the earlier one, and each drops it by
     * completing it again. Core restamps the old agreed grade as the first of
     * them does so, which takes it from nobody else.
     *
     * @return void
     */
    public function test_multi_marking_work_handed_in_again_returns_to_every_marker(): void {
        global $DB;
        $env = $this->build_environment(2, 0);
        [$a, $b, $c] = $env->teachers;
        $env->assign->update_marker_allocations((int) $env->student->id, [
            1 => [(int) $a->id, null],
            2 => [(int) $b->id, null],
        ]);
        $this->mark($env, $a, 60);
        $this->mark($env, $b, 80);
        $this->grade($env, $c, 70);
        $this->assertSame([false, false, false], $this->listed_for($env, [$a, $b, $c]), 'Control: answered.');

        $handin = $this->hand_in_again($env);
        $this->assertNull($this->row($env)->timegraded, 'Control: the new hand-in is waiting.');
        $this->assertSame([true, true, false], $this->listed_for($env, [$a, $b, $c]));

        $this->mark($env, $a, 65);
        $grade = $DB->get_record('assign_grades', ['assignment' => $env->assign->get_instance()->id], '*', MUST_EXIST);
        $this->assertEquals(70, $grade->grade, 'Control: the agreed grade is still the old one.');
        $this->assertGreaterThan($handin, (int) $grade->timemodified, 'Control: core restamped it.');
        $this->assertSame([false, true, false], $this->listed_for($env, [$a, $b, $c]));

        // A mark of the same second as the hand-in is for it, as the slot sweep of the reconciler reads it.
        $DB->set_field('assign_mark', 'timemodified', $handin, ['gradeid' => $grade->id, 'marker' => $a->id]);
        $this->assertSame([false, true, false], $this->listed_for($env, [$a, $b, $c]));
        $DB->set_field('assign_mark', 'timemodified', $handin - 1, ['gradeid' => $grade->id, 'marker' => $a->id]);
        $this->assertSame([true, true, false], $this->listed_for($env, [$a, $b, $c]));
    }

    /**
     * Save the agreed (or a single marker's) grade, as the grading form does.
     *
     * @param \stdClass $env
     * @param \stdClass $grader
     * @param float $value
     * @return void
     */
    private function grade(\stdClass $env, \stdClass $grader, float $value): void {
        $grade = $env->assign->get_user_grade((int) $env->student->id, true);
        $grade->grader = (int) $grader->id;
        $grade->grade = $value;
        $env->assign->update_grade($grade);
    }

    /**
     * Build a course with one multi-marking (or single-marker) activity, one
     * submitted student, a ledger row and four teachers.
     *
     * @param int $required Required markers.
     * @param int $optional Optional markers.
     * @param int $allocation Whether the activity uses marker allocation.
     * @return \stdClass course, cm, assign, student, teachers.
     */
    private function build_environment(int $required, int $optional, int $allocation = 1): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->setAdminUser();
        set_config('enablebusinesshours', 0, 'block_feedback_tracker');
        set_config('enable_admin_view_all', 1, 'block_feedback_tracker');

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
            'optionalmarkercount' => $optional,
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
     * Record one marker's mark, as the marker's own grading form does.
     *
     * @param \stdClass $env
     * @param \stdClass $marker
     * @param float $mark
     * @param string $state The marker's own workflow state; "Marking completed" by default.
     * @return void
     */
    private function mark(\stdClass $env, \stdClass $marker, float $mark, string $state = 'readyforreview'): void {
        $grade = $env->assign->get_user_grade((int) $env->student->id, true);
        $grade->grader = (int) $marker->id;
        $env->assign->update_mark($grade, $mark, $state);
    }

    /**
     * Move everything done so far into the past and hand the work in again
     * within the same attempt, a day ago.
     *
     * The ledger is built again from the older instants, so its rows are the
     * ones the writer gives an attempt marked two days ago.
     *
     * @param \stdClass $env
     * @param bool $recorded Whether the ledger saw the earlier hand-in and its mark.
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
     * The first student's current ledger row.
     *
     * @param \stdClass $env
     * @return \stdClass
     */
    private function row(\stdClass $env): \stdClass {
        global $DB;
        return $DB->get_record(
            'block_feedback_tracker_sub',
            ['cmid' => $env->cm->id, 'userid' => $env->student->id, 'iscurrent' => 1],
            '*',
            MUST_EXIST
        );
    }

    /**
     * What the first student's row waits for, as the course views show it.
     *
     * @param \stdClass $env A multi-marking activity.
     * @return string One of the WAIT_* constants.
     */
    private function wait(\stdClass $env): string {
        $row = $this->row($env);
        return marking_progress::for_rows([$row])[(int) $row->id]['wait'];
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
     * Whether the first student's row is on each teacher's list, checked
     * against the progress entry: it is there exactly when the teacher holds an
     * active slot whose mark is not complete.
     *
     * @param \stdClass $env A multi-marking activity.
     * @param array $teachers
     * @return array One bool per teacher.
     */
    private function listed_for(\stdClass $env, array $teachers): array {
        $row = $this->row($env);
        $progress = marking_progress::for_rows([$row])[(int) $row->id];
        $out = [];
        foreach ($teachers as $i => $teacher) {
            $expected = false;
            foreach ($progress['slots'] as $slot) {
                if ($slot['marker'] === (int) $teacher->id && $slot['state'] !== marking_progress::MARK_COMPLETE) {
                    $expected = true;
                }
            }
            $out[$i] = $this->listed($env, $teacher);
            if ($row->timegraded === null) {
                $this->assertSame($expected, $out[$i], "The list and the progress entry disagree on teacher $i.");
            }
        }
        return $out;
    }

    /**
     * Whether a student's row (the first one by default) is on this teacher's Grade Now list.
     *
     * @param \stdClass $env
     * @param \stdClass $teacher
     * @param \stdClass|null $student
     * @return bool
     */
    private function listed(\stdClass $env, \stdClass $teacher, ?\stdClass $student = null): bool {
        $student ??= $env->student;
        foreach ($this->run_as($teacher)['submissions'] as $s) {
            if ((int) $s['userid'] === (int) $student->id) {
                return true;
            }
        }
        return false;
    }
}
