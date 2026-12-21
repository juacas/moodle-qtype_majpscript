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
 * Question type implementation for MAJPScript Cloze questions.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_numericaljps\local\jps_context_service;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/question/type/multianswer/questiontype.php');
require_once($CFG->dirroot . '/question/type/numericaljps/questiontype.php');

/**
 * Question type class for majpscript question type.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_majpscript extends qtype_multianswer {
    /**
     * Rebuild the Cloze source used by the XML exporter.
     *
     * The database stores the parent question with {#n} placeholders and the
     * original Cloze blocks in the wrapped questions. The plugin exports this
     * reconstructed source in its own XML node for portable import.
     *
     * @param object $question Question data prepared by qformat_xml.
     * @return string Question text suitable for Moodle XML export.
     */
    public function get_questiontext_for_xml_export($question): string {
        $questiontext = (string)$question->questiontext;
        foreach ($question->options->questions ?? [] as $index => $subquestion) {
            $subtext = $subquestion->questiontext ?? '';
            if (is_array($subtext)) {
                $subtext = $subtext['text'] ?? '';
            }
            if ($subtext !== '') {
                $questiontext = str_replace('{#' . $index . '}', (string)$subtext, $questiontext);
            }
        }
        return $questiontext;
    }

    /**
     * Export the JPS context associated with the question.
     *
     * Store the Cloze source separately because standard Moodle XML writes the
     * parent question text with {#n} placeholders before calling this method.
     * The extra node lets this plugin restore the original blocks on any core version.
     *
     * @param object $question Question data prepared by qformat_xml.
     * @param qformat_xml $format XML format instance.
     * @param mixed $extra Additional format data.
     * @return string XML fragment.
     */
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $contextid = (int)($question->options->jpscontextid ?? $question->jpscontextid ?? 0);
        $context = $contextid ? jps_context_service::load($contextid) : null;
        return "    <clozesource>" . $format->xml_escape($this->get_questiontext_for_xml_export($question)) .
            "</clozesource>\n    <jpscontext>" . $format->xml_escape($context ? $context->to_json() : '') .
            "</jpscontext>\n    <allowanswerexpressions>" .
            (!empty($question->options->allowanswerexpressions) ? '1' : '0') .
            "</allowanswerexpressions>\n";
    }

    /**
     * Import a majpscript question from Moodle XML.
     *
     * @param array $data Parsed XML question.
     * @param mixed $question Existing question, if any.
     * @param qformat_xml $format XML format instance.
     * @param mixed $extra Additional format data.
     * @return stdClass|false Imported question data.
     */
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        global $USER;

        $qo = $format->import_headers($data);
        $clozesource = (string)$format->getpath($data, ['#', 'clozesource', 0, '#'], '');
        $source = [
            'text' => $clozesource !== '' ? $clozesource : $qo->questiontext,
            'format' => $qo->questiontextformat,
            'itemid' => '',
        ];
        $parsed = qtype_majpscript_extract_question($source);
        $errors = qtype_majpscript_validate_question($parsed);
        if ($errors) {
            throw new moodle_exception(
                'invalidmultianswerquestion',
                'qtype_multianswer',
                '',
                implode(' ', $errors)
            );
        }

        $qo->qtype = 'majpscript';
        $qo->allowanswerexpressions = (int)$format->getpath(
            $data,
            ['#', 'allowanswerexpressions', 0, '#'],
            0
        );
        $qo->questiontext = $parsed->questiontext['text'];
        $qo->defaultmark = $parsed->defaultmark;
        $qo->options = $parsed->options;

        $contextjson = trim((string)$format->getpath($data, ['#', 'jpscontext', 0, '#'], ''));
        if ($contextjson !== '') {
            $context = jps_context_service::from_json($contextjson);
            $context = jps_context_service::get_or_store($context, $USER, null);
            $qo->jpscontextid = (int)$context->id;
        } else {
            $qo->jpscontextid = 0;
        }

        return $qo;
    }

    /**
     * Save script and context.
     * @param mixed $question
     * @return void
     */
    public function save_question_options($question) {
        global $DB;
        $result = new stdClass();

        // This function needs to be able to handle the case where the existing set of wrapped
        // questions does not match the new set of wrapped questions so that some need to be
        // created, some modified and some deleted.
        // Unfortunately the code currently simply overwrites existing ones in sequence. This
        // will make re-marking after a re-ordering of wrapped questions impossible and
        // will also create difficulties if questiontype specific tables reference the id.

        // First we get all the existing wrapped questions.
        $oldwrappedquestions = [];
        if (isset($question->oldparent)) {
            if (
                $oldwrappedids = $DB->get_field(
                    'qtype_majpscript_options',
                    'sequence',
                    ['question' => $question->oldparent]
                )
            ) {
                $oldwrappedidsarray = explode(',', $oldwrappedids);
                $unorderedquestions = $DB->get_records_list('question', 'id', $oldwrappedidsarray);

                // Keep the order as given in the sequence field.
                foreach ($oldwrappedidsarray as $questionid) {
                    if (isset($unorderedquestions[$questionid])) {
                        $oldwrappedquestions[] = $unorderedquestions[$questionid];
                    }
                }
            }
        }

        $sequence = [];
        foreach ($question->options->questions as $wrapped) {
            if (!empty($wrapped)) {
                // If we still have some old wrapped question ids, reuse the next of them.
                $wrapped->id = 0;
                if (
                    is_array($oldwrappedquestions) &&
                        $oldwrappedquestion = array_shift($oldwrappedquestions)
                ) {
                    // Wrapped questions inherit the new parent's version number. An old
                    // wrapped bank entry may already contain that version (for example
                    // after importing or restoring question versions out of order).
                    // Reusing it would violate question_versions' unique bank/version
                    // key, so start a new bank entry for this wrapped question instead.
                    $parentversions = get_question_version($question->id);
                    $parentversion = $parentversions[array_key_first($parentversions)]->version;
                    $oldbankentryid = $DB->get_field(
                        'question_versions',
                        'questionbankentryid',
                        ['questionid' => $oldwrappedquestion->id],
                        MUST_EXIST
                    );
                    if (
                        !$DB->record_exists(
                            'question_versions',
                            ['questionbankentryid' => $oldbankentryid, 'version' => $parentversion]
                        )
                    ) {
                        $wrapped->oldid = $oldwrappedquestion->id;
                    }
                    if ($oldwrappedquestion->qtype != $wrapped->qtype) {
                        switch ($oldwrappedquestion->qtype) {
                            case 'multichoice':
                                $DB->delete_records(
                                    'qtype_multichoice_options',
                                    ['questionid' => $oldwrappedquestion->id]
                                );
                                break;
                            case 'shortanswer':
                                $DB->delete_records(
                                    'qtype_shortanswer_options',
                                    ['questionid' => $oldwrappedquestion->id]
                                );
                                break;
                            case 'numericaljps':
                                $DB->delete_records(
                                    'question_numericaljps',
                                    ['question' => $oldwrappedquestion->id]
                                );
                                break;
                            default:
                                throw new moodle_exception(
                                    'qtypenotrecognized',
                                    'qtype_multianswer',
                                    '',
                                    $oldwrappedquestion->qtype
                                );
                        }
                    }
                }
            }
            $wrapped->name = $question->name;
            $wrapped->parent = $question->id;
            $previousid = $wrapped->id;
            // Save_question strips this extra bit off the category again.
            $wrapped->category = $question->category . ',1';
            $wrapped = question_bank::get_qtype($wrapped->qtype)->save_question(
                $wrapped,
                clone($wrapped)
            );
            $sequence[] = $wrapped->id;
            if ($previousid != 0 && $previousid != $wrapped->id) {
                // For some reasons a new question has been created
                // so delete the old one.
                question_delete_question($previousid);
            }
        }

        // Delete redundant wrapped questions.
        if (is_array($oldwrappedquestions) && count($oldwrappedquestions)) {
            foreach ($oldwrappedquestions as $oldwrappedquestion) {
                question_delete_question($oldwrappedquestion->id);
            }
        }

        // Keep a row even when the editor currently contains no subquestion;
        // get_question_options() relies on it. Clearing the selector also
        // removes the old context mapping.
        $multianswer = new stdClass();
        $multianswer->question = $question->id;
        $multianswer->jpscontextid = (int)($question->jpscontextid ?? 0);
        $multianswer->allowanswerexpressions = !empty($question->allowanswerexpressions) ? 1 : 0;
        $multianswer->sequence = implode(',', $sequence);
        if ($oldid = $DB->get_field('qtype_majpscript_options', 'id', ['question' => $question->id])) {
            $multianswer->id = $oldid;
            $DB->update_record('qtype_majpscript_options', $multianswer);
        } else {
            $DB->insert_record('qtype_majpscript_options', $multianswer);
        }
        jps_context_service::map_question($question->id, $multianswer->jpscontextid);

        $this->save_hints($question, true);
    }
    /**
     * Load options in question and subquestions.
     * Cloned from multianswer.
     * @param mixed $question
     * @return bool
     */
    public function get_question_options($question) {
        global $DB;
        // Bypass multianswer to avoid loading its options.
        question_type::get_question_options($question);
        // Get relevant data indexed by positionkey from the multianswers table.
        $record = $DB->get_record(
            'qtype_majpscript_options',
            ['question' => $question->id],
            '*',
            MUST_EXIST
        );
        $question->options->jpscontextid = (int)$record->jpscontextid;
        $question->jpscontextid = (int)$record->jpscontextid;
        $question->options->allowanswerexpressions = (int)($record->allowanswerexpressions ?? 0);
        $question->allowanswerexpressions = !empty($record->allowanswerexpressions);

        if (empty($record->sequence)) {
            $question->options->questions = [];
            return true;
        }

        $sequence = $record->sequence;

        $wrappedquestions = $DB->get_records_list(
            'question',
            'id',
            explode(',', $sequence),
            'id ASC'
        );

        // We want an array with question ids as index and the positions as values.
        $sequence = array_flip(explode(',', $sequence));
        array_walk($sequence, function (&$val) {
            $val++;
        });

        // Due to a bug, questions can be lost (see MDL-54724). So we first fill the question
        // options with this dummy "replacement" type. These are overridden in the loop below
        // leaving behind only those questions which no longer exist. The renderer then looks
        // for this deleted type to display information to the user about the corrupted question
        // data.
        foreach ($sequence as $seq) {
            $question->options->questions[$seq] = (object)[
                'qtype' => 'subquestion_replacement',
                'defaultmark' => 1,
                'options' => (object)[
                    'answers' => [],
                ],
            ];
        }

        foreach ($wrappedquestions as $wrapped) {
            question_bank::get_qtype($wrapped->qtype)->get_question_options($wrapped);
            // For wrapped questions the maxgrade is always equal to the defaultmark,
            // there is no entry in the question_instances table for them.
            $wrapped->category = $question->categoryobject->id;
            $question->options->questions[$sequence[$wrapped->id]] = $wrapped;
        }
        $question->hints = $DB->get_records(
            'question_hints',
            ['questionid' => $question->id],
            'id ASC'
        );

        return true;
    }

    /**
     * Initialise a question instance and propagate context settings to children.
     *
     * @param question_definition $question Runtime question definition.
     * @param object $questiondata Persisted question data.
     * @return void
     */
    public function initialise_question_instance(question_definition $question, $questiondata) {
        // Store jpscontextid in all subquestions.
        $jpscontextid = $questiondata->jpscontextid ?? $questiondata->options->jpscontextid ?? null;
        $allowanswerexpressions = !empty($questiondata->allowanswerexpressions)
            || !empty($questiondata->options->allowanswerexpressions);
        foreach ($questiondata->options->questions as $subq) {
            $subq->jpscontextid = $jpscontextid;
            $subq->allowanswerexpressions = $allowanswerexpressions;

            if ($subq->qtype !== 'multichoice' || empty($subq->questiontext)) {
                continue;
            }

            // Earlier versions saved some shuffled Cloze types with shuffleanswers=0.
            // The embedded Cloze source is authoritative for layout and shuffling.
            try {
                $source = qtype_majpscript_extract_question([
                    'text' => $subq->questiontext,
                    'format' => $subq->questiontextformat,
                    'itemid' => 0,
                ]);
                if (count($source->options->questions) === 1) {
                    $choice = reset($source->options->questions);
                    if ($choice->qtype === 'multichoice') {
                        $subq->options->shuffleanswers = $choice->shuffleanswers;
                        $subq->options->layout = $choice->layout;
                    }
                }
            } catch (\moodle_exception $e) {
                // Preserve saved options if a legacy subquestion cannot be parsed.
                unset($e);
            }
        }
        // Reimplementation of the multianswer version to handle subquestions.
        parent::initialise_question_instance($question, $questiondata);

        $question->jpscontextid = $jpscontextid;
        $question->allowanswerexpressions = $allowanswerexpressions;
    }

    /**
     * If your question type has a table that extends the question table, and
     * you want the base class to automatically save, backup and restore the extra fields,
     * override this method to return an array wherer the first element is the table name,
     * and the subsequent entries are the column names (apart from id and questionid).
     *
     * @return mixed array as above, or null to tell the base class to do nothing.
     */
    public function extra_question_fields() {
        return null;
    }
    /**
     * Delete any question-type specific data for this question.
     *
     * @param int $questionid Question ID.
     * @param int $contextid Moodle context ID.
     * @return void
     */
    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records('qtype_majpscript_options', ['question' => $questionid]);
        jps_context_service::unmap_question($questionid);
        question_type::delete_question($questionid, $contextid);
    }
    /**
     * Override saving to set qtype.
     * @param mixed $authorizedquestion
     * @param mixed $form
     * @return object
     */
    public function save_question($authorizedquestion, $form) {

        $question = qtype_majpscript_extract_question($form->questiontext);
        if (isset($authorizedquestion->id)) {
            $question->id = $authorizedquestion->id;
        }
        $question->category = $form->category;

        $question->jpscontextid = (int)($form->jpscontextid ?? 0);
        $question->options->jpscontextid = $question->jpscontextid;
        $question->allowanswerexpressions = !empty($form->allowanswerexpressions);
        $question->options->allowanswerexpressions = $question->allowanswerexpressions ? 1 : 0;

        $form->defaultmark = $question->defaultmark;
        $form->questiontext = $question->questiontext;
        $form->questiontextformat = 0;
        $form->options = clone($question->options);
        unset($question->options);
        return question_type::save_question($question, $form);
    }
}

