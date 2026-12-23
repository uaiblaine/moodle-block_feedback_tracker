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
 * Tests that no surface names a student whose activity is marked anonymously.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\external;

use block_feedback_tracker\fixtures\overtaken_lock_factory;
use block_feedback_tracker\local\grading\anonymity;
use block_feedback_tracker\local\sla\dashboard_scope;
use block_feedback_tracker\local\sla\submission_browser;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once(__DIR__ . '/../fixtures/overtaken_lock_factory.php');

/**
 * Pins the anonymous-marking rule on every service that lists submissions: a
 * viewer core shows "Participant N" gets that and nothing else about the
 * student, while a viewer who may see identities, and everybody once they are
 * revealed, gets the real name.
 */
#[CoversClass(anonymity::class)]
#[CoversClass(submission_browser::class)]
#[CoversClass(get_pending_submissions::class)]
#[CoversClass(get_graded_submissions::class)]
#[CoversClass(get_grader_priority_list::class)]
final class anonymous_marking_test extends \advanced_testcase {
    /** @var \stdClass The tracked course. */
    private \stdClass $course;

    /** @var \stdClass A teacher, whom core shows participant numbers. */
    private \stdClass $teacher;

    /** @var \stdClass A manager, who holds mod/assign:viewblinddetails. */
    private \stdClass $manager;

    /** @var \stdClass[] The students, keyed by a short name. */
    private array $students = [];

    /** @var \stdClass[] The activities, keyed 'blind' and 'open'. */
    private array $assigns = [];

    /**
     * One tracked course with an anonymous and a normal assignment. The
     * anonymous students' participant numbers run against the alphabet.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('block_feedback_tracker');
        $plugin->seed_default_platform_calendar();
        $this->course = $plugin->create_tracked_course();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->manager = $generator->create_and_enrol($this->course, 'manager');
        foreach (['first' => ['Alma', 'Aardvarkson'], 'last' => ['Zeno', 'Zygmuntson']] as $key => [$first, $last]) {
            $this->students[$key] = $generator->create_and_enrol(
                $this->course,
                'student',
                ['firstname' => $first, 'lastname' => $last]
            );
        }
        $this->assigns['blind'] = $this->create_assign('Hidden essay', ['blindmarking' => 1]);
        $this->assigns['open'] = $this->create_assign('Plain essay', []);
        dashboard_scope::reset_memo();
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
     * Create an assignment, with its course module id as `cmid`.
     *
     * @param string $name
     * @param array $options
     * @return \stdClass
     */
    private function create_assign(string $name, array $options): \stdClass {
        return $this->getDataGenerator()->create_module(
            'assign',
            ['course' => $this->course->id, 'name' => $name] + $options
        );
    }

    /**
     * Write one ledger row.
     *
     * @param string $activity Key of the activity.
     * @param string $student Key of the student.
     * @param array $overrides
     * @return int The ledger row id.
     */
    private function add_row(string $activity, string $student, array $overrides = []): int {
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
        return $plugin->create_ledger_row($overrides + [
            'courseid' => (int) $this->course->id,
            'cmid' => (int) $this->assigns[$activity]->cmid,
            'iteminstance' => (int) $this->assigns[$activity]->id,
            'userid' => (int) $this->students[$student]->id,
            'timesubmitted' => time() - 2 * DAYSECS,
            'effectivehours' => 5.0,
            'waitinghours' => 6.0,
            'slabucket' => 'good',
        ]);
    }

    /**
     * Give a student a participant number in the anonymous activity.
     *
     * @param string $student Key of the student.
     * @return int The number.
     */
    private function number(string $student): int {
        global $DB;
        return (int) $DB->insert_record('assign_user_mapping', (object) [
            'assignment' => (int) $this->assigns['blind']->id,
            'userid' => (int) $this->students[$student]->id,
        ]);
    }

