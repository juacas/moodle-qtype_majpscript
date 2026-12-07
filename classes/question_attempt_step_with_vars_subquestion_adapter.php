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

namespace qtype_majpscript;

use qtype_numericaljps\local\jps_context_service;

/**
 * Class question_attempt_step_with_vars_subquestion_adapter
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_attempt_step_with_vars_subquestion_adapter extends \question_attempt_step_subquestion_adapter {
    /**
     * Shared JPScript state belongs to the parent attempt step.
     *
     * Prefixing these names can exceed Moodle's 32-character limit for
     * question_attempt_step_data.name. It would also duplicate one snapshot
     * for every embedded numerical answer.
     *
     * @param string $fieldname
     * @param mixed $value
     * @return void
     */
    public function set_qt_var($fieldname, $value) {
        if (!jps_context_service::is_attempt_state_field($fieldname)) {
            parent::set_qt_var($fieldname, $value);
            return;
        }
        if ($this->realstep->get_qt_var($fieldname) === null) {
            $this->realstep->set_qt_var($fieldname, $value);
        }
    }

    /**
     * Get all the jpscript variables for this subquestion attempt step.
     *
     * @param string $fieldname Name of the question-type variable.
     * @return string
     */
    public function get_qt_var($fieldname) {
        if (!jps_context_service::is_attempt_state_field($fieldname)) {
            return parent::get_qt_var($fieldname);
        } else {
            return $this->realstep->get_qt_var($fieldname);
        }
    }
    /**
     * Return subquestion data together with the shared parent JPScript snapshot.
     *
     * @return array Question-type data stored on the attempt step.
     */
    public function get_qt_data() {
        $data = parent::get_qt_data();
        // Add jpscript variables to the data.
        foreach (jps_context_service::attempt_state_fields() as $name) {
            $value = $this->realstep->get_qt_var($name);
            if ($value !== null) {
                $data[$name] = $value;
            }
        }
        return $data;
    }
}
