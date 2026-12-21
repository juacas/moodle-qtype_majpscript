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

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/question/type/numericaljps/backup/moodle2/restore_qtype_numericaljps_plugin.class.php');

use qtype_numericaljps\local\jps_context_service;

/**
 * Restore plugin class for qtype_majpscript.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_majpscript_plugin extends restore_qtype_numericaljps_plugin {
    /**
     * Returns the paths to be handled by the plugin at question level.
     *
     * @return array Array of restore_path_element objects.
     */
    protected function define_question_plugin_structure() {
        $paths = [];

        // This qtype uses question_answers, add them.
        $this->add_question_question_answers($paths);

        // Add own qtype stuff (majpscript).
        $elename = 'majpscript';
        $elepath = $this->get_pathfor('/majpscript');
        $paths[] = new restore_path_element($elename, $elepath);

        // Add jpscontext path (child of majpscript).
        $elename = 'jpscontext';
        $elepath = $this->get_pathfor('/majpscript/jpscontext');
        $paths[] = new restore_path_element($elename, $elepath);

        return $paths;
    }

    /**
     * Process the qtype/majpscript element.
     *
     * @param array|object $data Element data.
     */
    public function process_majpscript($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id ?? 0;
        $oldjpscontextid = $data->jpscontextid ?? null;

        // Detect if the question is created or mapped.
        $oldquestionid = $this->get_old_parentid('question');
        $newquestionid = $this->get_new_parentid('question');
        $questioncreated = (bool)$this->get_mappingid('question_created', $oldquestionid);

        // If the question has been created by restore, we need to create its data too.
        if ($questioncreated) {
            // Adjust columns.
            $data->question = $newquestionid;

            // Remove old id.
            unset($data->id);

            // Store jpscontextid temporarily and set to 0.
            // Will be updated when jpscontext is processed.
            $data->jpscontextid = 0;

            // Insert record.
            $newitemid = $DB->insert_record('qtype_majpscript_options', $data);

            // Create mapping for the majpscript record.
            $this->set_mapping('majpscript', $oldid, $newitemid);

            // Store the old jpscontextid for later use when processing jpscontext.
            if ($oldjpscontextid) {
                $this->set_mapping('majpscript_jpscontextid', $oldid, $oldjpscontextid, false);
            }
        }
    }

    /**
     * Process the jpscontext element.
     * Handles deduplication by UUID - if a context with the same UUID exists, reuse it.
     * Uses shared table qtype_numericaljps_context.
     *
     * @param array|object $data Element data.
     */
    public function process_jpscontext($data) {
        parent::process_jpscontext($data);

        // The parent restore class updates numericaljps options. Majpscript
        // stores the context in its own record, so update that record too.
        global $DB;
        $data = (object)$data;
        $oldquestionid = $this->get_old_parentid('question');
        $newquestionid = $this->get_new_parentid('question');
        $questioncreated = (bool)$this->get_mappingid('question_created', $oldquestionid);
        if (!$questioncreated || empty($data->id)) {
            return;
        }
        $contextid = $this->get_mappingid('jpscontext', $data->id);
        if (!$contextid) {
            // Parent process_jpscontext maps the context by question, so use
            // the current question's mapping when the XML context has no id.
            $contextid = jps_context_service::get_mapped_contextid((int)$newquestionid);
        }
        if ($contextid) {
            $this->update_option_jpscontextid(
                $newquestionid,
                (int)$contextid,
                'qtype_majpscript_options',
                'question'
            );
        }
    }

    /**
     * Recode wrapped-question ids after all questions have been restored.
     * This mirrors qtype_multianswer's deferred sequence recoding.
     */
    public function after_execute_question() {
        global $DB;

        $records = $DB->get_recordset_sql(
            "SELECT qm.id, qm.sequence
               FROM {qtype_majpscript_options} qm
               JOIN {backup_ids_temp} bi ON bi.newitemid = qm.question
              WHERE bi.backupid = ?
                AND bi.itemname = 'question_created'",
            [$this->get_restoreid()]
        );
        foreach ($records as $record) {
            $oldids = preg_split('/,/', (string)$record->sequence, -1, PREG_SPLIT_NO_EMPTY);
            $newids = [];
            foreach ($oldids as $oldid) {
                $newid = $this->get_mappingid('question', $oldid);
                if ($newid) {
                    $newids[] = $newid;
                }
            }
            $DB->set_field('qtype_majpscript_options', 'sequence', implode(',', $newids), ['id' => $record->id]);
        }
        $records->close();
    }

    /**
     * Given one question_states record, return the answer
     * recoded pointing to all the restored stuff.
     *
     * @param object $state Question state data.
     * @return string Recoded answer.
     */
    public function recode_legacy_state_answer($state) {
        $answer = $state->answer;
        $result = '';

        if (strpos($answer, '-') !== false) {
            $ans = explode('-', $answer);
            $result = $this->get_mappingid('question_answer', $ans[0]) . '-';
            if (isset($ans[1])) {
                $result .= $ans[1];
            }
        } else {
            $result = $this->get_mappingid('question_answer', $answer);
        }

        return $result;
    }
}
