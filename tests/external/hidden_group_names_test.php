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
 * Tests that the names of groups core hides stay out of the plugin's answers.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\external;

use block_feedback_tracker\local\payload\responsiveness_payload;
use block_feedback_tracker\local\sla\group_access;
use block_feedback_tracker\local\sla\submission_browser;
use core_external\external_api;

/**
 * A viewer whom the course's participants page does not show a hidden group
 * gets its number instead of its name from every service that names groups. The
 * course uses no groups, so the viewer is not restricted to any of them.
 *
 * @covers \block_feedback_tracker\local\sla\group_access
 * @covers \block_feedback_tracker\local\payload\responsiveness_payload
 * @covers \block_feedback_tracker\local\sla\submission_browser
 * @covers \block_feedback_tracker\external\get_responsiveness
 * @covers \block_feedback_tracker\external\get_report_scopes
 * @covers \block_feedback_tracker\external\get_pending_submissions
 * @covers \block_feedback_tracker\external\get_graded_submissions
 * @covers \block_feedback_tracker\external\get_grader_priority_list
 * @covers \block_feedback_tracker\external\get_insights
 */
final class hidden_group_names_test extends \advanced_testcase {
    /** @var string The hidden group's name. */
    private const HIDDEN = 'Alpha circle';

    /** @var string The name of the group everybody sees. */
    private const OPEN = 'Beta circle';

    /** @var array The files that read group records and name none, with what they read. */
    private const NAMELESS = [
        'classes/external/save_pause_window.php' => 'The course of the group a pause is saved for.',
        'classes/local/calendar/observer.php' => 'The course of the group a pause was saved for.',
        'classes/local/calendar/pause_lookup.php' => 'Which pauses belong to groups of a course.',
        'classes/local/calendar/paused_aggregator.php' => 'Which pauses belong to groups of a course.',
        'classes/local/grading/grader_filters.php' => 'The id of a group the viewer and the student share.',
        'classes/local/sla/group_resolver.php' => 'The id of the group a submission is counted under.',
        'classes/local/sla/submission_ledger.php' => 'The id of the team a submission belongs to.',
        'classes/task/reconcile_ledger.php' => 'The ids of the teams students are in now.',
    ];

    /** @var \stdClass The tracked course. */
    private \stdClass $course;

    /** @var \stdClass A teacher. */
    private \stdClass $teacher;

    /** @var int[] The group ids, keyed 'hidden' and 'open'. */
    private array $groups = [];

    /**
     * A course with a hidden and an open group, each with a class summary, a
     * waiting and a graded submission, and a teacher who may not see hidden groups.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('block_feedback_tracker');
        $plugin->seed_default_platform_calendar();
        $this->course = $plugin->create_tracked_course(['groupmode' => NOGROUPS]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $assign = $generator->create_module('assign', ['course' => $this->course->id]);
        $specs = [
            'hidden' => [self::HIDDEN, GROUPS_VISIBILITY_NONE, 90.0],
            'open' => [self::OPEN, GROUPS_VISIBILITY_ALL, 80.0],
        ];
        foreach ($specs as $key => [$name, $visibility, $score]) {
            $group = $generator->create_group([
                'courseid' => $this->course->id,
                'name' => $name,
                'visibility' => $visibility,
                'participation' => 0,
            ]);
            $this->groups[$key] = (int) $group->id;
            $where = ['courseid' => (int) $this->course->id, 'groupid' => (int) $group->id];
            $plugin->create_rollup_row($where + ['pending' => 1, 'responsiveness_score' => $score]);
            $student = $generator->create_and_enrol($this->course, 'student');
            foreach ([null, time() - HOURSECS] as $timegraded) {
                $plugin->create_ledger_row($where + [
                    'cmid' => (int) $assign->cmid,
                    'iteminstance' => (int) $assign->id,
                    'userid' => (int) $student->id,
                    'cycle' => $timegraded === null ? 1 : 0,
                    'iscurrent' => $timegraded === null ? 1 : 0,
                    'timesubmitted' => time() - 2 * DAYSECS,
                    'timegraded' => $timegraded,
                    'effectivehours' => 5.0,
                    'slabucket' => 'good',
                ]);
            }
        }
        $this->may_see_hidden_groups(false);
    }

    /**
     * resetAfterTest() does not restore superglobals: drop what the calls plant.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset($_POST['sesskey'], $_GET['courseid'], $_GET['groupid']);
        parent::tearDown();
    }

    /**
     * Give or take the teacher's right to see hidden groups in the course.
     *
     * @param bool $allowed
     * @return void
     */
    private function may_see_hidden_groups(bool $allowed): void {
        global $DB;
        assign_capability(
            'moodle/course:viewhiddengroups',
            $allowed ? CAP_ALLOW : CAP_PROHIBIT,
            (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST),
            \context_course::instance($this->course->id)->id,
            true
        );
        accesslib_clear_all_caches_for_unit_testing();
        group_access::reset_memo();
        $this->setUser($this->teacher);
    }