/**
 * Extract Cloze subquestions using the core parser, with numericaljps placeholders.
 *
 * Also accepts the existing majpscript headers without a weight and the legacy
 * {position:TYPE:weight:=answer} notation. Standard {weight:TYPE:...} headers
 * retain the same meaning as in multianswer.
 *
 * @param array $text Editor data with text, format and itemid.
 * @return stdClass The question and its extracted subquestions.
 */
function qtype_majpscript_extract_question($text) {
    $question = qtype_multianswer_extract_question(array_replace($text, ['text' => '']));
    $question->qtype = 'majpscript';
    $question->questiontext = $text;
    $src = (string)$text['text'];
    $positionkey = 1;
    $searchfrom = 0;

    // Preserve escaped closing braces within answers and feedback, and skip slot markers.
    // Math notation and HTML attributes can also contain braces, so skip groups
    // that do not have Cloze header syntax instead of treating them as question types.
    while (preg_match('/\{(?!#)((?:\\\\.|[^\\\\}])+)\}/s', $src, $match, PREG_OFFSET_CAPTURE, $searchfrom)) {
        $full = $match[0][0];
        $offset = $match[0][1];
        $inside = trim($match[1][0]);
        if (!preg_match('/^(?:(\d*):)?([A-Z_]+):(.*)$/is', $inside, $header)) {
            $searchfrom = $offset + strlen($full);
            continue;
        }
        $norm = $header[1] !== '' ? (float)$header[1] : 1.0;
        $qtype = strtoupper($header[2]);
        $alternatives = $header[3];

        // Keep the legacy extra weight only when followed by an explicit grade.
        // A plain numerical answer followed by its tolerance is not a weight.
        if (preg_match('/^(-?\d+(?:\.\d+)?):(?=[=%])/', $alternatives, $legacyweight)) {
            $norm = (float)$legacyweight[1];
            $alternatives = substr($alternatives, strlen($legacyweight[0]));
        }

        // Existing long aliases are translated to the standard Cloze spellings.
        $qtype = strtr($qtype, [
            'MULTICHOICE_HORIZONTAL_SHUFFLED' => 'MULTICHOICE_HS',
            'MULTICHOICE_VERTICAL_SHUFFLED' => 'MULTICHOICE_VS',
            'MULTICHOICE_HORIZONTAL' => 'MULTICHOICE_H',
            'MULTICHOICE_VERTICAL' => 'MULTICHOICE_V',
            'MULTICHOICE_SHUFFLED' => 'MULTICHOICE_S',
            'MULTIRESPONSE_HORIZONTAL_SHUFFLED' => 'MULTIRESPONSE_HS',
            'MULTIRESPONSE_VERTICAL_SHUFFLED' => 'MULTIRESPONSE_S',
            'MULTIRESPONSE_HORIZONTAL' => 'MULTIRESPONSE_H',
            'MULTIRESPONSE_VERTICAL' => 'MULTIRESPONSE',
            'MULTIRESPONSE_SHUFFLED' => 'MULTIRESPONSE_S',
        ]);

        // Core owns type aliases, layout, shuffling, fractions, feedback and escaping.
        // Apply the weight separately so existing fractional majpscript weights still work.
        $parsed = qtype_multianswer_extract_question(array_replace($text, [
            'text' => '{1:' . $qtype . ':' . $alternatives . '}',
        ]));
        if (empty($parsed->options->questions)) {
            throw new \moodle_exception('unknownquestiontype', 'question', '', $qtype);
        }
        $wrapped = $parsed->options->questions[1];
        $wrapped->defaultmark = $norm;
        $wrapped->fraction = array_map('floatval', $wrapped->fraction);
        $wrapped->questiontext['text'] = $full;

        if ($wrapped->qtype === 'numerical') {
            $wrapped->qtype = 'numericaljps';
            $wrapped->jpscontextid = null;
            foreach ($wrapped->answer as $index => $answer) {
                // Core leaves nonnumeric answers intact. Split their tolerance here
                // without converting placeholders (or invalid values) to zero.
                if (!isset($wrapped->tolerance[$index])) {
                    $parts = explode(':', $answer, 2);
                    $wrapped->answer[$index] = $parts[0];
                    $wrapped->tolerance[$index] = $parts[1] ?? 0;
                }
                $tolerance = str_replace(',', '.', (string)$wrapped->tolerance[$index]);
                if (is_numeric($tolerance)) {
                    $wrapped->tolerance[$index] = (float)$tolerance;
                }
            }
        }

        $question->defaultmark += $wrapped->defaultmark;
        $question->options->questions[$positionkey] = $wrapped;
        $src = implode("{#$positionkey}", explode($full, $src, 2));
        $searchfrom = 0;
        $positionkey++;
    }
    $question->questiontext['text'] = $src;
    return $question;
}

