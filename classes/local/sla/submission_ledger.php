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
 * Submission ledger writer.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use block_feedback_tracker\local\calendar\academic_time;
use block_feedback_tracker\local\calendar\calendar;
use block_feedback_tracker\local\calendar\day_counter;

/**
 * Idempotent upserts into {block_feedback_tracker_sub}, one row per
 * (cmid, userid, attemptnumber, cycle). Reads the live {assign_submission} /
 * {assign_grades} / {assign_overrides} / {assign_user_flags} / gradebook
 * state, invokes the academic-time engine to compute effective hours, and
 * enqueues the (courseid, groupid) tuple for rollup recompute.
 *
 * The per-user upsert runs a bounded number of queries beyond the engine
 * call, so it is suitable to run inline from event observers; the team,
 * re-resolve and delete paths scale with the members or rows they touch.
 */
class submission_ledger {
    /**
     * Whether this core version keeps allocations in their own table (5.2+)
     * rather than in an {assign_user_flags} column. Memoised per request.
     *
     * @var bool|null
     */
    private static ?bool $hasallocationtable = null;

    /** Allocation instant captured from a marker_updated event: exact. */
    public const ALLOC_SOURCE_OBSERVED = 'observed';

    /**
     * Allocation first seen by a reconciliation sweep, because core fired no
     * event for it. The stamp is the moment of discovery, later than the real
     * allocation, so the queue time is over-estimated and the marker
     * turnaround under-estimated; kept separable from observed stamps so a
     * median is never built from a mix without saying so.
     */
    public const ALLOC_SOURCE_RECONCILED = 'reconciled';

    /**
     * The allocation landed at or after the grading, so the marker's own
     * turnaround cannot be measured ({@see self::allocation_measures()}).
     */
    public const ALLOC_SOURCE_LATE = 'late';

    /**
     * @var array<int, string> The marking-workflow state that left a row's marking open in this process, by row id. Core
     *      saves the grade in the same request as the state, and that save is no answer.
     */
    private static array $leftopen = [];

    /** @var array<int, bool> The rows answered in this process by a save of the mark they had already, by row id. */
    private static array $stoodby = [];

    /** @var int Most members whose ids go into a statement as a list, instead of the query that found them. */
    private const LISTED_MEMBERS = 1000;

    /** The ledger columns {@see self::measure_again()} reads. */
    public const MEASURED_FIELDS = 'id, courseid, groupid, timesubmitted, timegraded, timemarked,
        timeallocated, timeallocmarker, allocattrib';

    /**
     * Responsible marker under the manual method: the teacher who saved the
     * final grade (`{assign_grades}.grader` read when the cycle first got it).
     */
    public const ATTRIB_CONFIRMER = 'confirmer';

    /**
     * Responsible marker under the maximum method: the marker of the highest
     * completed mark among the active slots, a tie going to the lower position.
     */
    public const ATTRIB_MAXMARK = 'maxmark';

    /** Responsible marker by position: the marker in position 1 (average, first). */
    public const ATTRIB_POSITION = 'position';

    /**
     * The method's own rule named nobody (a manual grade saved with no grader,
     * a maximum with no completed mark), so position 1 was taken instead.
     */
    public const ATTRIB_FALLBACK = 'fallback';

    /**
     * Upsert one ledger row for (cmid, userid, attemptnumber), in its current
     * measurement cycle.
     *
     * Reads the current submission + grade + overrides + extension from the
     * assign tables, computes raw/effective hours, classifies the bucket, and
     * enqueues the (course, group) tuple. Returns the ledger row id, or null if
     * the inputs are not resolvable (cm missing, not an assign, no submission
     * row) or the submitter is excluded.
     *
     * A *cycle* is one measurement of teacher response. Work resubmitted after
     * it already carried a mark opens a new cycle rather than rewriting the
     * closed one, so a completed response time is never destroyed and the
     * re-look gets its own clock.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $attemptnumber
     * @param int|null $releasedat Observed marking-workflow release instant,
     *                             supplied by the workflow_state_updated
     *                             observer; mod_assign persists none.
     * @param int|null $savedat When core has just reported that somebody saved this student's grade: the mark then
     *                          answers the hand-in, at that instant, though its value is the earlier one.
     * @param int|null $movedonat When core has just reported that somebody moved the work past its marking: whatever mark
     *                            it has then answers, one core calculated from earlier marks included.
     * @return int|null
     */
    public static function upsert_for_cm_user_attempt(
        int $cmid,
        int $userid,
        int $attemptnumber,
        ?int $releasedat = null,
        ?int $savedat = null,
        ?int $movedonat = null
    ): ?int {
        global $DB;

        /* userid 0 is not a user: it is mod_assign's team-submission container
         * row (one per group, userid 0, groupid G). Stored, it would be a
         * pending item the rollup counts (it does not join {user}) but every
         * list hides. should_skip_submitter() cannot catch it: has_capability()
         * treats userid 0 as a real, capability-less user. */
        if ($userid <= 0) {
            return null;
        }

        $cm = self::resolve_assign_cm($cmid);
        if (!$cm) {
            return null;
        }

        $assign = $DB->get_record('assign', ['id' => $cm->instance]);
        if (!$assign) {
            return null;
        }

        /* A team assignment stores the work once per group, so the per-user
         * row (when one exists at all) carries no timing of its own. Route to
         * the fan-out, which reads the group row for timing and each member's
         * own grade row. */
        if (!empty($assign->teamsubmission)) {
            $group = self::team_group_for_user($assign, (int) $cm->course, $userid);
            if ($group === null) {
                return null;
            }
            $ids = self::upsert_for_team_attempt($cmid, $group, $attemptnumber, $releasedat, $userid, $savedat, $movedonat);
            return $ids[$userid] ?? null;
        }

        // Filter out submissions from users who actually hold grading
        // capability in this course (role-switched teachers, dual-role
        // staff, content-QA admins, etc.). Their submissions are almost
        // always internal testing rather than real student work.
        if (self::should_skip_submitter((int) $cm->course, $userid)) {
            return null;
        }

        $submission = $DB->get_record('assign_submission', [
            'assignment' => $assign->id,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
        ]);
        if (!$submission) {
            return null;
        }

        $grade = $DB->get_record('assign_grades', [
            'assignment' => $assign->id,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
        ]);

        return self::build_and_store(
            $cm,
            $assign,
            $userid,
            $attemptnumber,
            isset($submission->status) ? (string) $submission->status : submission_status::NEW,
            (int) $submission->timemodified,
            (int) ($submission->latest ?? 1),
            0,
            $grade ?: null,
            $releasedat,
            $savedat,
            $movedonat
        );
    }

    /**
     * Upsert one ledger row per member of a team submission.
     *
     * mod_assign stores a team's work in a single {assign_submission} row with
     * userid 0 and groupid G, and grades it per member. Timing and status
     * therefore come from the group row while the mark comes from each
     * member's own {assign_grades} row — which is why the per-user entry point
     * cannot serve teams: with `requireallteammemberssubmit` on, a member who
     * did not personally save has no submission row at all, so a per-user
     * lookup finds nothing and the member silently drops out of the SLA.
     *
     * @param int $cmid
     * @param int $groupid The team's group id; 0 is mod_assign's default group
     *                     (everyone not in exactly one group of the grouping).
     * @param int $attemptnumber
     * @param int|null $releasedat Observed marking-workflow release instant.
     * @param int $stoodfor The member the next two are about, 0 for none. Each member has a grade of their own.
     * @param int|null $savedat When that member's grade was saved ({@see self::upsert_for_cm_user_attempt()}).
     * @param int|null $movedonat When that member's work was moved past its marking.
     * @return array Ledger row ids keyed by userid.
     */
    public static function upsert_for_team_attempt(
        int $cmid,
        int $groupid,
        int $attemptnumber,
        ?int $releasedat = null,
        int $stoodfor = 0,
        ?int $savedat = null,
        ?int $movedonat = null
    ): array {
        global $DB;

        $cm = self::resolve_assign_cm($cmid);
        if (!$cm) {
            return [];
        }
        $assign = $DB->get_record('assign', ['id' => $cm->instance]);
        if (!$assign || empty($assign->teamsubmission)) {
            return [];
        }

        $submission = $DB->get_record('assign_submission', [
            'assignment' => $assign->id,
            'groupid' => $groupid,
            'userid' => 0,
            'attemptnumber' => $attemptnumber,
        ]);
        if (!$submission) {
            return [];
        }

        $status = isset($submission->status) ? (string) $submission->status : submission_status::NEW;
        $livesubmitted = (int) $submission->timemodified;
        $latest = (int) ($submission->latest ?? 1);

        $out = [];
        foreach (self::team_member_ids($assign, (int) $cm->course, $groupid) as $memberid) {
            if (self::should_skip_submitter((int) $cm->course, $memberid)) {
                continue;
            }
            $grade = $DB->get_record('assign_grades', [
                'assignment' => $assign->id,
                'userid' => $memberid,
                'attemptnumber' => $attemptnumber,
            ]);
            $subid = self::build_and_store(
                $cm,
                $assign,
                $memberid,
                $attemptnumber,
                $status,
                $livesubmitted,
                $latest,
                $groupid,
                $grade ?: null,
                $releasedat,
                $memberid === $stoodfor ? $savedat : null,
                $memberid === $stoodfor ? $movedonat : null
            );
            if ($subid !== null) {
                $out[$memberid] = $subid;
            }
        }
        return $out;
    }

