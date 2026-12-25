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
 * Which of a student's ledger cycles a write concerns.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

/**
 * Decides whose work a mark is for when a student has been in more than one team.
 *
 * mod_assign keeps one mark, one release state and one gradebook grade per
 * student, whatever team the work was handed in with. Each ledger cycle
 * records the facts that tell them apart: the team (`teamgroupid`), its hand-in
 * (`timesubmitted`), when the mark was given (`timemarked`), when the clock
 * stopped (`timegraded`) and which surface answered (`closedsource`). The
 * writer, the membership events and the reconciler's selectors all decide
 * through this class, so that none of them asks for a write another refuses.
 *
 * The rules, for the team the student is in now:
 *
 * - Its own cycle is written when it is open, or was answered last.
 * - What it handed in after every other team's answer opens a cycle.
 * - What it had already handed in by then counts as answered with it, as core
 *   counts it, until the activity says otherwise: a mark given since opens a
 *   cycle, unless this team has its answer to that hand-in; a mark taken back
 *   leaves the team's work waiting.
 * - Everything else is history and is left alone.
 *
 * A cycle once open follows core's rule for work that needs grading: a grade
 * row newer than the hand-in answers it. So a release of the old mark, or
 * saving it again in the grading form or in quick grading (to allocate a
 * marker, for instance), answers what the new team handed in after that mark,
 * as it does in the assignment itself.
 */
final class team_cycles {
    /** Write the given row. */
    public const WRITE = 'write';

    /** Open a cycle of its own. */
    public const OPEN = 'open';

    /** Write nothing. */
    public const LEAVE = 'leave';

    /**
     * @var int Seconds between core's stamp on a mark and the history row the same save writes. No move between two
     *          marks fits in it.
     */
    private const SAME_SAVE = 5;

    /**
     * What a write about one attempt of a student does.
     *
     * @param array $rows The attempt's ledger rows, highest cycle first.
     * @param int $teamgroupid The student's team now, 0 for individual work.
     * @param int $handin When that work was last handed in.
     * @param \stdClass $assign The {assign} row.
     * @param \stdClass|null $grade The student's {assign_grades} row, or null.
     * @param \stdClass|null $flags The student's {assign_user_flags} row, or null.
     * @return array action (one of the constants), row (the row to write or left standing, or null), current (whether
     *               the row left is the student's live one), given (when the mark that opens the cycle was given, or
     *               null) and answered (when another team's work was last answered, 0 when none was).
     */
    public static function decide(
        array $rows,
        int $teamgroupid,
        int $handin,
        \stdClass $assign,
        ?\stdClass $grade,
        ?\stdClass $flags
    ): array {
        $highest = reset($rows) ?: null;
        $result = ['action' => self::WRITE, 'row' => $highest, 'current' => false, 'given' => null, 'answered' => 0];
        if ($highest === null) {
            return ['action' => self::OPEN] + $result;
        }
        if ($highest->timedismissed !== null) {
            return ['action' => $handin <= (int) $highest->timedismissed ? self::LEAVE : self::OPEN] + $result;
        }
        if (empty($assign->teamsubmission)) {
            // Individual work, whatever team an older row still names.
            return $result;
        }

        $own = null;
        $last = null;
        $marked = false;
        foreach ($rows as $row) {
            $marked = $marked || $row->timemarked !== null;
            if ((int) $row->teamgroupid === $teamgroupid) {
                $own ??= $row;
                continue;
            }
            if (self::answered_at($row) > ($last === null ? 0 : self::answered_at($last))) {
                $last = $row;
            }
        }
        if ($own !== null && $own->timedismissed !== null) {
            // Dismissed work stays out of every population after another team's cycle too; what came later is judged afresh.
            if ($handin <= (int) $own->timedismissed) {
                return ['action' => self::LEAVE, 'row' => $own] + $result;
            }
            $own = null;
        }
        if ($last === null) {
            return $result;
        }
        $answered = self::answered_at($last);
        $result['answered'] = $answered;
        if ($own !== null && (self::answered_at($own) === 0 || self::answered_at($own) > $answered)) {
            return ['row' => $own] + $result;
        }
        if ($handin > $answered) {
            return self::answered_at($highest) === 0 ? $result : ['action' => self::OPEN] + $result;
        }

        $state = grading_state::resolve($assign, $grade, $flags, 0, (float) ($assign->grade ?? 0) != 0.0);
        if (self::is_withdrawn($last, $state)) {
            return $own !== null ? ['row' => $own] + $result : ['action' => self::OPEN] + $result;
        }
        $unanswered = $own === null || self::answered_at($own) < $handin;
        if ($unanswered && $state['hasmark'] && $state['timemarked'] > $answered) {
            // Where no team was marked in the activity, this one included, any mark is its first.
            $given = $marked
                ? self::given_since((int) $assign->id, (int) $grade->userid, $answered)
                : (int) $state['timemarked'];
            if ($given !== null) {
                return ['action' => self::OPEN, 'given' => min($given, (int) $state['timemarked'])] + $result;
            }
        }
        return [
            'action' => self::LEAVE,
            'row' => $own ?? $highest,
            'current' => self::answered_at($highest) > 0,
        ] + $result;
    }

