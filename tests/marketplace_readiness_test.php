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

namespace block_feedback_tracker;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Pins the Moodle plugins directory requirements no other gate checks.
 *
 * Each test is one rule of the plugin submission guidelines (Licensing,
 * Strings, Settings storage, CSS styles, Boilerplate, Privacy, Supported versions) or one finding
 * a directory reviewer raised on this fleet. They read files only, so they run
 * wherever the PHPUnit suite runs. The class is meant to be copied between
 * plugins: only COMPONENT and the core write map change.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class marketplace_readiness_test extends \basic_testcase {
    /** @var string The component under test. */
    private const COMPONENT = 'block_feedback_tracker';

    /**
     * The plugin root.
     *
     * @return string Absolute path without a trailing slash.
     */
    private function root(): string {
        return dirname(__DIR__);
    }

    /**
     * The export-ignore patterns of the plugin's .gitattributes.
     *
     * @param string $root The plugin root.
     * @return array List of patterns, without a leading or trailing slash.
     */
    private static function export_ignored_patterns(string $root): array {
        $file = $root . '/.gitattributes';
        if (!is_readable($file)) {
            return [];
        }
        $patterns = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $parts = preg_split('/\s+/', $line);
            if (in_array('export-ignore', array_slice($parts, 1), true)) {
                $patterns[] = trim($parts[0], '/');
            }
        }
        return $patterns;
    }

    /**
     * Whether git archive leaves a path out of the release package.
     *
     * @param string $root The plugin root.
     * @param string $path Path relative to the plugin root.
     * @return bool True when an export-ignore pattern covers it.
     */
    private static function is_export_ignored(string $root, string $path): bool {
        foreach (self::export_ignored_patterns($root) as $pattern) {
            if ($path === $pattern || str_starts_with($path, $pattern . '/') || fnmatch($pattern, $path)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The paths thirdpartylibs.xml declares, relative to the root.
     *
     * Declared third-party code ships as its authors wrote it, without this plugin's boilerplate,
     * which the directory's guidelines accept.
     *
     * @param string $root The plugin root.
     * @return array List of paths, files or directories, without a trailing slash.
     */
    private static function thirdparty_locations(string $root): array {
        $file = $root . '/thirdpartylibs.xml';
        if (!is_readable($file)) {
            return [];
        }
        $locations = [];
        foreach (simplexml_load_file($file)->library as $library) {
            $locations[] = trim((string) $library->location, '/');
        }
        return $locations;
    }

    /**
     * Every shipped file under the given directories with one of the extensions, declared third-party
     * code excluded.
     *
     * @param string $root The plugin root.
     * @param array $dirs Directories relative to the root ('' is the root itself).
     * @param array $extensions File extensions without the dot.
     * @return array Paths relative to the root.
     */
    private static function shipped_files(string $root, array $dirs, array $extensions): array {
        $found = [];
        $thirdparty = self::thirdparty_locations($root);
        foreach ($dirs as $dir) {
            $base = rtrim($root . '/' . $dir, '/');
            if (!is_dir($base)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = substr($file->getPathname(), strlen($root) + 1);
                if (!in_array($file->getExtension(), $extensions, true) || self::is_export_ignored($root, $path)) {
                    continue;
                }
                if (str_starts_with($path, '.') || str_starts_with($path, 'node_modules/')) {
                    continue;
                }
                foreach ($thirdparty as $location) {
                    if ($path === $location || str_starts_with($path, $location . '/')) {
                        continue 2;
                    }
                }
                $found[] = $path;
            }
        }
        sort($found);
        return array_values(array_unique($found));
    }

    /**
     * The package carries a licence file (Licensing): LICENSE for the plugins
     * directory and COPYING.txt for the MAH completeness checker, both shipped.
     *
     * @return void
     */
    public function test_the_package_carries_a_licence_file(): void {
        $licence = null;
        foreach (['LICENSE', 'LICENSE.txt', 'LICENSE.md'] as $name) {
            if (is_file($this->root() . '/' . $name)) {
                $licence = $name;
                break;
            }
        }
        $this->assertNotNull($licence, 'No LICENSE file in the plugin root.');
        $this->assertFileExists($this->root() . '/COPYING.txt');
        foreach ([$licence, 'COPYING.txt'] as $name) {
            $this->assertFalse(self::is_export_ignored($this->root(), $name), "$name is export-ignored, so the zip lacks it.");
            $this->assertStringContainsString('GNU GENERAL PUBLIC LICENSE', file_get_contents($this->root() . '/' . $name));
        }
    }

    /**
     * Only English strings ship (Strings): every other language directory is
     * export-ignored, since translations reach sites through AMOS.
     *
     * @return void
     */
    public function test_only_english_strings_ship(): void {
        $this->assertDirectoryExists($this->root() . '/lang/en');
        $this->assertFalse(self::is_export_ignored($this->root(), 'lang/en'));
        foreach (glob($this->root() . '/lang/*', GLOB_ONLYDIR) as $dir) {
            $lang = basename($dir);
            if ($lang !== 'en') {
                $this->assertTrue(self::is_export_ignored($this->root(), 'lang/' . $lang), "lang/$lang would ship in the package.");
            }
        }
    }

    /**
     * Language files are data only (Strings): each statement is
     * $string['id'] = 'literal'; with no concatenation, heredoc or other code.
     *
     * @return void
     */
    public function test_lang_files_are_data_only(): void {
        $files = glob($this->root() . '/lang/*/*.php');
        $this->assertNotEmpty($files);
        $skip = [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
        $shape = [T_VARIABLE, '[', T_CONSTANT_ENCAPSED_STRING, ']', '=', T_CONSTANT_ENCAPSED_STRING, ';'];
        foreach ($files as $file) {
            $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), static function ($token) use ($skip) {
                return !is_array($token) || !in_array($token[0], $skip, true);
            }));
            $name = basename(dirname($file)) . '/' . basename($file);
            // The MOODLE_INTERNAL guard may open the file, and nothing else may precede the strings.
            if ($tokens && is_array($tokens[0]) && $tokens[0][1] === 'defined') {
                $end = 0;
                while ($tokens[$end] !== ';') {
                    $end++;
                }
                $guard = implode('', array_map(static function ($token): string {
                    return is_array($token) ? $token[1] : $token;
                }, array_slice($tokens, 0, $end + 1)));
                $this->assertSame("defined('MOODLE_INTERNAL')||die();", $guard, "$name opens with other code.");
                $tokens = array_slice($tokens, $end + 1);
            }
            $this->assertSame(0, count($tokens) % count($shape), "$name holds something other than string assignments.");
            foreach (array_chunk($tokens, count($shape)) as $statement) {
                $line = is_array($statement[0]) ? $statement[0][2] : 0;
                foreach ($shape as $i => $expected) {
                    $actual = is_array($statement[$i]) ? $statement[$i][0] : $statement[$i];
                    $this->assertSame($expected, $actual, "$name line $line is not a plain \$string assignment.");
                }
                $this->assertSame('$string', $statement[0][1], "$name line $line assigns to {$statement[0][1]}.");
            }
        }
    }

    /**
     * The README names every table, capability and dependency the plugin has
     * (Metadata, Privacy): administrators judge from it what data the plugin
     * keeps, and a reviewer found a README that claimed no tables at all.
     *
     * @return void
     */
    public function test_the_readme_names_tables_capabilities_and_dependencies(): void {
        $readme = file_get_contents($this->root() . '/README.md');
        $this->assertNotFalse($readme);

        $installxml = $this->root() . '/db/install.xml';
        if (is_file($installxml)) {
            foreach (simplexml_load_file($installxml)->TABLES->TABLE as $table) {
                $this->assertStringContainsString((string) $table['NAME'], $readme, 'README does not name a table.');
            }
        }

        $accessfile = $this->root() . '/db/access.php';
        if (is_file($accessfile)) {
            $capabilities = (static function (string $file): array {
                $capabilities = [];
                include($file);
                return $capabilities;
            })($accessfile);
            foreach (array_keys($capabilities) as $capability) {
                $this->assertStringContainsString($capability, $readme, 'README does not name a capability.');
            }
        }

        $plugin = (static function (string $file): \stdClass {
            $plugin = new \stdClass();
            include($file);
            return $plugin;
        })($this->root() . '/version.php');
        foreach (array_keys((array) ($plugin->dependencies ?? [])) as $dependency) {
            $this->assertStringContainsString($dependency, $readme, 'README does not name a dependency.');
        }
    }

    /**
     * Settings live in config_plugins (Settings storage): every stored admin
     * setting is named '<component>/<name>'.
     *
     * @return void
     */
    public function test_settings_are_stored_per_plugin(): void {
        $file = $this->root() . '/settings.php';
        if (!is_file($file)) {
            $this->assertFileDoesNotExist($file);
            return;
        }
        $source = file_get_contents($file);
        $pattern = '/new\s+\\\\?admin_setting_(\w+)\s*\(\s*([\'"])([^\'"]*)\2/';
        preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
        // A settings.php that only registers pages (admin_externalpage, admin_category) stores nothing.
        if (!str_contains($source, 'admin_setting_')) {
            $this->assertEmpty($matches);
            return;
        }
        $this->assertNotEmpty($matches, 'No admin setting was recognised in settings.php.');
        foreach ($matches as [, $type, , $name]) {
            if (in_array($type, ['heading', 'description'], true)) {
                continue;
            }
            $this->assertStringStartsWith(self::COMPONENT . '/', $name, "Setting $name is stored in the main config table.");
        }
    }

    /**
     * The selectors of a selector list, split at its top-level commas only.
     *
     * A comma inside parentheses or brackets belongs to one selector: .x:not(.a, .b) is one selector,
     * as are :is(), :where(), :has() and an attribute value with a comma in it.
     *
     * @param string $prelude The selector list of one rule.
     * @return array The selectors, trimmed.
     */
    private function selector_list(string $prelude): array {
        $selectors = [];
        $depth = 0;
        $start = 0;
        for ($i = 0, $length = strlen($prelude); $i < $length; $i++) {
            $char = $prelude[$i];
            if ($char === '(' || $char === '[') {
                $depth++;
            } else if ($char === ')' || $char === ']') {
                $depth--;
            } else if ($char === ',' && $depth === 0) {
                $selectors[] = trim(substr($prelude, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $selectors[] = trim(substr($prelude, $start));
        return $selectors;
    }

    /**
     * The scoping check reads a selector with a comma inside a functional pseudo-class as one
     * scoped selector, and still reads each selector of a top-level list on its own.
     *
     * @return void
     */
    public function test_selector_lists_split_at_top_level_commas_only(): void {
        $scoped = '.path-' . str_replace('_', '-', self::COMPONENT) . ':not(.a, .b) .c';
        $this->assertSame([$scoped], $this->selector_list($scoped));
        $this->assertSame([$scoped, '.d:is(.e, [data-f="g,h"])'], $this->selector_list($scoped . ', .d:is(.e, [data-f="g,h"])'));
        $this->assertSame(['.a', '.b'], $this->selector_list('.a, .b'));
    }

    /**
     * Every stylesheet selector is scoped to the plugin (CSS styles), since
     * all plugin sheets are concatenated and served on every page.
     *
     * @return void
     */
    public function test_styles_are_namespaced(): void {
        $file = $this->root() . '/styles.css';
        if (!is_file($file)) {
            $this->assertFileDoesNotExist($file);
            return;
        }
        $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents($file));
        $prefixes = [self::COMPONENT, str_replace('_', '-', self::COMPONENT)];
        $checked = 0;
        // A selector is the text before a '{' that is neither an at-rule nor a keyframe step.
        $keyframestep = '/^(from|to|[\d.]+%)(\s*,\s*(from|to|[\d.]+%))*$/';
        preg_match_all('/([^{};]+)\{/', $css, $matches);
        foreach ($matches[1] as $prelude) {
            $prelude = trim($prelude);
            if ($prelude === '' || $prelude[0] === '@' || preg_match($keyframestep, $prelude)) {
                continue;
            }
            foreach ($this->selector_list($prelude) as $selector) {
                $scoped = false;
                foreach ($prefixes as $prefix) {
                    $scoped = $scoped || str_contains($selector, $prefix);
                }
                $this->assertTrue($scoped, 'Selector not scoped to the plugin: ' . trim($selector));
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked);
    }

    /**
     * Every shipped source file carries the GPL boilerplate and a copyright
     * line (Boilerplate, Copyrights).
     *
     * A Mustache template carries the whole block core's templates open with and no copyright line,
     * as core's do: a directory reviewer found templates whose comment held only the block's first
     * line, or no block at all.
     *
     * @return void
     */
    public function test_source_files_carry_the_boilerplate(): void {
        $files = array_merge(
            self::shipped_files($this->root(), [''], ['php']),
            self::shipped_files($this->root(), ['amd/src', 'js/esm/src'], ['js', 'ts', 'tsx', 'jsx'])
        );
        $this->assertNotEmpty($files);
        foreach ($files as $path) {
            $source = file_get_contents($this->root() . '/' . $path);
            $this->assertStringContainsString('GNU General Public License', $source, "$path lacks the boilerplate.");
            if (!str_starts_with($path, 'lang/')) {
                $this->assertStringContainsString('@copyright', $source, "$path lacks @copyright.");
            }
        }

        // Whitespace is collapsed first, so a block wrapped or indented differently still matches; the
        // URLs are left out because core's own templates spell them with http and with https.
        $block = [
            'This file is part of Moodle',
            'Moodle is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License',
            'either version 3 of the License, or (at your option) any later version.',
            'WITHOUT ANY WARRANTY',
            'along with Moodle. If not, see',
        ];
        foreach (self::shipped_files($this->root(), ['templates'], ['mustache']) as $path) {
            $source = preg_replace('/\s+/', ' ', file_get_contents($this->root() . '/' . $path));
            foreach ($block as $line) {
                $this->assertStringContainsString($line, $source, "$path lacks the boilerplate: '$line'.");
            }
        }
    }

    /**
     * Core writes that stamp a row with this component, and the core_*
     * privacy helpers the provider must then call (Privacy).
     *
     * Core's subsystem providers handle only the rows with an empty component
     * and leave the stamped ones to their owner. Add an entry when the plugin
     * starts a new kind of stamped write. core_group's export_groups() is not
     * listed on purpose: it exports the memberships of $USER, which the privacy
     * manager never switches to the request's subject, so the provider exports
     * them itself and the plugin's provider test runs the export as another user.
     *
     * @return array Call regex => [subsystem, list of helper names].
     */
    private function stamped_core_writes(): array {
        return [
            '/groups_add_member\s*\([^;]*[\'"]' . self::COMPONENT . '[\'"]/s' => ['core_group', [
                'get_group_members_in_context',
                'delete_groups_for_all_users',
                'delete_groups_for_user',
                'delete_groups_for_users',
            ]],
        ];
    }

    /**
     * Core rows the plugin stamps with its component are covered by its
     * privacy provider: a subsystem link plus every export and delete helper.
     *
     * A directory reviewer found memberships written with the component and a
     * provider that covered only the plugin's own tables.
     *
     * @return void
     */
    public function test_stamped_core_rows_are_covered_by_the_provider(): void {
        $sources = '';
        foreach (self::shipped_files($this->root(), [''], ['php']) as $path) {
            if (!str_starts_with($path, 'tests/') && $path !== 'classes/privacy/provider.php') {
                $sources .= file_get_contents($this->root() . '/' . $path);
            }
        }
        $providerfile = $this->root() . '/classes/privacy/provider.php';
        $provider = is_file($providerfile) ? file_get_contents($providerfile) : '';

        foreach ($this->stamped_core_writes() as $pattern => [$subsystem, $helpers]) {
            if (!preg_match($pattern, $sources)) {
                continue;
            }
            $this->assertMatchesRegularExpression(
                '/add_subsystem_link\(\s*[\'"]' . $subsystem . '[\'"]/',
                $provider,
                "The provider does not link $subsystem."
            );
            foreach ($helpers as $helper) {
                $this->assertMatchesRegularExpression(
                    '/' . $subsystem . '\\\\privacy\\\\provider::' . $helper . '\(\s*[^,]+,\s*[\'"]' . self::COMPONENT . '[\'"]/',
                    $provider,
                    "The provider never calls $subsystem's $helper() with its component."
                );
            }
        }
    }

    /**
     * The component names under which the plugin's own strings are asked for.
     *
     * Core reads a component without an underscore as an activity module (core_component's
     * normalize_component()), so a mod_ plugin may name itself 'forum' as well as 'mod_forum'.
     *
     * @param string $component The plugin's frankenstyle name.
     * @return array The accepted spellings.
     */
    private static function own_components(string $component): array {
        return str_starts_with($component, 'mod_') ? [$component, substr($component, 4)] : [$component];
    }

    /**
     * The language file of the plugin in one language.
     *
     * An activity module names its file after the module alone (lang/en/forum.php), every other
     * plugin type after the whole component.
     *
     * @param string $root The plugin root.
     * @param string $component The plugin's frankenstyle name.
     * @param string $lang The language code.
     * @return string Absolute path, which may not exist.
     */
    private static function lang_file(string $root, string $component, string $lang): string {
        $names = self::own_components($component);
        return $root . '/lang/' . $lang . '/' . end($names) . '.php';
    }

    /**
     * The value of a PHP string literal token.
     *
     * @param string $literal The token text, quotes included.
     * @return string The string it spells.
     */
    private static function literal_value(string $literal): string {
        $body = substr($literal, 1, -1);
        if ($literal[0] === "'") {
            return str_replace(['\\\\', "\\'"], ['\\', "'"], $body);
        }
        return stripcslashes($body);
    }

    /**
     * The strings a language file defines, read as data the way test_lang_files_are_data_only() reads it.
     *
     * Only the plain $string['id'] = 'literal'; statements count; the file is never included.
     *
     * @param string $file Absolute path of the language file.
     * @return array String id => text.
     */
    public static function lang_strings(string $file): array {
        $skip = [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
        $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), static function ($token) use ($skip) {
            return !is_array($token) || !in_array($token[0], $skip, true);
        }));
        $strings = [];
        for ($i = 0, $count = count($tokens) - 6; $i < $count; $i++) {
            $t = array_slice($tokens, $i, 7);
            if (
                is_array($t[0]) && $t[0][0] === T_VARIABLE && $t[0][1] === '$string' && $t[1] === '['
                && is_array($t[2]) && $t[2][0] === T_CONSTANT_ENCAPSED_STRING && $t[3] === ']' && $t[4] === '='
                && is_array($t[5]) && $t[5][0] === T_CONSTANT_ENCAPSED_STRING && $t[6] === ';'
            ) {
                $strings[self::literal_value($t[2][1])] = self::literal_value($t[5][1]);
            }
        }
        return $strings;
    }

    /**
     * The string keys of the top-level array a db/ definition file assigns to a variable.
     *
     * Reads $var = [ 'key' => ... ] and $var['key'] = ... as tokens, so the file is never included
     * and the Moodle constants it uses need not exist. A key that is not a literal is not read.
     *
     * @param string $file Absolute path of the file; a missing file has no keys.
     * @param string $variable The variable name with its dollar sign, such as '$capabilities'.
     * @return array The keys.
     */
    private static function top_level_keys(string $file, string $variable): array {
        if (!is_file($file)) {
            return [];
        }
        $skip = [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
        $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), static function ($token) use ($skip) {
            return !is_array($token) || !in_array($token[0], $skip, true);
        }));
        $isstring = static function ($token): bool {
            return is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING;
        };
        $keys = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_VARIABLE || $tokens[$i][1] !== $variable) {
                continue;
            }
            $next = $tokens[$i + 1] ?? null;
            if ($next === '[' && $isstring($tokens[$i + 2] ?? null) && ($tokens[$i + 3] ?? null) === ']') {
                $keys[] = self::literal_value($tokens[$i + 2][1]);
                continue;
            }
            if ($next !== '=') {
                continue;
            }
            $j = $i + 2;
            if (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_ARRAY) {
                $j++;
            }
            if (!in_array($tokens[$j] ?? null, ['[', '('], true)) {
                continue;
            }
            $depth = 0;
            for (; $j < $count; $j++) {
                $token = $tokens[$j];
                if (in_array($token, ['[', '(', '{'], true)) {
                    $depth++;
                } else if (in_array($token, [']', ')', '}'], true)) {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                } else if ($depth === 1 && $isstring($token) && ($tokens[$j + 1][0] ?? null) === T_DOUBLE_ARROW) {
                    $keys[] = self::literal_value($token[1]);
                }
            }
        }
        return array_values(array_unique($keys));
    }

    /**
     * The string ids a PHP source asks for under one of the given components.
     *
     * Reads get_string() and lang_string with a literal id, and the help strings a form's
     * addHelpButton() or a help_icon names (the id and the id with _help). The component is a literal
     * or a self:: or static:: constant the same file declares as a literal, the way many classes keep
     * their own component. Comments are dropped first, so an example in a docblock is not a reference.
     * An id built at runtime is not read: the fleet forbids dynamic ids.
     *
     * @param string $source The PHP source.
     * @param array $own The component spellings that mean this plugin.
     * @return array The ids, possibly repeated.
     */
    public static function php_string_names(string $source, array $own): array {
        $code = '';
        $significant = [];
        foreach (token_get_all($source) as $token) {
            if (!is_array($token)) {
                $code .= $token;
                $significant[] = $token;
            } else if (!in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= $token[1];
                if ($token[0] !== T_WHITESPACE) {
                    $significant[] = $token;
                }
            }
        }
        $constants = [];
        foreach ($significant as $i => $token) {
            $value = $significant[$i + 3] ?? null;
            if (
                is_array($token) && $token[0] === T_CONST && ($significant[$i + 2] ?? null) === '='
                && is_array($value) && $value[0] === T_CONSTANT_ENCAPSED_STRING
            ) {
                $constants[$significant[$i + 1][1]] = self::literal_value($value[1]);
            }
        }
        $ismine = static function (string $argument) use ($own, $constants): bool {
            $component = preg_match('/^(?:self|static)::(\w+)$/', $argument, $match)
                ? ($constants[$match[1]] ?? '') : trim($argument, '\'"');
            return in_array($component, $own, true);
        };
        $id = '([a-zA-Z0-9.:\/_-]+)';
        $component = '(?<component>([\'"])\w+\g{-1}|(?:self|static)::\w+)';
        $names = [];
        preg_match_all('/\b(?:get_string|lang_string)\s*\(\s*([\'"])' . $id . '\1\s*,\s*' . $component . '/', $code, $matches);
        foreach ($matches['component'] as $i => $argument) {
            if ($ismine($argument)) {
                $names[] = $matches[2][$i];
            }
        }
        $help = '/(?:->addHelpButton\s*\(\s*([\'"])[^\'"]*\1\s*,|\bhelp_icon\s*\()'
            . '\s*([\'"])' . $id . '\2\s*,\s*' . $component . '/';
        preg_match_all($help, $code, $matches);
        foreach ($matches['component'] as $i => $argument) {
            if ($ismine($argument)) {
                $names[] = $matches[3][$i];
                $names[] = $matches[3][$i] . '_help';
            }
        }
        return $names;
    }

    /**
     * The string ids a JavaScript or TypeScript source asks for under one of the given components.
     *
     * Reads getString() and get_string() calls (M.util.get_string() in YUI modules among them), the
     * {key, component} objects getStrings() takes, and the id lists of prefetchStrings(). Block
     * comments and whole-line comments are dropped first.
     *
     * @param string $source The JS or TS source.
     * @param array $own The component spellings that mean this plugin.
     * @return array The ids, possibly repeated.
     */
    public static function js_string_names(string $source, array $own): array {
        $code = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $source);
        $id = '([a-zA-Z0-9.:\/_-]+)';
        $names = [];
        $patterns = [
            '/\b(?:getString|get_string)\s*\(\s*([\'"])' . $id . '\1\s*,\s*([\'"])(\w+)\3/' => [2, 4],
            '/\bkey\s*:\s*([\'"])' . $id . '\1\s*,\s*component\s*:\s*([\'"])(\w+)\3/' => [2, 4],
        ];
        foreach ($patterns as $pattern => [$idgroup, $componentgroup]) {
            preg_match_all($pattern, $code, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (in_array($match[$componentgroup], $own, true)) {
                    $names[] = $match[$idgroup];
                }
            }
        }
        preg_match_all('/\bprefetchStrings\s*\(\s*([\'"])(\w+)\1\s*,\s*\[([^\]]*)\]/', $code, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            if (in_array($match[2], $own, true)) {
                preg_match_all('/([\'"])' . $id . '\1/', $match[3], $ids);
                array_push($names, ...$ids[2]);
            }
        }
        return $names;
    }

    /**
     * The string ids a Mustache template asks for under one of the given components.
     *
     * Reads {{#str}} and {{#cleanstr}} blocks whose id and component are literal; {{! }} comments,
     * the documentation block among them, are dropped first.
     *
     * @param string $source The template.
     * @param array $own The component spellings that mean this plugin.
     * @return array The ids, possibly repeated.
     */
    public static function mustache_string_names(string $source, array $own): array {
        $code = preg_replace('/\{\{!.*?\}\}/s', '', $source);
        $pattern = '/\{\{#(str|cleanstr)\}\}\s*([a-zA-Z0-9.:\/_-]+)\s*,\s*(\w+)\s*(?:,.*?)?\{\{\/\1\}\}/s';
        preg_match_all($pattern, $code, $matches, PREG_SET_ORDER);
        $names = [];
        foreach ($matches as $match) {
            if (in_array($match[3], $own, true)) {
                $names[] = $match[2];
            }
        }
        return $names;
    }

    /**
     * Every string id the plugin requires of its own English language file, with the files that name it.
     *
     * Besides the ids its code, templates and JavaScript ask for, core asks for some by convention:
     * pluginname; one per capability (the capability name after the plugin type, which
     * get_capability_string() reads); cachedef_ per cache definition; messageprovider: per message
     * provider; each privacy: literal of the privacy provider; and per plugin type, the names core's
     * own pages read (an activity's modulename, modulenameplural and pluginadministration, a filter's
     * filtername, a theme's choosereadme).
     *
     * @param string $root The plugin root.
     * @param string $component The plugin's frankenstyle name.
     * @return array String id => list of paths relative to the root, or a convention in brackets.
     */
    public static function required_strings(string $root, string $component): array {
        $own = self::own_components($component);
        $required = ['pluginname' => ['[every plugin]']];
        $add = static function (array $ids, string $where) use (&$required): void {
            foreach ($ids as $id) {
                if (!in_array($where, $required[$id] ?? [], true)) {
                    $required[$id][] = $where;
                }
            }
        };
        $typestrings = [
            'mod' => ['modulename', 'modulenameplural', 'pluginadministration'],
            'filter' => ['filtername'],
            'theme' => ['choosereadme'],
        ];
        $add($typestrings[strstr($component, '_', true)] ?? [], '[plugin type]');

        foreach (self::top_level_keys($root . '/db/access.php', '$capabilities') as $capability) {
            if (preg_match('#^[a-z]+/(\w+:[\w-]+)$#', $capability, $match)) {
                $add([$match[1]], 'db/access.php');
            }
        }
        $add(array_map(static function (string $name): string {
            return 'cachedef_' . $name;
        }, self::top_level_keys($root . '/db/caches.php', '$definitions')), 'db/caches.php');
        $add(array_map(static function (string $name): string {
            return 'messageprovider:' . $name;
        }, self::top_level_keys($root . '/db/messages.php', '$messageproviders')), 'db/messages.php');

        foreach (self::shipped_files($root, [''], ['php']) as $path) {
            if (str_starts_with($path, 'tests/') || str_starts_with($path, 'lang/')) {
                continue;
            }
            $source = file_get_contents($root . '/' . $path);
            $add(self::php_string_names($source, $own), $path);
            if (str_starts_with($path, 'classes/privacy/')) {
                // A privacy: id named under another component is that component's, not this plugin's.
                $foreign = '/\b(?:get_string|lang_string)\s*\(\s*([\'"])(privacy:[^\'"]+)\1\s*,\s*([\'"])(\w+)\3/';
                preg_match_all($foreign, $source, $matches, PREG_SET_ORDER);
                $elsewhere = [];
                foreach ($matches as $match) {
                    if (!in_array($match[4], $own, true)) {
                        $elsewhere[] = $match[2];
                    }
                }
                foreach (token_get_all($source) as $token) {
                    if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $value = self::literal_value($token[1]);
                        if (preg_match('#^privacy:[a-zA-Z0-9.:/_-]+$#', $value) && !in_array($value, $elsewhere, true)) {
                            $add([$value], $path);
                        }
                    }
                }
            }
        }
        foreach (self::shipped_files($root, ['templates'], ['mustache']) as $path) {
            $add(self::mustache_string_names(file_get_contents($root . '/' . $path), $own), $path);
        }
        foreach (self::shipped_files($root, ['amd/src', 'js/esm/src', 'yui/src'], ['js', 'mjs', 'ts', 'tsx', 'jsx']) as $path) {
            $add(self::js_string_names(file_get_contents($root . '/' . $path), $own), $path);
        }
        ksort($required);
        return $required;
    }

    /**
     * The strings the plugin requires that its English language file does not define.
     *
     * @param string $root The plugin root.
     * @param string $component The plugin's frankenstyle name.
     * @return array One line per missing id, naming the files that ask for it.
     */
    public static function missing_strings(string $root, string $component): array {
        $file = self::lang_file($root, $component, 'en');
        if (!is_file($file)) {
            return ['No English language file at ' . substr($file, strlen($root) + 1) . '.'];
        }
        $defined = self::lang_strings($file);
        $missing = [];
        foreach (self::required_strings($root, $component) as $id => $where) {
            if (!array_key_exists($id, $defined)) {
                $missing[] = "'$id' is not in lang/en, named by " . implode(', ', $where);
            }
        }
        return $missing;
    }

    /**
     * Every string the plugin names, in its code or by a core convention, is defined in lang/en
     * (Strings): a missing one prints [[id]] to the user, and the debugging notice core raises
     * only fails the test that happens to render that string.
     *
     * @return void
     */
    public function test_every_string_the_plugin_names_exists(): void {
        $this->assertArrayHasKey('pluginname', self::required_strings($this->root(), self::COMPONENT));
        $missing = self::missing_strings($this->root(), self::COMPONENT);
        $this->assertSame([], $missing, implode("\n", $missing));
    }

    /**
     * The string reader sees each way the fleet names a string, and leaves out other components,
     * runtime ids and comments.
     *
     * @return void
     */
    public function test_string_names_are_read_from_every_call_shape(): void {
        $own = ['mod_x', 'x'];
        $php = "<?php\n// get_string('incomment', 'mod_x');\n"
            . "get_string('a', 'mod_x'); get_string(\"b\", \"x\", \$a); new \\lang_string('c', 'mod_x');\n"
            . "get_string('other', 'core'); get_string('dyn_' . \$k, 'mod_x');\n"
            . "\$mform->addHelpButton('field', 'd', 'mod_x'); \$OUTPUT->help_icon('e', 'mod_x');\n"
            . "class y { const COMPONENT = 'mod_x'; const OTHER = 'core'; }\n"
            . "get_string('f', self::COMPONENT); get_string('g', static::OTHER); get_string('h', \\core\\x::COMPONENT);\n";
        $this->assertSame(['a', 'b', 'c', 'f', 'd', 'd_help', 'e', 'e_help'], self::php_string_names($php, $own));
        $js = "// getString('incomment', 'mod_x');\ngetString('f', 'mod_x'); M.util.get_string('y', 'x');"
            . " getStrings([{key: 'g', component: 'x'}, {key: 'h', component: 'core'}]); prefetchStrings('mod_x', ['i', 'j']);";
        $this->assertSame(['f', 'y', 'g', 'i', 'j'], self::js_string_names($js, $own));
        $mustache = "{{! Shows k. }}{{#str}} k, mod_x {{/str}}{{#cleanstr}}l, x, {{name}}{{/cleanstr}}"
            . "{{#str}}m, core{{/str}}{{#str}}{{id}}, mod_x{{/str}}";
        $this->assertSame(['k', 'l'], self::mustache_string_names($mustache, $own));
    }

    /**
     * How lang/pt_br differs from lang/en: missing or extra ids, and ids whose placeholders differ.
     *
     * @param string $root The plugin root.
     * @param string $component The plugin's frankenstyle name.
     * @return array|null One line per difference; null when the plugin has no Portuguese file.
     */
    public static function pt_br_mismatches(string $root, string $component): ?array {
        $ptbrfile = self::lang_file($root, $component, 'pt_br');
        if (!is_file($ptbrfile)) {
            return null;
        }
        $en = self::lang_strings(self::lang_file($root, $component, 'en'));
        $ptbr = self::lang_strings($ptbrfile);
        $placeholders = static function (string $text): array {
            preg_match_all('/\{\$a(?:->\w+)?\}/', $text, $matches);
            $found = array_values(array_unique($matches[0]));
            sort($found);
            return $found;
        };
        $problems = [];
        foreach (array_keys(array_diff_key($en, $ptbr)) as $id) {
            $problems[] = "'$id' is in lang/en only";
        }
        foreach (array_keys(array_diff_key($ptbr, $en)) as $id) {
            $problems[] = "'$id' is in lang/pt_br only";
        }
        foreach (array_intersect_key($en, $ptbr) as $id => $text) {
            $enholders = $placeholders($text);
            $ptbrholders = $placeholders($ptbr[$id]);
            if ($enholders !== $ptbrholders) {
                $problems[] = "'$id' has placeholders " . (implode(' ', $enholders) ?: 'none') . ' in lang/en and '
                    . (implode(' ', $ptbrholders) ?: 'none') . ' in lang/pt_br';
            }
        }
        return $problems;
    }

    /**
     * lang/pt_br defines the same ids as lang/en, each with the same placeholders (Strings): the
     * fleet keeps both in lockstep, and a placeholder missing from a translation prints the raw
     * {$a} to Portuguese users.
     *
     * The Portuguese file is export-ignored, so a test run from a release package has none to read.
     *
     * @return void
     */
    public function test_pt_br_matches_en(): void {
        $problems = self::pt_br_mismatches($this->root(), self::COMPONENT);
        if ($problems === null) {
            $this->markTestSkipped('No lang/pt_br file: a release package leaves it out (export-ignore).');
        }
        $this->assertNotEmpty(self::lang_strings(self::lang_file($this->root(), self::COMPONENT, 'pt_br')));
        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * The $version of each Moodle branch's .0 release: the first version a site of that branch runs.
     *
     * Read from core's version.php at each release tag (git show v5.3.0:public/version.php; up to
     * 5.0 the file is at the root). Add a branch when its .0 is tagged: until then the newest branch
     * here has no upper bound. The 3.x rows are there for forks that keep a legacy branch.
     *
     * @return array Branch number => version number.
     */
    public static function branch_first_versions(): array {
        return [
            39 => 2020061500,
            310 => 2020110900,
            311 => 2021051700,
            400 => 2022041900,
            401 => 2022112800,
            402 => 2023042400,
            403 => 2023100900,
            404 => 2024042200,
            405 => 2024100700,
            500 => 2025041400,
            501 => 2025100600,
            502 => 2026042000,
            503 => 2026100500,
        ];
    }

    /**
     * The branch a core version number belongs to, as Moodle names it ('4.5 (405)').
     *
     * @param float $version A core version number.
     * @return string The branch, or 'a branch before 3.9' below the table.
     */
    private static function branch_name_of(float $version): string {
        $found = null;
        foreach (self::branch_first_versions() as $branch => $first) {
            if ($version >= $first) {
                $found = $branch;
            }
        }
        if ($found === null) {
            return 'a branch before 3.9';
        }
        // Branch 39 is 3.9, branch 310 is 3.10.
        $divisor = $found < 100 ? 10 : 100;
        return intdiv($found, $divisor) . '.' . ($found % $divisor) . " ($found)";
    }

    /**
     * What is wrong with the supported range and the requires of a version.php.
     *
     * @param string $root The plugin root.
     * @return array One line per problem.
     */
    public static function supported_range_problems(string $root): array {
        $plugin = (static function (string $file): \stdClass {
            $plugin = new \stdClass();
            include($file);
            return $plugin;
        })($root . '/version.php');

        // The shape core's plugininfo\base::load_disk_version() demands; anything else throws a
        // coding_exception on every page that lists plugins.
        $supported = $plugin->supported ?? null;
        if (
            !is_array($supported) || array_keys($supported) !== [0, 1]
            || !is_int($supported[0]) || !is_int($supported[1]) || $supported[0] > $supported[1]
        ) {
            return ['$plugin->supported must be [lowest branch, highest branch], two integers in order; it is '
                . json_encode($supported) . '.'];
        }
        $low = $supported[0];
        $branches = self::branch_first_versions();
        if (!isset($branches[$low])) {
            return ["The lowest supported branch $low is not one of " . implode(', ', array_keys($branches)) . '.'];
        }
        if (!isset($plugin->requires) || !is_numeric($plugin->requires)) {
            return ['$plugin->requires is missing or not a number.'];
        }
        $requires = (float) $plugin->requires;
        $lowname = self::branch_name_of($branches[$low]);
        $next = array_values(array_filter(array_keys($branches), static function (int $branch) use ($low): bool {
            return $branch > $low;
        }))[0] ?? null;
        if ($requires < $branches[$low]) {
            return ["\$plugin->requires {$plugin->requires} falls in " . self::branch_name_of($requires)
                . ", below the lowest supported branch $lowname: it installs on a branch it does not claim."];
        }
        if ($next !== null && $requires >= $branches[$next]) {
            return ["\$plugin->requires {$plugin->requires} falls in " . self::branch_name_of($requires)
                . ", above the lowest supported branch $lowname: the plugin refuses to install on a branch it claims."];
        }
        return [];
    }

    /**
     * version.php declares $plugin->supported as core accepts it, and $plugin->requires falls in the
     * lowest supported branch (Supported versions): the plugins directory and the fleet's stack mounts
     * read the range, and a requires above its low end refuses the install the range promises.
     *
     * @return void
     */
    public function test_supported_range_and_requires_agree(): void {
        $problems = self::supported_range_problems($this->root());
        $this->assertSame([], $problems, implode("\n", $problems));
    }
}