    /**
     * Build and store one ledger row for a resolved (cm, user, attempt).
     *
     * The single implementation of the cycle model, shared by the individual
     * and team entry points so there is exactly one predicate in the codebase.
     * Callers supply the authoritative submission facts because they differ:
     * an individual reads them from that user's own row, a team member from
     * the shared group row.
     *
     * @param \stdClass $cm Resolved course-module (id, course, instance).
     * @param \stdClass $assign The {assign} row.
     * @param int $userid
     * @param int $attemptnumber
     * @param string $status Submission status governing this row.
     * @param int $livesubmitted Current hand-in time from the authoritative row.
     * @param int $latest assign_submission.latest of the authoritative row.
     * @param int $teamgroupid Group the row was fanned out from; 0 for individuals.
     * @param \stdClass|null $grade The member's {assign_grades} row, or null.
     * @param int|null $releasedat Observed marking-workflow release instant.
     * @param int|null $savedat When core has just reported the grade saved, or null.
     * @param int|null $movedonat When core has just reported the work moved past its marking, or null.
     * @param bool $retrying True on the single re-entry after a concurrent
     *                       writer won the insert race; bounds the recursion.
     * @return int|null Ledger row id.
     */
    private static function build_and_store(
        \stdClass $cm,
        \stdClass $assign,
        int $userid,
        int $attemptnumber,
        string $status,
        int $livesubmitted,
        int $latest,
        int $teamgroupid,
        ?\stdClass $grade,
        ?int $releasedat,
        ?int $savedat = null,
        ?int $movedonat = null,
        bool $retrying = false
    ): ?int {
        global $DB;

        $cmid = (int) $cm->id;
        $groupid = group_resolver::resolve_group_for_user((int) $cm->course, $userid);

        $flags = null;
        if (!empty($assign->markingworkflow)) {
            $flags = $DB->get_record('assign_user_flags', [
                'assignment' => $assign->id,
                'userid' => $userid,
            ]) ?: null;
        }

        $isgradable = self::is_activity_gradable($assign);

        /* Resolve the cycle this write concerns. For a student who never
         * changed team it is the highest one; lower ones are closed history. */
        $rows = $DB->get_records(
            'block_feedback_tracker_sub',
            ['cmid' => $cmid, 'userid' => $userid, 'attemptnumber' => $attemptnumber],
            'cycle DESC',
            'id, cycle, submissionstatus, timesubmitted, timegraded, timemarked, markvalue, markmax, gradestate, timereleased,
             timeclosed, closedsource, timedismissed, timeallocated, timeallocmarker,
             allocmarkerid, allocattrib, timeopens, timecloses, timecutoff, hasrule, teamgroupid, timecreated'
        );
        $inteams = !empty($assign->teamsubmission);
        $decision = team_cycles::decide($rows, $teamgroupid, $livesubmitted, $assign, $grade, $flags);

        /* Nothing to write: a dismissed cycle ({@see legacy_dismissal}) stays
         * out of every population, and another team's answer stays as it was
         * recorded. Only the attempt and the live row are kept in step. */
        if ($decision['action'] === team_cycles::LEAVE) {
            self::set_islatest($cmid, $userid, $attemptnumber, $latest, $inteams);
            if ($decision['current']) {
                self::set_current($cmid, $userid, $attemptnumber, (int) $decision['row']->cycle);
            }
            return (int) $decision['row']->id;
        }

        $existing = $decision['action'] === team_cycles::WRITE ? $decision['row'] : null;
        $newcycle = $existing === null && $rows;
        $nextcycle = $rows ? (int) reset($rows)->cycle + 1 : 0;
        $cycle = $nextcycle;
        $timesubmitted = $livesubmitted;
        $storedclosed = null;
        $storedreleased = null;
        $storedstudentclosed = null;
        $storedsource = null;

        if ($existing === null && $inteams && $status === submission_status::SUBMITTED) {
            $timesubmitted = self::team_hand_in(
                $cmid,
                $userid,
                $teamgroupid,
                $attemptnumber,
                $livesubmitted,
                $decision['answered']
            );
        }
        if ($decision['given'] !== null) {
            // Core may have restamped the mark since it was given.
            $grade = clone $grade;
            $grade->timemodified = $decision['given'];
        }

        if ($existing !== null) {
            $cycle = (int) $existing->cycle;
            $sameteam = !$inteams || (int) $existing->teamgroupid === $teamgroupid;
            $prevsubmitted = (int) $existing->timesubmitted;
            $prevmarked = $existing->timemarked !== null ? (int) $existing->timemarked : 0;
            /* A gradebook closure never touched {assign_grades}, so it leaves
             * timemarked null; use its timeclosed instead. Otherwise work
             * resubmitted after a gradebook grade would be absorbed into the
             * closed cycle and never measured, and no reconciler sweep would
             * notice. */
            if (
                $prevmarked === 0
                && (string) ($existing->closedsource ?? '') === gradebook_response::SOURCE_GRADEBOOK
            ) {
                $prevmarked = $existing->timeclosed !== null ? (int) $existing->timeclosed : 0;
            }

            if ($prevmarked > 0 && $prevmarked >= $prevsubmitted && $livesubmitted > $prevmarked) {
                /* The student changed the work after this cycle was marked (core's
                 * grading table shows "Graded - resubmitted" and re-flags it as
                 * needing grading): open a new cycle rather than rewrite the
                 * closed one. Keyed on timemarked, not timegraded, so a
                 * marking-workflow row marked but never released is detected
                 * too. */
                $cycle = $nextcycle;
                $existing = null;
                $newcycle = true;
                $timesubmitted = $livesubmitted;
            } else {
                $storedclosed = $existing->timegraded !== null ? (int) $existing->timegraded : null;
                $storedreleased = $existing->timereleased !== null ? (int) $existing->timereleased : null;
                $storedstudentclosed = $existing->timeclosed !== null ? (int) $existing->timeclosed : null;
                $storedsource = $existing->closedsource !== null ? (string) $existing->closedsource : null;
                if (
                    $sameteam
                    && $prevsubmitted > 0
                    && (string) $existing->submissionstatus === submission_status::SUBMITTED
                    && $status === submission_status::SUBMITTED
                ) {
                    /* The clock starts at hand-in; later edits inside the same
                     * open cycle must not move it. A draft that becomes
                     * submitted does move it, because the work only arrives on
                     * submit, and so does open work that is another team's now. */
                    $timesubmitted = min($prevsubmitted, $livesubmitted);
                }
            }
        }

        /* An agreed grade core calculated from the marks of an earlier hand-in is
         * no mark for this one, whatever its value and its date. */
        $calculated = ($existing === null || $existing->timemarked === null)
            && self::is_agreed_from_old_marks($assign, $grade, $timesubmitted);
        if ($calculated) {
            $grade = clone $grade;
            $grade->timemodified = $timesubmitted;
        } else if ($existing !== null && $grade !== null && grading_state::is_answered_by_its_state($assign, $grade, $existing)) {
            $grade = clone $grade;
            $grade->timemodified = (int) $existing->timemarked;
        }

        // The mark this hand-in found. What the grade history says was given has nothing left to compare.
        $earlier = $decision['given'] === null ? self::earlier_mark($rows, $existing) : null;
        $workflowstate = grading_state::workflow_state($assign, $flags);
        if (
            $existing !== null
            && $workflowstate !== null
            && grading_state::leaves_marking_open($existing->gradestate, $workflowstate)
        ) {
            self::$leftopen[(int) $existing->id] = $workflowstate;
        }
        $state = grading_state::resolve($assign, $grade, $flags, $timesubmitted, $isgradable, $earlier);

        /* No new mark, but somebody stands by the one there is: it answers now.
         * The date of the grade row does not say when, because core reports the
         * state before it saves the grade, and the row may still carry the date
         * of an allocation. Saving is not enough for a grade core calculated: it
         * saves such a grade by itself. Without a numeric grade there is nothing
         * to calculate, and an unsigned save is that of an imported comment. */
        $stoodat = $movedonat ?? ($calculated && $isgradable ? null : $savedat);
        $stands = $stoodat !== null
            && $state['hasmark']
            && !$state['markbelongs']
            && ($existing === null || (self::$leftopen[(int) $existing->id] ?? null) !== $workflowstate);
        if ($stands) {
            $grade = clone $grade;
            $grade->timemodified = max((int) $grade->timemodified, $stoodat);
            $state = grading_state::resolve($assign, $grade, $flags, $timesubmitted, $isgradable);
        }
        $mark = self::mark_to_keep($assign, $grade, $state, $isgradable, $earlier);

        /* A response the student already received stays recorded when the grade
         * under it is cleared while the state is still released. Moodle 5.3
         * clears agreed grades in bulk from the activity settings ("Update
         * agreed grades": Clear, or Recalculate under the manual method) with
         * no workflow check, released students included; without this the cycle
         * would read as pending again and lose its response time. A state taken
         * back from released, or a resubmission, still reopens as before. */
        if (
            $existing !== null
            && !$state['hasmark']
            && $state['usesworkflow']
            && $state['isreleased']
            && $storedreleased !== null
            && $storedstudentclosed !== null
            && $existing->timemarked !== null
        ) {
            $state['hasmark'] = true;
            $state['markbelongs'] = true;
            $state['timemarked'] = (int) $existing->timemarked;
            $state['isclosed'] = true;
        }

        /* The release instant exists nowhere in core — {assign_user_flags} has
         * no time columns on any supported version — so it is only ever known
         * from the observed workflow_state_updated event, or from what a
         * previous observation already stored. */
        $timereleased = $storedreleased;
        if ($state['isreleased'] && $state['usesworkflow']) {
            if ($timereleased === null && $releasedat !== null) {
                /* The grading form fires workflow_state_updated before it saves
                 * the grade, so a naive assignment could close the row seconds
                 * before the feedback existed. */
                $timereleased = max($releasedat, (int) ($state['timemarked'] ?? 0)) ?: null;
            }
            if ($timereleased === null) {
                // Rebuilt after the fact: the mark time is the documented lower bound.
                $timereleased = $state['timemarked'];
            }
        }

        /* Which event stops the clock: the mark (default) or, with
         * release_stops_clock on, the release. See release_stops_the_clock(). */
        $requirerelease = self::release_stops_the_clock();
        $isclosed = $requirerelease ? $state['isclosed'] : $state['markbelongs'];

        $timegraded = null;
        if ($isclosed) {
            /* First response wins: a re-grade refreshes timemarked but never
             * moves the recorded response time of a cycle that already closed. */
            if ($storedclosed !== null) {
                $timegraded = $storedclosed;
            } else if ($requirerelease && $state['usesworkflow']) {
                $timegraded = $timereleased ?? $state['timemarked'];
            } else {
                $timegraded = $state['timemarked'];
            }
        }

        /* timeclosed records when the response reached the student, whatever
         * the clock setting, so switching the setting later needs no
         * re-derivation. Gated on isclosed rather than falling back to the
         * mark: on a marking-workflow activity an unreleased mark has not
         * reached anybody. */
        $timeclosed = null;
        $closedsource = null;
        if ($state['isclosed']) {
            $timeclosed = !empty($assign->markingworkflow)
                ? ($timereleased ?? $state['timemarked'])
                : $state['timemarked'];
            /* Sticky, like timegraded above: assign::update_grade() restamps
             * assign_grades.timemodified on every save, including a
             * feedback-only edit days later, so timemarked moves. Inside the
             * isclosed branch so un-grading in the activity still clears it. */
            if (
                $storedstudentclosed !== null
                && $storedstudentclosed > $timesubmitted
                && ($timeclosed === null || $storedstudentclosed < $timeclosed)
            ) {
                $timeclosed = $storedstudentclosed;
            }
            $closedsource = $timeclosed !== null
                ? ($storedsource ?? gradebook_response::SOURCE_ASSIGN)
                : null;
        }

        /* The gradebook is the other surface the student reads, and mod_assign
         * never learns what is typed into it. It may only close a cycle: a
         * grade deleted there does not withdraw a response that already reached
         * the student, and re-opening stays with the activity (clearing a mark
         * there means "not answered yet").
         *
         * Earliest wins, so a response is dated when it landed rather than
         * when the plugin noticed it, and the writer cannot disagree with a
         * reconciler sweep over the same facts. It closes timegraded as well as
         * timeclosed, because every pending predicate keys on timegraded.
         *
         * It must not close the marker's own turnaround: a grade typed into the
         * gradebook is often a coordinator's act, so allocation_measures() gets
         * the activity-derived instant ($assigngraded) only. */
        $gradebook = gradebook_response::for_assign_user((int) $assign->id, $userid);
        $assigngraded = $timegraded;

        /* Once the gradebook has answered a cycle, both clocks are restored from
         * the stored row rather than re-derived: {grade_grades} holds no
         * history, so after the grade is hidden or cleared a re-derivation
         * triggered by anything else (a student save, a settings change, a rule
         * sweep) would silently take the response back. Restoring timeclosed
         * alone would leave the row closed and pending at once.
         *
         * Limited to gradebook-sourced closures: an activity-sourced one stays
         * withdrawable, because clearing a mark in the activity means "not
         * answered yet". */
        if ($storedsource === gradebook_response::SOURCE_GRADEBOOK) {
            /* Same postdates-the-hand-in requirement as the live read below: the
             * hand-in can move forward under a stored closure without opening a
             * new cycle (a draft graded in the gradebook, then submitted), and
             * the older instant would close the cycle before the work existed. */
            if (
                $storedstudentclosed !== null
                && $storedstudentclosed > $timesubmitted
                && ($timeclosed === null || $storedstudentclosed < $timeclosed)
            ) {
                $timeclosed = $storedstudentclosed;
                $closedsource = gradebook_response::SOURCE_GRADEBOOK;
            }
            if (
                $storedclosed !== null
                && $storedclosed > $timesubmitted
                && ($timegraded === null || $storedclosed < $timegraded)
            ) {
                $timegraded = $storedclosed;
            }
        }

        /* The response has to postdate the work it answers, as
         * grading_state::resolve() requires on the activity side.
         * {grade_grades} carries one grade per user per item, with no attempt
         * or cycle, so an override made against the previous cycle would
         * otherwise close a resubmission's new cycle before it began: a
         * zero-hour interval, which bands as the best possible result. */
        $respondedat = $gradebook['respondedat'] !== null ? (int) $gradebook['respondedat'] : null;
        if (
            $respondedat !== null
            && $respondedat > $timesubmitted
            && $inteams
            && team_cycles::gradebook_is_for_another_team(
                $cmid,
                $userid,
                $teamgroupid,
                $timesubmitted,
                $existing !== null ? (int) $existing->timecreated : time(),
                $respondedat
            )
        ) {
            $respondedat = null;
        }
        if ($respondedat !== null && $respondedat > $timesubmitted) {
            if ($timeclosed === null || $respondedat < $timeclosed) {
                $timeclosed = $respondedat;
                $closedsource = gradebook_response::SOURCE_GRADEBOOK;
            }
            if ($timegraded === null || $respondedat < $timegraded) {
                $timegraded = $respondedat;
            }
        }

        $now = time();
        $upperbound = $timegraded ?? $now;
        $waitinghours = $timesubmitted > 0
            ? round(max(0.0, ($upperbound - $timesubmitted) / 3600.0), 2)
            : 0.0;

        $effectivehours = ($timesubmitted > 0 && $upperbound > $timesubmitted)
            ? academic_time::elapsed_effective_hours((int) $cm->course, $groupid, $timesubmitted, $upperbound)
            : 0.0;

        /* The responsible marker of a multi-marking cycle (owner decision D1),
         * decided once, when the cycle first carries its agreed grade, and
         * sticky like timegraded: a later mark edit, recalculation or removed
         * marker would be read through the markers allocated NOW
         * (get_marks() filters on the current allocation), not the ones that
         * produced the grade. Only the activity withdrawing the agreed grade
         * (markbelongs false, and the released-response rule above not keeping
         * it) takes it back, to the provisional marker in position 1. The
         * marker and the start of their clock are written together here,
         * never through stamp_allocation_for_user()'s reassignment branch,
         * which would null the turnaround. */
        $attribution = null;
        if ($existing !== null && marking_progress::uses_multiple_marking($assign)) {
            $storedattrib = $existing->allocattrib !== null ? (string) $existing->allocattrib : null;
            if ($storedattrib === null && $state['markbelongs']) {
                $resolved = self::resolve_responsible(
                    $assign,
                    (int) $existing->id,
                    $userid,
                    $attemptnumber,
                    $grade,
                    $timesubmitted
                );
                if ($resolved !== null) {
                    $attribution = [
                        'allocmarkerid' => $resolved['marker'],
                        'timeallocmarker' => $resolved['start'],
                        'allocattrib' => $resolved['label'],
                    ];
                }
            } else if ($storedattrib !== null && !$state['markbelongs']) {
                $provisional = self::provisional_responsible($assign, (int) $existing->id, $userid, $attemptnumber, $grade);
                $attribution = [
                    'allocmarkerid' => $provisional['marker'],
                    'timeallocmarker' => $provisional['start'],
                    'allocattrib' => null,
                ];
            }
        } else if ($storedclosed !== null && $timegraded === null && $existing->timeallocated !== null) {
            /* Open again. An allocation made after the answer left this row
             * alone ({@see self::stamp_allocation_for_user()}), so the marker
             * is read now; when they were allocated was not recorded. */
            $marker = self::allocated_marker_id((int) $assign->id, $userid, false);
            if ($marker > 0 && $marker !== (int) $existing->allocmarkerid) {
                $attribution = [
                    'allocmarkerid' => $marker,
                    'timeallocmarker' => time(),
                    'allocattrib' => null,
                    'allocsource' => self::ALLOC_SOURCE_RECONCILED,
                ];
            }
        }
        if ($attribution !== null) {
            $existing = clone $existing;
            $existing->timeallocmarker = $attribution['timeallocmarker'];
            $existing->allocattrib = $attribution['allocattrib'];
        }

        /* The response interval split by owner (see allocation_measures()); the
         * student-experience clock above is unchanged. $assigngraded, not
         * $timegraded: the marker interval closes only on a mark entered
         * inside the activity. */
        $alloc = self::allocation_measures(
            $existing,
            (int) $cm->course,
            $groupid,
            $timesubmitted,
            $assigngraded
        );

        /* The dates the student was judged against, frozen when the cycle
         * closes: an open cycle takes them from live state at every write, so
         * the write that closes it stores the dates in force when the teacher
         * answered, and a closed cycle keeps them through any later write (a
         * re-grade, a settings save, a reconciler repair). Overrides and
         * extensions fire no event the plugin observes, and core keeps no
         * history of them, so this is the only record of the earlier dates.
         * A cycle whose grade is withdrawn is open again and follows live
         * state until it closes again. */
        $rule = $storedclosed !== null && $timegraded !== null
            ? [
                'timeopens' => $existing->timeopens !== null ? (int) $existing->timeopens : null,
                'timecloses' => $existing->timecloses !== null ? (int) $existing->timecloses : null,
                'timecutoff' => $existing->timecutoff !== null ? (int) $existing->timecutoff : null,
                'hasrule' => (int) $existing->hasrule,
            ]
            : rule_resolver::resolve_rule((int) $assign->id, $userid);

        $record = (object) [
            'courseid'         => (int) $cm->course,
            'groupid'          => $groupid,
            'cmid'             => $cmid,
            'iteminstance'     => (int) $assign->id,
            'userid'           => $userid,
            'attemptnumber'    => $attemptnumber,
            'cycle'            => $cycle,
            'submissionstatus' => $status,
            'timesubmitted'    => $timesubmitted,
            'timegraded'       => $timegraded,
            'timemarked'       => $state['timemarked'],
            'markvalue'        => $mark['markvalue'],
            'markmax'          => $mark['markmax'],
            'timereleased'     => $timereleased,
            'timeclosed'       => $timeclosed,
            'closedsource'     => $closedsource,
            'islatest'         => $latest,
            'iscurrent'        => 1,
            'gradestate'       => $state['gradestate'],
            'teamgroupid'      => $teamgroupid,
            'timeopens'        => $rule['timeopens'],
            'timecloses'       => $rule['timecloses'],
            'timecutoff'       => $rule['timecutoff'],
            'hasrule'          => $rule['hasrule'],
            'waitinghours'     => $waitinghours,
            'effectivehours'   => $effectivehours,
            'effectivedays'    => $timesubmitted > 0
                ? day_counter::business_days($timesubmitted, $upperbound)
                : null,
            'effectiveasof'    => $now,
            'effectivecalver'  => calendar::current_version(),
            'slabucket'        => bucket::for_effective($effectivehours),
            'queuehours'       => $alloc['queuehours'],
            'allochours'       => $alloc['allochours'],
            'allocdays'        => $alloc['allocdays'],
            'allocbucket'      => $alloc['allocbucket'],
            'timemodified'     => $now,
        ];
        if ($alloc['late']) {
            $record->allocsource = self::ALLOC_SOURCE_LATE;
        }
        if ($attribution !== null) {
            $record->allocmarkerid = $attribution['allocmarkerid'];
            $record->timeallocmarker = $attribution['timeallocmarker'];
            $record->allocattrib = $attribution['allocattrib'];
            if (isset($attribution['allocsource'])) {
                $record->allocsource = $attribution['allocsource'];
            }
        }

        $inserted = false;
        if ($existing !== null) {
            if (!$alloc['known']) {
                /* This snapshot saw no allocation, so leave the four measures
                 * as stored rather than writing nulls. stamp_allocation_for_user()
                 * writes timeallocated and queuehours together, and
                 * timeallocated is not part of this record: a snapshot taken
                 * before that stamp would keep the instant but erase its queue
                 * time, and the repair sweep (which selects on
                 * `timeallocated IS NULL`) could not see the row. A new row has
                 * nothing to preserve, so the insert path writes them as-is. */
                unset(
                    $record->queuehours,
                    $record->allochours,
                    $record->allocdays,
                    $record->allocbucket
                );
            }
            $record->id = $existing->id;
            $subid = (int) $existing->id;
            $DB->update_record('block_feedback_tracker_sub', $record);
        } else {
            $record->timecreated = $now;
            $subid = self::insert_cycle_row($record, $cmid, $userid, $attemptnumber, $cycle, $retrying);
            $inserted = $subid !== null;
            if ($subid === null) {
                /* A concurrent writer inserted this cycle after the read at the
                 * top of this method: re-derive against its row, bounded to one
                 * retry. See insert_cycle_row(). */
                return self::build_and_store(
                    $cm,
                    $assign,
                    $userid,
                    $attemptnumber,
                    $status,
                    $livesubmitted,
                    $latest,
                    $teamgroupid,
                    $grade,
                    $releasedat,
                    $savedat,
                    $movedonat,
                    true
                );
            }
        }

        if ($stands) {
            self::$stoodby[$subid] = true;
        }

        self::set_islatest($cmid, $userid, $attemptnumber, $latest, $inteams);
        if ($newcycle || ($inteams && count($rows) > 1)) {
            self::set_current($cmid, $userid, $attemptnumber, $cycle);
        }

        /* A new cycle inherits the markers already allocated
         * ({@see slot_ledger::carry_onto_new_cycle()}). After the iscurrent
         * update above, so only the new cycle is synced. */
        if ($inserted && marking_progress::uses_multiple_marking($assign)) {
            slot_ledger::carry_onto_new_cycle($cmid, $userid, $timesubmitted, $now);
        }

        dirty_queue::enqueue(
            (int) $cm->course,
            $groupid,
            $timegraded !== null ? dirty_queue::REASON_GRADE : dirty_queue::REASON_SUBMISSION
        );

        return $subid;
    }

