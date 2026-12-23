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
 * The one rule for naming a student whose activity is marked anonymously.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\grading;

/**
 * Decides, per activity and viewer, whether a student is anonymous, and what
 * the viewer is given instead of the name.
 *
 * Mirrors mod_assign: {@see \assign::is_blind_marking()} (anonymous
 * submissions on, identities not revealed yet) and {@see \assign::fullname()},
 * which shows a viewer without mod/assign:viewblinddetails "Participant N", N
 * being the id of the student's {assign_user_mapping} row in that assignment.
 * Unlike core's, a viewer with the capability gets the plain name, without the
 * number. The student's group is not hidden, because core does not hide it.
 *
 * Every surface that names a student asks this class: the rows of
 * {@see \block_feedback_tracker\local\sla\submission_browser} and
 * {@see \block_feedback_tracker\external\get_grader_priority_list} through
 * {@see self::identity()}, the grade link through {@see grader_filters}.
 */
final class anonymity {
    /** @var string The capability that sees through anonymous marking. */
    private const CAPABILITY = 'mod/assign:viewblinddetails';

    /** @var int Seconds to wait for another request that is numbering the same activity's students. */
    private const LOCK_WAIT = 2;

    /**
     * Whether an assignment's students are anonymous to the current user.
     *
     * @param \assign $assign
     * @return bool
     */
    public static function hides_names(\assign $assign): bool {
        return $assign->is_blind_marking() && !has_capability(self::CAPABILITY, $assign->get_context());
    }

    /**
     * The activities of a course whose students are anonymous to a viewer.
     *
     * @param int $courseid
     * @param int $viewerid
     * @return array<int, int> Course module ids, keyed by themselves.
     */
    public static function hidden_in_course(int $courseid, int $viewerid): array {
        return self::hidden('cm.course = :scope', ['scope' => $courseid], $viewerid);
    }

    /**
     * Which of these activities have students anonymous to a viewer.
     *
     * @param array $cmids Course module ids; duplicates are ignored.
     * @param int $viewerid
     * @return array<int, int> Course module ids, keyed by themselves.
     */
    public static function hidden_among(array $cmids, int $viewerid): array {
        global $DB;
        if (empty($cmids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique($cmids)), SQL_PARAMS_NAMED, 'scope');
        return self::hidden("cm.id $insql", $params, $viewerid);
    }

    /**
     * The anonymous activities of a scope that a viewer may not see through.
     *
     * @param string $scope SQL condition over `cm`.
     * @param array $params Its parameters.
     * @param int $viewerid
     * @return array<int, int> Course module ids, keyed by themselves.
     */
    private static function hidden(string $scope, array $params, int $viewerid): array {
        global $DB;
        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        $activities = $DB->get_records_sql(
            "SELECT cm.id AS cmid, $ctxfields
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {assign} a ON a.id = cm.instance
          LEFT JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :ctxmodule
              WHERE a.blindmarking <> 0 AND a.revealidentities = 0 AND $scope",
            $params + ['modname' => 'assign', 'ctxmodule' => CONTEXT_MODULE]
        );
        $hidden = [];
        foreach ($activities as $activity) {
            $cmid = (int) $activity->cmid;
            if ($activity->ctxid !== null) {
                \context_helper::preload_from_record($activity);
            }
            if (!has_capability(self::CAPABILITY, \context_module::instance($cmid), $viewerid)) {
                $hidden[$cmid] = $cmid;
            }
        }
        return $hidden;
    }

