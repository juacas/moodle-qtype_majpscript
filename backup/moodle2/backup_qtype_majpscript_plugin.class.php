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
 * Class backup_qtype_majpscript_plugin
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/question/type/numericaljps/backup/moodle2/backup_qtype_numericaljps_plugin.class.php');

/**
 * Define the backup structure for MAJPScript questions.
 */
class backup_qtype_majpscript_plugin extends \backup_qtype_plugin {
    /**
     * Returns the qtype information to attach to question element
     */
    protected function define_question_plugin_structure() {
        // Define the virtual plugin element with the condition to fulfill.
        $plugin = $this->get_plugin_element(null, '../../qtype', 'majpscript');
        // Create one standard named plugin element (the visible container).
        $pluginwrapper = new backup_nested_element($this->get_recommended_name());

        // Connect the visible container ASAP.
        $plugin->add_child($pluginwrapper);

        // This qtype uses standard question_answers, add them here
        // to the tree before any other information that will use them.
        $this->add_question_question_answers($pluginwrapper);

        // Now create the qtype own structures.
        $majpscript = new backup_nested_element(
            'majpscript',
            ['id'],
            [
                'question',
                'sequence',
                'jpscontextid',
                'allowanswerexpressions',
            ]
        );
        // Now the own qtype tree.
        $pluginwrapper->add_child($majpscript);
        // Set source to populate the data.
        $majpscript->set_source_table(
            'qtype_majpscript_options',
            ['question' => backup::VAR_PARENTID]
        );
        \backup_qtype_numericaljps_plugin::add_jpscontext_element($majpscript);
        return $plugin;
    }
}
