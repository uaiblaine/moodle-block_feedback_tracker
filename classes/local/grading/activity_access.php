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
 * Which activities a viewer is refused inside a course they may see.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\grading;

use block_feedback_tracker\local\sla\dashboard_scope;

/**
 * Finds the activities a site took away from a viewer, one by one.
 *
 * The plugin's capabilities are held for a whole course, and holding them is
 * enough to list its submissions: a coordinator with no grading right anywhere
 * keeps every row. What this class answers is the exception, an activity whose
 * own permissions take from the viewer what the course gives them: opening it
 * (`mod/assign:view`) or grading it (`mod/assign:grade`). An activity hidden
 * from students is refused to a viewer who may not see hidden activities.
 * Whoever sees the whole site through {@see dashboard_scope::sees_all()} is
 * exempt.
 *
 * Every surface that lists submissions or opens one asks this class before it
 * counts. The figures about a whole class do not, and still count these
 * submissions: the totals of the block, of the dashboard and at the top of the
 * course report, which come from the class rollup, and the report's
 * academic-days strip.
 */
final class activity_access {
    /** @var string[] What the course can give and the activity take away. */
    private const CAPABILITIES = ['mod/assign:view', 'mod/assign:grade'];

    /** @var string The capability that shows an activity hidden from students. */
    private const SEE_HIDDEN = 'moodle/course:viewhiddenactivities';

    /**
     * The activities of some courses that are refused to a viewer.
     *
     * @param int[] $courseids
     * @param int $viewerid
     * @return array<int, int> Course module ids, keyed by themselves.
     */
    public static function refused_in_courses(array $courseids, int $viewerid): array {
        return self::refused('cm.course', $courseids, $viewerid);
    }

    /**
     * Whether one activity is refused to a viewer.
     *
     * @param int $cmid
     * @param int $viewerid
     * @return bool
     */
    public static function is_refused(int $cmid, int $viewerid): bool {
        return self::refused('cm.id', [$cmid], $viewerid) !== [];
    }

    /**
     * The refused activities of a scope. One query, which returns only the
     * activities that are hidden, carry a permission of their own or give the
     * viewer a role of their own (whose definition may prohibit), and capability
     * checks for those alone: the usual course has none.
     *
     * @param string $column The {course_modules} column the scope is over.
     * @param int[] $values
     * @param int $viewerid
     * @return array<int, int> Course module ids, keyed by themselves.
     */
    private static function refused(string $column, array $values, int $viewerid): array {
        global $DB;
        if (!$values || dashboard_scope::sees_all($viewerid)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($values, SQL_PARAMS_NAMED, 'scope');
        [$capsql, $capparams] = $DB->get_in_or_equal(
            array_merge(self::CAPABILITIES, [self::SEE_HIDDEN]),
            SQL_PARAMS_NAMED,
            'cap'
        );
        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        $activities = $DB->get_records_sql(
            "SELECT cm.id AS cmid, cm.course, cm.visible, $ctxfields
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :ctxmodule
              WHERE $column $insql
                    AND (cm.visible = 0
                         OR EXISTS (SELECT 1
                                      FROM {role_capabilities} rc
                                     WHERE rc.contextid = ctx.id AND rc.capability $capsql)
                         OR EXISTS (SELECT 1
                                      FROM {role_assignments} ra
                                     WHERE ra.contextid = ctx.id AND ra.userid = :viewerid))",
            $params + $capparams + ['modname' => 'assign', 'ctxmodule' => CONTEXT_MODULE, 'viewerid' => $viewerid]
        );
        $refused = [];
        foreach ($activities as $activity) {
            $cmid = (int) $activity->cmid;
            \context_helper::preload_from_record($activity);
            $context = \context_module::instance($cmid);
            $lost = !$activity->visible && !has_capability(self::SEE_HIDDEN, $context, $viewerid);
            foreach (self::CAPABILITIES as $capability) {
                $lost = $lost || (!has_capability($capability, $context, $viewerid)
                    && has_capability($capability, \context_course::instance((int) $activity->course), $viewerid));
            }
            if ($lost) {
                $refused[$cmid] = $cmid;
            }
        }
        return $refused;
    }
}
