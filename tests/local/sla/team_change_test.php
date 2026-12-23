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

use block_feedback_tracker\task\reattribute_users;
use block_feedback_tracker\task\reconcile_ledger;
use PHPUnit\Framework\Attributes\CoversClass;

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
}
