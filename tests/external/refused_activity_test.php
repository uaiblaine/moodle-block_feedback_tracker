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
 * Tests for activities refused to a viewer who may see the course.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\external;

use block_feedback_tracker\local\grading\activity_access;
use block_feedback_tracker\local\sla\submission_browser;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A site can take one activity away from a teacher. The lists of the plugin
 * leave it out for that teacher and keep it for everybody else.
 */
#[CoversClass(activity_access::class)]
#[CoversClass(submission_browser::class)]
#[CoversClass(get_grader_priority_list::class)]
#[CoversClass(get_pause_timeline::class)]
final class refused_activity_test extends \advanced_testcase {
    /** @var \stdClass The tracked course. */
    private \stdClass $course;

    /** @var int[] Course module ids, keyed 'refused' and 'open'. */
    private array $cmids = [];

    /** @var int[] Pending ledger rows, one per activity, same keys. */
    private array $rows = [];

    /**
     * Two activities, each with one pending and one graded submission.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $plugin = $this->generator();
        $plugin->seed_default_platform_calendar();
        $this->course = $plugin->create_tracked_course();
        foreach (['refused', 'open'] as $key) {
            $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'name' => $key]);
            $this->cmids[$key] = (int) $assign->cmid;
            foreach ([null, time() - HOURSECS] as $graded) {
                $student = $plugin->create_user_in_role((int) $this->course->id, 'student');
                $id = $plugin->create_ledger_row([
                    'courseid' => (int) $this->course->id,
                    'cmid' => (int) $assign->cmid,
                    'iteminstance' => (int) $assign->id,
                    'userid' => (int) $student->id,
                    'timesubmitted' => time() - 2 * DAYSECS,
                    'timegraded' => $graded,
                    'effectivehours' => 5.0,
                    'slabucket' => 'good',
                ]);
                $this->rows[$key] ??= $id;
            }
        }
    }

    /**
     * resetAfterTest() does not restore superglobals.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset($_POST['sesskey']);
        parent::tearDown();
    }

    /**
     * Fetch the plugin generator.
     *
     * @return \block_feedback_tracker_generator
     */
    private function generator(): \block_feedback_tracker_generator {
        return $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
    }

    /**
     * Call a service as a user, through core's own entry point.
     *
     * @param \stdClass $viewer
     * @param string $service Name after the component.
     * @param array $args
     * @return array The whole answer.
     */
    private function call(\stdClass $viewer, string $service, array $args): array {
        $this->setUser($viewer);
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('block_feedback_tracker_' . $service, $args, true);
    }

    /**
     * Assert which activities every surface shows to a user.
     *
     * @param string[] $expected Keys of the activities.
     * @param \stdClass $viewer
     * @return void
     */
    private function assert_activities(array $expected, \stdClass $viewer): void {
        $expectedids = array_values(array_intersect_key($this->cmids, array_flip($expected)));
        $incourse = ['courseid' => (int) $this->course->id];
        $listings = [
            'get_pending_submissions' => $incourse,
            'get_graded_submissions' => $incourse,
            'get_grader_priority_list' => ['limit' => 50],
        ];
        foreach ($listings as $service => $args) {
            $result = $this->call($viewer, $service, $args);
            $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));
            $this->assertEqualsCanonicalizing(
                $expectedids,
                array_column($result['data']['submissions'], 'cmid'),
                $service
            );
            if (isset($result['data']['total'])) {
                $this->assertSame(count($expected), $result['data']['total'], "$service counts what it lists.");
            }
        }
        foreach ($this->rows as $key => $id) {
            $result = $this->call($viewer, 'get_pause_timeline', ['submissionid' => $id]);
            $this->assertSame(!in_array($key, $expected, true), $result['error'], "Timeline of the $key activity");
            if ($result['error']) {
                $this->assertSame('nopermissions', $result['exception']->errorcode);
            }
        }
    }

    /**
     * What an activity can take from a teacher.
     *
     * @return array
     */
    public static function refusals(): array {
        return [
            'opening it' => ['mod/assign:view'],
            'grading it' => ['mod/assign:grade'],
        ];
    }

    /**
     * An override in the activity removes its rows, and only from the role it names.
     *
     * @param string $capability
     * @return void
     */
    #[DataProvider('refusals')]
    public function test_an_override_leaves_the_activity_out(string $capability): void {
        $teacher = $this->generator()->create_user_in_role((int) $this->course->id, 'editingteacher');
        $manager = $this->generator()->create_user_in_role((int) $this->course->id, 'manager');
        $this->assert_activities(['refused', 'open'], $teacher);

        $context = \context_module::instance($this->cmids['refused']);
        $this->generator()->deny_capability($capability, $context, 'editingteacher');

        $this->assert_activities(['open'], $teacher);
        $this->assert_activities(['refused', 'open'], $manager);
    }

    /**
     * A hidden activity is left out for a teacher who may not see hidden activities.
     *
     * @return void
     */
    public function test_a_hidden_activity_follows_its_capability(): void {
        global $DB;
        $teacher = $this->generator()->create_user_in_role((int) $this->course->id, 'editingteacher');
        $DB->set_field('course_modules', 'visible', 0, ['id' => $this->cmids['refused']]);
        $this->assert_activities(['refused', 'open'], $teacher);

        $context = \context_course::instance($this->course->id);
        $this->generator()->deny_capability('moodle/course:viewhiddenactivities', $context, 'editingteacher');

        $this->assert_activities(['open'], $teacher);
    }

    /**
     * A coordinator who may grade nowhere is refused nothing: the course never gave the right the activity takes.
     *
     * @return void
     */
    public function test_a_viewer_with_no_grading_right_keeps_every_activity(): void {
        $course = \context_course::instance($this->course->id);
        $teacher = $this->generator()->create_user_in_role((int) $this->course->id, 'editingteacher');
        $this->generator()->deny_capability('mod/assign:grade', $course, 'editingteacher');
        $this->generator()->deny_capability(
            'mod/assign:grade',
            \context_module::instance($this->cmids['refused']),
            'editingteacher'
        );
        $this->assertFalse(has_capability('mod/assign:grade', $course, $teacher));

        $this->assert_activities(['refused', 'open'], $teacher);
    }

    /**
     * A role given in the activity itself can take the right away with no override there.
     *
     * @return void
     */
    public function test_a_role_given_in_the_activity_leaves_it_out(): void {
        $teacher = $this->generator()->create_user_in_role((int) $this->course->id, 'editingteacher');
        $colleague = $this->generator()->create_user_in_role((int) $this->course->id, 'editingteacher');
        $roleid = create_role('No grading here', 'nogradinghere', '');
        assign_capability('mod/assign:grade', CAP_PROHIBIT, $roleid, \context_system::instance()->id);
        $this->assert_activities(['refused', 'open'], $teacher);

        role_assign($roleid, $teacher->id, \context_module::instance($this->cmids['refused'])->id);

        $this->assert_activities(['open'], $teacher);
        $this->assert_activities(['refused', 'open'], $colleague);
    }
}