    /**
     * What each row of a page may say about its student.
     *
     * `userid` is 0 and `blindid` carries the participant number when the
     * student is anonymous, and the other way round when not, so a row never
     * carries both. A student whose number could not be created is
     * "Participant", with neither.
     *
     * @param array $rows Page rows; each needs id, cmid, iteminstance, userid and the fields fullname() reads.
     * @param array $hidden The activities anonymous to the viewer, from {@see self::hidden_in_course()} or
     *                      {@see self::hidden_among()}.
     * @return array Row id => array with userid, blindid and studentname.
     */
    public static function identities(array $rows, array $hidden): array {
        $anonymous = array_filter($rows, static fn(\stdClass $r): bool => isset($hidden[(int) $r->cmid]));
        $numbers = self::participant_numbers($anonymous);
        $label = empty($anonymous) ? '' : get_string('participant', 'assign');
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r->id;
            if (isset($hidden[(int) $r->cmid])) {
                $number = $numbers[$id] ?? 0;
                $out[$id] = [
                    'userid' => 0,
                    'blindid' => $number,
                    'studentname' => $number > 0 ? $label . ' ' . $number : $label,
                ];
            } else {
                $out[$id] = ['userid' => (int) $r->userid, 'blindid' => 0, 'studentname' => fullname($r)];
            }
        }
        return $out;
    }

    /**
     * The participant numbers of a set of rows, read in one query. A student
     * without one gets it here.
     *
     * Core's own {@see \assign::get_uniqueid_for_user_static()} is not used to
     * create them: it writes the activity's active group to $SESSION, which
     * the listing services declare they never change, and numbers the whole
     * class, one query per student, to answer for one of them.
     *
     * @param array $rows Each needs id, iteminstance and userid.
     * @return array<int, int> Row id => number; a row whose number could not be created is left out.
     */
    public static function participant_numbers(array $rows): array {
        if (empty($rows)) {
            return [];
        }
        $wanted = [];
        foreach ($rows as $r) {
            $wanted[(int) $r->iteminstance][(int) $r->userid] = (int) $r->userid;
        }
        $numbers = self::stored_numbers($wanted);
        foreach ($wanted as $assignid => $userids) {
            $missing = array_diff_key($userids, $numbers[$assignid] ?? []);
            if (empty($missing)) {
                continue;
            }
            $created = self::create_numbers($assignid, $missing);
            if ($created === null) {
                // Another request holds the lock: one wait per page is enough.
                break;
            }
            $numbers[$assignid] = ($numbers[$assignid] ?? []) + $created;
        }
        $out = [];
        foreach ($rows as $r) {
            $number = $numbers[(int) $r->iteminstance][(int) $r->userid] ?? 0;
            if ($number > 0) {
                $out[(int) $r->id] = $number;
            }
        }
        return $out;
    }

    /**
     * Read the numbers that exist. {assign_user_mapping} has no unique index,
     * so a student can hold two after a race in core; the lowest is kept, and
     * both open the same student.
     *
     * @param array $wanted Assignment id => user ids.
     * @return array Assignment id => array of user id => number.
     */
    private static function stored_numbers(array $wanted): array {
        global $DB;
        [$asql, $aparams] = $DB->get_in_or_equal(array_keys($wanted), SQL_PARAMS_NAMED, 'ma');
        $userids = array_keys(array_replace(...array_values($wanted)));
        [$usql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'mu');
        $rows = $DB->get_records_sql(
            "SELECT MIN(id) AS participant, assignment, userid
               FROM {assign_user_mapping}
              WHERE assignment $asql AND userid $usql
           GROUP BY assignment, userid",
            $aparams + $uparams
        );
        $numbers = [];
        foreach ($rows as $row) {
            $numbers[(int) $row->assignment][(int) $row->userid] = (int) $row->participant;
        }
        return $numbers;
    }

    /**
     * Number students of one assignment, under a lock: a page asks for its
     * pending rows and its drafts at the same time, and two unguarded
     * requests would number a student twice.
     *
     * The order is shuffled, as core shuffles its own, so the numbers do not
     * follow the order the rows were listed in.
     *
     * @param int $assignid
     * @param array $userids Students without a number, keyed by themselves.
     * @return array|null User id => number, or null when the lock was not obtained.
     */
    private static function create_numbers(int $assignid, array $userids): ?array {
        global $DB;
        $factory = \core\lock\lock_config::get_lock_factory('block_feedback_tracker');
        $lock = $factory->get_lock("blindid_{$assignid}", self::LOCK_WAIT);
        if (!$lock) {
            return null;
        }
        try {
            // Inside a transaction the second look reads the primary database, never a replica that is behind.
            $transaction = $DB->start_delegated_transaction();
            $numbers = self::stored_numbers([$assignid => $userids])[$assignid] ?? [];
            $missing = array_values(array_diff_key($userids, $numbers));
            shuffle($missing);
            foreach ($missing as $userid) {
                $numbers[$userid] = (int) $DB->insert_record(
                    'assign_user_mapping',
                    (object) ['assignment' => $assignid, 'userid' => $userid]
                );
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        return $numbers;
    }
}