/**
 * Validate a multianswer JPSCRIPT question.
 * COPIED from qtype_multianswer_validate_question in question/type/multianswer/questiontype.php
 *
 * @param stdClass $question The multianswer question to validate as returned by qtype_multianswer_extract_question.
 * @return array Array of error messages with questions field names as keys.
 */
function qtype_majpscript_validate_question(stdClass $question): array {
    $errors = [];
    if (!isset($question->options->questions)) {
        $errors['questiontext'] = get_string('questionsmissing', 'qtype_multianswer');
    } else {
        $subquestions = fullclone($question->options->questions);
        if (count($subquestions)) {
            $sub = 1;
            foreach ($subquestions as $subquestion) {
                $prefix = 'sub_' . $sub . '_';
                $answercount = 0;
                $maxgrade = false;
                $maxfraction = -1;

                foreach ($subquestion->answer as $key => $answer) {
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
                            $errors[$prefix . 'answer[' . $key . ']'] =
                                    get_string('answermustbenumberorstar', 'qtype_numerical');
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
                }
                if ($subquestion->qtype == 'multichoice' && $answercount < 2) {
                    $errors[$prefix . 'answer[0]'] = get_string('notenoughanswers', 'qtype_multichoice', 2);
                } else if ($answercount == 0) {
                    $errors[$prefix . 'answer[0]'] = get_string('notenoughanswers', 'question', 1);
                }
                if ($maxgrade == false) {
                    $errors[$prefix . 'fraction[0]'] = get_string('fractionsnomax', 'question');
                }
                $sub++;
            }
        } else {
            $errors['questiontext'] = get_string('questionsmissing', 'qtype_multianswer');
        }
    }
    return $errors;
}
