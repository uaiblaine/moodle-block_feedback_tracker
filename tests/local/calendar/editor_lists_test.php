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
 * Tests for the lists of the calendar editor page.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\calendar;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * What the calendar editor lists, in which order, and which requests delete.
 */
#[CoversClass(editor_lists::class)]
final class editor_lists_test extends \advanced_testcase {
    /**
     * Fetch the plugin generator.
     *
     * @return \block_feedback_tracker_generator
     */
    private function generator(): \block_feedback_tracker_generator {
        return $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
    }

    /**
     * Drop the request values the page tests plant, which resetAfterTest() does not restore.
     *
     * @return void
     */
    protected function tearDown(): void {
        foreach (['action', 'daydate', 'id', 'sesskey'] as $name) {
            unset($_GET[$name], $_POST[$name]);
        }
        parent::tearDown();
    }

    /**
     * Today and later come first in date order, then the past, latest first.
     *
     * @return void
     */
    public function test_coming_days_are_listed_before_past_ones(): void {
        $this->resetAfterTest();
        foreach ([20250101, 20260610, 20260609, 20271225, 20260701] as $day) {
            $this->generator()->create_calendar_day($day, 'holiday');
        }

        $list = editor_lists::days(0, 20260610);

        $this->assertSame(5, $list['total']);
        $this->assertSame(
            [20260610, 20260701, 20271225, 20260609, 20250101],
            array_map('intval', array_column($list['rows'], 'daydate'))
        );
    }

    /**
     * A pause that is running or has no end counts as current, whenever it began.
     *
     * @return void
     */
    public function test_current_pauses_are_listed_before_past_ones(): void {
        $this->resetAfterTest();
        $now = 1780000000;
        $pauses = [
            'older' => [-900, -800],
            'future' => [100, 200],
            'recent' => [-300, -200],
            'openended' => [-1000, null],
            'running' => [-50, 50],
        ];
        foreach ($pauses as $note => [$start, $end]) {
            $this->generator()->create_pause_window([
                'note' => $note,
                'timestart' => $now + $start,
                'timeend' => $end === null ? null : $now + $end,
            ]);
        }

        $this->assertSame(
            ['openended', 'running', 'future', 'recent', 'older'],
            array_values(array_column(editor_lists::pauses(0, $now)['rows'], 'note'))
        );
    }

    /**
     * Every row is on some page, and a page past the end is the last one.
     *
     * @return void
     */
    public function test_every_row_can_be_reached(): void {
        $this->resetAfterTest();
        $first = new \DateTimeImmutable('2026-01-01');
        for ($i = 0; $i < editor_lists::PER_PAGE + 3; $i++) {
            $this->generator()->create_calendar_day((int) $first->modify("+$i days")->format('Ymd'), 'holiday');
        }

        $pages = [editor_lists::days(0, 20260101), editor_lists::days(1, 20260101)];
        $this->assertCount(editor_lists::PER_PAGE, $pages[0]['rows']);
        $this->assertCount(3, $pages[1]['rows']);
        $this->assertSame([], array_intersect_key($pages[0]['rows'], $pages[1]['rows']));
        $this->assertSame(1, editor_lists::days(99, 20260101)['page'], 'The last page, after its rows were deleted.');
    }

    /**
     * An address with the session key deletes nothing; the button's POST does.
     *
     * @return void
     */
    public function test_only_a_post_deletes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator()->create_calendar_day(20260403, 'holiday');
        $pauseid = $this->generator()->create_pause_window([]);
        $requests = [
            'block_feedback_tracker_cday' => ['action' => 'remove_day', 'daydate' => 20260403],
            'block_feedback_tracker_cpause' => ['action' => 'delete_pause', 'id' => $pauseid],
        ];

        foreach ($requests as $table => $request) {
            $_GET = $request + ['sesskey' => sesskey()] + $_GET;
            $this->open_page();
            $this->assertSame(1, $DB->count_records($table), "GET on $table");
            $_GET = array_diff_key($_GET, $request + ['sesskey' => 1]);

            $_POST = $request + ['sesskey' => 'wrong'];
            $this->open_page();
            $this->assertSame(1, $DB->count_records($table), "POST without the key on $table");

            $_POST = $request + ['sesskey' => sesskey()];
            $this->open_page();
            $this->assertSame(0, $DB->count_records($table), "POST on $table");
            $_POST = [];
        }
    }

    /**
     * Run the page. A deletion may end it in a redirect, which PHPUnit turns into an exception.
     *
     * @return void
     */
    private function open_page(): void {
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE, $USER, $SESSION, $COURSE;
        $PAGE = new \moodle_page();
        $OUTPUT = new \core\output\bootstrap_renderer();
        ob_start();
        try {
            require($CFG->dirroot . '/blocks/feedback_tracker/pages/calendar_editor.php');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('redirect', $e->getMessage());
        } finally {
            ob_end_clean();
        }
    }
}
