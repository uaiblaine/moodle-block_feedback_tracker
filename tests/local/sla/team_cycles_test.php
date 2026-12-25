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
use PHPUnit\Framework\Attributes\DataProvider;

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
     * Set a member's marking workflow state with the batch operation.
     *
     * @param int $userid
     * @param string $state
     * @return void
     */
    private function set_state(int $userid, string $state): void {
        global $DB;
        $this->activity()->testable_process_set_batch_marking_workflow_state($userid, $state);
        $this->assertSame($state, $DB->get_field('assign_user_flags', 'workflowstate', ['userid' => $userid]), 'Precondition.');
    }

    /**
     * Allocate a marker in the quick grading table, which saves the row's mark again as it stands.
     *
     * @param int $userid
     * @return void
     */
    private function allocate(int $userid): void {
        global $DB;
        $marker = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $grade = $DB->get_record('assign_grades', ['userid' => $userid], '*', MUST_EXIST);
        $this->activity()->testable_process_save_quick_grades([
            'sesskey' => sesskey(),
            'grademodified_' . $userid => (int) $grade->timemodified,
            'gradeattempt_' . $userid => 0,
            'quickgrade_' . $userid => format_float($grade->grade, 2),
            'quickgrade_' . $userid . '_allocatedmarker' => (int) $marker->id,
        ]);
        $_POST = [];
        $this->assertSame((int) $marker->id, (int) $DB->get_field('assign_user_flags', 'allocatedmarker', ['userid' => $userid]));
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
     * Releasing marks in batch and allocating a marker in quick grading restamp the mark; neither answers the new
     * team. The control is a mark given to it afterwards.
     *
     * @return void
     */
    public function test_a_restamped_mark_is_not_a_new_answer(): void {
        global $DB;
        $this->build(['markingworkflow' => 1, 'markingallocation' => 1]);
        $userid = $this->marked_in_red();
        $this->move($userid, 'red', 'blue');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));

        $stamp = fn(): int => (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $userid]);
        $this->allocate($userid);
        $this->assertGreaterThan($this->marked, $stamp(), 'Precondition: core restamped it.');
        $this->write('blue');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));

        $DB->set_field('assign_grades', 'timemodified', $this->marked, ['userid' => $userid]);
        $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        $this->assertGreaterThan($this->marked, $stamp(), 'Precondition: core restamped it.');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));
        $this->assertNotNull(
            $DB->get_field('block_feedback_tracker_sub', 'timereleased', ['userid' => $userid]),
            'The release is that mark\'s, for a member with no submission row of their own too.'
        );
        $this->assertSame(0, $this->repairs('sweep_missing_team_rows'));

        // The teacher takes the release back, marks and releases again.
        $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_INMARKING);
        $this->assertSame(['red then 0 cl'], $this->rows($userid));
        $this->mark($userid, '65');
        $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid), 'Control: a mark was given.');
    }

    /**
     * Under marking workflow the grade history tells a mark given by another teacher from the old one although the value
     * is the same, and that mark answers the new team. Here the ledger hears of it from no event.
     *
     * @return void
     */
    public function test_the_same_mark_from_another_teacher_answers_the_new_team(): void {
        global $DB;
        $this->build(['markingworkflow' => 1]);
        $userid = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        groups_add_member($this->teams['red'], $userid);
        $this->mark($userid, '80');
        $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        foreach (['assign_grades', 'grade_grades', 'grade_grades_history'] as $table) {
            $DB->set_field($table, 'timemodified', $this->marked, ['userid' => $userid]);
        }
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid]);
        $this->write('red');
        $this->move($userid, 'red', 'blue');
        $this->assertSame(['red then 0 cl'], $this->rows($userid), 'Precondition.');

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $sink = $this->redirectEvents();
        $this->mark($userid, '80');
        $sink->close();
        $this->write('blue');

        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid));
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

        $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
        $this->assertSame(['red now 0 cl'], $this->rows($userid));
    }

    /**
     * A release of the old mark answers what the new team handed in after that mark, as it does in the assignment. A
     * marker allocation, which the assignment takes for an answer too, does not.
     *
     * @return void
     */
    public function test_a_release_answers_a_later_hand_in_and_an_allocation_does_not(): void {
        global $DB;
        foreach (['release' => 'blue now 0 cl', 'allocation' => 'blue open 0 cl'] as $act => $blue) {
            $this->build(['markingworkflow' => 1, 'markingallocation' => 1]);
            $userid = $this->marked_in_red();
            $handin = time() - DAYSECS;
            $DB->set_field('assign_submission', 'timemodified', $handin, ['groupid' => $this->teams['blue']]);
            $this->move($userid, 'red', 'blue');
            $this->assertSame(['red then 0 l', 'blue open 0 cl'], $this->rows($userid), $act);

            if ($act === 'release') {
                $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);
            } else {
                $this->allocate($userid);
                $this->write('blue');
            }

            $this->assertSame(['red then 0 l', $blue], $this->rows($userid), $act);
            $this->assertGreaterThan(
                $handin,
                (int) $DB->get_field('assign_grades', 'timemodified', ['userid' => $userid]),
                'The date moved, which is all core counts by.'
            );
            $this->assertSame(0, $this->repairs('sweep_grade_divergence'), $act);
        }
    }

    /**
     * A release is recorded on every marked row of the student, the old team's too: with the clock stopping at the
     * release it is what closes that row.
     *
     * @return void
     */
    public function test_a_release_closes_the_old_teams_mark_too(): void {
        global $DB;
        set_config('release_stops_clock', 1, 'block_feedback_tracker');
        $this->build(['markingworkflow' => 1]);
        $userid = $this->marked_in_red();
        $DB->set_field('assign_submission', 'timemodified', time() - DAYSECS, ['groupid' => $this->teams['blue']]);
        $this->move($userid, 'red', 'blue');
        $this->assertSame(['red open 0 l', 'blue open 0 cl'], $this->rows($userid), 'Precondition.');

        $this->set_state($userid, ASSIGN_MARKING_WORKFLOW_STATE_RELEASED);

        $this->assertSame(['red now 0 l', 'blue now 0 cl'], $this->rows($userid));
        $this->assertSame(0, $DB->count_records('block_feedback_tracker_sub', ['userid' => $userid, 'timereleased' => null]));
    }

    /**
     * What the grade history holds besides a grader's marks: a student's own hand-in, an override added and removed,
     * a new maximum.
     *
     * @return array
     */
    public static function history_that_is_no_mark(): array {
        return [
            'nothing' => ['none'],
            'the student hands in again' => ['handin'],
            'a gradebook override comes and goes' => ['override'],
            'the maximum changes, the mark does not' => ['maximum'],
            'the maximum changes and the mark is rescaled' => ['rescaled'],
        ];
    }

    /**
     * Saving the mark red got once more in blue gives no new mark, whatever else the grade history recorded in between.
     * The control is another mark.
     *
     * @param string $between
     * @return void
     */
    #[DataProvider('history_that_is_no_mark')]
    public function test_only_a_graders_new_mark_opens_a_cycle(string $between): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->build();
        $userid = $this->marked_in_red();
        $same = '80';
        $last = (int) $DB->get_field_sql('SELECT MAX(id) FROM {grade_grades_history}');
        if ($between === 'handin') {
            $this->setUser($userid);
            $submission = $DB->get_record('assign_submission', ['groupid' => $this->teams['red'], 'userid' => 0]);
            $this->activity()->testable_update_submission($submission, $userid, true, true);
            $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid, 'cycle' => 1]);
        } else if ($between === 'override') {
            $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
            $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id]);
            $item->update_final_grade($userid, 90, 'gradebook');
            \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid])->set_overridden(false);
        } else if ($between !== 'none') {
            $DB->set_field('assign', 'grade', 200, ['id' => $this->assign->id]);
            $this->activity()->update_gradebook(false, $this->assign->cmid);
            $same = $between === 'rescaled' ? '160' : '80';
        }
        $this->setAdminUser();
        $DB->set_field_select('grade_grades_history', 'timemodified', $this->marked + HOURSECS, 'id > ?', [$last]);
        $this->move($userid, 'red', 'blue');

        $this->mark($userid, $same);
        $recorded = match ($between) {
            'none' => 'id <= ?',
            'handin' => 'id > ? AND usermodified = userid',
            'override' => "id > ? AND source = 'gradebook'",
            default => "id > ? AND source = 'mod/assign' AND rawgrademax = 200",
        };
        $this->assertTrue($DB->record_exists_select('grade_grades_history', $recorded, [$last]), 'Precondition.');
        $this->assertSame(['red then 0 cl'], $this->rows($userid));

        $this->mark($userid, '65');
        $this->assertSame(['red then 0 l', 'blue now 0 cl'], $this->rows($userid), 'Control: another mark.');
    }

    /**
     * A row the writer leaves alone is asked for by no sweep, pass after pass: red was answered in the gradebook, the
     * activity's mark is blue's, and the member is back in red.
     *
     * @return void
     */
    public function test_no_sweep_asks_for_a_row_the_writer_leaves(): void {
        global $DB;
        $this->build();
        $userid = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        groups_add_member($this->teams['red'], $userid);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id]);
        $grade = $DB->insert_record('grade_grades', (object) [
            'itemid' => $item->id, 'userid' => $userid, 'finalgrade' => 60, 'overridden' => $this->marked,
        ]);
        $this->write('red');
        $this->move($userid, 'red', 'blue');
        $DB->set_field('grade_grades', 'overridden', 0, ['id' => $grade]);
        $this->mark($userid, '65');
        $this->move($userid, 'blue', 'red');
        $this->assertSame(['red then 0 cl', 'blue now 0 l'], $this->rows($userid), 'Precondition.');
        $this->assertSame(0, $this->repairs('sweep_grade_divergence'));

        // The status of a row that stays is not the writer's to change; its latest flag is.
        $DB->set_field('assign_submission', 'status', submission_status::DRAFT, ['groupid' => $this->teams['red']]);
        $this->assertSame(0, $this->repairs('sweep_latest_drift'));
        $DB->set_field('block_feedback_tracker_sub', 'islatest', 0, ['userid' => $userid]);
        $this->assertSame(1, $this->repairs('sweep_latest_drift'), 'Control.');
        $this->assertSame(0, $this->repairs('sweep_latest_drift'), 'One repair is enough.');

        $this->mark($userid, '-1');
        $DB->set_field('block_feedback_tracker_sub', 'timegraded', $this->marked, ['teamgroupid' => $this->teams['red']]);
        $DB->set_field('block_feedback_tracker_sub', 'timemarked', $this->marked, ['teamgroupid' => $this->teams['red']]);
        $this->assertSame(1, $this->repairs('sweep_grade_divergence'), 'Control: a mark taken back is asked for.');
    }

    /**
     * Work an administrator dismissed stays dismissed when its student comes back from another team.
     *
     * @return void
     */
    public function test_a_dismissed_row_stays_dismissed_after_another_teams_answer(): void {
        global $DB;
        $this->build();
        $userid = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        groups_add_member($this->teams['red'], $userid);
        $dismissed = $this->marked - 12 * HOURSECS;
        $DB->set_field('block_feedback_tracker_sub', 'timedismissed', $dismissed, ['userid' => $userid]);
        $DB->set_field('block_feedback_tracker_sub', 'iscurrent', 0, ['userid' => $userid]);
        $this->move($userid, 'red', 'blue');
        $this->mark($userid, '65');

        $this->move($userid, 'blue', 'red');
        $this->write('red');
        $this->assertSame(['red open 0 l', 'blue now 0 cl'], $this->rows($userid));

        $DB->set_field('assign_submission', 'timemodified', time() + 60, ['groupid' => $this->teams['red']]);
        $this->write('red');
        $this->assertSame(['red open 0 l', 'blue now 0 l', 'red open 0 cl'], $this->rows($userid), 'Control: handed in later.');
    }

    /**
     * What a team handed in again while the member was away is not answered by its earlier answer: a new mark given
     * after they come back measures it, and the mark they got elsewhere does not.
     *
     * @return void
     */
    public function test_a_hand_in_while_away_is_measured_once_it_is_marked(): void {
        global $DB;
        $this->build();
        $userid = $this->marked_in_red();
        $this->move($userid, 'red', 'blue');
        $this->mark($userid, '65');
        // Blue was marked an hour ago, and red had handed in again an hour before that.
        $blue = time() - HOURSECS;
        $DB->set_field('assign_grades', 'timemodified', $blue, ['userid' => $userid]);
        $DB->set_field_select('grade_grades_history', 'timemodified', $blue, 'timemodified > ?', [$blue]);
        foreach (['timegraded', 'timemarked'] as $field) {
            $DB->set_field('block_feedback_tracker_sub', $field, $blue, ['teamgroupid' => $this->teams['blue']]);
        }
        $again = $blue - HOURSECS;
        $DB->set_field('assign_submission', 'timemodified', $again, ['groupid' => $this->teams['red']]);

        $this->move($userid, 'blue', 'red');
        $this->assertSame(['red then 0 cl', 'blue now 0 l'], $this->rows($userid), 'Core counts it as graded.');

        $this->mark($userid, '90');
        $this->assertSame(['red then 0 l', 'blue now 0 l', 'red now 0 cl'], $this->rows($userid));
        $this->assertSame(
            $again,
            (int) $DB->get_field('block_feedback_tracker_sub', 'timesubmitted', ['userid' => $userid, 'cycle' => 2])
        );
    }

    /**
     * The same mark saved again measures no hand-in made while the member was away, where the other team was answered
     * in the gradebook only: the activity's one mark is this team's own, and the history says it is not new.
     *
     * @return void
     */
    public function test_the_same_mark_again_measures_no_hand_in_while_away(): void {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->build();
        $userid = $this->marked_in_red();
        $DB->set_field('assign_submission', 'timemodified', $this->marked + 60, ['groupid' => $this->teams['blue']]);
        $this->move($userid, 'red', 'blue');
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id,
            'itemnumber' => 0]);
        $item->update_final_grade($userid, 90, 'gradebook');
        $at = $this->marked + 600;
        $DB->set_field('grade_grades', 'overridden', $at, ['userid' => $userid, 'itemid' => $item->id]);
        $DB->set_field_select('grade_grades_history', 'timemodified', $at, 'timemodified > ?', [$at]);
        $DB->delete_records('block_feedback_tracker_sub', ['userid' => $userid, 'teamgroupid' => $this->teams['blue']]);
        $this->write('blue');
        $DB->set_field('assign_submission', 'timemodified', $this->marked + 300, ['groupid' => $this->teams['red']]);
        $this->move($userid, 'blue', 'red');
        $before = $this->rows($userid);
        $this->assertCount(2, $before);

        \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid])->set_overridden(false);
        $this->mark($userid, '80');
        $this->assertCount(2, $this->rows($userid), 'Nobody gave a new mark.');

        // The control: another mark does.
        $this->mark($userid, '95');
        $this->assertCount(3, $this->rows($userid));
    }

    /**
     * The sweep for missing team rows stops inside a window when its time is spent, after one team at least, and the
     * next pass goes on with the team it had not asked about.
     *
     * @return void
     */
    public function test_the_missing_rows_sweep_stops_inside_a_window(): void {
        global $DB;
        $this->build();
        foreach ($this->teams as $team) {
            groups_add_member($team, (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id);
        }
        $DB->delete_records('block_feedback_tracker_sub');
        $asked = function (int $deadline) use ($DB): array {
            $DB->delete_records('task_adhoc');
            $task = new reconcile_ledger();
            (new \ReflectionProperty($task, 'sweepdeadline'))->setValue($task, $deadline);
            (new \ReflectionMethod($task, 'sweep_missing_team_rows'))->invoke($task, [(int) $this->course->id], 1000, 'team');
            $teams = [];
            foreach (\core\task\manager::get_adhoc_tasks(backfill_one_submission::class) as $repair) {
                $teams = array_merge($teams, array_column($repair->get_custom_data()->rows, 'groupid'));
            }
            return $teams;
        };
        $this->assertSame([$this->teams['red']], $asked(time() - 1));
        $this->assertSame([$this->teams['blue']], $asked(time() - 1));
        $this->assertSame(array_values($this->teams), $asked(time() + 60), 'Control: with time, one pass asks for both.');
    }

    /**
     * A team's members are read for that team, and are exactly the members core would find: one who is in a second team
     * hands in with neither.
     *
     * @return void
     */
    public function test_a_teams_members_are_read_for_that_team_alone(): void {
        global $DB;
        $this->build(['preventsubmissionnotingroup' => 0]);
        $students = [];
        foreach (['red', 'blue', 'both', 'none'] as $who) {
            $students[$who] = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
            foreach ($who === 'both' ? ['red', 'blue'] : array_intersect(['red', 'blue'], [$who]) as $colour) {
                groups_add_member($this->teams[$colour], $students[$who]);
            }
        }
        $assign = $DB->get_record('assign', ['id' => $this->assign->id]);
        $members = new \ReflectionMethod(submission_ledger::class, 'team_member_ids');
        $read = fn(int $team): array => $members->invoke(null, $assign, (int) $this->course->id, $team);
        $this->assertSame([$students['red']], $read($this->teams['red']));
        $this->assertSame([$students['blue']], $read($this->teams['blue']));
        $this->assertEqualsCanonicalizing([$students['both'], $students['none']], $read(0));

        $source = file_get_contents((new \ReflectionClass(submission_ledger::class))->getFileName());
        $this->assertMatchesRegularExpression(
            '/if \(!in_array\(0, \$groupids, true\)\) \{[^}]*IN \(SELECT tm\.userid FROM/',
            $source,
            'Narrowed in the query.'
        );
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
