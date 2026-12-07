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
 * Multiple choice question definition classes.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_majpscript\question_attempt_step_with_vars_subquestion_adapter;
use qtype_numericaljps\local\attempt_render_snapshot;
use qtype_numericaljps\local\jps_context_service;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/question/type/multianswer/question.php');
require_once($CFG->dirroot . '/question/type/numericaljps/question.php');
/**
 * Base class for multiple choice questions. Extends the standard multianswer question.
 *
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_majpscript_question extends qtype_multianswer_question {
    /**
     * @var int|null Local identifier of the selected shared JPScript context.
     */
    public $jpscontextid = null;
    /**
     * @var int
     */
    public $runversion = 0;
    /**
     * @var array Plot records saved with the parent attempt.
     */
    public $plots = [];
    /**
     * @var bool Whether = expressions are accepted in numeric and short-text fields.
     */
    public $allowanswerexpressions = false;

    /**
     * Normalize an explicitly prefixed expression in a short-text answer.
     *
     * @param string|null $answer Student answer.
     * @param bool $throw Whether to rethrow expression errors.
     * @return string|null Normalized answer, or null when evaluation fails.
     */
    public function normalize_shorttext_answer(?string $answer, bool $throw = false): ?string {
        if (!$this->allowanswerexpressions || $answer === null || !str_starts_with(ltrim($answer), '=')) {
            return $answer;
        }
        try {
            require_once(__DIR__ . '/../numericaljps/JPScript/AnswerExpression.php');
            return JPScriptAnswerExpression::toText(JPScriptAnswerExpression::evaluateResponse($answer));
        } catch (Throwable $error) {
            if ($throw) {
                throw $error;
            }
            return null;
        }
    }

    /**
     * Evaluate enabled short-text expressions across a Cloze response.
     *
     * @param array $response Raw response fields.
     * @param bool $throw Whether to rethrow expression errors.
     * @return array Response with supported expressions normalized.
     */
    private function normalize_expression_responses(array $response, bool $throw = false): array {
        foreach ($this->subquestions as $i => $subq) {
            if ($subq->qtype->name() !== 'shortanswer') {
                continue;
            }
            $key = 'sub' . $i . '_answer';
            if (array_key_exists($key, $response)) {
                $response[$key] = $this->normalize_shorttext_answer($response[$key], $throw);
            }
        }
        return $response;
    }

    /**
     * Check completeness after normalizing supported answer expressions.
     *
     * @param array $response Raw response fields.
     * @return bool Whether all required fields contain valid answers.
     */
    public function is_complete_response(array $response) {
        try {
            return parent::is_complete_response($this->normalize_expression_responses($response, true));
        } catch (Throwable $error) {
            return false;
        }
    }

    /**
     * Return a validation error for an invalid answer expression or Cloze response.
     *
     * @param array $response Raw response fields.
     * @return string Validation message, or an empty string for a valid response.
     */
    public function get_validation_error(array $response) {
        try {
            $normalized = $this->normalize_expression_responses($response, true);
        } catch (Throwable $error) {
            return get_string('invalidanswerexpression', 'qtype_numericaljps', $error->getMessage());
        }
        return parent::get_validation_error($normalized);
    }

    /**
     * Count correct Cloze parts after expression normalization.
     *
     * @param array $response Raw response fields.
     * @return array Correct part count and total part count.
     */
    public function get_num_parts_right(array $response) {
        return parent::get_num_parts_right($this->normalize_expression_responses($response));
    }

    /**
     * Clear incorrect answers while preserving accepted expression text.
     *
     * @param array $response Raw response fields.
     * @return array Response with incorrect answers cleared.
     */
    public function clear_wrong_from_response(array $response) {
        $normalized = $this->normalize_expression_responses($response);
        $cleared = parent::clear_wrong_from_response($normalized);
        // Correct expressions remain visible exactly as the student entered them.
        foreach ($response as $key => $original) {
            if (str_ends_with($key, '_answer') && ($cleared[$key] ?? '') !== '') {
                $cleared[$key] = $original;
            }
        }
        return $cleared;
    }

    /**
     * Compute final grades after normalizing expressions in each response.
     *
     * @param array $responses Responses from successive tries.
     * @param int $totaltries Total number of tries.
     * @return float Final grade fraction.
     */
    public function compute_final_grade($responses, $totaltries) {
        $normalized = array_map(fn(array $response): array =>
            $this->normalize_expression_responses($response), $responses);
        return parent::compute_final_grade($normalized, $totaltries);
    }

    /**
     * Create the attempt-step adapter for one embedded answer.
     *
     * @param question_attempt_step|null $step Parent attempt step.
     * @param int $i Embedded question index.
     * @return question_attempt_step_with_vars_subquestion_adapter Adapted step.
     */
    protected function get_substep($step, $i) {
        return new question_attempt_step_with_vars_subquestion_adapter($step, 'sub' . $i . '_');
    }

    /**
     * Run the shared context and initialize all embedded Cloze answers.
     *
     * @param question_attempt_step $step Current attempt step.
     * @param int $variant Question variant.
     * @return void
     */
    public function start_attempt(question_attempt_step $step, $variant) {
        // 1) Compute variables for this attempt, once.
        $jpscontext = jps_context_service::run_for_attempt($this, $step, $variant, 0);
        if ($jpscontext === null) {
            // No context or not run due to version, skip variable computation.
            $vars = [];
            $this->runversion = 0;
        } else {
            $vars = $jpscontext->get_outputvars();
            $this->runversion = (int)($jpscontext->version ?? 0);
        }
        $snapshot = $jpscontext !== null
            ? jps_context_service::snapshot_from_context($jpscontext)
            : jps_context_service::empty_attempt_snapshot(
                $vars,
                (int)$this->runversion,
                (int)($this->jpscontextid ?? 0)
            );
        jps_context_service::write_attempt_snapshot($step, $snapshot);
        $this->plots = $snapshot->plots();

        // 2) Optionally, replace placeholders in text fragments before subquestion start.
        $this->textfragments = $this->render_fragments($this->textfragments, $snapshot);
        jps_context_service::render_snapshot_question($this, $snapshot);

        // 3) Proceed with normal multianswer flow.
        foreach ($this->subquestions as $i => $subq) {
            $subq->start_attempt($this->get_substep($step, $i), $variant);
            if ($subq->qtype->name() !== 'numericaljps') {
                // Also apply placeholders to subquestion text.
                jps_context_service::render_snapshot_question($subq, $snapshot);
            }
        }
    }

    /**
     * Merge saved context and subquestion state when upgrading an attempt.
     *
     * @param question_attempt_step $oldstep Previous attempt step.
     * @param question_definition $oldquestion Previous question definition.
     * @return array State fields for the new question version.
     */
    public function update_attempt_state_data_for_new_version(
        question_attempt_step $oldstep,
        question_definition $oldquestion
    ) {
        // Bypass multianswer parent implementation.
        // Check if can regrade and get all data from parent.
        $result = question_definition::update_attempt_state_data_for_new_version($oldstep, $oldquestion);

        // Keep the root snapshot complete even when no recomputation was needed.
        $snapshot = jps_context_service::snapshot_from_attempt(
            $oldstep,
            (int)($this->jpscontextid ?? 0)
        );
        $result = jps_context_service::merge_attempt_state($result, $snapshot);

        // Apply to subquestions.
        foreach ($this->subquestions as $i => $subq) {
            $substep = $this->get_substep($oldstep, $i);
            $statedata = $subq->update_attempt_state_data_for_new_version(
                $substep,
                $oldquestion->subquestions[$i]
            );
            $result = jps_context_service::merge_subquestion_attempt_state(
                $result,
                $statedata,
                $substep
            );
        }

        return jps_context_service::refresh_attempt_state_for_regrade($this, $oldstep, $result);
    }

    /**
     * Refresh saved context state for regrading.
     *
     * @param array $data Existing attempt state.
     * @param question_attempt_step $oldstep Previous attempt step.
     * @return array Refreshed attempt state.
     */
    public function update_attempt_state_data_for_regrade(
        array $data,
        question_attempt_step $oldstep
    ): array {
        $data = jps_context_service::refresh_attempt_state_for_regrade($this, $oldstep, $data);
        return $data;
    }

    /**
     * Restore the shared render snapshot and embedded answer state.
     *
     * @param question_attempt_step $step Saved attempt step.
     * @return void
     */
    public function apply_attempt_state(question_attempt_step $step) {
        // Restore variables from step for consistent rendering.
        $snapshot = jps_context_service::snapshot_from_attempt(
            $step,
            (int)($this->jpscontextid ?? 0)
        );
        $this->plots = $snapshot->plots();

        // Re-apply substitutions on text fragments.
        $this->textfragments = $this->render_fragments($this->textfragments, $snapshot);
        jps_context_service::render_snapshot_question($this, $snapshot);
        foreach ($this->subquestions as $i => $subq) {
            $subq->apply_attempt_state($this->get_substep($step, $i));
            if ($subq->qtype->name() !== 'numericaljps') {
                // Also apply placeholders to subquestion text.
                jps_context_service::render_snapshot_question($subq, $snapshot);
            }
        }
    }

    /**
     * Grade each Cloze answer using the normalized response values.
     *
     * @param array $response Raw response fields.
     * @return array Grade fraction and question state.
     */
    public function grade_response(array $response) {
        $response = $this->normalize_expression_responses($response);
        // Variables may influence grading; ensure they are available.
        // If needed, pass $vars to subquestions or use in custom checks.
        $overallstate = null;
        $fractionsum = 0;
        $fractionmax = 0;
        foreach ($this->subquestions as $i => $subq) {
            $fractionmax += $subq->defaultmark;
            $substep = $this->get_substep(null, $i);
            $subresp = $substep->filter_array($response);
            if (!$subq->is_gradable_response($subresp)) {
                $overallstate = $this->combine_states($overallstate, question_state::$gaveup);
            } else {
                [$subfraction, $newstate] = $subq->grade_response($subresp);
                $fractionsum += $subfraction * $subq->defaultmark;
                $overallstate = $this->combine_states($overallstate, $newstate);
            }
        }
        if (empty($fractionmax)) {
            return [null, $overallstate ?? question_state::$finished];
        }
        return [$fractionsum / $fractionmax, $overallstate];
    }
    /**
     * Build a plain-text summary of the Cloze question and its answer slots.
     */
    public function get_question_summary() {
        $summary = $this->html_to_text($this->questiontext, $this->questiontextformat);
        foreach ($this->subquestions as $i => $subq) {
            switch ($subq->qtype->name()) {
                case 'multichoice':
                    $choices = [];
                    $dummyqa = new question_attempt($subq, $this->contextid);
                    foreach ($subq->get_order($dummyqa) as $ansid) {
                        $choices[] = $this->html_to_text(
                            $subq->answers[$ansid]->answer,
                            $subq->answers[$ansid]->answerformat
                        );
                    }
                    $answerbit = '{' . implode('; ', $choices) . '}';
                    break;
                case 'numerical':
                case 'numericaljps':
                case 'shortanswer':
                    $answerbit = '_____';
                    break;
                default:
                    $answerbit = '{ERR unknown sub-question type}';
            }
            $summary = str_replace('{#' . $i . '}', $answerbit, $summary);
        }
        return $summary;
    }
    /**
     * Render text fragments using the opaque numericaljps attempt snapshot.
     *
     * @param array $fragments Text fragments to render.
     * @param attempt_render_snapshot $snapshot Saved context snapshot.
     * @return array Rendered fragments.
     */
    protected function render_fragments(array $fragments, attempt_render_snapshot $snapshot): array {
        if (empty($fragments)) {
            return $fragments;
        }
        $replaced = [];
        foreach ($fragments as $frag) {
            $replaced[] = jps_context_service::render_snapshot_text($frag, $snapshot);
        }
        return $replaced;
    }
}