    /**
     * What the ledger knows of the mark a hand-in found: the row itself, or for a new cycle the mark of the one before.
     *
     * @param array $rows The attempt's rows, highest cycle first.
     * @param \stdClass|null $existing The row being written, null for a new cycle.
     * @return \stdClass|null A row for {@see grading_state::is_restamped()}, null for a first cycle.
     */
    private static function earlier_mark(array $rows, ?\stdClass $existing): ?\stdClass {
        if ($existing !== null || !$rows) {
            return $existing;
        }
        $before = reset($rows);
        return (object) ['timemarked' => null, 'markvalue' => $before->markvalue, 'markmax' => $before->markmax];
    }

    /**
     * Whether a grade dated after the hand-in is one core calculated from the marks of an earlier hand-in.
     *
     * Core calculates and saves it again when the order of the markers, the
     * method or an optional marker changes, and in bulk from the activity
     * settings. It signs such a grade with no grader, as it does the empty row
     * it creates when somebody opens the grading form. Without marking workflow
     * it calculates none and an empty row keeps its date, so there an unsigned
     * row with a later date is an answer: a comment imported with the offline
     * grading worksheet.
     *
     * The reconciler's sweep of grades makes the same test in SQL.
     *
     * @param \stdClass $assign The {assign} row; only `markingworkflow` is read.
     * @param \stdClass|null $grade The {assign_grades} row, or null.
     * @param int $timesubmitted The hand-in.
     * @return bool
     */
    private static function is_agreed_from_old_marks(\stdClass $assign, ?\stdClass $grade, int $timesubmitted): bool {
        global $DB;
        return $grade !== null
            && !empty($assign->markingworkflow)
            && (int) $grade->timemodified > $timesubmitted
            && (int) $grade->grader === grading_state::NO_GRADER
            && !$DB->record_exists_select(
                'assign_mark',
                'gradeid = :gradeid AND timemodified >= :since',
                ['gradeid' => $grade->id, 'since' => $timesubmitted]
            );
    }

