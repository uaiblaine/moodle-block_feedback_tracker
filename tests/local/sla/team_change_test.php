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
 * Tests for team activities whose members change team.
 *
 * @package    block_feedback_tracker
 * @category   test
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use block_feedback_tracker\task\backfill_one_submission;
use block_feedback_tracker\task\reattribute_users;
use block_feedback_tracker\task\reconcile_ledger;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * A member who changes team answers for the new team's work, and for no work of the team they left.
 *
 * Every case has two teams of one activity: red has handed in, blue may not have.
 */
#[CoversClass(submission_ledger::class)]
#[CoversClass(observer::class)]
#[CoversClass(reattribute_users::class)]
#[CoversClass(reconcile_ledger::class)]
final class team_change_test extends \advanced_testcase {
    /** @var \stdClass The tracked course. */
    private \stdClass $course;

    /** @var \stdClass The team activity. */
    private \stdClass $assign;

    /** @var int[] Group ids by colour. */
    private array $teams = [];

    /**
     * A tracked course with one team activity, two teams and a red hand-in.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
        $generator->seed_default_platform_calendar();
        $this->course = $generator->create_tracked_course();
        $this->assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'teamsubmission' => 1,
            'preventsubmissionnotingroup' => 1,
        ]);
        foreach (['red', 'blue'] as $colour) {
            $this->teams[$colour] = (int) $this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
        }
        $this->hand_in('red', time() - 3 * DAYSECS);
    }

    /**
     * Record a team's hand-in in core's table.
     *
     * @param string $colour
     * @param int $when
     * @return void
     */
    private function hand_in(string $colour, int $when): void {
        global $DB;
        $DB->insert_record('assign_submission', (object) [
            'assignment' => $this->assign->id, 'userid' => 0, 'groupid' => $this->teams[$colour], 'attemptnumber' => 0,
            'timecreated' => $when, 'timemodified' => $when, 'status' => submission_status::SUBMITTED, 'latest' => 1,
        ]);
    }

    /**
     * Enrol a student, in a team when one is given.
     *
     * @param string|null $colour
     * @return int
     */
    private function student(?string $colour = null): int {
        $id = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        if ($colour !== null) {
            groups_add_member($this->teams[$colour], $id);
        }
        return $id;
    }

