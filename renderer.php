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
 * Generates the output for Multianswer JP Script questions
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_numericaljps\local\jps_context_service;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/question/type/multianswer/renderer.php');
/**
 * Renderer for majpscript question type.
 * Overrides subquestion rendering to select appropriate renderer per subquestion type.
 */
class qtype_majpscript_renderer extends qtype_multianswer_renderer {
    /** Render the question and load the runtime resources required for plots.
     *
     * @param question_attempt $qa Current attempt.
     * @param question_display_options $options Display options.
     * @return string Rendered question HTML.
     */
    public function formulation_and_controls(
        question_attempt $qa,
        question_display_options $options
    ) {
        jps_context_service::require_runtime_resources($this->page);
        return parent::formulation_and_controls($qa, $options);
    }
    /** Render an embedded subquestion using its appropriate renderer.
     *
     * @param question_attempt $qa Current attempt.
     * @param question_display_options $options Display options.
     * @param int $index Cloze subquestion index.
     * @param question_automatically_gradable $subq Embedded question.
     * @return string Rendered subquestion HTML.
     */
    public function subquestion(
        question_attempt $qa,
        question_display_options $options,
        $index,
        question_automatically_gradable $subq
    ) {

        if ($subq->qtype->name() !== 'numericaljps') {
            return parent::subquestion($qa, $options, $index, $subq);
        }

        // Only numericaljps needs a custom text field. Core handles all standard
        // Cloze layouts, including shuffled choices and multiple responses.
        $renderer = $this->page->get_renderer('qtype_majpscript', 'textfield');
        return $renderer->subquestion($qa, $options, $index, $subq);
    }

    /** Return no parent-level correct response for the composite Cloze question.
     *
     * @param question_attempt $qa Current attempt.
     * @return string Empty parent response; child answers render individually.
     */
    public function correct_response(question_attempt $qa) {
        return '';
    }
}


// Moodle co-locates related API declarations for the question-type loader.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
/**
 * Subclass for generating the bits of output specific to shortanswer
 * subquestions.
 *
 * @copyright 2011 The Open University
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class qtype_majpscript_subq_renderer_base extends qtype_renderer {
// phpcs:enable PSR1.Classes.ClassDeclaration.MultipleClasses
    /**
     * @var int[] Stores the counts of answer instances for questions.
     */
    protected static $answercount = [];

    /**
     * @var question_display_options Question display options instance for any necessary information for rendering the question.
     */
    protected $displayoptions;

    /** Render one embedded answer using the renderer's input type.
     *
     * @param question_attempt $qa Current attempt.
     * @param question_display_options $options Display options.
     * @param int $index Subquestion index.
     * @param question_graded_automatically $subq Embedded answer definition.
     * @return string Rendered answer HTML.
     */
    abstract public function subquestion(
        question_attempt $qa,
        question_display_options $options,
        $index,
        question_graded_automatically $subq
    );

    /**
     * Render the feedback pop-up contents.
     *
     * @param question_graded_automatically $subq the subquestion.
     * @param float $fraction the mark the student got. null if this subq was not answered.
     * @param string $feedbacktext the feedback text, already processed with format_text etc.
     * @param string $rightanswer the right answer, already processed with format_text etc.
     * @param question_display_options $options the display options.
     * @return string the HTML for the feedback popup.
     */
    protected function feedback_popup(
        question_graded_automatically $subq,
        $fraction,
        $feedbacktext,
        $rightanswer,
        question_display_options $options
    ) {

        $feedback = [];
        if ($options->correctness) {
            if (is_null($fraction)) {
                $state = question_state::$gaveup;
            } else {
                $state = question_state::graded_state_for_fraction($fraction);
            }
            $feedback[] = $state->default_string(true);
        }

        if ($options->feedback && $feedbacktext) {
            $feedback[] = $feedbacktext;
        }

        if ($options->rightanswer) {
            $feedback[] = get_string('correctansweris', 'qtype_shortanswer', $rightanswer);
        }

        $subfraction = '';
        if (
            $options->marks >= question_display_options::MARK_AND_MAX && $subq->defaultmark > 0
                && (!is_null($fraction) || $feedback)
        ) {
            $a = new stdClass();
            $a->mark = format_float($fraction * $subq->defaultmark, $options->markdp);
            $a->max = format_float($subq->defaultmark, $options->markdp);
            $feedback[] = get_string('markoutofmax', 'question', $a);
        }

        if (!$feedback) {
            return '';
        }

        return html_writer::tag('span', implode('<br />', $feedback), [
            'class' => 'feedbackspan',
        ]);
    }

    /**
     * Render the feedback icon for a sub-question which is also the trigger for the feedback popover.
     *
     * @param string $icon The feedback icon
     * @param string $feedbackcontents The feedback contents to be shown on the popover.
     * @return string
     */
    protected function get_feedback_image(string $icon, string $feedbackcontents): string {
        global $PAGE;
        if ($icon === '') {
            return '';
        }

        $PAGE->requires->js_call_amd('qtype_multianswer/feedback', 'initPopovers');

        return html_writer::link('#', $icon, [
            'role' => 'button',
            'tabindex' => 0,
            'class' => 'feedbacktrigger btn btn-link p-0',
            'data-toggle' => 'popover',
            'data-container' => 'body',
            'data-content' => $feedbackcontents,
            'data-placement' => 'right',
            'data-trigger' => 'hover focus',
            'data-html' => 'true',
        ]);
    }

    /**
     * Generates a label for an answer field.
     *
     * If the question number is set ({@see qtype_renderer::$questionnumber}), the label will
     * include the question number in order to indicate which question the answer field belongs to.
     *
     * @param string $langkey The lang string key for the lang string that does not include the question number.
     * @param string $component The Frankenstyle component name.
     * @return string
     * @throws coding_exception
     */
    protected function get_answer_label(
        string $langkey = 'answerx',
        string $component = 'question'
    ): string {
        // There may be multiple answer fields for a question, so we need to increment the answer fields in order to distinguish
        // them from one another.
        $questionnumber = $this->displayoptions->questionidentifier ?? '';
        $questionnumberindex = $questionnumber !== '' ? $questionnumber : 0;
        if (isset(self::$answercount[$questionnumberindex][$langkey])) {
            self::$answercount[$questionnumberindex][$langkey]++;
        } else {
            self::$answercount[$questionnumberindex][$langkey] = 1;
        }

        $params = self::$answercount[$questionnumberindex][$langkey];

        return $this->displayoptions->add_question_identifier_to_label(get_string($langkey, $component, $params));
    }
}