    /**
     * Take back the answer of a batch action that only named a workflow state.
     *
     * The batch action saves the grade of every student it covers and only then
     * reports the state, changed or not. The grading form and quick grading
     * report a state only when it changed, and before the save. So a state that
     * leaves the marking to be done, reported after a save of the mark the work
     * had already, says that nobody marked it. The write that follows reads the
     * work again.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $attemptnumber
     * @return void
     */
    public static function take_back_batch_save(int $cmid, int $userid, int $attemptnumber): void {
        global $DB;
        if (!self::$stoodby) {
            return;
        }
        $id = (int) $DB->get_field('block_feedback_tracker_sub', 'id', [
            'cmid' => $cmid,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
            'iscurrent' => 1,
        ]);
        if (!isset(self::$stoodby[$id])) {
            return;
        }
        unset(self::$stoodby[$id]);
        $DB->update_record('block_feedback_tracker_sub', (object) [
            'id' => $id, 'timegraded' => null, 'timemarked' => null, 'timeclosed' => null, 'closedsource' => null,
        ]);
    }

    /**
     * The mark a row keeps: the one that answered it, or the one it still waits to see replaced.
     *
     * Nothing is kept for an activity without a numeric grade unless an earlier
     * answer is known, because opening the grading form creates a grade row
     * there that looks like an answer.
     *
     * @param \stdClass $assign The {assign} row.
     * @param \stdClass|null $grade The {assign_grades} row, or null.
     * @param array $state The state from {@see grading_state::resolve()}.
     * @param bool $isgradable Whether the activity carries a numeric mark.
     * @param \stdClass|null $earlier The row that holds the mark the hand-in found, or null.
     * @return array markvalue and markmax, both null when there is no mark to keep.
     */
    private static function mark_to_keep(
        \stdClass $assign,
        ?\stdClass $grade,
        array $state,
        bool $isgradable,
        ?\stdClass $earlier
    ): array {
        $isknown = $state['markbelongs'] || $isgradable || ($earlier !== null && $earlier->markvalue !== null);
        if (!$state['hasmark'] || !$isknown) {
            return ['markvalue' => null, 'markmax' => null];
        }
        return ['markvalue' => $grade->grade ?? grading_state::NO_MARK, 'markmax' => (int) $assign->grade];
    }

    /**
     * When the team a member joins handed in, as its other members' rows have it.
     *
     * Core keeps the last save only, while a member's clock starts at the first
     * hand-in of the cycle; one who joins later waits from the same instant as
     * the others. A team that saved again after the member's last answer is
     * waiting from that save as far as this member goes. A row answered before
     * the last save tells of an earlier hand-in.
     *
     * @param int $cmid
     * @param int $userid The member, whose own rows are not asked.
     * @param int $teamgroupid
     * @param int $attemptnumber
     * @param int $livesubmitted The team's last save.
     * @param int $answered When another team's work was last answered to this member, 0 when none was.
     * @return int
     */
    private static function team_hand_in(
        int $cmid,
        int $userid,
        int $teamgroupid,
        int $attemptnumber,
        int $livesubmitted,
        int $answered
    ): int {
        global $DB;
        $first = (int) $DB->get_field_select(
            'block_feedback_tracker_sub',
            'MAX(timesubmitted)',
            'cmid = :cmid AND userid <> :userid AND attemptnumber = :att AND teamgroupid = :team AND iscurrent = 1
             AND submissionstatus = :status AND timesubmitted <= :live AND (timegraded IS NULL OR timegraded >= :saved)',
            [
                'cmid' => $cmid,
                'userid' => $userid,
                'att' => $attemptnumber,
                'team' => $teamgroupid,
                'status' => submission_status::SUBMITTED,
                'live' => $livesubmitted,
                'saved' => $livesubmitted,
            ]
        );
        return $first > 0 && ($livesubmitted <= $answered || $first > $answered) ? $first : $livesubmitted;
    }

    /**
     * A filter over teams: whether a repair of one would write a row, by the
     * writer's own rules.
     *
     * The members of every team asked about are read once per activity, when
     * the filter first meets the activity.
     *
     * @param array $rows The teams, each with cmid, groupid (0 for the default team), attemptnumber and timemodified (its
     *                    last hand-in).
     * @return \Closure Takes one of the rows, returns bool.
     */
    public static function teams_awaiting_rows(array $rows): \Closure {
        $asked = [];
        foreach ($rows as $row) {
            $asked[(int) $row->cmid][(int) $row->groupid] = (int) $row->groupid;
        }
        $activities = [];
        return static function (\stdClass $row) use ($asked, &$activities): bool {
            global $DB;
            $cmid = (int) $row->cmid;
            if (!array_key_exists($cmid, $activities)) {
                $cm = self::resolve_assign_cm($cmid);
                $assign = $cm ? $DB->get_record('assign', ['id' => $cm->instance]) : false;
                $activities[$cmid] = $assign && !empty($assign->teamsubmission)
                    ? [$assign, (int) $cm->course, self::team_members($assign, (int) $cm->course, array_values($asked[$cmid]))]
                    : null;
            }
            if ($activities[$cmid] === null) {
                return false;
            }
            [$assign, $courseid, $members] = $activities[$cmid];
            $groupid = (int) $row->groupid;
            foreach ($members[$groupid] as $memberid) {
                if (
                    !self::should_skip_submitter($courseid, $memberid)
                    && self::would_write($cmid, $assign, $memberid, (int) $row->attemptnumber, $groupid, (int) $row->timemodified)
                ) {
                    return true;
                }
            }
            return false;
        };
    }

    /**
     * Whether the writer would write the work of a ledger row's team for its student, or leave it as it stands.
     *
     * @param \stdClass $row A team row with cmid, userid, attemptnumber and teamgroupid, whose student is in the team.
     * @return bool
     */
    public static function awaits_write(\stdClass $row): bool {
        global $DB;
        $cm = self::resolve_assign_cm((int) $row->cmid);
        $assign = $cm ? $DB->get_record('assign', ['id' => $cm->instance]) : false;
        if (!$assign) {
            return false;
        }
        $handin = $DB->get_field('assign_submission', 'timemodified', [
            'assignment' => $assign->id,
            'groupid' => (int) $row->teamgroupid,
            'userid' => 0,
            'attemptnumber' => (int) $row->attemptnumber,
        ]);
        return $handin !== false && self::would_write(
            (int) $row->cmid,
            $assign,
            (int) $row->userid,
            (int) $row->attemptnumber,
            (int) $row->teamgroupid,
            (int) $handin
        );
    }

    /**
     * The writer's own decision about one member of a team, asked without writing.
     *
     * @param int $cmid
     * @param \stdClass $assign The {assign} row.
     * @param int $userid
     * @param int $attemptnumber
     * @param int $groupid The team.
     * @param int $handin When it last handed in.
     * @return bool
     */
    private static function would_write(
        int $cmid,
        \stdClass $assign,
        int $userid,
        int $attemptnumber,
        int $groupid,
        int $handin
    ): bool {
        global $DB;
        $rows = $DB->get_records(
            'block_feedback_tracker_sub',
            ['cmid' => $cmid, 'userid' => $userid, 'attemptnumber' => $attemptnumber],
            'cycle DESC'
        );
        if (!$rows) {
            return true;
        }
        $attempt = ['assignment' => $assign->id, 'userid' => $userid, 'attemptnumber' => $attemptnumber];
        $decision = team_cycles::decide(
            $rows,
            $groupid,
            $handin,
            $assign,
            $DB->get_record('assign_grades', $attempt) ?: null,
            $DB->get_record('assign_user_flags', ['assignment' => $assign->id, 'userid' => $userid]) ?: null
        );
        return $decision['action'] !== team_cycles::LEAVE;
    }

    /**
     * The attempt core considers a student's latest.
     *
     * A team's attempts are those of its container row: core keeps a row of the
     * student's own only for a member who saved.
     *
     * @param int $cmid
     * @param int $userid
     * @return int|null Null when there is no submission.
     */
    public static function latest_attempt_number(int $cmid, int $userid): ?int {
        global $DB;
        $cm = self::resolve_assign_cm($cmid);
        $assign = $cm ? $DB->get_record('assign', ['id' => $cm->instance]) : false;
        if (!$assign) {
            return null;
        }
        $where = ['assignment' => (int) $assign->id, 'userid' => $userid];
        if (!empty($assign->teamsubmission)) {
            $team = self::team_group_for_user($assign, (int) $cm->course, $userid);
            if ($team === null) {
                return null;
            }
            $where = ['assignment' => (int) $assign->id, 'userid' => 0, 'groupid' => $team];
        }
        $rows = $DB->get_records('assign_submission', $where, 'latest DESC, attemptnumber DESC', 'id, attemptnumber', 0, 1);
        return $rows ? (int) reset($rows)->attemptnumber : null;
    }

    /**
     * Mirror assign_submission.latest onto every cycle of one attempt.
     *
     * islatest is an attempt-wide fact, so it is maintained set-based across
     * every cycle of the tuple: the upsert only touches the highest one, and a
     * superseded attempt whose cycle-0 row still claimed islatest = 1 would
     * stay pending for ever.
     *
     * In a team activity a student may hold rows of another team, whose latest
     * attempt is another one: the attempt that is the latest now takes the
     * flag off the others, or both would count.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $attemptnumber
     * @param int $latest assign_submission.latest of the authoritative row.
     * @param bool $inteams Whether the activity takes team submissions.
     * @return void
     */
    private static function set_islatest(int $cmid, int $userid, int $attemptnumber, int $latest, bool $inteams = false): void {
        global $DB;
        if ($inteams && $latest === 1) {
            $DB->set_field_select(
                'block_feedback_tracker_sub',
                'islatest',
                0,
                'cmid = :cmid AND userid = :userid AND attemptnumber <> :att AND islatest = 1',
                ['cmid' => $cmid, 'userid' => $userid, 'att' => $attemptnumber]
            );
        }
        $DB->set_field_select(
            'block_feedback_tracker_sub',
            'islatest',
            $latest,
            'cmid = :cmid AND userid = :userid AND attemptnumber = :att',
            ['cmid' => $cmid, 'userid' => $userid, 'att' => $attemptnumber]
        );
    }

    /**
     * Make one cycle of an attempt the live one.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $attemptnumber
     * @param int $cycle
     * @return void
     */
    private static function set_current(int $cmid, int $userid, int $attemptnumber, int $cycle): void {
        global $DB;
        $where = 'cmid = :cmid AND userid = :userid AND attemptnumber = :att';
        $params = ['cmid' => $cmid, 'userid' => $userid, 'att' => $attemptnumber, 'cycle' => $cycle];
        $DB->set_field_select(
            'block_feedback_tracker_sub',
            'iscurrent',
            0,
            "$where AND cycle <> :cycle AND iscurrent = 1",
            $params
        );
        $DB->set_field_select(
            'block_feedback_tracker_sub',
            'iscurrent',
            1,
            "$where AND cycle = :cycle AND iscurrent = 0",
            $params
        );
    }

