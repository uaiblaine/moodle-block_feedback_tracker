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
 * Upgrade steps for Feedback Flow.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade steps for block_feedback_tracker.
 *
 * Versions are numbered in the range of the Moodle version a branch requires
 * (5.2: 20260420XX, 5.1: 20251006XX, 4.5: 20241007XX), so a release for one Moodle version
 * never carries the number of another. The steps of 1.0.0 to 1.1.0 were
 * numbered by date, above every such range: a site that lowered its version
 * to switch numbering would have run them all again, so they were removed.
 * 1.1.0 (2026100902) is the last date-numbered release and the one every
 * existing site switches from; CHANGELOG.md, under 1.2.0, gives the steps.
 *
 * A step added from now on is numbered inside its own branch's range and
 * goes below the schema check.
 *
 * @param int $oldversion The currently-installed plugin version code.
 * @return bool True on success.
 * @throws upgrade_exception When the site never reached 1.1.0.
 */
function xmldb_block_feedback_tracker_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager(); // Loads ddl manager and xmldb classes.

    /* Whether the site went through 1.1.0 is read from the schema, not from
     * $oldversion: switching numbering sets the version by hand, so it says
     * nothing about which steps ran. 1.1.0's last step added this column. */
    $table = new xmldb_table('block_feedback_tracker_sub');
    if (!$dbman->field_exists($table, new xmldb_field('timedismissed'))) {
        throw new upgrade_exception(
            'block_feedback_tracker',
            $oldversion,
            'Upgrade to Feedback Flow 1.1.0 (version 2026100902) first, which '
                . 'runs every earlier upgrade step. Then set the version to the '
                . 'number CHANGELOG.md gives for this branch with '
                . 'admin/cli/cfg.php --component=block_feedback_tracker '
                . '--name=version --set=<number>, and install this release.'
        );
    }

    if ($oldversion < 2026042005) {
        /* How the responsible marker of a multi-marking cycle was decided
         * (owner decision D1). Null on every existing row: nothing was decided
         * by these rules before this version. */
        $table = new xmldb_table('block_feedback_tracker_sub');
        $field = new xmldb_field('allocattrib', XMLDB_TYPE_CHAR, '12', null, null, null, null, 'allocsource');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_block_savepoint(true, 2026042005, 'feedback_tracker');
    }

    if ($oldversion < 2026042006) {
        /* Per-marker attribution on multi-marking activities (owner decision
         * D3): one row per ledger cycle and marker slot. Written out here as
         * it stands at this version rather than read from install.xml. The
         * table, its columns and its indexes are the 5.3 branch's, so a site
         * moving to that branch finds it in place: its own step creates the
         * table only when it is missing. */
        $table = new xmldb_table('block_feedback_tracker_alloc');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('subid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, null);
        $table->add_field('marker', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, null);
        $table->add_field('position', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('optional', XMLDB_TYPE_INTEGER, '1', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeallocated', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, null, null, null);
        $table->add_field('allocsource', XMLDB_TYPE_CHAR, '12', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemarked', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, null, null, null);
        $table->add_field('markhours', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, null);
        $table->add_field('markdays', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, null, null, null);
        $table->add_field('timeremoved', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('uq_sub_marker', XMLDB_INDEX_UNIQUE, ['subid', 'marker']);
        $table->add_index('idx_marker', XMLDB_INDEX_NOTUNIQUE, ['marker']);
        $table->add_index('idx_course_cm', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'cmid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026042006, 'feedback_tracker');
    }

    if ($oldversion < 2026042014) {
        // The reconciler's rule-drift sweep is gone; its keyset cursor is not read any more.
        unset_config('reconcile_cursor_rules', 'block_feedback_tracker');

        upgrade_block_savepoint(true, 2026042014, 'feedback_tracker');
    }

    if ($oldversion < 2026042024) {
        /* A holiday or recess set not to pause the clock no longer opens a
         * weekend. A new calendar version has recent answered work measured
         * under that rule; a site where both pause it has nothing to correct. */
        foreach (['excludeholidays', 'excluderecesses'] as $name) {
            $value = get_config('block_feedback_tracker', $name);
            if ($value !== false && !in_array((string) $value, ['1', 'on', 'true'], true)) {
                $calver = (int) (get_config('block_feedback_tracker', 'calver') ?: 1) + 1;
                set_config('calver', (string) $calver, 'block_feedback_tracker');
                set_config('sitecalver', (string) $calver, 'block_feedback_tracker');
                break;
            }
        }

        upgrade_block_savepoint(true, 2026042024, 'feedback_tracker');
    }

    if ($oldversion < 2026042025) {
        // Nothing read this setting: the wall-clock figures are always shown.
        unset_config('show_perceived_time', 'block_feedback_tracker');

        upgrade_block_savepoint(true, 2026042025, 'feedback_tracker');
    }

    if ($oldversion < 2026042028) {
        /* The mark each cycle was answered with, or found when its work was
         * handed in again. Core gives an old mark a new date with nobody
         * marking, so the value is what tells them apart. */
        $table = new xmldb_table('block_feedback_tracker_sub');
        $fields = [
            new xmldb_field('markvalue', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null, 'timemarked'),
            new xmldb_field('markmax', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'markvalue'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        /* Work waiting now with an earlier mark still dated before it. A row
         * whose mark is later is left unknown: nothing tells any more whether
         * it was given or only dated again. */
        $DB->execute(
            "UPDATE {block_feedback_tracker_sub}
                SET markvalue = (SELECT g.grade
                                   FROM {assign_grades} g
                                  WHERE g.assignment = {block_feedback_tracker_sub}.iteminstance
                                    AND g.userid = {block_feedback_tracker_sub}.userid
                                    AND g.attemptnumber = {block_feedback_tracker_sub}.attemptnumber),
                    markmax = (SELECT a.grade
                                 FROM {assign} a
                                WHERE a.id = {block_feedback_tracker_sub}.iteminstance)
              WHERE timemarked IS NULL
                AND EXISTS (SELECT 1
                              FROM {assign_grades} e
                             WHERE e.assignment = {block_feedback_tracker_sub}.iteminstance
                               AND e.userid = {block_feedback_tracker_sub}.userid
                               AND e.attemptnumber = {block_feedback_tracker_sub}.attemptnumber
                               AND e.grade >= 0
                               AND e.timemodified <= {block_feedback_tracker_sub}.timesubmitted)"
        );

        upgrade_block_savepoint(true, 2026042028, 'feedback_tracker');
    }

    return true;
}