    /**
     * Call one of the services as a user, through core's own entry point.
     *
     * @param \stdClass $viewer
     * @param string $service Name after the component.
     * @param array $args
     * @return array The service's data.
     */
    private function call(\stdClass $viewer, string $service, array $args): array {
        $this->setUser($viewer);
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('block_feedback_tracker_' . $service, $args, true);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));
        return $result['data'];
    }

    /**
     * The arguments of a listing of the fixture's course.
     *
     * @param array $extra
     * @return array
     */
    private function in_course(array $extra = []): array {
        return ['courseid' => (int) $this->course->id] + $extra;
    }

    /**
     * Every service that lists submissions, in every mode.
     *
     * @return array [service, extra arguments, takes a course, ledger overrides].
     */
    public static function listings(): array {
        return [
            'pending' => ['get_pending_submissions', [], true, []],
            'drafts' => ['get_pending_submissions', ['status' => 'draft'], true, ['submissionstatus' => 'draft']],
            'graded' => ['get_graded_submissions', [], true, ['timegraded' => time() - DAYSECS]],
            'grade now' => ['get_grader_priority_list', ['limit' => 50, 'bucket' => ''], false, []],
        ];
    }

    /**
     * In every listing a teacher gets the participant number and nothing that
     * identifies the student, next to a normal activity's named row. The
     * controls are the manager's view of the same rows and the teacher's own
     * once the identities are revealed.
     *
     * @param string $service
     * @param array $args
     * @param bool $takescourse
     * @param array $overrides
     * @return void
     */
    #[DataProvider('listings')]
    public function test_no_listing_names_an_anonymous_student(
        string $service,
        array $args,
        bool $takescourse,
        array $overrides
    ): void {
        global $DB;
        $number = $this->number('last');
        $hidden = $this->add_row('blind', 'last', $overrides);
        $named = $this->add_row('open', 'first', $overrides);
        $args = $takescourse ? $this->in_course($args) : $args;
        $student = $this->students['last'];

        $data = $this->call($this->teacher, $service, $args);
        $rows = array_column($data['submissions'], null, 'submissionid');
        $this->assertCount(2, $rows);
        $this->assertSame(get_string('participant', 'assign') . ' ' . $number, $rows[$hidden]['studentname']);
        $this->assertSame(0, (int) $rows[$hidden]['userid']);
        $this->assertSame($number, (int) $rows[$hidden]['blindid']);
        $json = json_encode($data);
        $this->assertStringNotContainsString('Zygmuntson', $json);
        $this->assertStringNotContainsString('Zeno', $json);
        $this->assertNotContains((int) $student->id, array_map('intval', array_column($rows, 'userid')));
        // The normal activity's row in the same answer keeps its name.
        $this->assertSame('Alma Aardvarkson', $rows[$named]['studentname']);
        $this->assertSame((int) $this->students['first']->id, (int) $rows[$named]['userid']);
        $this->assertSame(0, (int) $rows[$named]['blindid']);

        $rows = array_column($this->call($this->manager, $service, $args)['submissions'], null, 'submissionid');
        $this->assertSame('Zeno Zygmuntson', $rows[$hidden]['studentname'], 'Control: may see identities.');
        $this->assertSame((int) $student->id, (int) $rows[$hidden]['userid']);
        $this->assertSame(0, (int) $rows[$hidden]['blindid']);

        $DB->set_field('assign', 'revealidentities', 1, ['id' => $this->assigns['blind']->id]);
        $rows = array_column($this->call($this->teacher, $service, $args)['submissions'], null, 'submissionid');
        $this->assertSame('Zeno Zygmuntson', $rows[$hidden]['studentname'], 'Control: identities revealed.');
        $this->assertSame((int) $student->id, (int) $rows[$hidden]['userid']);
    }

    /**
     * The drill-down page prints the participant number, not the name.
     *
     * @return void
     */
    public function test_the_drilldown_page_does_not_name_an_anonymous_student(): void {
        $label = get_string('participant', 'assign') . ' ' . $this->number('last');
        $this->add_row('blind', 'last');

        $html = $this->drilldown_page($this->teacher);
        $this->assertStringContainsString($label, $html);
        $this->assertStringNotContainsString('Zygmuntson', $html);

        $this->assertStringContainsString('Zygmuntson', $this->drilldown_page($this->manager), 'Control.');
    }

    /**
     * Run pages/group_drilldown.php as a user.
     *
     * @param \stdClass $viewer
     * @return string The page.
     */
    private function drilldown_page(\stdClass $viewer): string {
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE, $USER, $SESSION, $COURSE;
        $this->setUser($viewer);
        $PAGE = new \moodle_page();
        $OUTPUT = new \core\output\bootstrap_renderer();
        $_GET['courseid'] = (int) $this->course->id;
        $_GET['groupid'] = 0;
        ob_start();
        try {
            require($CFG->dirroot . '/blocks/feedback_tracker/pages/group_drilldown.php');
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    /**
     * A name search finds no anonymous row, neither in the list nor in the
     * total or the band counts, while it finds the same student in a normal
     * activity. The activity's own name still finds the anonymous row.
     *
     * @return void
     */
    public function test_a_name_search_does_not_reach_an_anonymous_row(): void {
        $this->number('last');
        $hidden = $this->add_row('blind', 'last');
        $search = fn(\stdClass $viewer, string $needle): array => $this->call(
            $viewer,
            'get_pending_submissions',
            $this->in_course(['search' => $needle])
        );

        $data = $search($this->teacher, 'Zygmuntson');
        $this->assertSame([], $data['submissions']);
        $this->assertSame(0, (int) $data['total']);
        $this->assertSame(0, array_sum(array_map('intval', $data['counts'])));
        $this->assertSame(1, (int) $search($this->manager, 'Zygmuntson')['total'], 'Control: may see identities.');

        $named = $this->add_row('open', 'last');
        $data = $search($this->teacher, 'Zygmuntson');
        $this->assertSame([$named], array_map('intval', array_column($data['submissions'], 'submissionid')));

        $data = $search($this->teacher, 'Hidden essay');
        $this->assertSame([$hidden], array_map('intval', array_column($data['submissions'], 'submissionid')));
    }

    /**
     * Sorted by student, anonymous rows follow the named ones in the order of
     * their participant numbers, whatever the real names are.
     *
     * @return void
     */
    public function test_sorting_by_student_orders_anonymous_rows_by_number(): void {
        global $DB;
        // The numbers run against the alphabet, and so do the ledger ids of the anonymous rows.
        $low = $this->number('last');
        $high = $this->number('first');
        $this->assertGreaterThan($low, $high);
        $hiddenhigh = $this->add_row('blind', 'first');
        $hiddenlow = $this->add_row('blind', 'last');
        $namedlast = $this->add_row('open', 'last');
        $namedfirst = $this->add_row('open', 'first');
        $order = fn(\stdClass $viewer, string $direction): array => array_map('intval', array_column(
            $this->call(
                $viewer,
                'get_pending_submissions',
                $this->in_course(['sort' => 'student', 'order' => $direction])
            )['submissions'],
            'submissionid'
        ));

        $ascending = [$namedfirst, $namedlast, $hiddenlow, $hiddenhigh];
        $descending = [$namedlast, $namedfirst, $hiddenhigh, $hiddenlow];
        $this->assertSame($ascending, $order($this->teacher, 'asc'));
        $this->assertSame($descending, $order($this->teacher, 'desc'));
        $this->assertSame(
            [$hiddenhigh, $namedfirst, $hiddenlow, $namedlast],
            $order($this->manager, 'asc'),
            'Control: whoever sees the names gets them in order.'
        );

        // Swapping the two real names moves the named rows and leaves the anonymous ones where they were.
        $DB->set_field('user', 'lastname', 'Zzz', ['id' => $this->students['first']->id]);
        $this->assertSame([$namedlast, $namedfirst, $hiddenlow, $hiddenhigh], $order($this->teacher, 'asc'));
    }

    /**
     * A listed student with no participant number yet gets one, once, and it
     * is the number core uses. Nobody who is not on the page gets one.
     *
     * @return void
     */
    public function test_a_missing_number_is_created_once_for_the_listed_rows_only(): void {
        global $DB;
        $this->add_row('blind', 'last');
        $assignid = (int) $this->assigns['blind']->id;
        $this->assertSame(0, $DB->count_records('assign_user_mapping', ['assignment' => $assignid]));

        $first = $this->call($this->teacher, 'get_pending_submissions', $this->in_course())['submissions'][0];
        $second = $this->call($this->teacher, 'get_grader_priority_list', ['limit' => 10])['submissions'][0];

        $this->assertGreaterThan(0, (int) $first['blindid']);
        $this->assertSame((int) $first['blindid'], (int) $second['blindid']);
        $this->assertSame(
            (int) $first['blindid'],
            (int) \assign::get_uniqueid_for_user_static($assignid, (int) $this->students['last']->id)
        );
        $this->assertSame(1, $DB->count_records('assign_user_mapping', ['assignment' => $assignid]));
    }

    /**
     * The numbers of a page are read in one query, whatever its length, and a
     * student whom a race in core numbered twice keeps the first.
     *
     * @return void
     */
    public function test_the_numbers_of_a_page_cost_one_read(): void {
        global $DB;
        $rows = [];
        $stored = [];
        foreach (['first', 'last'] as $i => $key) {
            $stored[$i + 1] = $this->number($key);
            $rows[$i] = (object) [
                'id' => $i + 1,
                'iteminstance' => (int) $this->assigns['blind']->id,
                'userid' => (int) $this->students[$key]->id,
            ];
        }

        $this->number('first');

        $before = $DB->perf_get_reads();
        $numbers = anonymity::participant_numbers($rows);
        $this->assertSame(1, $DB->perf_get_reads() - $before);
        $this->assertSame($stored, $numbers);
    }

    /**
     * A request that waited for the lock takes the number the other request
     * created, instead of numbering the student again.
     *
     * @return void
     */
    public function test_a_number_created_while_waiting_is_taken(): void {
        global $CFG, $DB;
        $CFG->lock_factory = overtaken_lock_factory::class;
        $this->add_row('blind', 'last');
        $assignid = (int) $this->assigns['blind']->id;
        overtaken_lock_factory::$row = (object) [
            'assignment' => $assignid,
            'userid' => (int) $this->students['last']->id,
        ];

        $row = $this->call($this->teacher, 'get_pending_submissions', $this->in_course())['submissions'][0];

        $this->assertGreaterThan(0, overtaken_lock_factory::$number, 'Control: the other request went first.');
        $this->assertSame(overtaken_lock_factory::$number, (int) $row['blindid']);
        $this->assertSame(1, $DB->count_records('assign_user_mapping', ['assignment' => $assignid]));
    }

    /**
     * Creating a number inside a service that declares a read-only session
     * leaves $SESSION alone. Core's own allocation would not: it records the
     * activity's active group, which is the control.
     *
     * @return void
     */
    public function test_creating_a_number_leaves_the_session_untouched(): void {
        global $CFG, $DB, $SESSION;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->assigns['blind']->cmid]);
        rebuild_course_cache((int) $this->course->id, true);
        $this->add_row('blind', 'last');
        $CFG->enable_read_only_sessions = true;
        $this->setUser($this->teacher);
        require_login();
        $snapshot = static fn(): array => array_diff_key(
            array_map('serialize', (array) $SESSION),
            ['cachestore_session' => 1]
        );

        $before = $snapshot();
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function(
            'block_feedback_tracker_get_pending_submissions',
            $this->in_course(),
            true
        );
        $this->assertGreaterThan(0, (int) $result['data']['submissions'][0]['blindid']);
        $this->assertSame($before, $snapshot());

        \assign::get_uniqueid_for_user_static((int) $this->assigns['blind']->id, (int) $this->students['first']->id);
        $this->assertNotSame($before, $snapshot(), 'Control: core writes the active group.');
    }

    /**
     * While another request holds the activity's lock no number is created,
     * and the row says "Participant" with nothing that names the student.
     *
     * @return void
     */
    public function test_a_row_stays_anonymous_while_its_number_cannot_be_created(): void {
        global $CFG, $DB;
        /* The default factories hand a held lock to the same connection again; the record one does not. */
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $this->add_row('blind', 'last');
        $assignid = (int) $this->assigns['blind']->id;
        $lock = \core\lock\lock_config::get_lock_factory('block_feedback_tracker')->get_lock("blindid_{$assignid}", 0);
        $this->assertNotFalse($lock);

        try {
            $row = $this->call($this->teacher, 'get_pending_submissions', $this->in_course())['submissions'][0];
        } finally {
            $lock->release();
        }
        $this->assertSame(get_string('participant', 'assign'), $row['studentname']);
        $this->assertSame([0, 0], [(int) $row['userid'], (int) $row['blindid']]);
        $this->assertSame(0, $DB->count_records('assign_user_mapping', ['assignment' => $assignid]));

        $row = $this->call($this->teacher, 'get_pending_submissions', $this->in_course())['submissions'][0];
        $this->assertGreaterThan(0, (int) $row['blindid'], 'Control: the lock is free again.');
    }
}
