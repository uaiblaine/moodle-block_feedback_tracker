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
 * Grading-state resolver for one mod_assign measurement cycle.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

/**
 * The single decision point for "does this cycle carry a real mark, and has
 * that mark reached the student?".
 *
 * A mark is real when its grade is not null and not negative, as in
 * {@see \assign::get_grading_status()}; that alone rejects the placeholder
 * rows mod_assign auto-creates with grade -1. `grader` is deliberately not
 * tested: restore maps it through get_mappingid(), which stores 0 for an
 * unmapped grader, so a restored genuine grading would read as ungraded.
 *
 * A mark belongs to this cycle when it postdates the hand-in, mirroring the
 * `s.timemodified >= g.timemodified` clause of
 * {@see \assign::count_submissions_need_grading()}, but compared with the
 * cycle's frozen hand-in time rather than the live, mutable submission row.
 *
 * It parts from core where only the date moved: under marking workflow core
 * dates the old mark again when a marker is allocated, when one of several
 * markers marks and when the state changes. {@see self::is_restamped()} tells
 * such a mark by its value.
 */
final class grading_state {
    /** Marking-workflow state in which the grade is visible to the student. */
    public const WORKFLOW_RELEASED = 'released';

    /** Marking-workflow state assumed when no flag row exists yet. */
    public const WORKFLOW_NOTMARKED = 'notmarked';

    /** Marking-workflow state, "Marking completed": from here on the marking is done. */
    private const WORKFLOW_MARKED = 'readyforreview';

    /** @var string[] The marking-workflow states in the order the work goes through them. */
    private const WORKFLOW_ORDER = [
        self::WORKFLOW_NOTMARKED, 'inmarking', self::WORKFLOW_MARKED, 'inreview', 'readyforrelease', self::WORKFLOW_RELEASED,
    ];

    /** @var float Two marks nearer than this are one: {assign_grades}.grade keeps five decimals. */
    private const SAME_MARK = 0.00001;

    /** The value of a grade row without a numeric mark. Mirrors ASSIGN_GRADE_NOT_SET. */
    public const NO_MARK = -1;

    /** The grader of a grade row nobody signed: one core calculated, the empty row it creates, or an imported comment. */
    public const NO_GRADER = -1;

    /** Core grading status: a real mark exists. Mirrors ASSIGN_GRADING_STATUS_GRADED. */
    public const STATUS_GRADED = 'graded';

    /** Core grading status: no real mark. Mirrors ASSIGN_GRADING_STATUS_NOT_GRADED. */
    public const STATUS_NOT_GRADED = 'notgraded';