// Moodle co-locates related API declarations for the question-type loader.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
/**
 * Subclass for generating the bits of output specific to shortanswer
 * subquestions.
 *
 * @copyright 2011 The Open University
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_majpscript_textfield_renderer extends qtype_multianswer_subq_renderer_base {
// phpcs:enable PSR1.Classes.ClassDeclaration.MultipleClasses
    /** Render a short-answer or numerical input inside a MAJPScript question.
     *
     * @param question_attempt $qa Current attempt.
     * @param question_display_options $options Display options.
     * @param int $index Cloze subquestion index.
     * @param question_graded_automatically $subq Embedded question.
     * @return string Rendered input and feedback HTML.
     */
    public function subquestion(
        question_attempt $qa,
        question_display_options $options,
        $index,
        question_graded_automatically $subq
    ) {

        $this->displayoptions = $options;

        $fieldprefix = 'sub' . $index . '_';
        $fieldname = $fieldprefix . 'answer';

        $response = $qa->get_last_qt_var($fieldname);
        if ($subq->qtype->name() == 'shortanswer') {
            $parentquestion = $qa->get_question();
            $matchingresponse = $parentquestion instanceof qtype_majpscript_question
                ? $parentquestion->normalize_shorttext_answer($response) : $response;
            $matchinganswer = $subq->get_matching_answer(['answer' => $matchingresponse]);
        } else if ($subq->qtype->name() == 'numericaljps') {
            [$value, $unit, $multiplier] = $subq->process_response_value($response, '');
            $matchinganswer = $subq->get_matching_answer($value, 1);
        } else {
            $matchinganswer = $subq->get_matching_answer($response);
        }

        if (!$matchinganswer) {
            if (is_null($response) || $response === '') {
                $matchinganswer = new question_answer(0, '', null, '', FORMAT_HTML);
            } else {
                $matchinganswer = new question_answer(0, '', 0.0, '', FORMAT_HTML);
            }
        }

        // Work out a good input field size.
        $size = max(1, core_text::strlen(trim($response ?? '')) + 1);
        foreach ($subq->answers as $ans) {
            $size = max($size, core_text::strlen(trim($ans->answer)));
        }
        $size = min(60, round($size + rand(0, (int)($size * 0.15))));
        // The rand bit is to make guessing harder.

        $inputattributes = [
            'type' => 'text',
            'name' => $qa->get_qt_field_name($fieldname),
            'value' => $response,
            'id' => $qa->get_qt_field_name($fieldname),
            'size' => $size,
            'class' => 'form-control d-inline mb-1',
        ];
        $parentquestion = $qa->get_question();
        if ($parentquestion instanceof qtype_majpscript_question && $parentquestion->allowanswerexpressions) {
            $inputattributes['maxlength'] = 250;
        }
        if ($options->readonly) {
            $inputattributes['readonly'] = 'readonly';
        }

        $feedbackimg = '';
        if ($options->correctness) {
            $inputattributes['class'] .= ' ' . $this->feedback_class($matchinganswer->fraction);
            $feedbackimg = $this->feedback_image($matchinganswer->fraction);
        }

        if ($subq->qtype->name() == 'shortanswer') {
            $correctanswer = $subq->get_matching_answer($subq->get_correct_response());
        } else {
            $correctanswer = $subq->get_correct_answer();
        }

        $feedbackpopup = $this->feedback_popup(
            $subq,
            $matchinganswer->fraction,
            $subq->format_text(
                $matchinganswer->feedback,
                $matchinganswer->feedbackformat,
                $qa,
                'question',
                'answerfeedback',
                $matchinganswer->id
            ),
            s($correctanswer->answer),
            $options
        );

        return $this->render_from_template('qtype_majpscript/subquestion_input', [
            'label' => $this->get_answer_label(),
            'name' => $inputattributes['name'],
            'value' => $inputattributes['value'] ?? '',
            'id' => $inputattributes['id'],
            'size' => $inputattributes['size'],
            'inputclass' => $inputattributes['class'],
            'maxlength' => $inputattributes['maxlength'] ?? null,
            'readonly' => !empty($inputattributes['readonly']),
            'feedbackimage' => $this->get_feedback_image($feedbackimg, $feedbackpopup),
        ]);
    }
}

// Moodle co-locates related API declarations for the question-type loader.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
/**
 * Use Moodle's standard vertical multichoice renderer for MAJPScript Cloze items.
 */
class qtype_majpscript_multichoice_vertical_renderer extends qtype_multianswer_multichoice_vertical_renderer {
// phpcs:enable PSR1.Classes.ClassDeclaration.MultipleClasses
}
