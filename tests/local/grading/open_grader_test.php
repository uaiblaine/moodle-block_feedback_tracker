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
 * Tests for pages/open_grader.php under anonymous marking.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\grading;


defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Pins which student a grade link may name, for a viewer core shows
 * participant numbers and for one who may see identities.
 *
 * The page ends in redirect(), which throws `redirecterrordetected` in a
 * command-line process without saying where it was going: the page is run for
 * what it accepts and refuses, and {@see grader_filters::open()}, its only
 * source of the address, for the address itself.
 *
 * @covers \block_feedback_tracker\local\grading\grader_filters
 * @covers \block_feedback_tracker\local\grading\anonymity
 */
final class open_grader_test extends \advanced_testcase {
    /** @var string What a finished page throws here. */
    private const REDIRECTED = 'redirecterrordetected';

    /** @var string What a refused student throws. */
    private const REFUSED = 'invaliduser';

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \assign The anonymous assignment. */
    private \assign $assign;

    /** @var \stdClass A student who has submitted. */
    private \stdClass $student;

    /** @var int The student's participant number. */
    private int $number;

    /**
     * A course with an anonymous assignment, one submission and a teacher
     * viewing it.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->assign = $this->create_assign();
        $this->number = $this->number_in($this->assign);
        $generator->get_plugin_generator('mod_assign')->create_submission([
            'userid' => $this->student->id,
            'cmid' => $this->assign->get_course_module()->id,
            'onlinetext' => 'Answer',
        ]);
        $DB->set_field(
            'assign_submission',
            'status',
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            ['assignment' => $this->assign->get_instance()->id, 'userid' => $this->student->id]
        );
        $this->setUser($generator->create_and_enrol($this->course, 'editingteacher'));
    }

    /**
     * resetAfterTest() does not restore superglobals: drop what the pages read.
     *
     * @return void
     */
    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        parent::tearDown();
    }

    /**
     * Create an anonymous assignment that takes online text.
     *
     * @return \assign
     */
    private function create_assign(): \assign {
        $instance = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'blindmarking' => 1,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        $cm = get_coursemodule_from_instance('assign', $instance->id);
        return new \assign(\context_module::instance($cm->id), $cm, $this->course);
    }

    /**
     * Give the student a participant number in an assignment.
     *
     * @param \assign $assign
     * @return int
     */
    private function number_in(\assign $assign): int {
        global $DB;
        return (int) $DB->insert_record('assign_user_mapping', (object) [
            'assignment' => (int) $assign->get_instance()->id,
            'userid' => (int) $this->student->id,
        ]);
    }

    /**
     * Run the page as the current user, as a gated grade link does: the
     * activity and the student in the address, the session key in the body.
     *
     * @param array $params Its parameters, besides the activity's id and the session key.
     * @param array|null $post The body, or null for the session key alone.
     * @return string The error code it ends with.
     */
    private function run_page(array $params, ?array $post = null): string {
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE, $USER, $SESSION, $COURSE;
        $PAGE = new \moodle_page();
        $_GET = $params + ['id' => (int) $this->assign->get_course_module()->id];
        $_POST = $post ?? ['sesskey' => sesskey()];
        ob_start();
        try {
            require($CFG->dirroot . '/blocks/feedback_tracker/pages/open_grader.php');
        } catch (\moodle_exception $e) {
            $this->assertStringNotContainsString(fullname($this->student), $e->getMessage() . $e->debuginfo);
            return $e->errorcode;
        } finally {
            ob_end_clean();
        }
        return '';
    }

    /**
     * The address the page redirects to, as the current user.
     *
     * @param int $userid
     * @param int $blindid
     * @return array The address's parameters.
     */
    private function target(int $userid, int $blindid): array {
        // A new instance, as the page builds: assign keeps its settings from its first read.
        $assign = new \assign($this->assign->get_context(), $this->assign->get_course_module(), $this->course);
        return grader_filters::open($assign, $userid, $blindid, true)['url']->params();
    }

    /**
     * A participant number opens the grader by that number, without the
     * student's id.
     *
     * @return void
     */
    public function test_a_participant_number_opens_the_grader_by_number(): void {
        $this->assertSame(self::REDIRECTED, $this->run_page(['blindid' => $this->number]));

        $params = $this->target(0, $this->number);
        $this->assertSame($this->number, (int) $params['blindid']);
        $this->assertArrayNotHasKey('userid', $params);
    }

    /**
     * The student's own id, a number of another assignment, a number that
     * does not exist and a request that names nobody get one same refusal, and
     * clear none of the viewer's filters. The control is the right number, in
     * the same state.
     *
     * @return void
     */
    public function test_every_other_way_to_name_the_student_is_refused_alike(): void {
        $userid = (int) $this->student->id;
        $foreign = $this->number_in($this->create_assign());
        set_user_preference('assign_filter', ASSIGN_FILTER_NOT_SUBMITTED);

        $refused = [
            'the student id' => ['userid' => $userid],
            'the id beside the number' => ['userid' => $userid, 'blindid' => $this->number],
            'a number of another assignment' => ['blindid' => $foreign],
            'a number that does not exist' => ['blindid' => $foreign + 1000],
            'nobody' => [],
        ];
        foreach ($refused as $case => $params) {
            $this->assertSame(self::REFUSED, $this->run_page($params), $case);
            $this->assertSame(ASSIGN_FILTER_NOT_SUBMITTED, get_user_preferences('assign_filter'), $case);
        }

        $this->assertSame(self::REDIRECTED, $this->run_page(['blindid' => $this->number]));
        $this->assertNull(get_user_preferences('assign_filter'), 'Control: the hiding filter is cleared.');
    }

    /**
     * The viewer's filters are cleared by a post that carries the session key
     * and by nothing else. Every other request still opens the grader, so a
     * link opened from the browser's own menu, or kept after its session
     * ended, leads somewhere.
     *
     * @return void
     */
    public function test_only_a_post_with_the_key_clears_the_filters(): void {
        set_user_preference('assign_filter', ASSIGN_FILTER_NOT_SUBMITTED);
        $student = ['blindid' => $this->number];

        $harmless = [
            'an address without a key' => [$student, []],
            'an address with the key' => [$student + ['sesskey' => sesskey()], []],
            'a post without a key' => [$student, ['other' => 1]],
            'a post with a wrong key' => [$student, ['sesskey' => 'wrong' . sesskey()]],
        ];
        foreach ($harmless as $case => [$params, $post]) {
            $this->assertSame(self::REDIRECTED, $this->run_page($params, $post), $case);
            $this->assertSame(ASSIGN_FILTER_NOT_SUBMITTED, get_user_preferences('assign_filter'), $case);
        }

        $this->assertSame(self::REDIRECTED, $this->run_page($student));
        $this->assertNull(get_user_preferences('assign_filter'), 'Control: a post with the key clears it.');
    }

    /**
     * Whoever may see identities is sent by the student's id, from either
     * parameter; so is the teacher once the identities are revealed.
     *
     * @return void
     */
    public function test_a_viewer_who_sees_identities_is_sent_by_id(): void {
        global $DB;
        $userid = (int) $this->student->id;
        $teacher = clone $GLOBALS['USER'];

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'manager'));
        $this->assertSame(self::REDIRECTED, $this->run_page(['userid' => $userid]));
        foreach ([[$userid, 0], [0, $this->number]] as [$id, $number]) {
            $params = $this->target($id, $number);
            $this->assertSame($userid, (int) $params['userid']);
            $this->assertArrayNotHasKey('blindid', $params);
        }

        $this->setUser($teacher);
        $DB->set_field('assign', 'revealidentities', 1, ['id' => $this->assign->get_instance()->id]);
        $this->assertSame(self::REDIRECTED, $this->run_page(['userid' => $userid]));
        $this->assertSame($userid, (int) $this->target(0, $this->number)['userid']);
    }

    /**
     * A user who may not view grades is refused for that, before the number
     * is looked up: a right number and a wrong one read alike.
     *
     * @return void
     */
    public function test_the_graders_capability_is_asked_before_the_number(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertSame('nopermission', $this->run_page(['blindid' => $this->number]));
        $this->assertSame('nopermission', $this->run_page(['blindid' => $this->number + 1000]));
    }
}