    /**
     * Resolve the grading state of one measurement cycle.
     *
     * The returned array carries: `hasmark` (bool, a real mark exists at all),
     * `markbelongs` (bool, that mark postdates this cycle's hand-in),
     * `timemarked` (int|null, set only when markbelongs), `isreleased` (bool),
     * `isclosed` (bool, the response actually reached the student),
     * `gradestate` (string, core's own status verbatim) and `usesworkflow`
     * (bool).
     *
     * @param \stdClass $assign An {assign} row; `markingworkflow` and `grade` are read.
     * @param \stdClass|null $grade An {assign_grades} row for this attempt, or null.
     * @param \stdClass|null $flags An {assign_user_flags} row for this user, or null.
     * @param int $timesubmitted This cycle's frozen hand-in time.
     * @param bool $isgradable Whether the activity can carry a numeric mark at all.
     * @param \stdClass|null $earlier What holds the mark the hand-in found ({@see self::is_restamped()}), or null when
     *                                none is known or somebody has stood by it since.
     * @return array Resolved state; see the description for the shape.
     */
    public static function resolve(
        \stdClass $assign,
        ?\stdClass $grade,
        ?\stdClass $flags,
        int $timesubmitted,
        bool $isgradable,
        ?\stdClass $earlier = null
    ): array {
        $gradetime = $grade !== null ? (int) $grade->timemodified : 0;

        if ($isgradable) {
            $hasmark = $grade !== null
                && $gradetime > 0
                && $grade->grade !== null
                && (float) $grade->grade >= 0.0;
            /* Strictly later: core's needs-grading counter treats a tie as
             * still needing grading, because the placeholder grade row copies
             * the submission's timemodified. The grade >= 0 test already
             * rejects placeholders here, but the boundary matches core so both
             * report the same pending count and the reconciler has no
             * difference to chase. */
            $markbelongs = $hasmark && $gradetime > $timesubmitted;
        } else {
            /* Grade type "None": no numeric mark is ever possible, so the
             * grade-value test would leave the row pending for ever. Follow the
             * needs-grading counter instead: any grade row strictly later than
             * the hand-in, which excludes the auto-created placeholder whose
             * timemodified is copied from the submission. */
            $hasmark = $grade !== null && $gradetime > 0;
            $markbelongs = $hasmark && $gradetime > $timesubmitted;
        }
        if ($markbelongs && $earlier !== null && self::is_restamped($assign, $grade, $earlier)) {
            $markbelongs = false;
        }

        /* Under marking workflow the student sees nothing until the state is
         * released, so the cycle closes on release, not on marking. Mirrors
         * the workflow branch of get_grading_status(). */
        $workflow = self::workflow_state($assign, $flags);
        $isreleased = $workflow === null || $workflow === self::WORKFLOW_RELEASED;

        if ($workflow !== null) {
            $gradestate = $workflow;
        } else {
            $gradestate = $hasmark ? self::STATUS_GRADED : self::STATUS_NOT_GRADED;
        }

        return [
            'hasmark' => $hasmark,
            'markbelongs' => $markbelongs,
            'timemarked' => $markbelongs ? $gradetime : null,
            'isreleased' => $isreleased,
            'isclosed' => $markbelongs && $isreleased,
            'gradestate' => $gradestate,
            'usesworkflow' => $workflow !== null,
        ];
    }

    /**
     * The marking-workflow state of a student's work.
     *
     * @param \stdClass $assign An {assign} row; only `markingworkflow` is read.
     * @param \stdClass|null $flags The student's {assign_user_flags} row, or null.
     * @return string|null Null when the activity uses no marking workflow. An empty state, as core seeds the flags row,
     *                     reads as notmarked.
     */
    public static function workflow_state(\stdClass $assign, ?\stdClass $flags): ?string {
        if (empty($assign->markingworkflow)) {
            return null;
        }
        return $flags !== null && !empty($flags->workflowstate) ? (string) $flags->workflowstate : self::WORKFLOW_NOTMARKED;
    }

    /**
     * Whether waiting work has only the mark its hand-in found, whatever that mark's date.
     *
     * The date alone tells a new mark only without marking workflow: there core
     * moves it when a grader saves. Under workflow it moves for reasons that
     * mark nothing, so the value decides.
     *
     * @param \stdClass $assign An {assign} row; `markingworkflow` and `grade`, its maximum, are read.
     * @param \stdClass $grade The {assign_grades} row; only `grade` is read.
     * @param \stdClass $row What the ledger holds: `timemarked` (set once the work was marked for this hand-in),
     *                       `markvalue` (null when no earlier mark is known) and `markmax`.
     * @return bool
     */
    public static function is_restamped(\stdClass $assign, \stdClass $grade, \stdClass $row): bool {
        return $row->timemarked === null && self::is_mark_kept($assign, $grade, $row);
    }

    /**
     * Whether answered work has an answer that its workflow state alone gave, with no grade saved.
     *
     * The grading form saves none when an activity without a numeric grade is
     * released with its comment untouched. The grade row then keeps a date from
     * before the hand-in, which takes nothing back while the mark stands.
     *
     * @param \stdClass $assign An {assign} row; `markingworkflow` and `grade`, its maximum, are read.
     * @param \stdClass $grade The {assign_grades} row; `grade` and `timemodified` are read, both null when there is none.
     * @param \stdClass $row What the ledger holds: `timesubmitted`, `timemarked`, `markvalue` and `markmax`.
     * @return bool
     */
    public static function is_answered_by_its_state(\stdClass $assign, \stdClass $grade, \stdClass $row): bool {
        return $row->timemarked !== null
            && $grade->timemodified !== null
            && (int) $grade->timemodified <= (int) $row->timesubmitted
            && self::is_mark_kept($assign, $grade, $row);
    }

