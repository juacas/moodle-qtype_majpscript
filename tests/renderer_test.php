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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace qtype_majpscript;

use qtype_numericaljps\local\jps_context_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/majpscript/question.php');
require_once($CFG->dirroot . '/question/type/majpscript/questiontype.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Rendering and grading regression tests for embedded Cloze layouts.
 *
 * @package qtype_majpscript
 * @copyright 2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class renderer_test extends \qbehaviour_walkthrough_test_base {
    /** Return Cloze choice types and their expected HTML controls.
     *
     * @return array Cloze types and their expected HTML controls.
     */
    public static function choice_types_provider(): array {
        return [
            'MULTICHOICE' => ['MULTICHOICE', '<select'],
            'MULTICHOICE_S' => ['MULTICHOICE_S', '<select'],
            'MULTICHOICE_H' => ['MULTICHOICE_H', 'type="radio"'],
            'MULTICHOICE_HS' => ['MULTICHOICE_HS', 'type="radio"'],
            'MULTICHOICE_V' => ['MULTICHOICE_V', 'type="radio"'],
            'MULTICHOICE_VS' => ['MULTICHOICE_VS', 'type="radio"'],
            'MULTIRESPONSE' => ['MULTIRESPONSE', 'type="checkbox"'],
            'MULTIRESPONSE_S' => ['MULTIRESPONSE_S', 'type="checkbox"'],
            'MULTIRESPONSE_H' => ['MULTIRESPONSE_H', 'type="checkbox"'],
            'MULTIRESPONSE_HS' => ['MULTIRESPONSE_HS', 'type="checkbox"'],
        ];
    }

    /**
     * Exercise the actual theme renderer factory, attempt lifecycle and feedback.
     *
     * @param string $type Cloze type.
     * @param string $control Expected HTML control.
     * @dataProvider choice_types_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('choice_types_provider')]
    public function test_choice_layouts_render_and_grade(string $type, string $control): void {
        $multiple = str_starts_with($type, 'MULTIRESPONSE');
        $corequestion = \test_question_maker::make_question('multianswer', $multiple ? 'multiple' : 'twosubq');
        $subquestion = $corequestion->subquestions[$multiple ? 1 : 2];
        $parsed = qtype_majpscript_extract_question([
            'text' => '{1:' . $type . ':=Correct~Wrong}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ])->options->questions[1];
        $subquestion->layout = $parsed->layout;
        $subquestion->shuffleanswers = $parsed->shuffleanswers;

        $question = $this->make_embedded_question($subquestion);
        $this->start_attempt_at_question($question, 'deferredfeedback', 1);
        $this->render();
        $this->assertStringContainsString($control, $this->currentoutput);

        $this->process_submission($question->get_correct_response());
        $this->finish();
        $this->check_current_state(\question_state::$gradedright);
        $this->check_current_mark(1);
        $this->render();
        $this->assertStringContainsString($control, $this->currentoutput);
    }

    /** Return Cloze text types for the test data provider.
     *
     * @return array Textfield subtypes.
     */
    public static function textfield_types_provider(): array {
        return [['shortanswer'], ['numerical'], ['numericaljps']];
    }

    /**
     * Core textfields and the JP Script numerical adapter still render and grade.
     *
     * @param string $type Subquestion type.
     * @dataProvider textfield_types_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('textfield_types_provider')]
    public function test_textfield_types_render_and_grade(string $type): void {
        if ($type === 'numericaljps') {
            $subquestion = \test_question_maker::make_question('numericaljps', 'pi');
        } else {
            $fixture = $type === 'numerical' ? 'numericalzero' : 'twosubq';
            $subquestion = \test_question_maker::make_question('multianswer', $fixture)->subquestions[1];
        }
        $question = $this->make_embedded_question($subquestion);
        $this->start_attempt_at_question($question, 'deferredfeedback', 1);
        $this->render();
        $this->assertStringContainsString('type="text"', $this->currentoutput);
        $this->process_submission($question->get_correct_response());
        $this->finish();
        $this->check_current_state(\question_state::$gradedright);
        $this->check_current_mark(1);
        $this->render();
        $this->assertStringContainsString('type="text"', $this->currentoutput);
    }

    /**
     * Wrap a core fixture in a real majpscript question.
     *
     * @param \question_automatically_gradable $subquestion Embedded question.
     * @return \qtype_majpscript_question
     */
    private function make_embedded_question(\question_automatically_gradable $subquestion): \qtype_majpscript_question {
        $question = new \qtype_majpscript_question();
        \test_question_maker::initialise_a_question($question);
        $question->qtype = \question_bank::get_qtype('majpscript');
        $question->questiontext = 'Choose: {#1}.';
        $question->textfragments = ['Choose: ', '.'];
        $question->places = [1 => 1];
        $question->subquestions = [1 => $subquestion];
        $question->defaultmark = 1;
        return $question;
    }

    /**
     * Persistent plots use numericaljps bindings and the plot definitions saved in the attempt.
     */
    public function test_persistent_iframe_plot_is_rendered_and_restored_from_attempt(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        global $USER;
        $ctx = new \qtype_numericaljps\jpscontext();
        $ctx->name = 'Embedded iframe plot';
        $ctx->script = 'page = "https://example.org/chart"; value = 42;';
        $ctx->plots = ['url-plot-2' => ['engine' => 'iframe', 'definition' => [
            'url' => ['ref' => 'page'], 'params' => ['m' => ['ref' => 'value']],
        ]]];
        $ctx = jps_context_service::store($ctx, $USER, SITEID);
        $question = $this->make_embedded_question(\test_question_maker::make_question('numericaljps', 'pi'));
        $question->jpscontextid = $ctx->id;
        $question->questiontext = 'Plot [plot-url-plot-2] {#1}';
        $question->textfragments = ['Plot [plot-url-plot-2] ', ''];
        $this->start_attempt_at_question($question, 'deferredfeedback', 1);
        $step = $this->get_question_attempt()->get_step(0);
        $this->assertSame($ctx->plots, jps_context_service::attempt_plots($step));
        $this->render();
        $this->assertStringNotContainsString('[plot-url-plot-2]', $this->currentoutput);
        $this->assertStringContainsString('data-mathplotwidget=', $this->currentoutput);

        // A later edit to the shared context must not rewrite an existing attempt's snapshot.
        $ctx->plots['url-plot-2']['definition']['url'] = 'https://example.org/changed';
        jps_context_service::store($ctx, $USER, SITEID);
        $restored = $this->make_embedded_question(\test_question_maker::make_question('numericaljps', 'pi'));
        $restored->jpscontextid = $ctx->id;
        $restored->questiontext = 'Plot [plot-url-plot-2] {#1}';
        $restored->textfragments = ['Plot [plot-url-plot-2] ', ''];
        $restored->apply_attempt_state($step);
        $this->assertSame(['ref' => 'page'], $restored->plots['url-plot-2']['definition']['url']);
        $this->assertStringContainsString('data-mathplotwidget=', $restored->textfragments[0]);
        preg_match('/data-mathplotwidget="([^"]+)"/', $restored->textfragments[0], $matches);
        $plot = json_decode(rawurldecode(html_entity_decode($matches[1])), true);
        $this->assertSame('iframe', $plot['engine']);
        $this->assertSame('https://example.org/chart', $plot['url']);
        $this->assertSame(42, $plot['params']['m']);
    }

    /**
     * Function definitions and their scalar scope must reach plots in embedded questions.
     */
    public function test_mathplot_jpscript_functions_render_in_embedded_question(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        global $USER;

        $ctx = new \qtype_numericaljps\jpscontext();
        $ctx->name = 'Embedded MathPlot function';
        $ctx->script = 'Ts = 0.25; amplitude = 4; func s(t) { return amplitude * cos(2 * pi * t / Ts); }';
        $ctx->plots = ['signal' => [
            'engine' => 'mathplot',
            'definition' => ['piecewiseFunctions' => [['expr' => 's(x)', 'domain' => [-1, 1]]]],
        ]];
        $ctx = jps_context_service::store($ctx, $USER, SITEID);

        $question = $this->make_embedded_question(\test_question_maker::make_question('numericaljps', 'pi'));
        $question->jpscontextid = $ctx->id;
        $question->questiontext = 'Signal [plot-signal] {#1}';
        $question->textfragments = ['Signal [plot-signal] ', ''];
        $this->start_attempt_at_question($question, 'deferredfeedback', 1);

        $step = $this->get_question_attempt()->get_step(0);
        $definitions = json_decode($step->get_qt_var('_jps_plot_function_definitions'), true);
        $scopes = json_decode($step->get_qt_var('_jps_plot_function_vars'), true);
        $this->assertNotEmpty($definitions['signal']);
        $this->assertSame(['amplitude' => 4, 'Ts' => 0.25], $scopes['signal']);
        $this->assertMatchesRegularExpression('/data-jpsplotfunctions="([^"]+)"/', $question->textfragments[0]);
        preg_match('/data-jpsplotfunctions="([^"]+)"/', $question->textfragments[0], $matches);
        $this->assertSame($definitions['signal'], json_decode(rawurldecode($matches[1]), true));
        $this->assertMatchesRegularExpression('/data-jpsplotvars="([^"]+)"/', $question->textfragments[0]);
        preg_match('/data-jpsplotvars="([^"]+)"/', $question->textfragments[0], $matches);
        $this->assertSame($scopes['signal'], json_decode(rawurldecode($matches[1]), true));
    }

    /**
     * Shared snapshot fields remain at the root while child-owned state is prefixed.
     */
    public function test_snapshot_state_is_not_duplicated_for_subquestions(): void {
        $snapshot = jps_context_service::empty_attempt_snapshot(['answer' => 42], 3, 17);
        $data = $snapshot->to_state();
        $adapter = new question_attempt_step_with_vars_subquestion_adapter(null, 'sub0_');

        $merged = jps_context_service::merge_subquestion_attempt_state($data, [
            '_jps_vars' => json_encode(['answer' => 99]),
            '_separators' => '.$',
        ], $adapter);

        foreach (jps_context_service::attempt_state_fields() as $field) {
            $this->assertArrayHasKey($field, $merged);
            $this->assertArrayNotHasKey($adapter->add_prefix($field), $merged);
        }
        $this->assertSame($data['_jps_vars'], $merged['_jps_vars']);
        $this->assertSame('.$', $merged[$adapter->add_prefix('_separators')]);

        $legacy = $merged;
        $legacy[$adapter->add_prefix('_jps_plot_function_definitions')] = 'duplicate';
        $cleaned = jps_context_service::copy_attempt_state_to_subquestion($legacy, $adapter);
        $this->assertArrayNotHasKey($adapter->add_prefix('_jps_plot_function_definitions'), $cleaned);
    }

    /**
     * The adapter never creates a prefixed name longer than Moodle's 32-character limit.
     */
    public function test_adapter_persists_shared_snapshot_only_at_parent_root(): void {
        $step = new \question_attempt_step();
        $adapter = new question_attempt_step_with_vars_subquestion_adapter($step, 'sub1_');

        foreach (jps_context_service::attempt_state_fields() as $field) {
            $adapter->set_qt_var($field, 'saved');
            $this->assertSame('saved', $step->get_qt_var($field));
            $this->assertNull($step->get_qt_var($adapter->add_prefix($field)));
        }
        foreach (array_keys($step->get_all_data()) as $name) {
            $this->assertLessThanOrEqual(32, strlen($name), $name);
        }
    }
}
