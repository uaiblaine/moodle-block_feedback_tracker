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
 * Tests for team_cycles.
 *
 * @package    block_feedback_tracker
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
require_once($CFG->dirroot . '/mod/assign/tests/fixtures/testable_assign.php');

/**
 * Whose work a mark, a release or a gradebook grade is for, when a member has been in two teams.
 *
 * Marks, releases and allocations go through mod_assign's own methods, whose restamping of {assign_grades} is what
 * these rules have to see through. Red handed in three days ago and was marked two days ago; blue had handed in six
 * hours before that mark.
 */
#[CoversClass(team_cycles::class)]
#[CoversClass(submission_ledger::class)]
#[CoversClass(observer::class)]
#[CoversClass(reconcile_ledger::class)]
final class team_cycles_test extends \advanced_testcase {
    /** @var \stdClass The tracked course. */
    private \stdClass $course;

    /** @var \stdClass The team activity. */
    private \stdClass $assign;

    /** @var int[] Group ids by colour. */
    private array $teams = [];

    /** @var int When red was marked. */
    private int $marked;

    /**
     * A tracked course with one team activity and two teams, both of which have handed in.
     *
     * @param array $options Further {assign} settings.
     * @return void
     */
    private function build(array $options = []): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
        $generator->seed_default_platform_calendar();
        $this->course = $generator->create_tracked_course();
        $this->assign = $this->getDataGenerator()->create_module('assign', $options + [
            'course' => $this->course->id,
            'teamsubmission' => 1,
            'preventsubmissionnotingroup' => 1,
        ]);
        $this->marked = time() - 2 * DAYSECS;
        foreach (['red' => 3 * DAYSECS, 'blue' => 2 * DAYSECS + 6 * HOURSECS] as $colour => $ago) {
            $this->teams[$colour] = (int) $this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
            $this->hand_in($colour, time() - $ago);
        }
    }

    /**
     * Record a team's hand-in in core's table.
     *
     * @param string $colour
     * @param int $when
     * @param int $attemptnumber
     * @return void
     */
    private function hand_in(string $colour, int $when, int $attemptnumber = 0): void {
        global $DB;
        $where = ['assignment' => $this->assign->id, 'groupid' => $this->teams[$colour]];
        $DB->set_field('assign_submission', 'latest', 0, $where);
        $DB->insert_record('assign_submission', (object) ($where + [
            'userid' => 0, 'attemptnumber' => $attemptnumber, 'timecreated' => $when, 'timemodified' => $when,
            'status' => submission_status::SUBMITTED, 'latest' => 1,
        ]));
    }

    /**
     * The activity, with its protected operations open.
     *
     * @return \mod_assign_testable_assign
     */
    private function activity(): \mod_assign_testable_assign {
        $cm = get_coursemodule_from_id('assign', $this->assign->cmid, 0, false, MUST_EXIST);
        return new \mod_assign_testable_assign(\context_module::instance($cm->id), $cm, $this->course);
    }

    /**
     * Mark a member's work as the grading form does.
     *
     * @param int $userid
     * @param string $grade
     * @return void
     */
    private function mark(int $userid, string $grade): void {
        $this->activity()->save_grade($userid, (object) ['attemptnumber' => 0, 'grade' => $grade]);
    }

    /**
     * A member of red, marked two days ago.
     *
     * @return int
     */
    private function marked_in_red(): int {
        global $DB;
        $userid = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        groups_add_member($this->teams['red'], $userid);
        $this->mark($userid, '80');
        $DB->set_field('assign_grades', 'timemodified', $this->marked, ['userid' => $userid]);
        $DB->set_field('grade_grades_history', 'timemodified', $this->marked, ['userid' => $userid]);
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid]);
        $this->write('red');
        return $userid;
    }

    /**
     * Move a member from one team to another, in core.
     *
     * @param int $userid
     * @param string $from
     * @param string $to
     * @return void
     */
    private function move(int $userid, string $from, string $to): void {
        groups_remove_member($this->teams[$from], $userid);
        groups_add_member($this->teams[$to], $userid);
    }

    /**
     * Re-read a team's work, as any event about one of its members does.
     *
     * @param string $colour
     * @param int $attemptnumber
     * @return void
     */
    private function write(string $colour, int $attemptnumber = 0): void {
        submission_ledger::upsert_for_team_attempt((int) $this->assign->cmid, $this->teams[$colour], $attemptnumber);
    }

    /**
     * A member's rows: "colour answered-at attempt flags" in cycle order, the flags being c (current) and l (latest).
     *
     * @param int $userid
     * @return array
     */
    private function rows(int $userid): array {
        global $DB;
        $colours = array_flip($this->teams);
        $out = [];
        foreach ($DB->get_records('block_feedback_tracker_sub', ['userid' => $userid], 'attemptnumber, cycle') as $row) {
            $when = $row->timegraded === null ? 'open' : ((int) $row->timegraded === $this->marked ? 'then' : 'now');
            $out[] = $colours[(int) $row->teamgroupid] . ' ' . $when . ' ' . $row->attemptnumber . ' '
                . ((int) $row->iscurrent ? 'c' : '') . ((int) $row->islatest ? 'l' : '');
        }
        return $out;
    }

    /**
     * Run one of the reconciler's sweeps, and count the repairs it asks for before running them.
     *
     * @param string $sweep Method name.
     * @return int
     */
    private function repairs(string $sweep): int {
        global $DB;
        $DB->delete_records('task_adhoc');
        ob_start();
        (new \ReflectionMethod(reconcile_ledger::class, $sweep))
            ->invoke(new reconcile_ledger(), [(int) $this->course->id], 1000, 'test');
        $count = $DB->count_records('task_adhoc');
        $this->runAdhocTasks(backfill_one_submission::class);
        $this->runAdhocTasks(reattribute_users::class);
        ob_end_clean();
        return $count;
    }

    /**
     * Releasing marks in batch and allocating a marker restamp the mark; neither answers the new team. The control is
     * a mark given to it afterwards.
     *
     * @return void
     */
    public function test_a_restamped_mark_is_not_a_new_answer(): void {
        global $DB;
        $this->build(['markingworkflow' => 1, 'markingallocation' => 1]);
        $userid = $this->marked_in_red();
        $this->move($userid, 'red', 'blue');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));

        $marker = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $stamp = fn(): int => (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $userid]);
        $this->activity()->update_marker_allocations($userid, [1 => [(int) $marker->id, null]]);
        $this->assertGreaterThan($this->marked, $stamp(), 'Precondition: core restamped it.');
        $this->write('blue');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));

        $DB->set_field('assign_grades', 'timemodified', $this->marked, ['userid' => $userid]);
        $this->activity()->testable_process_set_batch_marking_workflow_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        $this->assertGreaterThan($this->marked, $stamp(), 'Precondition: core restamped it.');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));
        $this->assertNotNull(
            $DB->get_field('block_feedback_tracker_sub', 'timereleased', ['userid' => $userid]),
            'The release is that mark\'s, for a member with no submission row of their own too.'
        );
        $this->assertSame(0, $this->repairs('sweep_missing_team_rows'));

        // A released mark is locked: the teacher takes the release back, marks and releases again.
        $this->activity()->testable_process_set_batch_marking_workflow_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);
        $this->assertSame(['red then 0 cl'], $this->rows($userid));
        $this->mark($userid, '65');
        $this->activity()->testable_process_set_batch_marking_workflow_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid), 'Control: a mark was given.');
    }

    /**
     * Back in the first team, a mark taken back opens that team's own row, and the next mark answers it once.
     *
     * @return void
     */
    public function test_going_back_and_withdrawing_uses_the_teams_own_row(): void {
        $this->build();
        $userid = $this->marked_in_red();
        $this->move($userid, 'red', 'blue');
        $this->mark($userid, '65');
        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid), 'Precondition.');

        $this->move($userid, 'blue', 'red');
        $this->assertSame(['red then 0 cl', 'blue now 0 l'], $this->rows($userid));
        $this->mark($userid, '-1');
        $this->assertSame(['red open 0 cl', 'blue now 0 l'], $this->rows($userid));
        $this->mark($userid, '70');
        $this->assertSame(['red now 0 cl', 'blue now 0 l'], $this->rows($userid));
    }

    /**
     * Work whose mark was taken back while the member was in the other team waits again when they come back.
     *
     * @return void
     */
    public function test_a_mark_withdrawn_elsewhere_leaves_the_first_team_waiting(): void {
        $this->build();
        $userid = $this->marked_in_red();
        $this->move($userid, 'red', 'blue');
        $this->mark($userid, '-1');
        $this->assertSame(['red then 0 l', 'blue open 0 cl'], $this->rows($userid), 'Precondition.');

        groups_remove_member($this->teams['blue'], $userid);
        $this->assertSame(['red then 0 cl'], $this->rows($userid), 'In no team, the last answer is the live row.');
        groups_add_member($this->teams['red'], $userid);
        $this->assertSame(['red open 0 cl'], $this->rows($userid));
    }

    /**
     * The gradebook sweep asks for no repair the writer refuses: neither over a grade from before the new team's cycle,
     * nor over a row of a team its member has left. The control is a grade given since.
     *
     * @return void
     */
    public function test_the_gradebook_sweep_agrees_with_the_writer(): void {
        global $DB;
        $this->build();
        $userid = $this->marked_in_red();
        $this->move($userid, 'red', 'blue');
        $this->mark($userid, '-1');
        $override = fn(int $when) => $DB->set_field('grade_grades', 'overridden', $when, ['userid' => $userid])
            && $DB->set_field('grade_grades', 'finalgrade', 60, ['userid' => $userid]);
        $override($this->marked + HOURSECS);
        $this->assertSame(0, $this->repairs('sweep_gradebook_closures'));
        $this->assertSame(['red then 0 l', 'blue open 0 cl'], $this->rows($userid));

        $DB->set_field('block_feedback_tracker_sub', 'timecreated', time() - 100, ['userid' => $userid]);
        $override(time() - 50);
        $this->assertSame(1, $this->repairs('sweep_gradebook_closures'), 'Control.');
        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid));

        // Red's row, marked and never released, has not reached the student.
        $DB->delete_records('block_feedback_tracker_sub', ['teamgroupid' => $this->teams['blue']]);
        $DB->set_field('block_feedback_tracker_sub', 'timeclosed', null, ['userid' => $userid]);
        $DB->set_field('block_feedback_tracker_sub', 'iscurrent', 1, ['userid' => $userid]);
        $this->assertSame(0, $this->repairs('sweep_gradebook_closures'));
    }

    /**
     * A member whose new team is on a later attempt has one live row, not one per team.
     *
     * @return void
     */
    public function test_only_the_present_teams_latest_attempt_is_live(): void {
        $this->build();
        $userid = $this->marked_in_red();
        $this->hand_in('blue', time() - DAYSECS, 1);

        $this->move($userid, 'red', 'blue');

        $this->assertSame(['red then 0 c', 'blue open 1 cl'], $this->rows($userid));
        $this->write('blue');
        $this->assertSame(['red then 0 c', 'blue open 1 cl'], $this->rows($userid));
        $this->assertSame(0, $this->repairs('sweep_latest_drift'));

        $this->move($userid, 'blue', 'red');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));
    }

    /**
     * The gradebook keeps one grade for every attempt: the one that answered red answers no attempt of blue's.
     *
     * @return void
     */
    public function test_a_gradebook_grade_does_not_answer_another_attempt_of_the_new_team(): void {
        global $DB;
        $this->build();
        $userid = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        groups_add_member($this->teams['red'], $userid);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id]);
        $DB->insert_record('grade_grades', (object) [
            'itemid' => $item->id, 'userid' => $userid, 'finalgrade' => 60, 'overridden' => $this->marked,
        ]);
        $this->write('red');
        $this->assertSame(['red then 0 cl'], $this->rows($userid), 'Precondition.');
        $this->hand_in('blue', $this->marked - HOURSECS, 1);

        $this->move($userid, 'red', 'blue');

        $this->assertSame(['red then 0 c', 'blue open 1 cl'], $this->rows($userid));
        $this->write('blue', 1);
        $this->assertSame(['red then 0 c', 'blue open 1 cl'], $this->rows($userid));
    }

    /**
     * With the clock stopping at the release, a mark not released yet is still the old team's: it stays there on the
     * move, no sweep asks to move it, and the release closes it.
     *
     * @return void
     */
    public function test_an_unreleased_mark_stays_with_the_old_team(): void {
        set_config('release_stops_clock', 1, 'block_feedback_tracker');
        $this->build(['markingworkflow' => 1]);
        $userid = $this->marked_in_red();
        $this->assertSame(['red open 0 cl'], $this->rows($userid), 'Precondition: marked, not released.');

        $this->move($userid, 'red', 'blue');
        $this->write('blue');
        $this->assertSame(['red open 0 cl'], $this->rows($userid));
        $this->assertSame(0, $this->repairs('sweep_team_drift'));

        $this->activity()->testable_process_set_batch_marking_workflow_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        $this->assertSame(['red now 0 cl'], $this->rows($userid));
    }

    /**
     * A release reaches the mark the student has now, not the one it replaced.
     *
     * @return void
     */
    public function test_a_release_is_recorded_on_the_mark_it_releases(): void {
        global $DB;
        $this->build(['markingworkflow' => 1]);
        $userid = $this->marked_in_red();
        $DB->set_field('assign_submission', 'timemodified', time() - DAYSECS, ['groupid' => $this->teams['blue']]);
        $this->move($userid, 'red', 'blue');
        $this->mark($userid, '65');
        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid), 'Precondition.');

        $this->activity()->testable_process_set_batch_marking_workflow_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);

        $released = $DB->get_records_menu(
            'block_feedback_tracker_sub',
            ['userid' => $userid],
            '',
            'teamgroupid, timereleased'
        );
        $this->assertNull($released[$this->teams['red']]);
        $this->assertNotNull($released[$this->teams['blue']]);
    }

    /**
     * A member who joins a team waits from the hand-in its other members wait from, not from its last save.
     *
     * @return void
     */
    public function test_a_late_member_waits_from_the_teams_hand_in(): void {
        global $DB;
        $this->build();
        $handin = (int) $DB->get_field('assign_submission', 'timemodified', ['groupid' => $this->teams['blue']]);
        $students = [];
        foreach (['mate', 'late'] as $who) {
            $students[$who] = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        }
        groups_add_member($this->teams['blue'], $students['mate']);
        $DB->set_field('assign_submission', 'timemodified', time() - HOURSECS, ['groupid' => $this->teams['blue']]);
        $this->write('blue');

        groups_add_member($this->teams['blue'], $students['late']);

        foreach ($students as $who => $userid) {
            $this->assertSame(
                $handin,
                (int) $DB->get_field('block_feedback_tracker_sub', 'timesubmitted', ['userid' => $userid], MUST_EXIST),
                $who
            );
        }
    }
}
