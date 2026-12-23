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
 * Group-mode access helper.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

/**
 * Resolves which group rows a given user is allowed to see in a course,
 * honouring the course's group mode and the accessallgroups capability.
 *
 * The single decision point for every surface that lists group rows (the
 * block payload, the dashboard via {@see dashboard_scope::sql_visibility()},
 * the reports and their web services), so no surface can show a group
 * another one hides.
 *
 * The course's group mode decides, never an activity's. A group row
 * aggregates every activity of the course, and activities can set different
 * modes, so there is no single activity mode to apply to it; the course mode
 * is the one setting that covers the whole row. Consequently, without
 * `groupmodeforce`, an activity in separate groups in a course that uses no
 * groups shows every group's row.
 *
 * Returned shapes:
 *   - `null`    → unrestricted. NOGROUPS course, or the user holds
 *                 `moodle/site:accessallgroups`. Callers must NOT add any
 *                 group filter to their SQL.
 *   - `int[]`   → the user can see exactly these group IDs (named groups
 *                 only — `groupid = 0` "ungrouped" never appears outside
 *                 NOGROUPS or accessallgroups). An empty array means the
 *                 user has zero group access in this course — callers
 *                 must short-circuit to an empty result.
 */
class group_access {
    /** @var string The course fields the group mode is read from ({@see groups_get_course_groupmode()}). */
    private const COURSE_FIELDS = 'id, groupmode';

    /** @var array Per-process memo keyed by "courseid:userid". */
    private static array $memo = [];

    /** @var array Per-process memo of {@see self::unnamed_group_ids()} keyed by "courseid:userid". */
    private static array $unnamedmemo = [];

    /**
     * Compute the visible group IDs for one (courseid, userid) pair.
     *
     * @param int $courseid
     * @param int $userid
     * @return int[]|null
     */
    public static function visible_group_ids(int $courseid, int $userid): ?array {
        $key = $courseid . ':' . $userid;
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }

        global $DB;
        $course = $DB->get_record('course', ['id' => $courseid], self::COURSE_FIELDS, MUST_EXIST);
        return self::$memo[$key] = self::resolve($course, $userid);
    }

    /**
     * Resolve and memoise the visible groups of many courses for one user, reading the courses in one query.
     *
     * The cross-course surfaces ask for every course of the viewer's dashboard, and a course read each made their
     * cost grow with the viewer's courses. Courses already memoised are not read again; a course that no longer
     * exists is left out, so a later visible_group_ids() call for it fails as it always did.
     *
     * @param int[] $courseids
     * @param int $userid
     * @return void
     */
    public static function prime(array $courseids, int $userid): void {
        global $DB;
        $missing = [];
        foreach ($courseids as $courseid) {
            if (!array_key_exists((int) $courseid . ':' . $userid, self::$memo)) {
                $missing[(int) $courseid] = true;
            }
        }
        if (!$missing) {
            return;
        }
        // The course contexts come in the same query, so resolve() reads none either.
        [$insql, $params] = $DB->get_in_or_equal(array_keys($missing), SQL_PARAMS_NAMED, 'gac');
        $params['gactx'] = CONTEXT_COURSE;
        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        $courses = $DB->get_records_sql(
            "SELECT c.id, c.groupmode, $ctxfields
               FROM {course} c
               JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :gactx
              WHERE c.id $insql",
            $params
        );
        foreach ($courses as $course) {
            \context_helper::preload_from_record($course);
            self::$memo[(int) $course->id . ':' . $userid] = self::resolve($course, $userid);
        }
    }

    /**
     * The visible group IDs for one course record (see the class docblock for the shapes).
     *
     * @param \stdClass $course A course row with COURSE_FIELDS.
     * @param int $userid
     * @return int[]|null
     */
    private static function resolve(\stdClass $course, int $userid): ?array {
        $courseid = (int) $course->id;
        $ctx = \context_course::instance($courseid);
        $groupmode = (int) groups_get_course_groupmode($course);
        // Resolved through dashboard_scope so a full-site grant also lifts the
        // group restriction, on top of moodle/site:accessallgroups.
        $canaccessall = dashboard_scope::can_access_all_groups($ctx, $userid);

        if ($groupmode === NOGROUPS || $canaccessall) {
            return null;
        }

        if ($groupmode === VISIBLEGROUPS) {
            $allnamed = groups_get_all_groups($courseid);
            return array_map(static fn($g) => (int) $g->id, $allnamed);
        }

        // SEPARATEGROUPS — only the user's own groups.
        $usergroupings = groups_get_user_groups($courseid, $userid);
        $own = [];
        foreach ($usergroupings as $gids) {
            foreach ($gids as $gid) {
                $own[(int) $gid] = true;
            }
        }
        return array_keys($own);
    }

    /**
     * True when the user can see everything in the course (NOGROUPS or
     * accessallgroups). Sugar for the common branch.
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    public static function is_unrestricted(int $courseid, int $userid): bool {
        return self::visible_group_ids($courseid, $userid) === null;
    }

    /**
     * True when the user can see the given group in the course.
     * `groupid = 0` ("ungrouped") is visible to unrestricted users only.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $groupid
     * @return bool
     */
    public static function can_see_group(int $courseid, int $userid, int $groupid): bool {
        $visible = self::visible_group_ids($courseid, $userid);
        if ($visible === null) {
            return true;
        }
        return in_array($groupid, $visible, true);
    }

    /**
     * The groups of the course whose names core does not show the user.
     *
     * Asked besides {@see self::visible_group_ids()}: whoever is restricted to
     * no group still gets every group's figures, but reads a hidden group's
     * number instead of its name
     * ({@see \block_feedback_tracker\local\payload\responsiveness_payload::fallback_group_name()}).
     *
     * The rule is groups_get_all_groups()'s, which core's participants page
     * lists groups with. It is asked of the database here: that function
     * answers from a cache of the whole course while core's count of hidden
     * groups is not cached yet.
     *
     * @param int $courseid
     * @param int $userid
     * @return int[] In id order; empty for a holder of moodle/course:viewhiddengroups.
     */
    public static function unnamed_group_ids(int $courseid, int $userid): array {
        global $DB;
        $key = $courseid . ':' . $userid;
        if (array_key_exists($key, self::$unnamedmemo)) {
            return self::$unnamedmemo[$key];
        }
        $ids = [];
        if (!has_capability('moodle/course:viewhiddengroups', \context_course::instance($courseid), $userid)) {
            $ids = $DB->get_fieldset_sql(
                "SELECT g.id
                   FROM {groups} g
              LEFT JOIN {groups_members} gm ON gm.groupid = g.id AND gm.userid = :userid
                  WHERE g.courseid = :courseid
                    AND g.visibility <> :all
                    AND (gm.id IS NULL OR g.visibility NOT IN (:members, :own))
               ORDER BY g.id",
                [
                    'userid' => $userid,
                    'courseid' => $courseid,
                    'all' => GROUPS_VISIBILITY_ALL,
                    'members' => GROUPS_VISIBILITY_MEMBERS,
                    'own' => GROUPS_VISIBILITY_OWN,
                ]
            );
        }
        return self::$unnamedmemo[$key] = array_map('intval', $ids);
    }

    /**
     * Drop the memos. Test helper.
     *
     * @return void
     */
    public static function reset_memo(): void {
        self::$memo = [];
        self::$unnamedmemo = [];
    }
}