    /**
     * Whether an answered row keeps its answer although the mark is gone.
     *
     * Core clears and deletes grades with no look at the workflow state, released students included. What the student
     * already received stays recorded until the state is taken back. The plugin must have recorded the release itself: a
     * state it finds released beside a missing mark does not say that the student ever had one.
     *
     * The writer and the divergence sweep both ask it, or the sweep would queue such a row on every pass.
     *
     * @param array $state What {@see self::resolve()} makes of the live grade.
     * @param \stdClass $row The ledger row, with timemarked, timereleased and timeclosed.
     * @return bool
     */
    public static function is_kept_without_its_mark(array $state, \stdClass $row): bool {
        return !$state['hasmark']
            && $state['usesworkflow']
            && $state['isreleased']
            && $row->timereleased !== null
            && $row->timeclosed !== null
            && $row->timemarked !== null;
    }

    /**
     * Whether a grade row still holds the mark the ledger knows, in an activity with marking workflow.
     *
     * A mark is the same when its number is, or its share of the maximum, since
     * a new maximum may keep one or the other.
     *
     * @param \stdClass $assign An {assign} row; `markingworkflow` and `grade`, its maximum, are read.
     * @param \stdClass $grade The {assign_grades} row; only `grade` is read.
     * @param \stdClass $row What the ledger holds: `markvalue` (null when no mark is known) and `markmax`.
     * @return bool
     */
    private static function is_mark_kept(\stdClass $assign, \stdClass $grade, \stdClass $row): bool {
        if (empty($assign->markingworkflow) || $row->markvalue === null) {
            return false;
        }
        $earlier = (float) $row->markvalue;
        $now = (float) ($grade->grade ?? self::NO_MARK);
        if (abs($earlier - $now) < self::SAME_MARK) {
            return true;
        }
        $oldmax = (float) $row->markmax;
        $newmax = (float) $assign->grade;
        return $oldmax > 0.0 && $newmax > 0.0 && abs($earlier * $newmax / $oldmax - $now) < self::SAME_MARK;
    }

    /**
     * Whether a change of marking-workflow state says the work is still to be marked: it starts the marking, or sends
     * the work back.
     *
     * @param string|null $before What the ledger had recorded; not always a state, since a row may be older than the
     *                            activity's marking workflow.
     * @param string $after
     * @return bool False when the state did not change, or the one before is not known.
     */
    public static function leaves_marking_open(?string $before, string $after): bool {
        return $before !== $after
            && in_array($before, self::WORKFLOW_ORDER, true)
            && (self::is_before_marking($after) || self::rank($after) < self::rank($before));
    }

    /**
     * Whether a marking-workflow state says the work is still to be marked.
     *
     * @param string $state
     * @return bool
     */
    public static function is_before_marking(string $state): bool {
        return self::rank($state) < self::rank(self::WORKFLOW_MARKED);
    }

    /**
     * Whether a marking-workflow state is one the work reaches after its marking.
     *
     * "Marking completed" is not: core sets it by itself, from the markers' own
     * marks, with the student's grade untouched.
     *
     * @param string $state
     * @return bool
     */
    public static function is_past_marking(string $state): bool {
        return self::rank($state) > self::rank(self::WORKFLOW_MARKED);
    }

    /**
     * The place of a marking-workflow state in the order the work goes through them.
     *
     * @param string|null $state
     * @return int 0 for a state core does not define.
     */
    private static function rank(?string $state): int {
        return (int) array_search($state, self::WORKFLOW_ORDER, true);
    }

    /**
     * Whether a marked cycle is still waiting for a marking-workflow release.
     *
     * True only when a real mark exists for this cycle, the activity uses
     * marking workflow, and the state has not reached released. The teacher
     * who entered the mark is frequently not the one holding
     * mod/assign:releasegrade, so this is surfaced in the UI as an explicit
     * "awaiting release" affordance rather than being silently folded into
     * "graded".
     *
     * @param array $state The array returned by {@see self::resolve()}.
     * @return bool
     */
    public static function is_awaiting_release(array $state): bool {
        return !empty($state['markbelongs'])
            && !empty($state['usesworkflow'])
            && empty($state['isreleased']);
    }
}
