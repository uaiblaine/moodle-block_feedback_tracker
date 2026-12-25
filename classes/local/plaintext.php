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

/**
 * The plain spelling of a name: filtered text that is not HTML, for a consumer that escapes it itself.
 *
 * Such consumers are Mustache double stashes, `textContent` and PARAM_TEXT web service fields. A sink that prints
 * raw (a moodleform label, a select option, a triple stash) wants format_string() with its default escaping and
 * must not come through here.
 *
 * format_string() with escaping off is plain text only while the site setting formatstringstriptags is on, the
 * default. Off, it returns purified HTML ({@see \core\formatting::format_string()}), and an activity name saved in
 * that state is stored as HTML too: "R&D" comes back as "R&amp;D", and a tag fails the whole response of a
 * PARAM_TEXT field. So with the setting off the tags are stripped and the entities decoded here. With it on the
 * value is format_string()'s own, untouched.
 *
 * Apply it once, to the stored string: a second pass decodes a second time.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plaintext {
    /**
     * Format a stored string in its plain spelling.
     *
     * @param string|null $text The stored text.
     * @param \core\context|null $context The context to format and filter it in; null for the page's own.
     * @param bool $filter Whether the string filters run.
     * @return string Plain text, not HTML-escaped.
     */
    public static function format(?string $text, ?\core\context $context = null, bool $filter = true): string {
        $options = ['escape' => false, 'filter' => $filter];
        if ($context !== null) {
            $options['context'] = $context;
        }
        return self::from_formatted(format_string($text, true, $options));
    }

    /**
     * The plain spelling of a string that core has already formatted with escaping off.
     *
     * For the core methods that call format_string() themselves, such as cm_info::get_formatted_name().
     *
     * @param string $formatted What format_string() returned with escaping off.
     * @return string Plain text, not HTML-escaped.
     */
    public static function from_formatted(string $formatted): string {
        if (\core\di::get(\core\formatting::class)->get_striptags()) {
            return $formatted;
        }
        $text = html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // A decoded "<" must not open a tag: PARAM_TEXT would refuse the value, or cut it short. Only ASCII
        // whitespace after it stops strip_tags() from reading one, so the class is spelled out.
        return (string) preg_replace('/<(?![ \t\n\r\x0B\x0C])/', '< ', $text);
    }
}
