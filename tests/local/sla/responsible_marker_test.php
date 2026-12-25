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
 * Who marked an answered cycle, and for how long, once the work is allocated to somebody else.
 *
 * Allocations go through the assignment's batch operation, the one path that sends an event on this version of Moodle.
 *
 * @package    block_feedback_tracker
 * @category   test
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

/**
 * The marker of an answered cycle.
 *
 * @covers \block_feedback_tracker\local\sla\submission_ledger
 */
final class responsible_marker_test extends \advanced_testcase {
    /**
     * Load the testable assign, whose batch operations are open.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/mod/assign/tests/fixtures/testable_assign.php');
    }

    /**
     * A marker allocated after the answer changes neither who marked it nor how long that took; the resubmission that
     * follows is the new marker's. The control is the same allocation before the answer.
     *
     * @return void
     */
    public function test_an_allocation_after_the_answer_leaves_it_alone(): void {
        global $DB;
        $env = $this->build_environment();
        $userid = (int) $env->student->id;
        $first = $this->create_marker($env);
        $second = $this->create_marker($env);
        $this->allocate($env, $second);
        $this->assertSame((int) $second->id, (int) $this->row($env)->allocmarkerid);
        $this->allocate($env, $first);
        $this->assertSame((int) $first->id, (int) $this->row($env)->allocmarkerid, 'Control: open work follows.');
        // A whole week holds five whole working days, whatever day and hour the suite runs.
        $DB->set_field('block_feedback_tracker_sub', 'timeallocmarker', time() - WEEKSECS, ['userid' => $userid]);
        $this->save_grade($env, $first, 75.0);
        $answered = $this->row($env);
        $this->assertEqualsWithDelta(120.0, (float) $answered->allochours, 0.1, 'Precondition: a measured turnaround.');

        $this->allocate($env, $second);
        $this->assertEquals($answered, $this->row($env));
        $DB->set_field('assign_user_flags', 'allocatedmarker', 0, ['userid' => $userid]);
        submission_ledger::stamp_allocation_for_user(
            (int) $env->cm->id,
            $userid,
            time(),
            submission_ledger::ALLOC_SOURCE_RECONCILED
        );
        $this->assertEquals($answered, $this->row($env), 'Nor does taking the marker off.');

        $this->allocate($env, $second);
        $DB->set_field('assign_submission', 'timemodified', time() + 10, ['userid' => $userid]);
        submission_ledger::upsert_for_cm_user_attempt((int) $env->cm->id, $userid, 0);
        submission_ledger::stamp_allocation_for_user((int) $env->cm->id, $userid, time() + 20);
        $rows = array_values($DB->get_records('block_feedback_tracker_sub', ['userid' => $userid], 'cycle'));
        $this->assertCount(2, $rows);
        $this->assertSame((int) $second->id, (int) $rows[1]->allocmarkerid);
        $this->assertSame((int) $first->id, (int) $rows[0]->allocmarkerid);
        $this->assertSame($answered->allochours, $rows[0]->allochours);
    }

    /**
     * An allocation seen after the answer to work nobody was allocated to does not name its marker as the one who
     * answered; one the reconciler finds later may have been made before, and is recorded as late.
     *
     * @return void
     */
    public function test_a_first_allocation_after_the_answer_names_nobody(): void {
        global $DB;
        foreach (['observed' => null, 'reconciled' => 'marker'] as $source => $named) {
            $env = $this->build_environment();
            $userid = (int) $env->student->id;
            $this->save_grade($env, $this->create_marker($env), 75.0);
            $DB->set_field('block_feedback_tracker_sub', 'timegraded', time() - HOURSECS, ['userid' => $userid]);
            $marker = $this->create_marker($env);
            $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker')
                ->allocate_marker((int) $env->assign->get_instance()->id, $userid, (int) $marker->id);

            submission_ledger::stamp_allocation_for_user((int) $env->cm->id, $userid, time(), $source);

            $row = $this->row($env);
            $this->assertNotNull($row->timeallocated, 'Stamped, or the reconciler would find it for ever.');
            $this->assertSame($named === null ? 0 : (int) $marker->id, (int) $row->allocmarkerid, $source);
            $this->assertNull($row->allochours);
        }
    }

    /**
     * Work whose mark is taken back is open again, and belongs to the marker allocated to it by then.
     *
     * @return void
     */
    public function test_a_withdrawn_mark_goes_to_the_marker_allocated_now(): void {
        $env = $this->build_environment();
        $first = $this->create_marker($env);
        $this->allocate($env, $first);
        $this->save_grade($env, $first, 75.0);
        $second = $this->create_marker($env);
        $this->allocate($env, $second);
        $this->assertSame((int) $first->id, (int) $this->row($env)->allocmarkerid, 'Precondition: answered.');

        $before = time();
        $this->save_grade($env, $first, -1.0);

        $row = $this->row($env);
        $this->assertNull($row->timegraded, 'Control: open again.');
        $this->assertSame((int) $second->id, (int) $row->allocmarkerid);
        $this->assertGreaterThanOrEqual($before, (int) $row->timeallocmarker);
        $this->assertSame(submission_ledger::ALLOC_SOURCE_RECONCILED, $row->allocsource);
    }

    /**
     * Build a tracked course with an assignment that allocates markers and one submitted student.
     *
     * @return \stdClass course, cm, assign and student.
     */
    private function build_environment(): \stdClass {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablebusinesshours', 0, 'block_feedback_tracker');
        $course = $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker')->create_tracked_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $instance = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'markingworkflow' => 1,
            'markingallocation' => 1,
            'grade' => 100,
        ]);
        $cm = get_coursemodule_from_instance('assign', $instance->id);
        $when = time() - 3 * DAYSECS;
        $DB->insert_record('assign_submission', (object) [
            'assignment' => $instance->id, 'userid' => $student->id, 'attemptnumber' => 0,
            'timecreated' => $when, 'timemodified' => $when,
            'status' => submission_status::SUBMITTED, 'groupid' => 0, 'latest' => 1,
        ]);
        submission_ledger::upsert_for_cm_user_attempt((int) $cm->id, (int) $student->id, 0);
        return (object) [
            'course' => $course,
            'cm' => $cm,
            'assign' => new \mod_assign_testable_assign(\context_module::instance($cm->id), $cm, $course),
            'student' => $student,
        ];
    }

    /**
     * Create a teacher in the environment's course.
     *
     * @param \stdClass $env
     * @return \stdClass The user record.
     */
    private function create_marker(\stdClass $env): \stdClass {
        return $this->getDataGenerator()->create_and_enrol($env->course, 'editingteacher');
    }

    /**
     * Allocate a marker to the student with the batch operation.
     *
     * @param \stdClass $env
     * @param \stdClass $marker
     * @return void
     */
    private function allocate(\stdClass $env, \stdClass $marker): void {
        $env->assign->testable_process_set_batch_marking_allocation((int) $env->student->id, (int) $marker->id);
    }

    /**
     * Save the final grade as a teacher, the way apply_grade_to_user() ends: grader set to the saving user, then
     * update_grade().
     *
     * @param \stdClass $env
     * @param \stdClass $teacher
     * @param float $value The grade; -1 clears it.
     * @return void
     */
    private function save_grade(\stdClass $env, \stdClass $teacher, float $value): void {
        $grade = $env->assign->get_user_grade((int) $env->student->id, true);
        $grade->grade = $value;
        $grade->grader = (int) $teacher->id;
        $this->assertTrue($env->assign->update_grade($grade));
    }

    /**
     * The student's current ledger row.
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
}
