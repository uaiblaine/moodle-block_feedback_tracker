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
 * Tests that every setting of the plugin does something.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\admin;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Holds the settings page to the code: a setting nothing reads is a promise to
 * the administrator that nothing keeps.
 */
#[CoversNothing]
final class settings_are_read_test extends \advanced_testcase {
    /**
     * Every setting of the page is named by code outside settings.php.
     *
     * @return void
     */
    public function test_every_setting_is_read(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();

        $root = new \admin_root(true);
        $root->add('root', new \admin_category('blocksettings', 'Blocks'));
        \core_plugin_manager::instance()->get_plugin_info('block_feedback_tracker')
            ->load_settings($root, 'blocksettings', true);
        $names = [];
        foreach ((array) $root->locate('blocksettingfeedback_tracker')->settings as $setting) {
            if (!$setting instanceof \admin_setting_heading) {
                $names[] = $setting->name;
            }
        }
        $this->assertGreaterThan(30, count($names), 'Precondition: the page was built with its settings.');

        $base = $CFG->dirroot . '/blocks/feedback_tracker';
        $code = file_get_contents("$base/lib.php") . file_get_contents("$base/block_feedback_tracker.php");
        foreach (['classes', 'pages', 'backup'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$base/$dir")) as $file) {
                if ($file->getExtension() === 'php') {
                    $code .= file_get_contents($file->getPathname());
                }
            }
        }
        $unread = array_filter($names, static fn(string $name): bool => !str_contains($code, "'$name'"));
        $this->assertSame([], array_values($unread));
    }
}
