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
 * Lock factory fixture that plays the request which numbered first.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\fixtures;

/**
 * Numbers one student while the caller waits for the lock, as a concurrent
 * request that held it would have.
 */
final class overtaken_lock_factory extends \core\lock\db_record_lock_factory {
    /** @var \stdClass|null The {assign_user_mapping} row to write, once. */
    public static ?\stdClass $row = null;

    /** @var int The number the other request gave. */
    public static int $number = 0;

    /**
     * Write the other request's row, then take the lock.
     *
     * @param string $resource
     * @param int $timeout
     * @param int $maxlifetime
     * @return \core\lock\lock|false
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        global $DB;
        if (self::$row !== null && str_starts_with($resource, 'blindid_')) {
            self::$number = (int) $DB->insert_record('assign_user_mapping', self::$row);
            self::$row = null;
        }
        return parent::get_lock($resource, $timeout, $maxlifetime);
    }
}
