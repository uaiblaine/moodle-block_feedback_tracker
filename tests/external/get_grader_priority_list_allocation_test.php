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
 * Tests for the marker-allocation rule of the Grade Now list.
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
use block_feedback_tracker\local\sla\submission_ledger;
use block_feedback_tracker\local\sla\submission_status;
use core_external\external_api;

/**
 * Marker allocation in the Grade Now list (Moodle 5.1, owner decision D3).
 *
 * Allocations go through core's batch path, so the {assign_user_flags} rows the
 * SQL reads are the ones core writes. Class-level covers docblock because this
 * branch still supports 4.5-style tooling.
 *
 * @covers \block_feedback_tracker\external\get_grader_priority_list
 * @covers \block_feedback_tracker\local\sla\allocation_scope
 */
final class get_grader_priority_list_allocation_test extends \advanced_testcase {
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
     * A student allocated to teacher A is on A's list and not on B's.
     *
     * @return void
     */
    public function test_allocated_student_is_listed_for_the_marker_only(): void {
        $env = $this->build_environment(true);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, $a);

        $this->assertTrue($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b));
    }

    /**
     * An unallocated student is the coordinator's queue: every teacher lists it.
     *
     * @return void
     */
    public function test_unallocated_student_is_listed_for_everyone(): void {
        $env = $this->build_environment(true);
        [$a, $b] = $env->teachers;

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b));

        // A flags row with no marker (what a cleared allocation leaves) is still unallocated.
        $flags = $env->assign->get_user_flags((int) $env->student->id, true);
        $this->assertSame(0, (int) $flags->allocatedmarker, 'Control: the row exists and names nobody.');
        $this->assertTrue($this->listed($env, $b));
    }

    /**
     * Once the allocated marker grades the attempt it leaves their list, while
     * the row is still pending at course level awaiting release (the clock
     * stops on release, so the ledger keeps the row open).
     *
     * @return void
     */
    public function test_graded_attempt_leaves_the_markers_list(): void {
        set_config('release_stops_clock', 1, 'block_feedback_tracker');
        $env = $this->build_environment(true);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, $a);
        $this->assertTrue($this->listed($env, $a), 'Control: listed before grading.');

        $grade = $env->assign->get_user_grade((int) $env->student->id, true);
        $grade->grade = 60;
        $grade->grader = (int) $a->id;
        $env->assign->update_grade($grade);

        $this->assertFalse($this->listed($env, $a));
        $this->assertFalse($this->listed($env, $b));
        $this->assertTrue(
            $this->row($env)->timegraded === null,
            'Control: the row is still pending at course level (not released).'
        );
    }

    /**
     * Work handed in again after its grade waits for the allocated marker once
     * more, until that marker grades it again.
     *
     * @return void
     */
    public function test_work_handed_in_again_returns_to_its_marker(): void {
        $env = $this->build_environment(true);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, $a);
        $this->grade($env, $env->student, $a);
        $this->assertFalse($this->listed($env, $a), 'Control: a graded hand-in waits for nobody.');

        $this->hand_in_again($env);
        $this->assertSame(1, (int) $this->row($env)->cycle, 'Control: the ledger opened a cycle for the new hand-in.');
        $this->assertNull($this->row($env)->timegraded, 'Control: the new hand-in is waiting.');
        $this->assertTrue($this->listed($env, $a), 'The old grade does not answer the new hand-in.');
        $this->assertFalse($this->listed($env, $b), 'The student is still allocated to somebody else.');

        $this->allocate($env, $env->student, $b);
        $this->assertTrue($this->listed($env, $b), 'A new marker has it to mark.');
        $this->assertFalse($this->listed($env, $a), 'It is no longer the first marker\'s.');

        $this->grade($env, $env->student, $b);
        $this->assertFalse($this->listed($env, $b));
    }

    /**
     * With the clock stopping at release, a new grade not released yet leaves
     * the row open, but its marker has answered the new hand-in.
     *
     * @return void
     */
    public function test_a_new_mark_awaiting_release_is_off_the_list(): void {
        set_config('release_stops_clock', 1, 'block_feedback_tracker');
        $env = $this->build_environment(true);
        $a = $env->teachers[0];
        $this->allocate($env, $env->student, $a);
        $this->grade($env, $env->student, $a);
        $this->hand_in_again($env);
        $this->assertTrue($this->listed($env, $a), 'Control: the new hand-in is the marker\'s.');

        $this->grade($env, $env->student, $a);
        $this->assertSame(1, (int) $this->row($env)->cycle);
        $this->assertNull($this->row($env)->timegraded, 'Control: the row is still open, waiting for the release.');
        $this->assertFalse($this->listed($env, $a));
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
        $env = $this->build_environment(true);
        $a = $env->teachers[0];
        $this->allocate($env, $env->student, $a);
        $this->grade($env, $env->student, $a);
        submission_ledger::delete_for_cm((int) $env->cm->id);
        $handin = $this->hand_in_again($env, false);

        $this->assertSame(0, (int) $this->row($env)->cycle, 'Control: the ledger knows no earlier cycle.');
        $this->assertTrue($this->listed($env, $a));

        $where = ['assignment' => $env->assign->get_instance()->id];
        $DB->set_field('assign_grades', 'timemodified', $handin, $where);
        $this->assertTrue($this->listed($env, $a), 'A grade of the same second leaves it waiting.');
        $DB->set_field('assign_grades', 'timemodified', $handin + 1, $where);
        $this->assertTrue($this->listed($env, $a), 'Nor does the same grade with a later date: it is the one the hand-in found.');

        // Where no earlier grade is known the date is all there is, compared as core does.
        $DB->set_field('block_feedback_tracker_sub', 'markvalue', null, ['cmid' => $env->cm->id]);
        $this->assertFalse($this->listed($env, $a), 'Control: a later grade answers it.');
        $DB->set_field('assign_grades', 'timemodified', $handin, $where);
        $this->assertTrue($this->listed($env, $a), 'A grade of the same second leaves it waiting.');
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
        $env = $this->build_environment(true);
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $env->assign->get_instance()->id]);
        $env->assign = new \mod_assign_testable_assign(\context_module::instance($env->cm->id), $env->cm, $env->course);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, $a);
        $this->assertSame(1, $this->run_as($a)['returned'], 'Control: listed until it is graded.');

        $this->grade($env, $env->student, $a);
        $this->assertNull($this->row($env)->timemarked, 'Control: the ledger has not heard of the grade.');
        $this->assertSame(0, $this->run_as($a)['returned']);

        $handin = $this->hand_in_again($env);
        $env->assign->update_grade($env->assign->get_user_grade((int) $env->student->id, false));
        $this->allocate($env, $env->student, $b);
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
     * Control: an activity without marking allocation lists the student for
     * everyone, even when a stale allocation is left in the flags (the setting
     * was switched off after allocating).
     *
     * @return void
     */
    public function test_activity_without_allocation_is_unchanged(): void {
        $env = $this->build_environment(false);
        [$a, $b] = $env->teachers;
        $flags = $env->assign->get_user_flags((int) $env->student->id, true);
        $flags->allocatedmarker = (int) $a->id;
        $env->assign->update_user_flags($flags);
        $this->assertSame(
            (int) $a->id,
            (int) $env->assign->get_user_flags((int) $env->student->id, false)->allocatedmarker,
            'Control: the stale allocation is stored.'
        );

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b));
    }

    /**
     * Control: marking workflow on but allocation switched off after allocating
     * lists the student for everyone; the allocation half of arm (a) is what
     * lets the second teacher see it.
     *
     * @return void
     */
    public function test_allocation_switched_off_lists_for_everyone(): void {
        global $DB;
        $env = $this->build_environment(true);
        [$a, $b] = $env->teachers;
        $this->allocate($env, $env->student, $a);
        $this->assertFalse($this->listed($env, $b), 'Control: allocated to A, hidden from B.');

        $DB->set_field('assign', 'markingallocation', 0, ['id' => $env->assign->get_instance()->id]);

        $this->assertTrue($this->listed($env, $a));
        $this->assertTrue($this->listed($env, $b));
    }

    /**
     * The limit applies to the viewer's own queue: rows hidden from the viewer
     * do not use it up.
     *
     * @return void
     */
    public function test_limit_counts_only_the_viewers_rows(): void {
        $env = $this->build_environment(true);
        [$a, $b] = $env->teachers;
        // The hidden row waits longest; a limit of 1 must still return the visible one.
        $this->allocate($env, $env->student, $b);
        $second = $this->add_student($env, 1.0);
        $this->allocate($env, $second, $a);

        $result = $this->run_as($a, 1);
        $this->assertSame(1, $result['returned']);
        $this->assertSame((int) $second->id, (int) $result['submissions'][0]['userid']);
    }

    /**
     * Build a course with one assignment, a submitted student with a ledger row
     * and two editing teachers.
     *
     * @param bool $allocation Whether marking workflow and marker allocation are on.
     * @return \stdClass course, cm, assign, student, teachers.
     */
    private function build_environment(bool $allocation): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->dirroot . '/mod/assign/tests/fixtures/testable_assign.php');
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
            'markingworkflow' => (int) $allocation,
            'markingallocation' => (int) $allocation,
            'grade' => 100,
        ]);
        $cm = get_coursemodule_from_instance('assign', $inst->id);
        $env = (object) [
            'course' => $course,
            'cm' => $cm,
            'assign' => new \mod_assign_testable_assign(\context_module::instance($cm->id), $cm, $course),
        ];
        $env->student = $this->add_student($env, 3.0);
        $env->teachers = [
            $this->getDataGenerator()->create_and_enrol($course, 'editingteacher'),
            $this->getDataGenerator()->create_and_enrol($course, 'editingteacher'),
        ];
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
     * Allocate a student to a marker through core's batch path, as admin.
     *
     * @param \stdClass $env
     * @param \stdClass $student
     * @param \stdClass $marker A teacher.
     * @return void
     */
    private function allocate(\stdClass $env, \stdClass $student, \stdClass $marker): void {
        $this->setAdminUser();
        $env->assign->testable_process_set_batch_marking_allocation((string) (int) $student->id, (int) $marker->id);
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
     * Grade a student, as the grading form does.
     *
     * @param \stdClass $env
     * @param \stdClass $student
     * @param \stdClass $marker
     * @return void
     */
    private function grade(\stdClass $env, \stdClass $student, \stdClass $marker): void {
        $grade = $env->assign->get_user_grade((int) $student->id, true);
        $grade->grade = 60;
        $grade->grader = (int) $marker->id;
        $env->assign->update_grade($grade);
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
     * Whether the first student's row is on this teacher's Grade Now list.
     *
     * @param \stdClass $env
     * @param \stdClass $teacher
     * @return bool
     */
    private function listed(\stdClass $env, \stdClass $teacher): bool {
        foreach ($this->run_as($teacher)['submissions'] as $s) {
            if ((int) $s['userid'] === (int) $env->student->id) {
                return true;
            }
        }
        return false;
    }
}
