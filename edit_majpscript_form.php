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
// Extend the multianswer form; add generator fields.

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/question/type/multianswer/edit_multianswer_form.php');
require_once($CFG->dirroot . '/question/type/numericaljps/questiontype.php');
require_once($CFG->dirroot . '/question/type/majpscript/questiontype.php');

use qtype_numericaljps\local\jps_context_service;

/**
 * Editing form for a MAJPScript Cloze question.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_majpscript_edit_form extends qtype_multianswer_edit_form {
    /** Add the context selector and MAJPScript options to the Cloze form.
     *
     * @param MoodleQuickForm $mform Form being constructed.
     * @return void
     */
    protected function definition_inner($mform) {
        global $PAGE;

        // Configure the dependency before TinyMCE starts loading its plugins. js_init_code()
        // runs in the YUI initialisation queue and is too late for an AMD dependency map.
        // Keep the integration optional and respect the site's Tiny Cloze configuration.
        $cloze = core_plugin_manager::instance()->get_plugin_info('tiny_cloze');
        if ($cloze && $cloze->is_enabled()) {
            $PAGE->requires->js_amd_inline("requirejs.config({
                map: {
                    'tiny_cloze/plugin': {
                        'tiny_cloze/commands': 'qtype_majpscript/tiny_cloze_commands'
                    }
                }
            });");
        }

        jps_context_service::add_question_context_selector($this->question, $mform, $this->context);
        $mform->addElement(
            'advcheckbox',
            'allowanswerexpressions',
            get_string('allowanswerexpressions', 'qtype_numericaljps')
        );
        $mform->addHelpButton('allowanswerexpressions', 'allowanswerexpressions', 'qtype_numericaljps');
        $mform->setDefault('allowanswerexpressions', 0);
        // Set majpscript fields.

        /********************
         * BEGIN PARENT CODE
         */
        // Code copied from parent to modify.

        $mform->addElement('hidden', 'reload', 1);
        $mform->setType('reload', PARAM_INT);

        // Remove meaningless defaultmark field.
        $mform->removeElement('defaultmark');
        $this->confirm = optional_param('confirm', false, PARAM_BOOL);

        // Display the questions from questiontext.
        if ($questiontext = optional_param_array('questiontext', false, PARAM_RAW)) {
            // JPSCRIPT: Parse question text to get questiondisplay with placeholders support.
            $this->questiondisplay = fullclone(qtype_majpscript_extract_question($questiontext));
        } else {
            if (!$this->reload && !empty($this->savedquestiondisplay->id)) {
                // Use database data as this is first pass
                // question->id == 0 so no stored datasets.
                $this->questiondisplay = fullclone($this->savedquestiondisplay);
                foreach ($this->questiondisplay->options->questions as $subquestion) {
                    if (!empty($subquestion)) {
                        $subquestion->answer = [''];
                        foreach ($subquestion->options->answers as $ans) {
                            $subquestion->answer[] = $ans->answer;
                        }
                    }
                }
            } else {
                $this->questiondisplay = "";
            }
        }

        if (
            isset($this->savedquestiondisplay->options->questions) &&
                is_array($this->savedquestiondisplay->options->questions)
        ) {
            $countsavedsubquestions = 0;
            foreach ($this->savedquestiondisplay->options->questions as $subquestion) {
                if (!empty($subquestion)) {
                    $countsavedsubquestions++;
                }
            }
        } else {
            $countsavedsubquestions = 0;
        }
        if ($this->reload) {
            if (
                isset($this->questiondisplay->options->questions) &&
                    is_array($this->questiondisplay->options->questions)
            ) {
                $countsubquestions = 0;
                foreach ($this->questiondisplay->options->questions as $subquestion) {
                    if (!empty($subquestion)) {
                        $countsubquestions++;
                    }
                }
            } else {
                $countsubquestions = 0;
            }
        } else {
            $countsubquestions = $countsavedsubquestions;
        }

        $mform->addElement(
            'submit',
            'analyzequestion',
            get_string('decodeverifyquestiontext', 'qtype_multianswer')
        );
        $mform->registerNoSubmitButton('analyzequestion');
        if ($this->reload) {
            for ($sub = 1; $sub <= $countsubquestions; $sub++) {
                if (isset($this->questiondisplay->options->questions[$sub]->qtype)) {
                    $this->editas[$sub] = $this->questiondisplay->options->questions[$sub]->qtype;
                } else {
                    $this->editas[$sub] = optional_param('sub_' . $sub . '_qtype', 'unknown type', PARAM_PLUGIN);
                }

                $storemess = '';
                if (
                    isset($this->savedquestiondisplay->options->questions[$sub]->qtype) &&
                        $this->savedquestiondisplay->options->questions[$sub]->qtype !=
                                $this->questiondisplay->options->questions[$sub]->qtype &&
                        $this->savedquestiondisplay->options->questions[$sub]->qtype != 'subquestion_replacement'
                ) {
                    $this->qtypechange = true;
                    $storemess = ' ' . html_writer::tag(
                        'span',
                        get_string(
                            'storedqtype',
                            'qtype_multianswer',
                            question_bank::get_qtype_name(
                                $this->savedquestiondisplay->options->questions[$sub]->qtype
                            )
                        ),
                        ['class' => 'error']
                    );
                }
                            $mform->addElement('header', 'subhdr' . $sub, get_string(
                                'questionno',
                                'question',
                                '{#' . $sub . '}'
                            ) . '&nbsp;' . question_bank::get_qtype_name(
                                $this->questiondisplay->options->questions[$sub]->qtype
                            ) . $storemess);

                $mform->addElement(
                    'static',
                    'sub_' . $sub . '_questiontext',
                    get_string('questiondefinition', 'qtype_multianswer')
                );

                if (isset($this->questiondisplay->options->questions[$sub]->questiontext)) {
                    $mform->setDefault(
                        'sub_' . $sub . '_questiontext',
                        $this->questiondisplay->options->questions[$sub]->questiontext['text']
                    );
                }

                $mform->addElement(
                    'static',
                    'sub_' . $sub . '_defaultmark',
                    get_string('defaultmark', 'question')
                );
                $mform->setDefault(
                    'sub_' . $sub . '_defaultmark',
                    $this->questiondisplay->options->questions[$sub]->defaultmark
                );

                if ($this->questiondisplay->options->questions[$sub]->qtype == 'shortanswer') {
                    $mform->addElement(
                        'static',
                        'sub_' . $sub . '_usecase',
                        get_string('casesensitive', 'qtype_shortanswer')
                    );
                }

                if ($this->questiondisplay->options->questions[$sub]->qtype == 'multichoice') {
                    $mform->addElement(
                        'static',
                        'sub_' . $sub . '_layout',
                        get_string('layout', 'qtype_multianswer')
                    );
                    $mform->addElement(
                        'static',
                        'sub_' . $sub . '_shuffleanswers',
                        get_string('shuffleanswers', 'qtype_multichoice')
                    );
                }

                foreach ($this->questiondisplay->options->questions[$sub]->answer as $key => $ans) {
                    $mform->addElement(
                        'static',
                        'sub_' . $sub . '_answer[' . $key . ']',
                        get_string('answer', 'question')
                    );

                    if (
                        $this->questiondisplay->options->questions[$sub]->qtype == 'numericaljps' &&
                            $key == 0
                    ) {
                        $mform->addElement(
                            'static',
                            'sub_' . $sub . '_tolerance[' . $key . ']',
                            get_string('acceptederror', 'qtype_numerical')
                        );
                    }

                    $mform->addElement(
                        'static',
                        'sub_' . $sub . '_fraction[' . $key . ']',
                        get_string('gradenoun')
                    );

                    $mform->addElement(
                        'static',
                        'sub_' . $sub . '_feedback[' . $key . ']',
                        get_string('feedback', 'question')
                    );
                }
            }

            $this->negativediff = $countsavedsubquestions - $countsubquestions;
            if (
                ($this->negativediff > 0) || $this->qtypechange ||
                    ($this->usedinquiz && $this->negativediff != 0)
            ) {
                $mform->addElement(
                    'header',
                    'additemhdr',
                    get_string('warningquestionmodified', 'qtype_multianswer')
                );
            }
            if ($this->negativediff > 0) {
                $mform->addElement(
                    'static',
                    'alert1',
                    "<strong>" .
                        get_string('questiondeleted', 'qtype_multianswer') . "</strong>",
                    get_string('questionsless', 'qtype_multianswer', $this->negativediff)
                );
            }
            if ($this->qtypechange) {
                $mform->addElement(
                    'static',
                    'alert1',
                    "<strong>" .
                        get_string('questiontypechanged', 'qtype_multianswer') . "</strong>",
                    get_string('questiontypechangedcomment', 'qtype_multianswer')
                );
            }
        }
        if ($this->usedinquiz) {
            if ($this->negativediff < 0) {
                $diff = $countsubquestions - $countsavedsubquestions;
                $mform->addElement(
                    'static',
                    'alert1',
                    "<strong>" .
                        get_string('questionsadded', 'qtype_multianswer') . "</strong>",
                    "<strong>" . get_string('questionsmore', 'qtype_multianswer', $diff) .
                    "</strong>"
                );
            }
            $a = new stdClass();
            $a->nb_of_quiz = $this->nbofquiz;
            $a->nb_of_attempts = $this->nbofattempts;
            $mform->addElement(
                'header',
                'additemhdr2',
                get_string('questionusedinquiz', 'qtype_multianswer', $a)
            );
            $mform->addElement(
                'static',
                'alertas',
                get_string('youshouldnot', 'qtype_multianswer')
            );
        }
        if (
            ($this->negativediff > 0 || $this->usedinquiz &&
                ($this->negativediff > 0 || $this->negativediff < 0 || $this->qtypechange)) &&
                        $this->reload
        ) {
            $mform->addElement(
                'header',
                'additemhdr',
                get_string('questionsaveasedited', 'qtype_multianswer')
            );
            $mform->addElement(
                'checkbox',
                'confirm',
                '',
                get_string('confirmquestionsaveasedited', 'qtype_multianswer')
            );
            $mform->setDefault('confirm', 0);
        } else {
            $mform->addElement('hidden', 'confirm', 0);
            $mform->setType('confirm', PARAM_BOOL);
        }

        $this->add_interactive_settings(true, true);
    }

    /**
     *  Validation override. Bypass parent.
     * @param mixed $data
     * @param mixed $files
     * @return array
     */
    public function validation($data, $files) {

        // Bypass multianswer validation.
        $errors = question_edit_form::validation($data, $files);

        $questiondisplay = qtype_majpscript_extract_question($data['questiontext']);
        // Validate using majpscript validator that allows placeholders.
        $errors = array_merge($errors, qtype_majpscript_validate_question($questiondisplay));

        if (
            ($this->negativediff > 0 || $this->usedinquiz &&
                ($this->negativediff > 0 || $this->negativediff < 0 ||
                        $this->qtypechange)) && !$this->confirm
        ) {
            $errors['confirm'] =
                    get_string('confirmsave', 'qtype_multianswer', $this->negativediff);
        }

        // Additional validation for majpscript fields.
        if (!empty($data['var_generator']) && !is_callable($data['var_generator'])) {
            $errors['var_generator'] = get_string('err_var_generator_not_callable', 'qtype_majpscript');
        }
        if (!empty($data['var_gen_params'])) {
            json_decode($data['var_gen_params'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors['var_gen_params'] = get_string('err_var_gen_params_json', 'qtype_majpscript');
            }
        }

        return $errors;
    }
    /**
     * Override multianswer set_data to get rid of numerical format errors.
     * @param mixed $question
     * @throws moodle_exception
     * @return void
     */
    public function set_data($question) {
        global $DB;
        $defaultvalues = [];
        if (
            isset($question->id) && $question->id && $question->qtype &&
                $question->questiontext
        ) {
            foreach ($question->options->questions as $key => $wrapped) {
                if (!empty($wrapped)) {
                    // The old way of restoring the definitions is kept to gradually
                    // update all multianswer questions.
                    if (empty($wrapped->questiontext)) {
                        $parsableanswerdef = '{' . $wrapped->defaultmark . ':';
                        switch ($wrapped->qtype) {
                            case 'multichoice':
                                $parsableanswerdef .= 'MULTICHOICE:';
                                break;
                            case 'shortanswer':
                                $parsableanswerdef .= 'SHORTANSWER:';
                                break;
                            case 'numericaljps':
                                $parsableanswerdef .= 'NUMERICAL:';
                                break;
                            case 'subquestion_replacement':
                                continue 2;
                            default:
                                throw new \moodle_exception(
                                    'unknownquestiontype',
                                    'question',
                                    '',
                                    $wrapped->qtype
                                );
                        }
                        $separator = '';
                        foreach ($wrapped->options->answers as $subanswer) {
                            $parsableanswerdef .= $separator
                                . '%' . round(100 * $subanswer->fraction) . '%';
                            if (is_array($subanswer->answer)) {
                                $parsableanswerdef .= $subanswer->answer['text'];
                            } else {
                                $parsableanswerdef .= $subanswer->answer;
                            }
                            if (!empty($wrapped->options->tolerance)) {
                                // Special for numerical answers.
                                $parsableanswerdef .= ":{$wrapped->options->tolerance}";
                                // We only want tolerance for the first alternative, it will
                                // be applied to all of the alternatives.
                                unset($wrapped->options->tolerance);
                            }
                            if ($subanswer->feedback) {
                                $parsableanswerdef .= "#{$subanswer->feedback}";
                            }
                            $separator = '~';
                        }
                        $parsableanswerdef .= '}';
                        // Fix the questiontext fields of old questions.
                        $DB->set_field(
                            'question',
                            'questiontext',
                            $parsableanswerdef,
                            ['id' => $wrapped->id]
                        );
                    } else {
                        $parsableanswerdef = str_replace('&#', '&\#', $wrapped->questiontext);
                    }
                    $question->questiontext = str_replace(
                        "{#$key}",
                        $parsableanswerdef,
                        $question->questiontext
                    );
                }
            }
        }

        // Set default to $questiondisplay questions elements.
        if ($this->reload) {
            if (isset($this->questiondisplay->options->questions)) {
                $subquestions = fullclone($this->questiondisplay->options->questions);
                if (count($subquestions)) {
                    $sub = 1;
                    foreach ($subquestions as $subquestion) {
                        $prefix = 'sub_' . $sub . '_';

                        // Validate parameters.
                        $answercount = 0;
                        $maxgrade = false;
                        $maxfraction = -1;
                        if ($subquestion->qtype == 'shortanswer') {
                            switch ($subquestion->usecase) {
                                case '1':
                                    $defaultvalues[$prefix . 'usecase'] =
                                            get_string('caseyes', 'qtype_shortanswer');
                                    break;
                                case '0':
                                default:
                                    $defaultvalues[$prefix . 'usecase'] =
                                            get_string('caseno', 'qtype_shortanswer');
                            }
                        }

                        if ($subquestion->qtype == 'multichoice') {
                            $defaultvalues[$prefix . 'layout'] = $subquestion->layout;
                            if ($subquestion->single == 1) {
                                switch ($subquestion->layout) {
                                    case '0':
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layoutselectinline', 'qtype_multianswer');
                                        break;
                                    case '1':
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layoutvertical', 'qtype_multianswer');
                                        break;
                                    case '2':
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layouthorizontal', 'qtype_multianswer');
                                        break;
                                    default:
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layoutundefined', 'qtype_multianswer');
                                }
                            } else {
                                switch ($subquestion->layout) {
                                    case '1':
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layoutmultiple_vertical', 'qtype_multianswer');
                                        break;
                                    case '2':
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layoutmultiple_horizontal', 'qtype_multianswer');
                                        break;
                                    default:
                                        $defaultvalues[$prefix . 'layout'] =
                                            get_string('layoutundefined', 'qtype_multianswer');
                                }
                            }
                            if ($subquestion->shuffleanswers) {
                                $defaultvalues[$prefix . 'shuffleanswers'] = get_string('yes', 'moodle');
                            } else {
                                $defaultvalues[$prefix . 'shuffleanswers'] = get_string('no', 'moodle');
                            }
                        }
                        foreach ($subquestion->answer as $key => $answer) {
                            if ($subquestion->qtype == 'numericaljps' && $key == 0) {
                                // Variable-based tolerances are not supported by the editor yet.
                                $defaultvalues[$prefix . 'tolerance[' . $key . ']'] =
                                        $subquestion->tolerance[0];
                            }
                            if (is_array($answer)) {
                                $answer = $answer['text'];
                            }
                            $trimmedanswer = trim($answer);
                            if ($trimmedanswer !== '') {
                                $answercount++;
                                if (
                                    $subquestion->qtype == 'numericaljps' &&
                                    !(
                                        qtype_numericaljps::is_valid_number($trimmedanswer) ||
                                        $trimmedanswer == '*'
                                    )
                                ) {
                                    $this->_form->setElementError(
                                        $prefix . 'answer[' . $key . ']',
                                        get_string(
                                            'answermustbenumberorstar',
                                            'qtype_numerical'
                                        )
                                    );
                                }
                                if ($subquestion->fraction[$key] == 1) {
                                    $maxgrade = true;
                                }
                                if ($subquestion->fraction[$key] > $maxfraction) {
                                    $maxfraction = $subquestion->fraction[$key];
                                }
                                // For 'multiresponse' we are OK if there is at least one fraction > 0.
                                if (
                                    $subquestion->qtype == 'multichoice' && $subquestion->single == 0 &&
                                    $subquestion->fraction[$key] > 0
                                ) {
                                    $maxgrade = true;
                                }
                            }

                            $defaultvalues[$prefix . 'answer[' . $key . ']'] =
                                    htmlspecialchars($answer, ENT_COMPAT);
                        }
                        if ($answercount == 0) {
                            if ($subquestion->qtype == 'multichoice') {
                                $this->_form->setElementError(
                                    $prefix . 'answer[0]',
                                    get_string('notenoughanswers', 'qtype_multichoice', 2)
                                );
                            } else {
                                $this->_form->setElementError(
                                    $prefix . 'answer[0]',
                                    get_string('notenoughanswers', 'question', 1)
                                );
                            }
                        }
                        if ($maxgrade == false) {
                            $this->_form->setElementError(
                                $prefix . 'fraction[0]',
                                get_string('fractionsnomax', 'question')
                            );
                        }
                        foreach ($subquestion->feedback as $key => $answer) {
                            $defaultvalues[$prefix . 'feedback[' . $key . ']'] =
                                    htmlspecialchars($answer['text'], ENT_COMPAT);
                        }
                        foreach ($subquestion->fraction as $key => $answer) {
                            $defaultvalues[$prefix . 'fraction[' . $key . ']'] = $answer;
                        }

                        $sub++;
                    }
                }
            }
        }
        $defaultvalues['alertas'] = "<strong>" . get_string('questioninquiz', 'qtype_multianswer') .
                "</strong>";

        if ($defaultvalues != "") {
            $question = (object)((array)$question + $defaultvalues);
        }
        $question = $this->data_preprocessing_hints($question, true, true);
        question_edit_form::set_data($question);
    }

    /** Return the Frankenstyle question type name.
     *
     * @return string Question type name.
     */
    public function qtype() {
        return 'majpscript';
    }
     /**
      * Perform an preprocessing needed on the data passed to {@link set_data()}
      * before it is used to initialise the form.
      * @param object $question the data being passed to the form.
      * @return object $question the modified data.
      */
    protected function data_preprocessing($question) {
        return $question;
    }
}