    /**
     * The teams a student's rows were handed in with, "open" or "answered" by team id.
     *
     * @param int $userid
     * @return array
     */
    private function rows(int $userid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('block_feedback_tracker_sub', ['userid' => $userid], 'id') as $row) {
            $out[(int) $row->teamgroupid] = $row->timegraded === null ? 'open' : 'answered';
        }
        return $out;
    }

    /**
     * Joining a team that has handed in creates the member's row at once, and theirs alone.
     *
     * @return void
     */
    public function test_a_late_joiner_gets_the_teams_hand_in(): void {
        global $DB;
        $early = $this->student('red');
        $stamp = $DB->get_field('block_feedback_tracker_sub', 'id', ['userid' => $early], MUST_EXIST);
        $DB->set_field('block_feedback_tracker_sub', 'timemodified', 5, ['id' => $stamp]);

        $late = $this->student('red');
        $idle = $this->student('blue');

        $this->assertSame([$this->teams['red'] => 'open'], $this->rows($late));
        $this->assertSame([], $this->rows($idle), 'Blue has handed nothing in.');
        $this->assertSame(5, (int) $DB->get_field('block_feedback_tracker_sub', 'timemodified', ['id' => $stamp], MUST_EXIST));
    }

    /**
     * Leaving a team takes its open work off the member; the team's other member keeps it.
     *
     * @return void
     */
    public function test_moving_between_teams_moves_the_open_work(): void {
        $moving = $this->student('red');
        $staying = $this->student('red');

        groups_remove_member($this->teams['red'], $moving);
        $this->assertSame([], $this->rows($moving));
        groups_add_member($this->teams['blue'], $moving);
        $this->assertSame([], $this->rows($moving));
        $this->assertSame([$this->teams['red'] => 'open'], $this->rows($staying));

        $this->hand_in('blue', time() - DAYSECS);
        groups_remove_member($this->teams['red'], $staying);
        groups_add_member($this->teams['blue'], $staying);
        $this->assertSame([$this->teams['blue'] => 'open'], $this->rows($staying));
    }

    /**
     * Work already answered stays as history, and what the new team handed in before that answer is not measured
     * again.
     *
     * @return void
     */
    public function test_answered_work_stays_with_the_member(): void {
        global $DB;
        $userid = $this->student('red');
        $this->hand_in('blue', time() - 2 * DAYSECS);
        $answered = time() - DAYSECS;
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $this->assign->id, 'userid' => $userid, 'attemptnumber' => 0, 'grader' => 2,
            'timecreated' => $answered, 'timemodified' => $answered, 'grade' => 80.0,
        ]);
        $cmid = (int) $this->assign->cmid;
        submission_ledger::upsert_for_team_attempt($cmid, $this->teams['red'], 0);
        $this->assertSame([$this->teams['red'] => 'answered'], $this->rows($userid));

        groups_remove_member($this->teams['red'], $userid);
        groups_add_member($this->teams['blue'], $userid);

        $this->assertSame([$this->teams['red'] => 'answered'], $this->rows($userid));
    }

    /**
     * A teacher in a team and a student whose enrolment is suspended get no row, as at the hand-in itself.
     *
     * @return void
     */
    public function test_only_participants_who_submit_get_a_row(): void {
        global $DB;
        $teacher = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher')->id;
        $suspended = $this->student();
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $suspended]);
        $active = $this->student();
        foreach ([$teacher, $suspended, $active] as $userid) {
            groups_add_member($this->teams['red'], $userid);
        }

        $this->assertSame([], $this->rows($teacher));
        $this->assertSame([], $this->rows($suspended));
        $this->assertSame([$this->teams['red'] => 'open'], $this->rows($active));
    }

    /**
     * Deleting a team takes its open work off everybody who was in it, whatever group they report under.
     *
     * @return void
     */
    public function test_deleting_a_team_removes_its_open_work(): void {
        global $DB;
        $userid = $this->student('red');
        $DB->set_field('block_feedback_tracker_sub', 'groupid', $this->teams['blue'], ['userid' => $userid]);

        groups_delete_group($this->teams['red']);
        ob_start();
        $this->runAdhocTasks(reattribute_users::class);
        ob_end_clean();

        $this->assertSame([], $this->rows($userid));
    }

    /**
     * A team taken out of the activity's grouping raises no membership event: the reconciler finds its rows, once.
     *
     * @return void
     */
    public function test_the_reconciler_finds_a_team_that_left_the_grouping(): void {
        global $DB;
        $grouping = (int) $this->getDataGenerator()->create_grouping(['courseid' => $this->course->id])->id;
        groups_assign_grouping($grouping, $this->teams['red']);
        groups_assign_grouping($grouping, $this->teams['blue']);
        $DB->set_field('assign', 'teamsubmissiongroupingid', $grouping, ['id' => $this->assign->id]);
        $left = $this->student('red');
        $this->hand_in('blue', time() - DAYSECS);
        $kept = $this->student('blue');

        groups_unassign_grouping($grouping, $this->teams['red']);
        $this->assertSame([$this->teams['red'] => 'open'], $this->rows($left));
        ob_start();
        (new reconcile_ledger())->execute();
        $this->runAdhocTasks(reattribute_users::class);
        $this->assertSame([], $this->rows($left));
        $this->assertSame([$this->teams['blue'] => 'open'], $this->rows($kept));

        (new reconcile_ledger())->execute();
        ob_end_clean();
        $this->assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\\' . reattribute_users::class]));
    }

    /**
     * An answered cycle stays as it was when the open cycle after it leaves with the old team, whatever the new team
     * had handed in before that answer; what it hands in later opens a cycle of its own.
     *
     * @return void
     */
    public function test_a_past_answer_is_not_rewritten_when_the_open_cycle_goes(): void {
        global $DB;
        $userid = $this->student('red');
        $answered = time() - 2 * DAYSECS;
        $this->answer($userid, $answered);
        $DB->set_field('assign_submission', 'timemodified', time() - HOURSECS, ['groupid' => $this->teams['red']]);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['red'], 0);
        // The group a row reports under follows the member, by design; the measurement does not.
        $measured = 'id, cycle, teamgroupid, submissionstatus, timesubmitted, timegraded, timemarked, timeclosed,
            effectivehours, effectiveasof';
        $before = $DB->get_records('block_feedback_tracker_sub', ['userid' => $userid], 'cycle', $measured);
        $this->assertCount(2, $before, 'Precondition: an answered cycle and an open one.');
        $this->hand_in('blue', time() - 4 * DAYSECS);

        groups_remove_member($this->teams['red'], $userid);
        groups_add_member($this->teams['blue'], $userid);

        $this->assertEquals(
            [reset($before)],
            array_values($DB->get_records('block_feedback_tracker_sub', ['userid' => $userid], 'cycle', $measured))
        );

        $DB->set_field('assign_submission', 'timemodified', time() - 60, ['groupid' => $this->teams['blue']]);
        groups_remove_member($this->teams['blue'], $userid);
        groups_add_member($this->teams['blue'], $userid);
        $this->assertSame([$this->teams['red'] => 'answered', $this->teams['blue'] => 'open'], $this->rows($userid));
    }

    /**
     * The reconciler asks for a team's missing rows only when a member may get one: not for a team with no active
     * participant, nor for one whose members all came with another team's answer. It does once the activity marks one
     * of them again, and for a member whose row is missing.
     *
     * @return void
     */
    public function test_the_reconciler_asks_for_no_repair_that_changes_nothing(): void {
        global $DB;
        [$userid, $old] = $this->answered_in_red_now_in_blue();
        $gone = $this->student('blue');
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $gone]);
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $gone]);
        $this->assertSame([], $this->repairs(), 'Red has nobody left, blue only an answered newcomer.');

        $this->answer_again($userid, time() - 60);
        $this->assertSame([], $this->repairs(), 'Core restamps a mark that nobody changes.');

        // Marked again, and what that wrote is lost.
        $this->grade_team_of($userid, '65');
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid, 'teamgroupid' => $this->teams['blue']]);
        $this->assertSame([$this->teams['blue']], $this->repairs());
        $rows = $this->measured($userid);
        $this->assertCount(2, $rows, 'The repair measured it.');
        $this->assertEquals($old, $rows[0]);
        $this->assertSame([], $this->repairs());

        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid, 'teamgroupid' => $this->teams['blue']]);
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid]);
        $this->assertSame([$this->teams['blue']], $this->repairs(), 'Control: a member with no row.');
    }

    /**
     * Run the missing team rows sweep, then the repairs it queued.
     *
     * @return int[] The teams it asked a repair for.
     */
    private function repairs(): array {
        $teams = [];
        $sweep = new \ReflectionMethod(reconcile_ledger::class, 'sweep_missing_team_rows');
        $sweep->invoke(new reconcile_ledger(), [(int) $this->course->id], 1000, 'team');
        foreach (\core\task\manager::get_adhoc_tasks(backfill_one_submission::class) as $task) {
            foreach ($task->get_custom_data()->rows as $row) {
                $teams[] = (int) $row->groupid;
            }
        }
        ob_start();
        $this->runAdhocTasks(backfill_one_submission::class);
        ob_end_clean();
        return $teams;
    }

    /**
     * A team's hand-in from before the retention window is not written for a new member: retention deleted that work.
     *
     * @return void
     */
    public function test_a_hand_in_older_than_the_retention_window_is_not_written_again(): void {
        global $DB;
        set_config('retention_active', 1, 'block_feedback_tracker');
        set_config('retention_days', 60, 'block_feedback_tracker');
        $recent = $this->student('red');
        $this->assertSame([$this->teams['red'] => 'open'], $this->rows($recent), 'Control: inside the window.');

        $DB->set_field('assign_submission', 'timemodified', time() - 61 * DAYSECS, ['groupid' => $this->teams['red']]);
        $this->assertSame([], $this->rows($this->student('red')));

        set_config('retention_active', 0, 'block_feedback_tracker');
        $this->assertSame([$this->teams['red'] => 'open'], $this->rows($this->student('red')), 'Control: no retention.');
    }

    /**
     * Grade the red team's work for one member, as the activity does.
     *
     * @param int $userid
     * @param int $when
     * @return void
     */
    private function answer(int $userid, int $when): void {
        global $DB;
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $this->assign->id, 'userid' => $userid, 'attemptnumber' => 0, 'grader' => 2,
            'timecreated' => $when, 'timemodified' => $when, 'grade' => 80.0,
        ]);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['red'], 0);
    }

    /** @var string The measurement of a row; the group it reports under follows the member, by design. */
    private const MEASURED = 'id, cycle, teamgroupid, submissionstatus, timesubmitted, timegraded, timemarked, timeclosed,
        closedsource, effectivehours, effectiveasof';

    /**
     * A user's rows, oldest first, as they were measured.
     *
     * @param int $userid
     * @return array
     */
    private function measured(int $userid): array {
        global $DB;
        return array_values($DB->get_records('block_feedback_tracker_sub', ['userid' => $userid], 'cycle', self::MEASURED));
    }

    /**
     * A member red's work was answered to two days ago, now in blue, which had handed in before that answer.
     *
     * @return array [userid, the row of red's answer, when blue handed in].
     */
    private function answered_in_red_now_in_blue(): array {
        global $DB;
        $userid = $this->student('red');
        // Marked in the activity, so that the grade history has the mark, two days ago.
        $answered = time() - 2 * DAYSECS;
        $this->grade_team_of($userid, '80');
        $this->answer_again($userid, $answered);
        $DB->set_field('grade_grades_history', 'timemodified', $answered, ['userid' => $userid]);
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid]);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['red'], 0);
        $handin = $answered - 6 * HOURSECS;
        $this->hand_in('blue', $handin);
        groups_remove_member($this->teams['red'], $userid);
        groups_add_member($this->teams['blue'], $userid);
        $rows = $this->measured($userid);
        $this->assertSame($answered, (int) $rows[0]->timegraded);
        $this->assertCount(1, $rows, 'Precondition: the move alone measures nothing of blue\'s.');
        $this->assertSame($this->teams['red'], (int) $rows[0]->teamgroupid);
        return [$userid, $rows[0], $handin];
    }

    /**
     * Grade a member's whole team in the activity, as the grading form does.
     *
     * @param int $userid
     * @param string $grade
     * @return void
     */
    private function grade_team_of(int $userid, string $grade): void {
        $this->setAdminUser();
        $cm = get_coursemodule_from_id('assign', $this->assign->cmid, 0, false, MUST_EXIST);
        $assign = new \assign(\context_module::instance($cm->id), $cm, $this->course);
        $assign->save_grade($userid, (object) ['attemptnumber' => 0, 'grade' => $grade, 'applytoall' => 1]);
    }

    /**
     * Grading the new team leaves the old team's answer as it was recorded, and measures the new team's work for
     * the member from that team's hand-in to its own answer, as for every other member of it.
     *
     * @return void
     */
    public function test_grading_the_new_team_leaves_the_old_answer_alone(): void {
        global $DB;
        $mate = $this->student('blue');
        [$userid, $old, $handin] = $this->answered_in_red_now_in_blue();

        // Another member's save re-reads the whole team: this member's mark is still the one red's work got.
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
        $this->assertEquals([$old], $this->measured($userid));
        $this->assertSame(1, (int) $DB->get_field('block_feedback_tracker_sub', 'iscurrent', ['id' => $old->id], MUST_EXIST));

        $before = time();
        $this->grade_team_of($mate, '65');

        $rows = $this->measured($userid);
        $this->assertCount(2, $rows);
        $this->assertEquals($old, $rows[0]);
        $this->assertSame($this->teams['blue'], (int) $rows[1]->teamgroupid);
        $this->assertSame($handin, (int) $rows[1]->timesubmitted);
        $this->assertGreaterThanOrEqual($before, (int) $rows[1]->timegraded);
        $this->assertSame(
            [0, 1],
            array_map('intval', $DB->get_fieldset_select(
                'block_feedback_tracker_sub',
                'iscurrent',
                'userid = :userid ORDER BY cycle',
                ['userid' => $userid]
            ))
        );
        $mates = $this->measured($mate);
        $this->assertCount(1, $mates, 'Control: a member who was always in blue has one row.');
        $this->assertSame($handin, (int) $mates[0]->timesubmitted);

        // A later correction is still blue's: the first answer stands and nothing else opens.
        $this->grade_team_of($mate, '70');
        $this->assertEquals($old, $this->measured($userid)[0]);
        $this->assertCount(2, $this->measured($userid));
        $this->assertSame((int) $rows[1]->timegraded, (int) $this->measured($userid)[1]->timegraded);
    }

    /**
     * Back in the first team, a correction of its mark measures nothing twice: that work has its answer.
     *
     * @return void
     */
    public function test_going_back_does_not_measure_the_first_team_twice(): void {
        global $DB;
        [$userid] = $this->answered_in_red_now_in_blue();
        $this->grade_team_of($userid, '65');
        // Blue was marked a minute ago, so that the next mark is told from it.
        $minute = time() - 60;
        $this->answer_again($userid, $minute);
        $DB->set_field_select(
            'grade_grades_history',
            'timemodified',
            $minute,
            'userid = :userid AND timemodified > :minute',
            ['userid' => $userid, 'minute' => $minute]
        );
        $blue = ['userid' => $userid, 'teamgroupid' => $this->teams['blue']];
        $DB->set_field('block_feedback_tracker_sub', 'timegraded', $minute, $blue);
        $DB->set_field('block_feedback_tracker_sub', 'timemarked', $minute, $blue);
        $before = $this->measured($userid);
        $this->assertCount(2, $before, 'Precondition.');

        groups_remove_member($this->teams['blue'], $userid);
        groups_add_member($this->teams['red'], $userid);
        $this->grade_team_of($userid, '90');
        $this->assertSame(90.0, (float) $DB->get_field('assign_grades', 'grade', ['userid' => $userid]), 'Precondition.');
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['red'], 0);

        $this->assertEquals($before, $this->measured($userid));
    }

    /**
     * Taking the mark back in the new team leaves the old answer recorded and the new team's work waiting.
     *
     * @return void
     */
    public function test_a_mark_withdrawn_in_the_new_team_leaves_its_work_waiting(): void {
        [$userid, $old, $handin] = $this->answered_in_red_now_in_blue();

        $this->grade_team_of($userid, '-1');

        $rows = $this->measured($userid);
        $this->assertCount(2, $rows);
        $this->assertEquals($old, $rows[0]);
        $this->assertSame($handin, (int) $rows[1]->timesubmitted);
        $this->assertNull($rows[1]->timegraded);

        // A grade typed into the gradebook from then on answers it, as it does for anybody.
        $answered = time() + 60;
        $this->override_grade($userid, $answered);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
        $rows = $this->measured($userid);
        $this->assertSame($answered, (int) $rows[1]->timegraded);
        $this->assertSame(gradebook_response::SOURCE_GRADEBOOK, $rows[1]->closedsource);
        $this->assertEquals($old, $rows[0]);
    }

    /**
     * Core may clear a released mark in bulk ("Update agreed grades"); the student has read it, so nothing opens. The
     * control is the same clearing once the release is taken back.
     *
     * @return void
     */
    public function test_a_released_answer_cleared_by_core_opens_nothing(): void {
        global $DB;
        $DB->set_field('assign', 'markingworkflow', 1, ['id' => $this->assign->id]);
        $userid = $this->student('red');
        $flags = (object) ['assignment' => $this->assign->id, 'userid' => $userid, 'workflowstate' => 'released'];
        $flags->id = $DB->insert_record('assign_user_flags', $flags);
        $this->answer($userid, time() - 2 * DAYSECS);
        $this->hand_in('blue', time() - 2 * DAYSECS - 6 * HOURSECS);
        groups_remove_member($this->teams['red'], $userid);
        groups_add_member($this->teams['blue'], $userid);
        $old = $this->measured($userid);
        $this->assertCount(1, $old);
        $this->assertNotNull($old[0]->timeclosed, 'Precondition: the answer was released.');

        $DB->set_field('assign_grades', 'grade', null, ['assignment' => $this->assign->id, 'userid' => $userid]);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
        $this->assertEquals($old, $this->measured($userid));

        $DB->set_field('assign_user_flags', 'workflowstate', 'inmarking', ['id' => $flags->id]);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
        $rows = $this->measured($userid);
        $this->assertCount(2, $rows, 'Control: taken back, the new team waits.');
        $this->assertEquals($old[0], $rows[0]);
        $this->assertNull($rows[1]->timegraded);
    }

    /**
     * Put a gradebook grade over the activity's, as the grader report stores one.
     *
     * @param int $userid
     * @param int $when
     * @return int The {grade_grades} id.
     */
    private function override_grade(int $userid, int $when): int {
        global $DB;
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id]);
        $DB->delete_records('grade_grades', ['itemid' => $item->id, 'userid' => $userid]);
        return (int) $DB->insert_record('grade_grades', (object) [
            'itemid' => $item->id, 'userid' => $userid, 'finalgrade' => 60, 'overridden' => $when,
        ]);
    }

    /**
     * A gradebook answer to the old team's work is history too: hiding its grade opens nothing, and the new team's
     * work is measured once the activity marks it.
     *
     * @return void
     */
    public function test_a_gradebook_answer_to_the_old_team_is_not_the_new_teams(): void {
        global $DB;
        $userid = $this->student('red');
        $gradeid = $this->override_grade($userid, time() - 2 * DAYSECS);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['red'], 0);
        $this->hand_in('blue', time() - 2 * DAYSECS - 6 * HOURSECS);
        groups_remove_member($this->teams['red'], $userid);
        groups_add_member($this->teams['blue'], $userid);
        $old = $this->measured($userid);
        $this->assertCount(1, $old);
        $this->assertSame(gradebook_response::SOURCE_GRADEBOOK, $old[0]->closedsource, 'Precondition.');

        $DB->set_field('grade_grades', 'hidden', 1, ['id' => $gradeid]);
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
        $this->assertEquals($old, $this->measured($userid), 'A grade hidden later withdraws no answer.');

        // The activity takes no mark while the override stands.
        $DB->set_field('grade_grades', 'overridden', 0, ['id' => $gradeid]);
        $before = time();
        $this->grade_team_of($userid, '65');

        $rows = $this->measured($userid);
        $this->assertCount(2, $rows);
        $this->assertEquals($old[0], $rows[0]);
        $this->assertGreaterThanOrEqual($before, (int) $rows[1]->timegraded);
        $this->assertSame(gradebook_response::SOURCE_ASSIGN, $rows[1]->closedsource);
    }

    /**
     * A gradebook grade over the old team's mark does not date the new team's answer, when its cycle opens or at a
     * later write: it was given before the member's new work was looked at.
     *
     * @return void
     */
    public function test_an_older_gradebook_grade_does_not_date_the_new_teams_answer(): void {
        global $DB;
        [$userid, $old] = $this->answered_in_red_now_in_blue();
        $this->override_grade($userid, time() - DAYSECS);

        // Saving the activity's form restamps the mark, although the override keeps the value out.
        $this->grade_team_of($userid, '65');
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
        $this->assertEquals([$old], $this->measured($userid), 'No mark was given.');

        // The mark is taken back while the gradebook keeps its grade: blue's work waits, now and at later writes.
        $DB->set_field('assign_grades', 'grade', -1, ['userid' => $userid]);
        foreach ([1, 2] as $write) {
            submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);
            $rows = $this->measured($userid);
            $this->assertCount(2, $rows, "Write $write");
            $this->assertEquals($old, $rows[0]);
            $this->assertNull($rows[1]->timegraded, "Write $write");
        }
    }

    /**
     * Open work that changes team before the reconciler has seen the move is timed from the new team's hand-in.
     *
     * @return void
     */
    public function test_open_work_is_not_timed_from_the_old_teams_hand_in(): void {
        global $DB;
        $userid = $this->student('red');
        $handin = time() - DAYSECS;
        $this->hand_in('blue', $handin);
        // No membership event: the state a change of grouping leaves behind.
        $DB->set_field('groups_members', 'groupid', $this->teams['blue'], ['userid' => $userid]);
        \cache_helper::purge_by_event('changesincourse');
        \cache::make('core', 'user_group_groupings')->purge();
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams['blue'], 0);

        $rows = $this->measured($userid);
        $this->assertCount(1, $rows);
        $this->assertSame($this->teams['blue'], (int) $rows[0]->teamgroupid);
        $this->assertSame($handin, (int) $rows[0]->timesubmitted);
    }

    /**
     * Restamp the member's mark, as a correction does.
     *
     * @param int $userid
     * @param int $when
     * @return void
     */
    private function answer_again(int $userid, int $when): void {
        global $DB;
        $DB->set_field('assign_grades', 'timemodified', $when, ['assignment' => $this->assign->id, 'userid' => $userid]);
    }
}
