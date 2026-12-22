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
 * Upgrade steps for the MAJPScript question type.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Moodle upgrade scripts retain the platform's direct-access guard.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalNotNeeded -- Required by Moodle's standard upgrade-file convention.
defined('MOODLE_INTERNAL') || die();

/**
 * Apply database upgrades for qtype_majpscript.
 *
 * @param int $oldversion The version currently installed.
 * @return bool True when the upgrade succeeds.
 */
function xmldb_qtype_majpscript_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026102700) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('question_majpscript');
        $field = new xmldb_field(
            'allowanswerexpressions',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'jpscontextid'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026102700, 'qtype', 'majpscript');
    }

    if ($oldversion < 2026122100) {
        $dbman = $DB->get_manager();
        $oldtable = new xmldb_table('question_majpscript');
        $newtable = new xmldb_table('qtype_majpscript_options');
        if ($dbman->table_exists($oldtable) && !$dbman->table_exists($newtable)) {
            $dbman->rename_table($oldtable, 'qtype_majpscript_options');
        }
        upgrade_plugin_savepoint(true, 2026122100, 'qtype', 'majpscript');
    }

    return true;
}
