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
 * Tests for graded_recomputer.
 *
 * @package    block_feedback_tracker
 * @category   test
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\sla;

use block_feedback_tracker\external\delete_pause_window;
use block_feedback_tracker\external\save_calendar_day;
use block_feedback_tracker\external\save_pause_window;
use block_feedback_tracker\local\calendar\calendar;
use block_feedback_tracker\task\drain_queue;
use block_feedback_tracker\task\recompute_one;
use block_feedback_tracker\task\recompute_pending;
use block_feedback_tracker\task\remeasure_scope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A calendar correction reaches the graded work of the recent window, and no older one.
 *
 * Every case has work handed in on a Tuesday at 09:00 and answered that Thursday at 09:00, which is two working days
 * of ten hours, until the Wednesday between becomes a holiday.
 */
#[CoversClass(graded_recomputer::class)]
#[CoversClass(remeasure_scope::class)]
final class graded_recomputer_test extends \advanced_testcase {
    /** @var \DateTimeImmutable Midnight of the Wednesday in question. */
    private \DateTimeImmutable $wednesday;

    /**
     * Seed the calendar and pick the Wednesday.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator()->seed_default_platform_calendar();
        $this->setAdminUser();
        $this->wednesday = (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->modify('last wednesday')->modify('-7 days');
    }

    /**
     * The plugin's data generator.
     *
     * @return \block_feedback_tracker_generator
     */
    private function generator(): \block_feedback_tracker_generator {
        return $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
    }

    /**
     * A graded row measured under the calendar as it stands.
     *
     * @param int $courseid
     * @param int $weeksback Whole weeks before the Wednesday's own.
     * @param array $overrides
     * @return int
     */
    private function graded(int $courseid, int $weeksback = 0, array $overrides = []): int {
        $handin = $this->wednesday->modify('-' . (7 * $weeksback) . ' days')->modify('-15 hours')->getTimestamp();
        return $this->generator()->create_ledger_row($overrides + [
            'courseid' => $courseid,
            'timesubmitted' => $handin,
            'timegraded' => $handin + 2 * DAYSECS,
            'timeallocated' => $handin + 3600,
            'timeallocmarker' => $handin + 3600,
            'waitinghours' => 48.0,
            'effectivehours' => 20.0,
            'effectivedays' => 2,
            'queuehours' => 1.0,
            'allochours' => 19.0,
            'allocdays' => 2,
            'slabucket' => 'excellent',
            'allocbucket' => 'excellent',
        ]);
    }

    /**
     * Mark the Wednesday, and those of the weeks before, as holidays through the web service.
     *
     * @param int $weeks
     * @return void
     */
    private function add_holidays(int $weeks = 1): void {
        for ($i = 0; $i < $weeks; $i++) {
            save_calendar_day::execute((int) $this->wednesday->modify('-' . (7 * $i) . ' days')->format('Ymd'), 'holiday', '');
        }
    }

    /**
     * One hour of cron.
     *
     * @return void
     */
    private function run_hour(): void {
        ob_start();
        (new recompute_pending())->execute();
        (new drain_queue())->execute();
        $this->runAdhocTasks(recompute_one::class);
        ob_end_clean();
    }

