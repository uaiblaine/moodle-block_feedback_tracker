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
 * Tests for the bulk_import_calendar external function + csv_importer.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\external;

use block_feedback_tracker\local\calendar\csv_importer;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the bulk_import_calendar external function and CSV importer.
 */
#[CoversClass(bulk_import_calendar::class)]
#[CoversClass(csv_importer::class)]
final class bulk_import_calendar_test extends \advanced_testcase {
    /**
     * A pasted CSV with mixed valid and malformed rows: valid rows save,
     * malformed rows are reported back with line numbers and reasons.
     */
    public function test_mixed_csv_partial_save_and_per_line_errors(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // The ";" line splits into two empty fields and is reported as a
        // malformed row, not skipped; only empty lines and lines starting
        // with "#" are skipped.
        $csv = <<<CSV
2026-04-03, holiday, Good Friday
2026-04-06, holiday, Easter Monday
2026-13-99, holiday, Bad date
2026-05-25, holiday, Memorial Day
2026-06-01, banana, Bad type
not a date at all
2026-07-04, recess, Mid-year break
;
# comment line, ignored
CSV;

        $result = bulk_import_calendar::execute($csv);
        $result = external_api::clean_returnvalue(bulk_import_calendar::execute_returns(), $result);

        $this->assertTrue($result['success']);
        $this->assertSame(4, $result['saved']);
        $this->assertCount(4, $result['errors']);

        $errorlines = array_column($result['errors'], 'line');
        $this->assertContains(3, $errorlines);
        $this->assertContains(5, $errorlines);
        $this->assertContains(6, $errorlines);
        $this->assertContains(8, $errorlines);

        global $DB;
        $rows = $DB->get_records('block_feedback_tracker_cday', null, 'daydate ASC');
        $this->assertCount(4, $rows);
        $dates = array_map(static fn($r) => (int) $r->daydate, array_values($rows));
        $this->assertSame([20260403, 20260406, 20260525, 20260704], $dates);
    }

    /**
     * Re-importing the same date updates the existing row rather than
     * inserting a duplicate (unique key on daydate).
     */
    public function test_reimport_upserts_existing_dates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        bulk_import_calendar::execute("2026-04-03, holiday, First note");
        bulk_import_calendar::execute("2026-04-03, recess, Second note");

        global $DB;
        $rows = $DB->get_records('block_feedback_tracker_cday', ['daydate' => 20260403]);
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertSame('recess', $row->daytype);
        $this->assertSame('Second note', $row->note);
    }

    /**
     * A successful import bumps the calver via the cal_day_updated event +
     * calendar observer.
     */
    public function test_calver_bumps_on_save(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('calver', '5', 'block_feedback_tracker');

        $result = bulk_import_calendar::execute("2026-04-03, holiday, X");
        $result = external_api::clean_returnvalue(bulk_import_calendar::execute_returns(), $result);

        $this->assertGreaterThan(5, $result['calver']);
    }

    /**
     * The import is gated by managecalendar at system context; a course role
     * is not a way in.
     *
     * @return void
     */
    public function test_teacher_without_managecalendar_is_refused(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $this->expectException(\required_capability_exception::class);
        bulk_import_calendar::execute("daydate,daytype\n20260601,holiday\n");
    }

    /**
     * A line the database refuses is reported, and the lines saved around it are still announced: the figures
     * are measured again only when the event fires.
     *
     * The refusal is real. The day is written first and its read answered with nothing, as when somebody saves
     * the same day meanwhile, so the insert meets the unique index.
     *
     * @return void
     */
    public function test_saved_lines_are_announced_when_a_later_one_fails(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker')
            ->create_calendar_day(20260404, 'recess', 'Theirs');

        $real = $DB;
        $copy = $this->getMockBuilder(get_class($real))
            ->disableOriginalConstructor()
            ->onlyMethods(['get_record', 'dispose'])
            ->getMock();
        for ($class = new \ReflectionClass($real); $class !== false; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                if (!$property->isStatic() && $property->isInitialized($real)) {
                    $property->setValue($copy, $property->getValue($real));
                }
            }
        }
        $copy->method('get_record')->willReturnCallback(
            static fn(...$args) => $args[0] === 'block_feedback_tracker_cday' ? false : $real->get_record(...$args)
        );
        $sink = $this->redirectEvents();
        $DB = $copy;
        try {
            $result = bulk_import_calendar::execute("2026-04-03, holiday\n2026-04-04, holiday\n2026-04-05, holiday");
        } finally {
            $DB = $real;
        }

        $this->assertSame(2, $result['saved']);
        $this->assertSame([2], array_column($result['errors'], 'line'));
        $this->assertSame(
            'recess',
            $DB->get_field('block_feedback_tracker_cday', 'daytype', ['daydate' => 20260404])
        );
        $saved = array_filter(
            $sink->get_events(),
            static fn($event) => $event instanceof \block_feedback_tracker\event\cal_day_updated
        );
        $this->assertCount(1, $saved);
        $this->assertSame(2, reset($saved)->other['saved']);
    }
}