    /**
     * Call one of the services as the teacher, through core's own entry point.
     *
     * @param string $service Name after the component.
     * @param array $args
     * @return array The service's data.
     */
    private function call(string $service, array $args): array {
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('block_feedback_tracker_' . $service, $args, true);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));
        return $result['data'];
    }

    /**
     * Every service that names groups.
     *
     * @return array [service, extra arguments, takes a course].
     */
    public static function services(): array {
        return [
            'block' => ['get_responsiveness', [], true],
            'report scopes' => ['get_report_scopes', [], true],
            'pending' => ['get_pending_submissions', [], true],
            'graded' => ['get_graded_submissions', [], true],
            'grade now' => ['get_grader_priority_list', ['limit' => 50, 'bucket' => ''], false],
            'insights' => ['get_insights', [], false],
        ];
    }

    /**
     * The hidden group is named by its number, from a cached answer too, and
     * its figures stay. The control is the same call by the same teacher once
     * they may see hidden groups.
     *
     * @dataProvider services
     * @param string $service
     * @param array $args
     * @param bool $takescourse
     * @return void
     */
    public function test_a_hidden_group_is_not_named(string $service, array $args, bool $takescourse): void {
        $args += $takescourse ? ['courseid' => (int) $this->course->id] : [];
        // The fact this follows: core's participants page asks this function for the groups it may show.
        $this->assertArrayNotHasKey(
            $this->groups['hidden'],
            groups_get_all_groups($this->course->id, 0, 0, 'g.*', true)
        );
        $number = responsiveness_payload::fallback_group_name($this->groups['hidden']);

        $json = json_encode($this->call($service, $args));
        $this->assertStringNotContainsString(self::HIDDEN, $json);
        $this->assertStringContainsString($number, $json);

        $this->may_see_hidden_groups(true);
        $json = json_encode($this->call($service, $args));
        $this->assertStringContainsString(self::HIDDEN, $json, 'Control: may see hidden groups.');
        $this->assertStringNotContainsString($number, $json);

        $this->may_see_hidden_groups(false);
        $this->assertStringNotContainsString(self::HIDDEN, json_encode($this->call($service, $args)));
    }

    /**
     * Sorting by class places a hidden group's rows as if it had no name, so
     * the order does not tell it: here its name comes first in the alphabet.
     *
     * @return void
     */
    public function test_the_order_by_class_does_not_tell_a_hidden_name(): void {
        $args = ['courseid' => (int) $this->course->id, 'sort' => 'class', 'order' => 'desc'];
        $order = fn(): array => array_map(
            'intval',
            array_column($this->call('get_pending_submissions', $args)['submissions'], 'groupid')
        );
        global $DB;
        $DB->set_field('groups', 'name', 'Omega circle', ['id' => $this->groups['hidden']]);
        $this->assertSame([$this->groups['open'], $this->groups['hidden']], $order());

        $this->may_see_hidden_groups(true);
        $this->assertSame([$this->groups['hidden'], $this->groups['open']], $order(), 'Control: the name counts.');
    }

    /**
     * The drill-down page names a hidden group by its number too, for the whole course and filtered to that group.
     * The control is the same page once the teacher may see hidden groups.
     *
     * @return void
     */
    public function test_the_drilldown_page_does_not_name_a_hidden_group(): void {
        $number = responsiveness_payload::fallback_group_name($this->groups['hidden']);
        foreach ([0, $this->groups['hidden']] as $groupid) {
            $html = $this->drilldown_page($groupid);
            $this->assertStringNotContainsString(self::HIDDEN, $html);
            $this->assertStringContainsString($number, $html);
        }

        $this->may_see_hidden_groups(true);
        $this->assertStringContainsString(self::HIDDEN, $this->drilldown_page(0), 'Control: may see hidden groups.');
    }

    /**
     * A search meets students and activities only: the name of a hidden group finds nothing, so it cannot be guessed.
     *
     * @return void
     */
    public function test_a_search_does_not_confirm_a_hidden_name(): void {
        $total = fn(string $needle): int => (int) $this->call('get_pending_submissions', [
            'courseid' => (int) $this->course->id,
            'search' => $needle,
        ])['total'];
        $activity = get_fast_modinfo($this->course)->get_instances_of('assign');
        $this->assertSame(2, $total(reset($activity)->name), 'Control: the search finds rows.');
        $this->assertSame(0, $total(self::HIDDEN));
    }

    /**
     * Run pages/group_drilldown.php as the teacher.
     *
     * @param int $groupid The page's group filter, 0 for every group.
     * @return string The page.
     */
    private function drilldown_page(int $groupid): string {
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE, $USER, $SESSION, $COURSE;
        $PAGE = new \moodle_page();
        $OUTPUT = new \core\output\bootstrap_renderer();
        $_GET['courseid'] = (int) $this->course->id;
        $_GET['groupid'] = $groupid;
        ob_start();
        try {
            require($CFG->dirroot . '/blocks/feedback_tracker/pages/group_drilldown.php');
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    /**
     * Every file that reads group records asks which names the viewer may
     * read, or names no group. The files come from the tree, so a new reader
     * is asked for its answer.
     *
     * @return void
     */
    public function test_every_reader_of_groups_asks_for_the_names(): void {
        $reads = '/\{groups\}|->\w+\(\s*\'groups\'|\bgroups_(get_(all_groups|group|group_name|group_by_name'
            . '|activity_allowed_groups|user_groups|course_data)|print_\w+|list_to_menu)\(/';
        $this->assertSame(1, preg_match($reads, '$DB->get_record(\'groups\', [])'), 'Control: a record read.');
        $this->assertSame(1, preg_match($reads, 'groups_get_group_name(7)'), 'Control: a core helper.');

        $root = realpath(__DIR__ . '/../..');
        $files = glob($root . '/*.php');
        foreach (['backup', 'classes', 'cli', 'pages'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir")) as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        $asks = [];
        $silent = [];
        foreach ($files as $path) {
            // Comments name the tables and the rule too: only code counts.
            $code = php_strip_whitespace($path);
            if (preg_match($reads, $code)) {
                $relative = substr($path, strlen($root) + 1);
                if (str_contains($code, 'unnamed_group_ids(')) {
                    $asks[] = $relative;
                } else {
                    $silent[] = $relative;
                }
            }
        }
        sort($silent);
        $this->assertContains('classes/local/sla/submission_browser.php', $asks, 'Control: a file that names groups.');
        $this->assertSame(array_keys(self::NAMELESS), $silent);
    }
}
