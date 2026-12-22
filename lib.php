<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Shared JPScript context callbacks for MAJPScript.
 *
 * @package    qtype_majpscript
 * @copyright  2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove references to a JPScript context before the shared context is erased.
 *
 * @param int $contextid Context being erased.
 */
function qtype_majpscript_clear_jps_context_reference(int $contextid): void {
    global $DB;

    $DB->set_field('qtype_majpscript_options', 'jpscontextid', null, ['jpscontextid' => $contextid]);
}