    /**
     * When a row's work was answered: its mark or the end of its clock, whichever was recorded later.
     *
     * A mark that marking workflow has not released yet counts: it is that
     * team's, although the student does not see it.
     *
     * @param \stdClass $row A ledger row with timegraded and timemarked.
     * @return int Epoch seconds, 0 for open work.
     */
    public static function answered_at(\stdClass $row): int {
        return max((int) $row->timegraded, (int) $row->timemarked);
    }

    /**
     * Whether a gradebook grade was given for the work of a team the student was in before.
     *
     * The gradebook keeps one grade per student and activity, for every
     * attempt, and does not show whose work it is for. For work handed in by the
     * time another team was answered, a grade from before that answer or
     * from before the row was written is taken for the other team's.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $teamgroupid The team of the row.
     * @param int $handin The hand-in of the row.
     * @param int $created When the row was written, or now for a new one.
     * @param int $respondedat When the gradebook grade reached the student.
     * @return bool
     */
    public static function gradebook_is_for_another_team(
        int $cmid,
        int $userid,
        int $teamgroupid,
        int $handin,
        int $created,
        int $respondedat
    ): bool {
        global $DB;
        $answered = 0;
        $rows = $DB->get_records_select(
            'block_feedback_tracker_sub',
            'cmid = :cmid AND userid = :userid AND teamgroupid <> :team',
            ['cmid' => $cmid, 'userid' => $userid, 'team' => $teamgroupid],
            '',
            'id, timegraded, timemarked'
        );
        foreach ($rows as $row) {
            $answered = max($answered, self::answered_at($row));
        }
        return $handin <= $answered && $respondedat <= max($answered, $created);
    }

    /**
     * Whether the activity has taken back the mark a row recorded.
     *
     * A gradebook answer is not the activity's to take back. A released mark
     * is: core clears none in bulk on this version, and a cleared mark means
     * "not answered yet", as it does for a student who never changed team.
     *
     * @param \stdClass $row The answered row.
     * @param array $state The mark now, from {@see grading_state::resolve()}.
     * @return bool
     */
    private static function is_withdrawn(\stdClass $row, array $state): bool {
        return !$state['hasmark']
            && (string) ($row->closedsource ?? '') !== gradebook_response::SOURCE_GRADEBOOK;
    }

    /**
     * When a mark was given after an instant, as the grade history tells it.
     *
     * {assign_grades}.timemodified cannot tell: core restamps it when a grade
     * is released, and when the grading form or quick grading is saved for a
     * workflow state or a marker, with the mark untouched. The gradebook's
     * history keeps the value and the grader of each save, so a mark is new
     * when either changed. Only what the activity pushed for a grader is read:
     * core also records a student's own hand-in, an override and a
     * recalculation there. A value is the same when either the number or its
     * share of the scale is, since a new maximum may keep one or the other.
     *
     * Null also when the history cannot say: it is switched off or pruned, only
     * one mark ever reached the gradebook, or the same teacher gave the same
     * mark. The answer recorded then stands alone.
     *
     * @param int $assignid
     * @param int $userid
     * @param int $since When the earlier mark was recorded.
     * @return int|null
     */
    private static function given_since(int $assignid, int $userid, int $since): ?int {
        global $DB;
        $history = $DB->get_records_sql(
            "SELECT h.id, h.timemodified, h.rawgrade, h.rawgrademin, h.rawgrademax, h.usermodified
               FROM {grade_items} gi
               JOIN {grade_grades_history} h ON h.itemid = gi.id AND h.userid = :userid
              WHERE gi.itemtype = :itemtype AND gi.itemmodule = :itemmodule
                AND gi.iteminstance = :assignid AND gi.itemnumber = 0
                AND h.source = :source AND h.usermodified <> h.userid
           ORDER BY h.timemodified ASC, h.id ASC",
            [
                'userid' => $userid,
                'itemtype' => 'mod',
                'itemmodule' => 'assign',
                'assignid' => $assignid,
                'source' => 'mod/assign',
            ]
        );
        $before = null;
        foreach ($history as $entry) {
            if ((int) $entry->timemodified <= $since + self::SAME_SAVE) {
                $before = $entry->rawgrade === null ? null : $entry;
            } else if ($entry->rawgrade === null) {
                continue;
            } else if ($before === null) {
                // The first value the gradebook got may be the earlier mark, released since.
                $before = $entry;
            } else if (
                (int) $entry->usermodified !== (int) $before->usermodified
                || (abs((float) $entry->rawgrade - (float) $before->rawgrade) > 0.00001
                    && abs(self::share($entry) - self::share($before)) > 0.00001)
            ) {
                return (int) $entry->timemodified;
            }
        }
        return null;
    }

    /**
     * A mark as a share of its scale.
     *
     * @param \stdClass $entry A grade history row.
     * @return float
     */
    private static function share(\stdClass $entry): float {
        $range = (float) $entry->rawgrademax - (float) $entry->rawgrademin;
        return $range > 0.0 ? ((float) $entry->rawgrade - (float) $entry->rawgrademin) / $range : (float) $entry->rawgrade;
    }
}