    /**
     * The marker currently allocated to a student, across core versions.
     *
     * Moodle 4.5 and 5.1 store a single marker in
     * `{assign_user_flags}.allocatedmarker`. Moodle 5.2 dropped that column
     * and moved allocation into `{assign_allocated_marker}`, which holds one
     * row per marker — so reading the old column there raises a DML error, and
     * `marker_updated` does fire on 5.2, which would take the observer with it.
     *
     * The marker is re-read from core rather than taken from the event payload:
     * 5.3 fires marker_added / marker_removed per slot change, so "the last
     * event wins" and a re-read would disagree on every multi-marker student and
     * rewrite the row on every poll.
     *
     * On a multi-marking activity it is the provisional responsible marker of
     * owner decision D1: the marker in position 1, in core's order
     * ({@see self::position_one_marker()}), so adding a second marker never
     * moves it nor restarts its clock. Elsewhere the lowest id among the rows
     * is kept, which on a single-marker activity is the one marker.
     *
     * @param int $assignid
     * @param int $userid
     * @param bool $multi Whether the activity uses multiple marking
     *                    ({@see marking_progress::uses_multiple_marking()}).
     * @return int Marker user id, or 0 when unallocated.
     */
    private static function allocated_marker_id(int $assignid, int $userid, bool $multi): int {
        global $DB;

        if (self::$hasallocationtable === null) {
            self::$hasallocationtable = $DB->get_manager()->table_exists('assign_allocated_marker');
        }
        if (self::$hasallocationtable && $multi) {
            return self::position_one_marker($assignid, $userid);
        }
        if (self::$hasallocationtable) {
            $marker = $DB->get_field_sql(
                "SELECT MIN(am.marker)
                   FROM {assign_allocated_marker} am
                  WHERE am.assignment = :assignid AND am.student = :userid AND am.marker > 0",
                ['assignid' => $assignid, 'userid' => $userid]
            );
            return (int) ($marker ?: 0);
        }
        return (int) $DB->get_field(
            'assign_user_flags',
            'allocatedmarker',
            ['assignment' => $assignid, 'userid' => $userid],
            IGNORE_MISSING
        );
    }

    /**
     * The marker in position 1 of a student's active slots.
     *
     * Core's order, as {@see \assign::get_marker_allocations()} with
     * `$includeplaceholders = false` and {@see marking_progress::for_rows()}:
     * rows by optional then id, placeholders (no marker) and disabled optional
     * slots skipped. Never the lowest user id, which means nothing to a teacher.
     *
     * @param int $assignid
     * @param int $userid The student.
     * @return int Marker user id, or 0 when no slot is active.
     */
    private static function position_one_marker(int $assignid, int $userid): int {
        global $DB;
        $rows = $DB->get_records_select(
            'assign_allocated_marker',
            'assignment = :assignid AND student = :userid AND marker > 0 AND (optional = 0 OR enabled = 1)',
            ['assignid' => $assignid, 'userid' => $userid],
            'optional ASC, id ASC',
            'id, marker',
            0,
            1
        );
        return $rows ? (int) reset($rows)->marker : 0;
    }

    /**
     * Who is responsible for a multi-marking cycle that has just got its agreed
     * grade, decided once by the activity's method (owner decision D1).
     *
     * - `manual`: the grade row's grader, the teacher who saved the final grade
     *   ({@see \assign::apply_grade_to_user()} sets it to `$USER`), read now
     *   because a later feedback-only save overwrites it. Their responsibility
     *   began when the last expected mark reached "Marking completed": the
     *   latest completion among the active slots, from the slot table, or from
     *   `{assign_mark}.timemodified` where the slot row has none. A mark from
     *   before the hand-in was for an earlier one and says nothing about when
     *   this one became theirs. A grader of 0
     *   or less (a restore maps an unknown grader to 0; a calculated grade
     *   carries -1) falls back to position 1.
     * - `maximum`: the marker of the highest complete mark among the active
     *   slots (the marks {@see \assign::get_marks()} reads); the slots arrive in
     *   position order and only a strictly higher mark replaces the best, so a
     *   tie goes to the lower position. Core cannot say who won: the agreed
     *   grade carries grader -1.
     * - `average`, `first` and anything else: position 1.
     *
     * Every marker but the confirmer starts from their own slot allocation on
     * this cycle. A start the slot table does not know is null: unmeasurable.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $subid Ledger row id of the cycle.
     * @param int $userid The student.
     * @param int $attemptnumber
     * @param \stdClass|null $grade The attempt's {assign_grades} row.
     * @param int $handin The cycle's hand-in.
     * @return array|null Keys marker, label (an ATTRIB_* constant) and start
     *                    (int|null); null when nobody can be named.
     */
    private static function resolve_responsible(
        \stdClass $assign,
        int $subid,
        int $userid,
        int $attemptnumber,
        ?\stdClass $grade,
        int $handin
    ): ?array {
        [$slots, $slotrows, $marks] = self::cycle_slots($assign, $subid, $userid, $attemptnumber, $grade);

        $label = self::ATTRIB_POSITION;
        switch ((string) $assign->multimarkmethod) {
            case 'manual':
                $grader = $grade !== null ? (int) ($grade->grader ?? 0) : 0;
                if ($grader > 0) {
                    $start = null;
                    foreach ($slots as $slot) {
                        if ($slot['state'] !== marking_progress::MARK_COMPLETE) {
                            continue;
                        }
                        $row = $slotrows[$slot['marker']] ?? null;
                        if ($row !== null && $row->timemarked !== null) {
                            $done = (int) $row->timemarked;
                        } else {
                            $done = (int) ($marks[$slot['marker']]->timemodified ?? 0);
                            $done = $done >= $handin ? $done : 0;
                        }
                        if ($done > 0 && ($start === null || $done > $start)) {
                            $start = $done;
                        }
                    }
                    return ['marker' => $grader, 'label' => self::ATTRIB_CONFIRMER, 'start' => $start];
                }
                $label = self::ATTRIB_FALLBACK;
                break;
            case 'maximum':
                $best = null;
                $bestmark = null;
                foreach ($slots as $slot) {
                    if ($slot['state'] !== marking_progress::MARK_COMPLETE) {
                        continue;
                    }
                    $value = (float) $marks[$slot['marker']]->mark;
                    if ($bestmark === null || $value > $bestmark) {
                        $best = $slot['marker'];
                        $bestmark = $value;
                    }
                }
                if ($best !== null) {
                    return ['marker' => $best, 'label' => self::ATTRIB_MAXMARK, 'start' => self::slot_start($slotrows, $best)];
                }
                $label = self::ATTRIB_FALLBACK;
                break;
        }

        if (empty($slots)) {
            return null;
        }
        $first = (int) $slots[0]['marker'];
        return ['marker' => $first, 'label' => $label, 'start' => self::slot_start($slotrows, $first)];
    }

    /**
     * The provisional responsible marker of a multi-marking cycle: position 1,
     * from its slot allocation on this cycle.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $subid Ledger row id of the cycle.
     * @param int $userid The student.
     * @param int $attemptnumber
     * @param \stdClass|null $grade The attempt's {assign_grades} row.
     * @return array Keys marker (0 when no slot is active) and start (int|null).
     */
    private static function provisional_responsible(
        \stdClass $assign,
        int $subid,
        int $userid,
        int $attemptnumber,
        ?\stdClass $grade
    ): array {
        [$slots, $slotrows] = self::cycle_slots($assign, $subid, $userid, $attemptnumber, $grade);
        if (empty($slots)) {
            return ['marker' => 0, 'start' => null];
        }
        $first = (int) $slots[0]['marker'];
        return ['marker' => $first, 'start' => self::slot_start($slotrows, $first)];
    }

    /**
     * The active slots of a cycle with their stored slot rows and marks.
     *
     * The slots come from {@see marking_progress::for_rows()}, the one reading
     * of core's multi-marking state, in position order. Slot rows are this
     * cycle's live ones in {block_feedback_tracker_alloc}; marks are the grade
     * row's {assign_mark} rows. Both keyed by marker. A mark counts whatever
     * hand-in it was for, as it does when core makes the agreed grade.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $subid Ledger row id of the cycle.
     * @param int $userid The student.
     * @param int $attemptnumber
     * @param \stdClass|null $grade The attempt's {assign_grades} row.
     * @return array [slot entries, slot rows by marker, marks by marker].
     */
    private static function cycle_slots(
        \stdClass $assign,
        int $subid,
        int $userid,
        int $attemptnumber,
        ?\stdClass $grade
    ): array {
        global $DB;

        $progress = marking_progress::for_rows([(object) [
            'id' => $subid,
            'iteminstance' => (int) $assign->id,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
            'timesubmitted' => 0,
            'timemarked' => null,
            'markvalue' => null,
        ]]);
        $slots = $progress[$subid]['slots'] ?? [];

        $slotrows = [];
        $records = $DB->get_records_select(
            'block_feedback_tracker_alloc',
            'subid = :subid AND timeremoved IS NULL',
            ['subid' => $subid],
            'id ASC',
            'id, marker, timeallocated, timemarked'
        );
        foreach ($records as $rec) {
            $slotrows[(int) $rec->marker] = $rec;
        }

        $marks = [];
        if ($grade !== null && !empty($grade->id)) {
            $records = $DB->get_records('assign_mark', ['gradeid' => $grade->id], 'id ASC', 'id, marker, mark, timemodified');
            foreach ($records as $rec) {
                $marks[(int) $rec->marker] = $rec;
            }
        }
        return [$slots, $slotrows, $marks];
    }

    /**
     * A marker's allocation instant on this cycle, from the slot table.
     *
     * @param array $slotrows Live slot rows keyed by marker.
     * @param int $marker
     * @return int|null Null when the slot table does not know it.
     */
    private static function slot_start(array $slotrows, int $marker): ?int {
        $row = $slotrows[$marker] ?? null;
        return $row !== null && $row->timeallocated !== null ? (int) $row->timeallocated : null;
    }

    /**
     * Split the response interval into the coordination queue and the marker's
     * own turnaround.
     *
     * `queuehours` runs from hand-in to the FIRST allocation and belongs to
     * whoever runs the allocation. `allochours` runs from the CURRENT marker's
     * allocation to the grading and is the only part that is theirs — which is
     * why the current stamp is used rather than the first: someone who
     * inherits a submission on day 8 and grades it on day 9 turned it round in
     * a day, not nine.
     *
     * On a multi-marking cycle whose responsible marker is decided
     * (`allocattrib` set, owner decision D1), `timeallocmarker` is when
     * responsibility landed on that person, and a null there means the start is
     * unknown: the turnaround is then null, not measured from the first
     * allocation.
     *
     * A non-positive marker interval yields null, never 0.0: zero effective
     * hours bands as `excellent`, so a stamp at or after the grading (which the
     * reconciler produces when it discovers an allocation after the fact)
     * would read as a flawless turnaround for a named person. Such a row is
     * flagged `late` and left out of the medians.
     *
     * @param \stdClass|null $existing The current ledger row, or null when new.
     * @param int $courseid
     * @param int $groupid Reporting group, for the academic-time calendar.
     * @param int $timesubmitted This cycle's hand-in time.
     * @param int|null $timegraded The recorded response time, or null while open.
     * @return array Keys: queuehours, allochours, allocdays, allocbucket, late, known.
     */
    private static function allocation_measures(
        ?\stdClass $existing,
        int $courseid,
        int $groupid,
        int $timesubmitted,
        ?int $timegraded
    ): array {
        /* `known` says whether this snapshot saw an allocation at all, which is
         * not the same as the measures being null: the late branch below
         * returns nulls as a known answer. Only the two early returns mean
         * "nothing to say", and the caller then keeps the stored measures. */
        $none = [
            'queuehours' => null,
            'allochours' => null,
            'allocdays' => null,
            'allocbucket' => null,
            'late' => false,
            'known' => false,
        ];
        if ($existing === null) {
            return $none;
        }

        $allocated = $existing->timeallocated !== null ? (int) $existing->timeallocated : 0;
        if ($allocated <= 0) {
            return $none;
        }
        /* An attributed cycle (owner decision D1) whose responsible person has
         * no known start is unmeasurable: falling back to the first allocation
         * would charge them a turnaround that began before they were
         * responsible. */
        $attributed = ($existing->allocattrib ?? null) !== null;
        if ($existing->timeallocmarker !== null) {
            $current = (int) $existing->timeallocmarker;
        } else {
            $current = $attributed ? 0 : $allocated;
        }

        $out = $none;
        $out['known'] = true;
        if ($timegraded !== null && $allocated > $timegraded) {
            /* Answered before anybody was allocated: the work never waited in
             * the queue. Within one second the order is unknown, and one save
             * can do both, so that work keeps the wait it had. */
            $out['queuehours'] = null;
        } else if ($allocated > $timesubmitted) {
            $out['queuehours'] = academic_time::elapsed_effective_hours(
                $courseid,
                $groupid,
                $timesubmitted,
                $allocated
            );
        } else {
            // Allocated before or at hand-in: there was no queue at all.
            $out['queuehours'] = 0.0;
        }

        if ($current <= 0) {
            return $out;
        }
        $upper = $timegraded ?? time();
        if ($upper <= $current) {
            $out['late'] = $timegraded !== null;
            return $out;
        }
        $hours = academic_time::elapsed_effective_hours($courseid, $groupid, $current, $upper);
        $out['allochours'] = $hours;
        $out['allocdays'] = day_counter::business_days($current, $upper);
        $out['allocbucket'] = bucket::for_effective($hours);
        return $out;
    }

