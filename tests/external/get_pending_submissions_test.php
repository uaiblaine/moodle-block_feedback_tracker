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
 * Tests for the get_pending_submissions external function.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers submission-status filtering: the default listing returns only
 * genuinely "submitted" work, the draft listing returns only drafts, and
 * new / reopened attempts never surface in either.
 */
#[CoversClass(get_pending_submissions::class)]
final class get_pending_submissions_test extends \advanced_testcase {
    /**
     * The default (submitted) listing excludes draft / new / reopened rows and
     * exposes the submissionstatus field on each returned row.
     *
     * @return void
     */
    public function test_default_lists_submitted_only(): void {
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_pending_row($course, 'submitted', 5.0);
        $this->seed_pending_row($course, 'draft', 5.0);
        $this->seed_pending_row($course, 'new', 5.0);
        $this->seed_pending_row($course, 'reopened', 5.0);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'longestwait', 0, 25)
        );

        $this->assertSame(1, (int) $result['total']);
        $this->assertCount(1, $result['submissions']);
        $this->assertSame('submitted', $result['submissions'][0]['submissionstatus']);
    }

    /**
     * status = draft lists only drafts; new / reopened never surface.
     *
     * @return void
     */
    public function test_status_draft_lists_drafts_only(): void {
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_pending_row($course, 'submitted', 5.0);
        $this->seed_pending_row($course, 'draft', 5.0);
        $this->seed_pending_row($course, 'new', 5.0);
        $this->seed_pending_row($course, 'reopened', 5.0);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'recent', 0, 25, 'draft')
        );

        $this->assertSame(1, (int) $result['total']);
        $this->assertCount(1, $result['submissions']);
        $this->assertSame('draft', $result['submissions'][0]['submissionstatus']);
    }

    /**
     * An unknown status falls back to the submitted listing rather than
     * widening the result set.
     *
     * @return void
     */
    public function test_unknown_status_falls_back_to_submitted(): void {
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_pending_row($course, 'submitted', 5.0);
        $this->seed_pending_row($course, 'draft', 5.0);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'longestwait', 0, 25, 'bogus')
        );

        $this->assertSame(1, (int) $result['total']);
        $this->assertSame('submitted', $result['submissions'][0]['submissionstatus']);
    }

    /**
     * The free-text search matches student names server-side, so it spans the
     * whole result set rather than just the loaded page.
     *
     * @return void
     */
    public function test_search_filters_by_student_name(): void {
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_named_row($course, 'Alice', 'Anderson', 5.0);
        $this->seed_named_row($course, 'Bob', 'Brown', 6.0);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute(
                (int) $course->id,
                0,
                '',
                'longestwait',
                0,
                25,
                'submitted',
                '',
                'anderson'
            )
        );

        $this->assertSame(1, (int) $result['total']);
        $this->assertStringContainsString('Alice', $result['submissions'][0]['studentname']);
    }

    /**
     * The distribution counts partition the whole pending set into the three
     * effective-hours bands, independent of the active band filter.
     *
     * @return void
     */
    public function test_counts_partition_pending_bands(): void {
        $this->resetAfterTest();
        set_config('sla_goal_hours', 24, 'block_feedback_tracker');
        set_config('bucket_thresholds_eff', '24,48,120', 'block_feedback_tracker');

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_named_row($course, 'Within', 'Goal', 5.0);   // Within goal (<= 24).
        $this->seed_named_row($course, 'Over', 'Goal', 50.0);    // Over goal (24 < x < 120).
        $this->seed_named_row($course, 'Way', 'Over', 150.0);    // Critical (>= 120).

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'longestwait', 0, 25)
        );

        $this->assertSame(1, (int) $result['counts']['aguardando']);
        $this->assertSame(1, (int) $result['counts']['atencao']);
        $this->assertSame(1, (int) $result['counts']['prioridade']);
    }

    /**
     * A column sort with an explicit direction orders the whole set, not just
     * the page.
     *
     * @return void
     */
    public function test_column_sort_orders_by_effective(): void {
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_named_row($course, 'Quick', 'One', 3.0);
        $this->seed_named_row($course, 'Slow', 'Two', 90.0);

        $this->setUser($teacher);
        $asc = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute(
                (int) $course->id,
                0,
                '',
                'effective',
                0,
                25,
                'submitted',
                '',
                '',
                'asc'
            )
        );
        $desc = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute(
                (int) $course->id,
                0,
                '',
                'effective',
                0,
                25,
                'submitted',
                '',
                '',
                'desc'
            )
        );

        $this->assertEqualsWithDelta(3.0, $asc['submissions'][0]['effectivehours'], 0.01);
        $this->assertEqualsWithDelta(90.0, $desc['submissions'][0]['effectivehours'], 0.01);
    }

    /**
     * Activity and group names reach the caller filtered, in the plain
     * spelling: the multilang filter picks the English half, and the
     * ampersand is not escaped.
     *
     * @return void
     */
    public function test_names_are_filtered_and_plain(): void {
        global $DB;
        $this->resetAfterTest();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \filter_manager::reset_caches();

        $multilang = '<span lang="en" class="multilang">A & B</span><span lang="es" class="multilang">C & D</span>';
        [$course, $teacher] = $this->seed_course_with_teacher();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => $multilang]);
        $row = $this->seed_named_row($course, 'Alice', 'Anderson', 5.0);
        $DB->set_field('assign', 'name', $multilang, ['id' => $row->iteminstance]);
        $DB->set_field('block_feedback_tracker_sub', 'groupid', $group->id, ['id' => $row->id]);

        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function(
            'block_feedback_tracker_get_pending_submissions',
            ['courseid' => (int) $course->id]
        );

        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertCount(1, $response['data']['submissions']);
        $submission = $response['data']['submissions'][0];
        $this->assertSame((int) $group->id, (int) $submission['groupid']);
        $this->assertSame('A & B', $submission['activityname']);
        $this->assertSame('A & B', $submission['groupname']);
    }

    /**
     * On a site with formatstringstriptags off, activity and group names are still plain text: markup does not
     * fail the PARAM_TEXT fields and a stored entity is decoded once.
     *
     * @return void
     */
    public function test_names_are_plain_with_formatstringstriptags_off(): void {
        global $DB;
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $row = $this->seed_named_row($course, 'Alice', 'Anderson', 5.0);
        $DB->set_field('groups', 'name', 'R&amp;D', ['id' => $group->id]);
        $DB->set_field('assign', 'name', '<b>Aula</b> 1', ['id' => $row->iteminstance]);
        $DB->set_field('block_feedback_tracker_sub', 'groupid', $group->id, ['id' => $row->id]);
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();

        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function(
            'block_feedback_tracker_get_pending_submissions',
            ['courseid' => (int) $course->id]
        );

        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertCount(1, $response['data']['submissions']);
        $submission = $response['data']['submissions'][0];
        $this->assertSame('Aula 1', $submission['activityname']);
        $this->assertSame('R&D', $submission['groupname']);
    }

    /**
     * The student name follows the site's full-name format rather than a
     * hard-coded "first last", as it does everywhere else in Moodle.
     *
     * @return void
     */
    public function test_student_name_follows_fullnamedisplay(): void {
        global $CFG;
        $this->resetAfterTest();
        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_named_row($course, 'Alice', 'Anderson', 5.0);
        $this->setUser($teacher);

        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id)
        );
        $this->assertSame('Alice Anderson', $result['submissions'][0]['studentname'], 'Control: the default format.');

        $CFG->fullnamedisplay = 'lastname firstname';
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function(
            'block_feedback_tracker_get_pending_submissions',
            ['courseid' => (int) $course->id]
        );
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame('Anderson Alice', $response['data']['submissions'][0]['studentname']);
    }

    /**
     * The search matches the student name as the table shows it, so a name
     * copied from a row finds that row under any full-name format.
     *
     * @return void
     */
    public function test_search_matches_the_displayed_name(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->fullnamedisplay = 'lastname firstname';
        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_named_row($course, 'Alice', 'Anderson', 5.0);
        $this->seed_named_row($course, 'Bob', 'Brown', 6.0);
        $this->setUser($teacher);

        $displayed = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'longestwait', 0, 25, 'submitted', '', 'Anderson Alice')
        );
        $firstlast = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'longestwait', 0, 25, 'submitted', '', 'Alice Anderson')
        );

        $this->assertSame(1, (int) $displayed['total']);
        $this->assertSame('Anderson Alice', $displayed['submissions'][0]['studentname']);
        $this->assertSame(0, (int) $firstlast['total'], 'The needle follows the displayed order, not a fixed one.');
    }

    // Helpers.

    /**
     * Create a course with a feedback_tracker block instance and an editing
     * teacher who can view the responsiveness data.
     *
     * @return array{0: \stdClass, 1: \stdClass} [course, teacher]
     */
    private function seed_course_with_teacher(): array {
        $course = $this->getDataGenerator()->create_course();
        $coursectx = \context_course::instance($course->id);
        $this->getDataGenerator()->create_block('feedback_tracker', [
            'parentcontextid' => $coursectx->id,
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        return [$course, $teacher];
    }

    /**
     * Insert one pending ledger row with a real assign cm + enrolled student
     * (the WS joins {course_modules} and {user}, so both must exist).
     *
     * @param \stdClass $course
     * @param string $status submitted|draft|new|reopened
     * @param float $effective Effective wait in hours.
     * @return void
     */
    private function seed_pending_row(\stdClass $course, string $status, float $effective): void {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('assign', $assign->id);

        $now = time();
        $DB->insert_record('block_feedback_tracker_sub', (object) [
            'courseid'         => (int) $course->id,
            'groupid'          => 0,
            'cmid'             => (int) $cm->id,
            'iteminstance'     => (int) $assign->id,
            'userid'           => (int) $student->id,
            'attemptnumber'    => 0,
            'submissionstatus' => $status,
            'timesubmitted'    => $now - 7200,
            'timegraded'       => null,
            'hasrule'          => 0,
            'waitinghours'     => $effective * 1.2,
            'effectivehours'   => $effective,
            'effectiveasof'    => $now,
            'effectivecalver'  => 1,
            'slabucket'        => 'good',
            'timecreated'      => $now - 7200,
            'timemodified'     => $now,
        ]);
    }

    /**
     * Insert one submitted ledger row for a named student against a named
     * activity, so search + sort assertions are deterministic.
     *
     * @param \stdClass $course
     * @param string $first Student first name.
     * @param string $last Student last name.
     * @param float $effective Effective wait in hours.
     * @return \stdClass The ledger row as inserted, with its id.
     */
    private function seed_named_row(\stdClass $course, string $first, string $last, float $effective): \stdClass {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            ['firstname' => $first, 'lastname' => $last]
        );
        $assign = $this->getDataGenerator()->create_module(
            'assign',
            ['course' => $course->id, 'name' => $first . ' task']
        );
        $cm = get_coursemodule_from_instance('assign', $assign->id);

        $now = time();
        $row = (object) [
            'courseid'         => (int) $course->id,
            'groupid'          => 0,
            'cmid'             => (int) $cm->id,
            'iteminstance'     => (int) $assign->id,
            'userid'           => (int) $student->id,
            'attemptnumber'    => 0,
            'submissionstatus' => 'submitted',
            'timesubmitted'    => $now - 7200,
            'timegraded'       => null,
            'hasrule'          => 0,
            'waitinghours'     => $effective * 1.2,
            'effectivehours'   => $effective,
            'effectiveasof'    => $now,
            'effectivecalver'  => 1,
            'slabucket'        => 'good',
            'timecreated'      => $now - 7200,
            'timemodified'     => $now,
        ];
        $row->id = (int) $DB->insert_record('block_feedback_tracker_sub', $row);
        return $row;
    }

    /**
     * Each row carries its multi-marker progress: the figures on a
     * multi-marking activity, the neutral values on any other.
     *
     * @return void
     */
    public function test_rows_carry_marking_progress(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->resetAfterTest();

        [$course, $teacher] = $this->seed_course_with_teacher();
        $this->seed_pending_row($course, 'submitted', 5.0);
        $multi = $this->seed_named_row($course, 'Multi', 'Marked', 9.0);
        $DB->set_field('assign', 'markingworkflow', 1, ['id' => $multi->iteminstance]);
        $DB->set_field('assign', 'markingallocation', 1, ['id' => $multi->iteminstance]);
        $DB->set_field('assign', 'markercount', 2, ['id' => $multi->iteminstance]);
        $DB->set_field('assign', 'multimarkmethod', 'average', ['id' => $multi->iteminstance]);
        /* The marking below fires core's events, and the observers re-read the
         * submission, so the handed-in work must exist as core sees it. */
        $DB->insert_record('assign_submission', (object) [
            'assignment' => $multi->iteminstance, 'userid' => $multi->userid, 'attemptnumber' => 0,
            'timecreated' => $multi->timesubmitted, 'timemodified' => $multi->timesubmitted,
            'status' => 'submitted', 'groupid' => 0, 'latest' => 1,
        ]);

        $this->setAdminUser();
        $cm = get_coursemodule_from_instance('assign', $multi->iteminstance);
        $assign = new \assign(\context_module::instance($cm->id), $cm, $course);
        $markera = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $markerb = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $assign->update_marker_allocations((int) $multi->userid, [
            1 => [(int) $markera->id, null],
            2 => [(int) $markerb->id, null],
        ]);
        $grade = $assign->get_user_grade((int) $multi->userid, true);
        $grade->grader = (int) $markera->id;
        $assign->update_mark($grade, 60, ASSIGN_MARKING_WORKFLOW_STATE_READYFORREVIEW);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_pending_submissions::execute_returns(),
            get_pending_submissions::execute((int) $course->id, 0, '', 'longestwait', 0, 25)
        );

        $byid = array_column($result['submissions'], null, 'submissionid');
        $this->assertCount(2, $byid);
        $row = $byid[$multi->id];
        $this->assertSame(2, $row['markers_expected']);
        $this->assertSame(1, $row['markers_completed']);
        $this->assertSame('markers', $row['marking_wait']);
        unset($byid[$multi->id]);
        $other = reset($byid);
        $this->assertSame(0, $other['markers_expected']);
        $this->assertSame(0, $other['markers_completed']);
        $this->assertSame('', $other['marking_wait']);
    }

    /**
     * A student cannot read the pending table for their course.
     *
     * @return void
     */
    public function test_student_is_refused(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        get_pending_submissions::execute((int) $course->id);
    }
}
