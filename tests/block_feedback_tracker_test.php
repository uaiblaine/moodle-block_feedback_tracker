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
 * Tests for the block class.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The block's own element and what it renders on a page.
 */
#[CoversClass(\block_feedback_tracker::class)]
final class block_feedback_tracker_test extends \advanced_testcase {
    /**
     * On the site course there is no course to report on: the block asks to be added to a course instead of
     * mounting the cards, which it does mount on an ordinary course.
     *
     * @return void
     */
    public function test_the_site_course_gets_a_hint_instead_of_the_cards(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $hint = get_string('block_addtocoursehint', 'block_feedback_tracker');

        $onsite = $this->content_on(get_site());
        $this->assertStringContainsString($hint, $onsite);
        $this->assertStringNotContainsString('data-bft-block-root', $onsite);

        $oncourse = $this->content_on($course);
        $this->assertStringContainsString('data-bft-block-root', $oncourse);
        $this->assertStringNotContainsString($hint, $oncourse);
    }

    /**
     * The text the block renders on a page of a course.
     *
     * @param \stdClass $course The page's course.
     * @return string
     */
    private function content_on(\stdClass $course): string {
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $record = $this->getDataGenerator()->create_block('feedback_tracker', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);
        return block_instance('feedback_tracker', $record, $page)->get_content()->text;
    }

    /**
     * styles.css applies only inside .block-feedback-tracker, so the block's
     * element must carry it beside the classes core gives every block.
     *
     * @return void
     */
    public function test_the_block_element_carries_the_style_scope(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_block('feedback_tracker', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);
        $block = block_instance('feedback_tracker', $record);

        $classes = explode(' ', $block->html_attributes()['class']);
        // The classes core gives every block are kept, so this is the block's real attribute list.
        $this->assertContains('block_feedback_tracker', $classes);
        $this->assertContains('block', $classes);
        $this->assertContains('block-feedback-tracker', $classes);
    }

    /**
     * The pages the browser keeps are keyed on the groups the viewer may see now, so losing one leaves them behind.
     *
     * @return void
     */
    public function test_a_lost_group_changes_the_key_of_the_kept_pages(): void {
        global $CFG;
        $this->resetAfterTest();
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
        $course = $this->getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $teacher = $plugin->create_user_in_role((int) $course->id, 'teacher');
        $groups = [];
        foreach (['one', 'two'] as $key) {
            $groups[$key] = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
            groups_add_member($groups[$key], $teacher);
        }
        $this->setUser($teacher);

        $first = $this->scope_on($course);
        $this->assertSame($first, $this->scope_on($course), 'Control: the same groups, the same key.');
        groups_remove_member($groups['two'], $teacher);
        $this->assertNotSame($first, $this->scope_on($course));

        $source = file_get_contents($CFG->dirroot . '/blocks/feedback_tracker/amd/src/views/BlockView.js');
        $this->assertStringContainsString("sesskey + '-' + scope + '-' + sort", $source);
        $this->assertSame(2, substr_count($source, '(cacheKey(courseid, calver, sesskey, scope, srt)'));
    }

    /**
     * The same key follows the groups whose names the viewer may read: the kept pages hold those names.
     *
     * @return void
     */
    public function test_a_hidden_name_changes_the_key_of_the_kept_pages(): void {
        $this->resetAfterTest();
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_feedback_tracker');
        $course = $this->getDataGenerator()->create_course(['groupmode' => NOGROUPS]);
        $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'visibility' => GROUPS_VISIBILITY_NONE,
            'participation' => 0,
        ]);
        $this->setUser($plugin->create_user_in_role((int) $course->id, 'teacher'));
        $first = $this->scope_on($course);
        $this->assertSame($first, $this->scope_on($course), 'Control: the same rights, the same key.');
        $plugin->deny_capability('moodle/course:viewhiddengroups', \context_course::instance($course->id), 'teacher');
        $this->assertNotSame($first, $this->scope_on($course));
    }

    /**
     * The stamp of the viewer's groups in the block's payload.
     *
     * @param \stdClass $course
     * @return string
     */
    private function scope_on(\stdClass $course): string {
        \block_feedback_tracker\local\sla\process_memos::reset();
        $this->assertSame(1, preg_match('~data-bft-init>(.*?)</script>~s', $this->content_on($course), $match));
        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR)['scope'];
    }
}