    /**
     * When the activity itself answered a stored cycle: a gradebook answer
     * closes the student's wait but not the marker's work.
     *
     * @param \stdClass $row A ledger row with timemarked and timegraded.
     * @return int|null
     */
    private static function marked_at(\stdClass $row): ?int {
        return $row->timemarked !== null && $row->timegraded !== null ? (int) $row->timegraded : null;
    }

    /**
     * The measures of an answered cycle, taken again under the calendar in force now.
     *
     * The instants stay as recorded; only what is counted between them is new.
     *
     * @param \stdClass $row A ledger row with {@see self::MEASURED_FIELDS} and a timegraded.
     * @return \stdClass The columns to update, with the row's id.
     */
    public static function measure_again(\stdClass $row): \stdClass {
        $courseid = (int) $row->courseid;
        $groupid = (int) $row->groupid;
        $submitted = (int) $row->timesubmitted;
        $graded = (int) $row->timegraded;
        $now = time();
        $hours = $submitted > 0 && $graded > $submitted
            ? academic_time::elapsed_effective_hours($courseid, $groupid, $submitted, $graded)
            : 0.0;
        $update = (object) [
            'id'              => (int) $row->id,
            'waitinghours'    => $submitted > 0 ? round(max(0.0, ($graded - $submitted) / 3600.0), 2) : 0.0,
            'effectivehours'  => $hours,
            'effectivedays'   => $submitted > 0 ? day_counter::business_days($submitted, $graded) : null,
            'effectiveasof'   => $now,
            'effectivecalver' => calendar::current_version(),
            'slabucket'       => bucket::for_effective($hours),
            'timemodified'    => $now,
        ];
        $alloc = self::allocation_measures($row, $courseid, $groupid, $submitted, self::marked_at($row));
        if ($alloc['known']) {
            $update->queuehours = $alloc['queuehours'];
            $update->allochours = $alloc['allochours'];
            $update->allocdays = $alloc['allocdays'];
            $update->allocbucket = $alloc['allocbucket'];
        }
        return $update;
    }

    /**
     * Resolve a course-module row, rejecting anything that is not an assign.
     *
     * @param int $cmid
     * @return \stdClass|null Object with id, course and instance.
     */
    private static function resolve_assign_cm(int $cmid): ?\stdClass {
        global $DB;
        $cm = $DB->get_record_sql(
            "SELECT cm.id, cm.course, cm.instance
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
              WHERE cm.id = :cmid",
            ['modname' => 'assign', 'cmid' => $cmid]
        );
        return $cm ?: null;
    }

    /**
     * The submission group a user hands work in under a team assignment.
     *
     * Mirrors `assign::get_submission_group()`: the single group the user
     * belongs to within the activity's grouping, or the default group (0) when
     * they belong to none or to more than one. Returns null when the default
     * group is not allowed to submit, in which case the user has no team.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $courseid
     * @param int $userid
     * @return int|null Group id, 0 for the default group, or null when none applies.
     */
    private static function team_group_for_user(\stdClass $assign, int $courseid, int $userid): ?int {
        $groups = groups_get_all_groups(
            $courseid,
            $userid,
            (int) ($assign->teamsubmissiongroupingid ?? 0),
            'g.id',
            false,
            true
        );
        if (count($groups) === 1) {
            $group = reset($groups);
            return (int) $group->id;
        }
        // Not in exactly one group: mod_assign's default group, unless barred.
        return empty($assign->preventsubmissionnotingroup) ? 0 : null;
    }

    /**
     * Enrolled, active members whose work the given team submission covers.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $courseid
     * @param int $groupid
     * @return array Member user ids.
     */
    private static function team_member_ids(\stdClass $assign, int $courseid, int $groupid): array {
        return self::team_members($assign, $courseid, [$groupid])[$groupid];
    }

    /**
     * The members of several teams of one activity.
     *
     * For a real group that is its membership; for the default group (0) it is
     * every participant who is not in exactly one group of the activity's
     * grouping, which is the same rule core applies in
     * `assign::get_submission_group_members()`. Each participant is resolved
     * as {@see self::team_group_for_user()} resolves one, from the memberships
     * of every candidate read in one query.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $courseid
     * @param int[] $groupids
     * @return array Member user ids by group id, every id asked for present.
     */
    private static function team_members(\stdClass $assign, int $courseid, array $groupids): array {
        global $DB;

        $out = array_fill_keys($groupids, []);
        try {
            $context = \context_course::instance($courseid);
        } catch (\Throwable $e) {
            return $out;
        }
        /* As get_enrolled_sql() writes it, narrowed to the teams: a release asks
         * for one, and reading a course of 100,000 for each student released
         * took half a second. The default team has no membership to narrow by.
         * Core's own group argument would hide members of a group from
         * whoever may not see them. */
        $join = get_enrolled_with_capabilities_join($context, 'bftm', 'mod/assign:submit', 0, true);
        $esql = "SELECT DISTINCT bftmu.id FROM {user} bftmu $join->joins WHERE $join->wheres";
        $params = $join->params;
        if (!in_array(0, $groupids, true)) {
            [$tsql, $tparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'bftt');
            $esql .= " AND bftmu.id IN (SELECT tm.userid FROM {groups_members} tm WHERE tm.groupid $tsql)";
            $params += $tparams;
        }
        $enrolled = $DB->get_fieldset_sql("SELECT e.id FROM ($esql) e", $params);
        if (empty($enrolled)) {
            return $out;
        }
        if (count($enrolled) <= self::LISTED_MEMBERS) {
            // The enrolment and capability joins are not paid twice for a team.
            [$esql, $params] = $DB->get_in_or_equal($enrolled, SQL_PARAMS_NAMED, 'bfte');
            $esql = "SELECT u.id FROM {user} u WHERE u.id $esql";
        }

        $groupsof = self::team_groups_by_user($assign, $context, $esql, $params);
        $defaultgroup = empty($assign->preventsubmissionnotingroup) ? 0 : null;
        foreach ($enrolled as $userid) {
            $userid = (int) $userid;
            $groups = $groupsof[$userid] ?? [];
            $team = count($groups) === 1 ? $groups[0] : $defaultgroup;
            if ($team !== null && array_key_exists($team, $out)) {
                $out[$team][] = $userid;
            }
        }
        return $out;
    }

    /**
     * The groups of the activity's grouping each enrolled participant belongs
     * to, in one query.
     *
     * The bulk form of the per-user lookup in {@see self::team_group_for_user()},
     * and it must return the same groups: those `groups_get_all_groups()`
     * returns for one user with the grouping and participation-only
     * arguments, including its rule that a viewer without
     * `moodle/course:viewhiddengroups` is not shown a group whose membership
     * is hidden from everyone.
     *
     * @param \stdClass $assign The {assign} row.
     * @param \context_course $context
     * @param string $esql The enrolled-users query from get_enrolled_sql().
     * @param array $eparams Its parameters.
     * @return array Group ids keyed by user id; a user in no such group is absent.
     */
    private static function team_groups_by_user(
        \stdClass $assign,
        \context_course $context,
        string $esql,
        array $eparams
    ): array {
        global $DB;

        $params = $eparams + ['bftcourseid' => (int) $context->instanceid];
        $groupingjoin = '';
        $groupingid = (int) ($assign->teamsubmissiongroupingid ?? 0);
        if ($groupingid > 0) {
            $groupingjoin = 'JOIN {groupings_groups} gg ON gg.groupid = g.id AND gg.groupingid = :bftgroupingid';
            $params['bftgroupingid'] = $groupingid;
        }
        $visibility = '';
        if (!has_capability('moodle/course:viewhiddengroups', $context)) {
            [$vsql, $vparams] = $DB->get_in_or_equal(
                [GROUPS_VISIBILITY_ALL, GROUPS_VISIBILITY_MEMBERS, GROUPS_VISIBILITY_OWN],
                SQL_PARAMS_NAMED,
                'bftvis'
            );
            $visibility = "AND g.visibility $vsql";
            $params += $vparams;
        }

        $rs = $DB->get_recordset_sql(
            "SELECT gm.id, gm.userid, gm.groupid
               FROM {groups_members} gm
               JOIN {groups} g ON g.id = gm.groupid
               $groupingjoin
               JOIN ($esql) e ON e.id = gm.userid
              WHERE g.courseid = :bftcourseid
                AND g.participation = 1
                $visibility",
            $params
        );
        $out = [];
        foreach ($rs as $r) {
            $out[(int) $r->userid][] = (int) $r->groupid;
        }
        $rs->close();
        return $out;
    }

    /**
     * Insert one cycle row, tolerating a concurrent writer.
     *
     * The check-then-insert in build_and_store() races against a second request
     * touching the same tuple, and the unique index turns that race into an
     * exception that would abort the teacher's grade save. Outside a
     * transaction it is safe to recover by re-reading; inside one it is not,
     * because a failed INSERT has already poisoned the connection on
     * PostgreSQL, so the exception is rethrown (an event observer's exception
     * becomes a debugging notice).
     *
     * Recovery does not write `$record` over the winner's row: it was derived
     * as if no row existed, so the sticky rules (earliest-wins `timegraded`,
     * the reinstated gradebook `closedsource`/`timeclosed`) never ran and it
     * would discard a response that already reached the student. Instead this
     * returns null and {@see self::build_and_store()} re-derives against the
     * winner's row. On that single retry ($retrying) a blind update is the
     * last resort: adopting the row beats throwing. Both recoveries are pinned
     * by concurrent_insert_test, which makes the read miss a row already there.
     *
     * @param \stdClass $record Fully built ledger record.
     * @param int $cmid
     * @param int $userid
     * @param int $attemptnumber
     * @param int $cycle
     * @param bool $retrying True when the caller has already re-derived once.
     * @return int|null Ledger row id, or null when the caller must re-derive.
     */
    private static function insert_cycle_row(
        \stdClass $record,
        int $cmid,
        int $userid,
        int $attemptnumber,
        int $cycle,
        bool $retrying = false
    ): ?int {
        global $DB;
        try {
            return (int) $DB->insert_record('block_feedback_tracker_sub', $record);
        } catch (\dml_write_exception $e) {
            if ($DB->is_transaction_started()) {
                throw $e;
            }
            if (!$retrying) {
                return null;
            }
            $row = $DB->get_record('block_feedback_tracker_sub', [
                'cmid' => $cmid,
                'userid' => $userid,
                'attemptnumber' => $attemptnumber,
                'cycle' => $cycle,
            ], 'id', MUST_EXIST);
            $record->id = (int) $row->id;
            unset($record->timecreated);
            $DB->update_record('block_feedback_tracker_sub', $record);
            return (int) $row->id;
        }
    }

