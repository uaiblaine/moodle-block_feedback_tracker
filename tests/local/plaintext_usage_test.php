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

namespace block_feedback_tracker\local;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * No shipped file asks format_string() for unescaped output on its own.
 *
 * That output is HTML on a site with formatstringstriptags off, so it goes through {@see plaintext}: either
 * plaintext::format(), or plaintext::from_formatted() around the core method that formats.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class plaintext_usage_test extends \basic_testcase {
    /**
     * Every `'escape' => false` in the plugin's PHP is the helper's own or inside a plaintext::from_formatted() call.
     *
     * @return void
     */
    public function test_unescaped_formatting_goes_through_the_helper(): void {
        $root = dirname(__DIR__, 2);
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn(\SplFileInfo $file): bool => !$file->isDir()
                || !in_array($file->getFilename(), ['.git', 'tests', 'vendor', 'node_modules'], true)
        ));

        $read = 0;
        $found = [];
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() !== 'php' || $path === 'classes/local/plaintext.php') {
                continue;
            }
            $read++;
            $code = '';
            foreach (token_get_all(file_get_contents($file->getPathname())) as $token) {
                if (!is_array($token)) {
                    $code .= $token;
                } else if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    $code .= str_repeat("\n", substr_count($token[1], "\n"));
                } else {
                    $code .= $token[1];
                }
            }
            $code = preg_replace_callback(
                '/plaintext::from_formatted(\((?:[^()]++|(?1))*\))/',
                static fn(array $match): string => str_repeat("\n", substr_count($match[0], "\n")),
                $code
            );
            preg_match_all('/([\'"])escape\1\s*=>\s*false/', $code, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [, $offset]) {
                $found[] = $path . ':' . (substr_count($code, "\n", 0, $offset) + 1);
            }
        }

        $this->assertGreaterThan(0, $read);
        $this->assertSame([], $found, 'Use \\block_feedback_tracker\\local\\plaintext::format() or ::from_formatted().');
    }
}