    /**
     * A holiday entered late corrects the response, the marker's part of it, the marker's slot, the class summary and
     * the stored day; a response older than the window keeps what it was measured as.
     *
     * @return void
     */
    public function test_a_late_holiday_corrects_recent_responses_only(): void {
        global $DB;
        $recent = $this->graded(8101);
        $old = $this->graded(8102, 6);
        $slot = (int) $DB->insert_record('block_feedback_tracker_alloc', (object) [
            'subid' => $recent, 'courseid' => 8101, 'cmid' => 1, 'userid' => 1, 'marker' => 2, 'position' => 1,
            'timeallocated' => $this->wednesday->getTimestamp() - 14 * HOURSECS,
            'timemarked' => $this->wednesday->getTimestamp() + 33 * HOURSECS,
            'markhours' => 19.0, 'markdays' => 2,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        rollup_service::recompute_group(8101, 0);
        $thursday = (int) $this->wednesday->modify('+1 day')->format('Ymd');
        trend_service::recompute_day($thursday);
        site_stats_service::recompute_for_day($thursday);

        $this->add_holidays(7);
        $this->run_hour();

        $row = $DB->get_record('block_feedback_tracker_sub', ['id' => $recent], '*', MUST_EXIST);
        $this->assertEqualsWithDelta(10.0, (float) $row->effectivehours, 0.01);
        $this->assertSame(1, (int) $row->effectivedays);
        $this->assertEqualsWithDelta(48.0, (float) $row->waitinghours, 0.01);
        $this->assertEqualsWithDelta(1.0, (float) $row->queuehours, 0.01);
        $this->assertEqualsWithDelta(9.0, (float) $row->allochours, 0.01);
        $this->assertEqualsWithDelta(
            9.0,
            (float) $DB->get_field('block_feedback_tracker_alloc', 'markhours', ['id' => $slot], MUST_EXIST),
            0.01
        );
        foreach (['trend' => 'medianh_eff', 'site' => 'medianh_eff', 'group' => 'median_eff_h'] as $table => $field) {
            $key = $table === 'group' ? ['courseid' => 8101] : ['day' => $thursday];
            $this->assertEqualsWithDelta(
                10.0,
                (float) $DB->get_field('block_feedback_tracker_' . $table, $field, $key, MUST_EXIST),
                0.01,
                $table
            );
        }

        $row = $DB->get_record('block_feedback_tracker_sub', ['id' => $old], '*', MUST_EXIST);
        $this->assertEqualsWithDelta(20.0, (float) $row->effectivehours, 0.01);
        $this->assertSame(1, (int) $row->effectivecalver);
        // No row is invented for a day the nightly tasks never wrote.
        $this->assertSame(1, $DB->count_records('block_feedback_tracker_trend'));
    }

    /**
     * The correction runs through every batch, then costs nothing until the calendar changes again.
     *
     * @return void
     */
    public function test_a_settled_calendar_is_not_measured_again(): void {
        global $DB;
        foreach (range(1, 5) as $i) {
            $this->graded(8200 + $i);
        }
        $deadline = time() + 60;
        $this->assertSame(0, graded_recomputer::recompute_stale(2, $deadline));

        $this->add_holidays();
        $this->assertSame(5, graded_recomputer::recompute_stale(2, $deadline));
        $this->assertSame(0, graded_recomputer::recompute_stale(2, $deadline));
        $before = $DB->perf_get_writes();
        graded_recomputer::recompute_stale(2, $deadline);
        $this->assertSame($before, $DB->perf_get_writes());
    }

    /**
     * Past its deadline the pass starts nothing, and the next run finishes the work.
     *
     * @return void
     */
    public function test_the_deadline_leaves_the_rest_for_the_next_run(): void {
        global $DB;
        $id = $this->graded(8301);
        $thursday = (int) $this->wednesday->modify('+1 day')->format('Ymd');
        site_stats_service::recompute_for_day($thursday);
        $this->add_holidays();

        $this->assertSame(0, graded_recomputer::recompute_stale(10, time() - 1));
        $this->assertSame('20.00', $DB->get_field('block_feedback_tracker_sub', 'effectivehours', ['id' => $id], MUST_EXIST));

        $this->assertSame(1, graded_recomputer::recompute_stale(10, time() + 60));
        $this->assertSame('10.00', $DB->get_field('block_feedback_tracker_sub', 'effectivehours', ['id' => $id], MUST_EXIST));
        $this->assertSame('10.00', $DB->get_field('block_feedback_tracker_site', 'medianh_eff', ['day' => $thursday], MUST_EXIST));
    }

    /**
     * A calendar that changes before every run, on a site no run can finish, still leaves every row and the stored
     * day corrected: no row and no day waits for all the others.
     *
     * The clock moves one second each time a deadline is asked about, so a run measures two of the six rows.
     *
     * @return void
     */
    public function test_a_calendar_edited_before_every_run_still_reaches_everything(): void {
        global $DB;
        foreach (range(1, 6) as $i) {
            $this->graded(8400 + $i, 0, ['effectiveasof' => time() - DAYSECS]);
        }
        $thursday = (int) $this->wednesday->modify('+1 day')->format('Ymd');
        site_stats_service::recompute_for_day($thursday);
        $this->add_holidays();

        $clock = $this->mock_clock_with_incrementing(1000);
        $first = null;
        for ($run = 0; $run < 20; $run++) {
            calendar::bump_version();
            $done = graded_recomputer::recompute_stale(1, $clock->time() + 9);
            $first ??= $done;
        }

        $this->assertLessThan(6, $first, 'Precondition: one run does not reach every row.');
        $this->assertSame(
            ['10.00'],
            array_values(array_unique($DB->get_fieldset('block_feedback_tracker_sub', 'effectivehours')))
        );
        $this->assertSame('10.00', $DB->get_field('block_feedback_tracker_site', 'medianh_eff', ['day' => $thursday], MUST_EXIST));
    }

    /**
     * The scopes a pause can have in the fixture of two courses, one of them with two groups, and the rows it reaches.
     *
     * @return array
     */
    public static function pause_scopes(): array {
        return [
            'site' => ['site', ['first', 'second', 'other']],
            'course' => ['course', ['first', 'second']],
            'group' => ['group', ['first']],
        ];
    }

    /**
     * Answered work is measured again where the pause applies, and left alone elsewhere.
     *
     * @param string $level
     * @param string[] $reached
     * @return void
     */
    #[DataProvider('pause_scopes')]
    public function test_a_pause_measures_its_own_scope_again(string $level, array $reached): void {
        global $DB;
        [$ids, $scopeids] = $this->scoped_rows();
        $midnight = $this->wednesday->getTimestamp();
        $marks = array_fill_keys($ids, 5);

        save_pause_window::execute(0, $level, $scopeids[$level], 'strike', $midnight, $midnight + DAYSECS);
        $this->run_marking();
        graded_recomputer::recompute_stale(10, time() + 60);

        $hours = $DB->get_records_menu('block_feedback_tracker_sub', null, '', 'id, effectivehours');
        $stamps = $DB->get_records_menu('block_feedback_tracker_sub', null, '', 'id, effectiveasof');
        foreach ($ids as $key => $id) {
            $isreached = in_array($key, $reached, true);
            $this->assertSame($isreached ? '10.00' : '20.00', $hours[$id], $key);
            $this->assertSame(!$isreached, (int) $stamps[$id] === $marks[$id], "Measured again: $key");
        }
    }

    /**
     * A row written after the change by something that had read the pauses before it is measured again too.
     *
     * @return void
     */
    public function test_a_row_written_late_under_the_old_pauses_is_corrected(): void {
        global $DB;
        [$ids, $scopeids] = $this->scoped_rows();
        $before = calendar::current_version();
        $midnight = $this->wednesday->getTimestamp();

        save_pause_window::execute(0, 'course', $scopeids['course'], 'strike', $midnight, $midnight + DAYSECS);
        $DB->set_field('block_feedback_tracker_sub', 'effectivecalver', $before, ['id' => $ids['first']]);
        $task = $DB->get_record('task_adhoc', ['classname' => '\\' . remeasure_scope::class], '*', MUST_EXIST);
        $this->assertGreaterThan(time() + 300, (int) $task->nextruntime, 'The marking waits for what was running.');
        $this->run_marking();
        graded_recomputer::recompute_stale(10, time() + 60);

        $this->assertSame(
            '10.00',
            $DB->get_field('block_feedback_tracker_sub', 'effectivehours', ['id' => $ids['first']], MUST_EXIST)
        );
    }

    /**
     * Deleting the pause of a course that is gone measures nothing again.
     *
     * @return void
     */
    public function test_an_orphan_pause_measures_nothing_again(): void {
        $this->scoped_rows();
        $id = $this->generator()->create_pause_window([
            'scopelevel' => 'course', 'scopeid' => 999999, 'contextid' => 999999,
        ]);
        $before = calendar::current_version();

        delete_pause_window::execute($id);

        $this->assertGreaterThan($before, calendar::current_version(), 'Control: the change was announced.');
        $this->run_marking();
        $this->assertSame(0, graded_recomputer::recompute_stale(10, time() + 60));
    }

    /**
     * Three answered rows: two groups of one course, and another course.
     *
     * @return array The row ids by name and the scope id of each level.
     */
    private function scoped_rows(): array {
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $groups = [];
        foreach (['first', 'second'] as $key) {
            $groups[$key] = (int) $this->getDataGenerator()->create_group(['courseid' => $course->id])->id;
        }
        $ids = [
            'first' => $this->graded((int) $course->id, 0, ['groupid' => $groups['first'], 'effectiveasof' => 5]),
            'second' => $this->graded((int) $course->id, 0, ['groupid' => $groups['second'], 'effectiveasof' => 5]),
            'other' => $this->graded((int) $other->id, 0, ['effectiveasof' => 5]),
        ];
        return [$ids, ['site' => 0, 'course' => (int) $course->id, 'group' => $groups['first']]];
    }

    /**
     * Run what a pause change queued.
     *
     * @return void
     */
    private function run_marking(): void {
        process_memos::reset();
        $this->runAdhocTasks(remeasure_scope::class);
    }
}