    /**
     * Whether the activity can carry a numeric mark at all.
     *
     * `assign.grade` is the grade type: greater than zero is a point scale,
     * less than zero is a Moodle scale id, and exactly zero is grade type
     * "None". A "None" activity can never receive a mark, so the ordinary
     * grade-value test would leave every submission pending for ever.
     *
     * @param \stdClass $assign An {assign} row.
     * @return bool
     */
    private static function is_activity_gradable(\stdClass $assign): bool {
        return (float) ($assign->grade ?? 0) != 0.0;
    }

    /**
     * Whether a marking-workflow grade only stops the SLA clock once released.
     *
     * Default off, so an upgrade moves no displayed number: a site that does
     * not use marking workflow is unaffected either way, and a site that does
     * keeps its historical figures until an admin opts in and recomputes. The
     * stored `timereleased` / `timeclosed` / `gradestate` columns are
     * maintained regardless, so turning it on needs no re-derivation of what
     * the student actually saw.
     *
     * @return bool
     */
    private static function release_stops_the_clock(): bool {
        return (int) (get_config('block_feedback_tracker', 'release_stops_clock') ?: 0) === 1;
    }

    /**
     * Stamp a marking-workflow release across every ledger row of one student
     * on one course-module.
     *
     * The upsert only ever touches the current cycle of the latest attempt,
     * but a release covers whatever that student had marked and unreleased —
     * earlier cycles, earlier attempts, a team they have left. mod_assign records no release
     * timestamp of its own, so an unobserved release is lost for good; this
     * writes it wherever it applies while the event is in hand.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $when Observed release instant.
     * @return void
     */
    public static function stamp_release_for_user(int $cmid, int $userid, int $when): void {
        global $DB;

        $params = ['cmid' => $cmid, 'userid' => $userid];
        /* timeclosed and closedsource go through COALESCE: a cycle the
         * gradebook already closed carries a timeclosed with no timereleased,
         * and a plain assignment would move that recorded response later,
         * breaking earliest-wins. The release itself is recorded either way.
         * A raw UPDATE because the DML API has no set-based write of several
         * columns, nor one whose new value reads the row's own. */
        $DB->execute(
            'UPDATE {block_feedback_tracker_sub}
                SET timereleased = :when,
                    timeclosed = COALESCE(timeclosed, :when2),
                    closedsource = COALESCE(closedsource, :src),
                    gradestate = :released
              WHERE cmid = :cmid AND userid = :userid
                AND timemarked IS NOT NULL AND timereleased IS NULL',
            $params + [
                'when' => $when,
                'when2' => $when,
                'src' => gradebook_response::SOURCE_ASSIGN,
                'released' => grading_state::WORKFLOW_RELEASED,
            ]
        );
        /* Only rows the release policy left open are closed here; under the
         * default policy the mark already stopped their clock. Their hours are
         * those of the last hourly pass until then, so they are measured up to
         * the release. */
        $closing = $DB->get_records_select(
            'block_feedback_tracker_sub',
            'cmid = :cmid AND userid = :userid AND timemarked IS NOT NULL AND timegraded IS NULL',
            $params,
            '',
            self::MEASURED_FIELDS
        );
        foreach ($closing as $row) {
            $row->timegraded = $when;
            $update = self::measure_again($row);
            $update->timegraded = $when;
            $DB->update_record('block_feedback_tracker_sub', $update);
        }

        $rows = $DB->get_records(
            'block_feedback_tracker_sub',
            ['cmid' => $cmid, 'userid' => $userid],
            '',
            'id, courseid, groupid'
        );
        $tuples = [];
        foreach ($rows as $row) {
            $tuples[(int) $row->courseid . ':' . (int) $row->groupid] = [
                (int) $row->courseid, (int) $row->groupid,
            ];
        }
        foreach ($tuples as [$courseid, $groupid]) {
            dirty_queue::enqueue($courseid, $groupid, dirty_queue::REASON_GRADE);
        }
    }

    /**
     * Record when marking responsibility for a student landed.
     *
     * `timeallocated` is the first allocation and is sticky — it closes the
     * coordination-queue measurement and must not move on reassignment.
     * `timeallocmarker` tracks the current marker, so someone who inherits a
     * long-queued submission is measured from their own start rather than from
     * a queue they did not cause. The marker id is re-read from core rather
     * than taken from the event payload; see allocated_marker_id().
     *
     * A cycle whose responsible marker is already decided keeps its marker and
     * clock: one with `allocattrib` set (owner decision D1), and an answered
     * one that had a marker, or that nobody was allocated to when it was
     * answered. The new marker did not give that answer; their work is an open
     * cycle or a later one. Only build_and_store() changes them, when the
     * activity withdraws the grade. A missing first allocation is still
     * stamped there, since the queue is not the marker's and the reconciler
     * looks for it; one that the reconciler finds may have been made before
     * the answer, so that one names its marker.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $when Allocation instant, or the moment of discovery when
     *                  reconciled.
     * @param string $source One of the ALLOC_SOURCE_* constants; reconciled
     *                       stamps are accurate only to the sweep period and
     *                       are kept separable for that reason.
     * @return void
     */
    public static function stamp_allocation_for_user(
        int $cmid,
        int $userid,
        int $when,
        string $source = self::ALLOC_SOURCE_OBSERVED
    ): void {
        global $DB;

        $cm = $DB->get_record_sql(
            "SELECT cm.id, cm.course, cm.instance, a.markingworkflow, a.markingallocation,
                    a.markercount, a.optionalmarkercount
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
          LEFT JOIN {assign} a ON a.id = cm.instance
              WHERE cm.id = :cmid",
            ['modname' => 'assign', 'cmid' => $cmid]
        );
        if (!$cm) {
            return;
        }
        $marker = self::allocated_marker_id((int) $cm->instance, $userid, marking_progress::uses_multiple_marking($cm));

        $rows = $DB->get_records(
            'block_feedback_tracker_sub',
            ['cmid' => $cmid, 'userid' => $userid],
            '',
            'id, courseid, groupid, timesubmitted, timegraded, timemarked, timeallocated, allocmarkerid, allocattrib'
        );
        $tuples = [];
        foreach ($rows as $row) {
            $decided = $row->allocattrib !== null || (
                $row->timegraded !== null
                && ($row->timeallocated !== null
                    || ($source === self::ALLOC_SOURCE_OBSERVED && $when > (int) $row->timegraded))
            );
            if ($decided && $row->timeallocated !== null) {
                continue;
            }
            $update = (object) [
                'id' => (int) $row->id,
                'timemodified' => time(),
            ];
            if (!$decided) {
                $update->allocmarkerid = $marker;
            }
            if ($marker > 0) {
                /* allocsource describes how this row's instant was obtained, so
                 * it changes only when an instant does; otherwise a sweep
                 * running with ALLOC_SOURCE_RECONCILED would relabel stamps that
                 * came from a real marker_updated event. */
                $stamped = false;
                if ($row->timeallocated === null) {
                    $update->timeallocated = $when;
                    /* The coordination queue closes now, so measure it now —
                     * the value is final and nothing later can recover it if
                     * the row is rebuilt from a different starting point. The
                     * instant is stamped on answered cycles too, or the
                     * reconciler would keep finding them unstamped, but an
                     * allocation made after the answer measures no queue. */
                    $row->timeallocated = $when;
                    $row->timeallocmarker = $when;
                    $update->queuehours = self::allocation_measures(
                        $row,
                        (int) $row->courseid,
                        (int) $row->groupid,
                        (int) $row->timesubmitted,
                        self::marked_at($row)
                    )['queuehours'];
                    $stamped = true;
                }
                if (!$decided && (int) $row->allocmarkerid !== $marker) {
                    // A new marker starts their own clock; the queue metric stays put.
                    $update->timeallocmarker = $when;
                    $update->allochours = null;
                    $update->allocdays = null;
                    $update->allocbucket = null;
                    $stamped = true;
                }
                /* Either branch recorded an instant (a reassignment's
                 * timeallocmarker included), so the label describes it. */
                if ($stamped) {
                    $update->allocsource = $source;
                }
            }
            $DB->update_record('block_feedback_tracker_sub', $update);
            $tuples[(int) $row->courseid . ':' . (int) $row->groupid] = [
                (int) $row->courseid, (int) $row->groupid,
            ];
        }
        foreach ($tuples as [$courseid, $groupid]) {
            dirty_queue::enqueue($courseid, $groupid, dirty_queue::REASON_SUBMISSION);
        }
    }

    /**
     * Re-attribute every ledger row for a user in a course to whatever group
     * they belong to now. Used when the user joins / leaves a group, and for
     * each user of a deleted group.
     *
     * Enqueues both the old (now-stale) and the new group, unless the caller
     * asks for the groups instead: a walk over many users then enqueues each
     * tuple once rather than once per user.
     *
     * @param int $courseid
     * @param int $userid
     * @param bool $enqueue False to leave the enqueueing to the caller.
     * @return int[] The groups the user's rows reported under before and after,
     *               empty when the user has no row in the course.
     */
    public static function reattribute_user(int $courseid, int $userid, bool $enqueue = true): array {
        global $DB;

        group_resolver::reset_memo();
        $newgroupid = group_resolver::resolve_group_for_user($courseid, $userid);

        $rows = $DB->get_records('block_feedback_tracker_sub', [
            'courseid' => $courseid,
            'userid' => $userid,
        ], '', 'id, groupid');
        if (empty($rows)) {
            return [];
        }

        $now = time();
        $groupids = [$newgroupid => $newgroupid];
        foreach ($rows as $row) {
            $oldid = (int) $row->groupid;
            $groupids[$oldid] = $oldid;
            if ($oldid !== $newgroupid) {
                $DB->update_record('block_feedback_tracker_sub', (object) [
                    'id'           => $row->id,
                    'groupid'      => $newgroupid,
                    'timemodified' => $now,
                ]);
            }
        }

        if ($enqueue) {
            foreach ($groupids as $groupid) {
                dirty_queue::enqueue($courseid, $groupid, dirty_queue::REASON_SUBMISSION);
            }
        }
        return array_values($groupids);
    }

    /**
     * Bring one user's team rows into line with the teams they are in now.
     *
     * A team's hand-in is one row in core and one per member here, written for
     * the members of that moment. Somebody who changes team afterwards answers
     * for the new team's work: an open row of another team goes, and the work
     * the new team has already handed in is offered to the writer, which decides
     * with {@see team_cycles} whether this member gets a row for it. A row
     * already answered is history and stays, a mark not released yet included.
     *
     * Reads are per user and per distinct grouping the course's team activities
     * use, never per member of a team; writes are this user's rows.
     *
     * @param int $courseid
     * @param int $userid
     * @return void
     */
    public static function follow_team(int $courseid, int $userid): void {
        global $DB;
        $assigns = $DB->get_records_sql(
            "SELECT cm.id AS cmid, a.*
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {assign} a ON a.id = cm.instance
              WHERE cm.course = :courseid AND a.teamsubmission = 1",
            ['modname' => 'assign', 'courseid' => $courseid]
        );
        if (!$assigns) {
            return;
        }

        $byrule = [];
        $teams = [];
        foreach ($assigns as $cmid => $assign) {
            $rule = (int) $assign->teamsubmissiongroupingid . ':' . (int) $assign->preventsubmissionnotingroup;
            if (!array_key_exists($rule, $byrule)) {
                $byrule[$rule] = self::team_group_for_user($assign, $courseid, $userid);
            }
            $teams[$cmid] = $byrule[$rule];
        }

        $moved = [];
        $left = [];
        $settled = [];
        $rows = $DB->get_records(
            'block_feedback_tracker_sub',
            ['courseid' => $courseid, 'userid' => $userid],
            'cycle ASC',
            'id, cmid, attemptnumber, cycle, islatest, iscurrent, teamgroupid, timegraded, timemarked, timedismissed'
        );
        foreach ($rows as $row) {
            $cmid = (int) $row->cmid;
            if (!array_key_exists($cmid, $teams) || (int) $row->iscurrent === 0) {
                continue;
            }
            $attempt = $cmid . ':' . (int) $row->attemptnumber;
            $open = team_cycles::answered_at($row) === 0 && $row->timedismissed === null;
            if ($teams[$cmid] !== null && (int) $row->teamgroupid === $teams[$cmid]) {
                // An answer still counts as settled while the activity has not taken its mark back.
                $settled[$attempt] = $open || $row->timemarked === null
                    || self::mark_stands($assigns[$cmid], $userid, (int) $row->attemptnumber);
            } else if ($open && (int) $row->islatest === 1) {
                $moved[] = (int) $row->id;
                $left[$attempt] = $row;
            }
        }
        if ($moved) {
            [$insql, $params] = $DB->get_in_or_equal($moved, SQL_PARAMS_NAMED, 'mv');
            self::delete_rows_and_requeue("id $insql", $params, dirty_queue::REASON_SUBMISSION);
        }
        foreach ($rows as $row) {
            // The answer before the open cycle that went is the member's live row again. Cycles come in order.
            $gone = $left[(int) $row->cmid . ':' . (int) $row->attemptnumber] ?? null;
            if ($gone !== null && (int) $row->cycle < (int) $gone->cycle && $row->timedismissed === null) {
                self::set_current((int) $row->cmid, $userid, (int) $row->attemptnumber, (int) $row->cycle);
            }
        }

        self::join_team_hand_ins($courseid, $userid, $assigns, $teams, array_filter($settled));
    }

    /**
     * Whether the activity still holds a mark for one attempt of a student.
     *
     * @param \stdClass $assign The {assign} row.
     * @param int $userid
     * @param int $attemptnumber
     * @return bool
     */
    private static function mark_stands(\stdClass $assign, int $userid, int $attemptnumber): bool {
        global $DB;
        $grade = $DB->get_field('assign_grades', 'grade', [
            'assignment' => (int) $assign->id,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
        ]);
        return $grade !== false && (!self::is_activity_gradable($assign) || ($grade !== null && (float) $grade >= 0.0));
    }

    /**
     * Write one member's rows for what their teams have already handed in.
     *
     * Nothing older than {@see retention::cutoff()}, the reconciler's rule too:
     * retention may have deleted that row.
     *
     * @param int $courseid
     * @param int $userid
     * @param array $assigns The course's team {assign} rows, by course module id.
     * @param array $teams The user's team in each: a group id, 0 for the default group, null for none.
     * @param array $settled "cmid:attempt" keys whose live row is the team's and needs nothing.
     * @return void
     */
    private static function join_team_hand_ins(
        int $courseid,
        int $userid,
        array $assigns,
        array $teams,
        array $settled
    ): void {
        global $DB;
        $teams = array_filter($teams, static fn($team): bool => $team !== null);
        if (
            !$teams
            || self::should_skip_submitter($courseid, $userid)
            || !is_enrolled(\context_course::instance($courseid), $userid, 'mod/assign:submit', true)
        ) {
            return;
        }
        $cmids = [];
        foreach (array_keys($teams) as $cmid) {
            $cmids[(int) $assigns[$cmid]->id] = $cmid;
        }
        [$asql, $aparams] = $DB->get_in_or_equal(array_keys($cmids), SQL_PARAMS_NAMED, 'as');
        [$gsql, $gparams] = $DB->get_in_or_equal(array_values(array_unique($teams)), SQL_PARAMS_NAMED, 'gr');
        $handins = $DB->get_records_select(
            'assign_submission',
            "assignment $asql AND groupid $gsql AND userid = 0 AND latest = 1 AND status = :status AND timemodified >= :floor",
            $aparams + $gparams + ['status' => submission_status::SUBMITTED, 'floor' => retention::cutoff() ?? 0],
            'id ASC',
            'id, assignment, groupid, attemptnumber, timemodified'
        );
        foreach ($handins as $handin) {
            $cmid = $cmids[(int) $handin->assignment];
            $attemptnumber = (int) $handin->attemptnumber;
            $attempt = $cmid . ':' . $attemptnumber;
            if ((int) $handin->groupid !== $teams[$cmid]) {
                continue;
            }
            if (isset($settled[$attempt])) {
                // Another team's later attempt may have taken the flag off it.
                self::set_islatest($cmid, $userid, $attemptnumber, 1, true);
                continue;
            }
            $grade = $DB->get_record('assign_grades', [
                'assignment' => (int) $handin->assignment,
                'userid' => $userid,
                'attemptnumber' => $attemptnumber,
            ]);
            self::build_and_store(
                (object) ['id' => $cmid, 'course' => $courseid, 'instance' => (int) $handin->assignment],
                $assigns[$cmid],
                $userid,
                $attemptnumber,
                submission_status::SUBMITTED,
                (int) $handin->timemodified,
                1,
                $teams[$cmid],
                $grade ?: null,
                null
            );
        }
    }

    /**
     * Delete every ledger row matching a where clause, then re-enqueue each
     * distinct (course, group) tuple the deletion touched.
     *
     * The tuples are collected before the delete, while the rows still exist,
     * or the rollup would keep its stale totals. Shared by the user-scoped
     * delete methods below.
     *
     * @param string $where SQL predicate over {block_feedback_tracker_sub}.
     * @param array $params Named parameters for the predicate.
     * @param string $reason A dirty_queue REASON_* constant.
     * @return int Rows deleted.
     */
    private static function delete_rows_and_requeue(string $where, array $params, string $reason): int {
        global $DB;

        $rows = $DB->get_records_select(
            'block_feedback_tracker_sub',
            $where,
            $params,
            '',
            'id, courseid, groupid'
        );
        if (empty($rows)) {
            return 0;
        }

        $tuples = [];
        foreach ($rows as $r) {
            $tuples[(int) $r->courseid . ':' . (int) $r->groupid] = [
                (int) $r->courseid, (int) $r->groupid,
            ];
        }

        slot_ledger::delete_for_ledger_where($where, $params);
        $DB->delete_records_select('block_feedback_tracker_sub', $where, $params);

        foreach ($tuples as [$courseid, $groupid]) {
            dirty_queue::enqueue($courseid, $groupid, $reason);
        }
        return count($rows);
    }

    /**
     * Delete one user's ledger rows in one course.
     *
     * Every attempt and every cycle goes, closed ones included. The rows
     * describe a response owed to somebody who is no longer a participant, so
     * keeping them would leave the course's pending counts, priority list and
     * medians answering for work nobody can act on.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $reason A dirty_queue REASON_* constant.
     * @return int Rows deleted.
     */
    public static function delete_for_course_user(
        int $courseid,
        int $userid,
        string $reason = dirty_queue::REASON_SUBMISSION
    ): int {
        if ($courseid <= 0 || $userid <= 0) {
            return 0;
        }
        return self::delete_rows_and_requeue(
            'courseid = :courseid AND userid = :userid',
            ['courseid' => $courseid, 'userid' => $userid],
            $reason
        );
    }

    /**
     * Delete one user's ledger rows across every course.
     *
     * For a deleted account. Rows where the deleted user is only the
     * allocated marker (`allocmarkerid`) are the students' and keep that id,
     * as core keeps `assign_user_flags.allocatedmarker` when it deletes an
     * account; their slot rows as a marker stay with those students' cycles
     * for the same reason. An erasure request clears both through
     * {@see \block_feedback_tracker\privacy\provider::delete_data_for_user()}.
     *
     * @param int $userid
     * @param string $reason A dirty_queue REASON_* constant.
     * @return int Rows deleted.
     */
    public static function delete_for_user(
        int $userid,
        string $reason = dirty_queue::REASON_SUBMISSION
    ): int {
        if ($userid <= 0) {
            return 0;
        }
        return self::delete_rows_and_requeue(
            'userid = :userid',
            ['userid' => $userid],
            $reason
        );
    }

    /**
     * Delete all ledger and slot rows for one course-module and re-enqueue the
     * tuples they belonged to.
     *
     * @param int $cmid
     * @return void
     */
    public static function delete_for_cm(int $cmid): void {
        global $DB;
        $rows = $DB->get_records(
            'block_feedback_tracker_sub',
            ['cmid' => $cmid],
            '',
            'id, courseid, groupid'
        );
        slot_ledger::delete_for_cm($cmid);
        if (empty($rows)) {
            return;
        }
        $DB->delete_records('block_feedback_tracker_sub', ['cmid' => $cmid]);

        $tuples = [];
        foreach ($rows as $row) {
            $tuples[(int) $row->courseid . ':' . (int) $row->groupid] = [
                (int) $row->courseid, (int) $row->groupid,
            ];
        }
        foreach ($tuples as [$courseid, $groupid]) {
            dirty_queue::enqueue($courseid, $groupid, dirty_queue::REASON_BULK);
        }
    }

    /**
     * Delete all ledger, slot, rollup, trend, queue and backfill-cursor rows
     * for one course.
     *
     * @param int $courseid
     * @return void
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;

        slot_ledger::delete_for_course($courseid);
        $DB->delete_records('block_feedback_tracker_sub', ['courseid' => $courseid]);
        $DB->delete_records('block_feedback_tracker_group', ['courseid' => $courseid]);
        $DB->delete_records('block_feedback_tracker_trend', ['courseid' => $courseid]);
        $DB->delete_records('block_feedback_tracker_queue', ['courseid' => $courseid]);
        backfill_cursor::delete($courseid);
    }

    /**
     * Per-request memoised cache for the grader-filter capability check.
     * Keyed by "courseid:userid".
     *
     * @var array<string, bool>
     */
    private static array $skipsubmittermemo = [];

    /**
     * Returns true if the submission for ($courseid, $userid) should be
     * skipped because the submitter actually holds the grading capability
     * — most commonly a role-switched teacher / administrator running an
     * internal test rather than a real student. Gated by the
     * `exclude_grader_submissions` site setting (default ON).
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    private static function should_skip_submitter(int $courseid, int $userid): bool {
        /* Default-ON checkbox: get_config() returns false for a key never
         * saved (a web upgrade leaves it so until upgradesettings.php is
         * saved), so only an explicit '0' turns the filter off. */
        $setting = get_config('block_feedback_tracker', 'exclude_grader_submissions');
        if ($setting !== false && $setting !== null && (string) $setting === '0') {
            return false;
        }
        $key = $courseid . ':' . $userid;
        if (!isset(self::$skipsubmittermemo[$key])) {
            try {
                $context = \context_course::instance($courseid);
                self::$skipsubmittermemo[$key] = has_capability('mod/assign:grade', $context, $userid);
            } catch (\Throwable $e) {
                // Context resolution failure — fail open (record the row).
                self::$skipsubmittermemo[$key] = false;
            }
        }
        return self::$skipsubmittermemo[$key];
    }

    /**
     * Drop the per-request memos (grader filter, allocation-table probe, states that left the marking open and rows
     * answered by a mark they had).
     * Called by tests and by long-running tasks such as reconcile_ledger.
     *
     * @return void
     */
    public static function reset_memos(): void {
        self::$skipsubmittermemo = [];
        self::$hasallocationtable = null;
        self::$leftopen = [];
        self::$stoodby = [];
    }
}
