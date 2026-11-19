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

namespace qtype_numericaljps;

use qtype_numericaljps;
use qtype_numericaljps_answer_processor;
use question_attempt_step;
use question_classified_response;
use question_display_options;
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');


/**
 *
 * Unit tests for the numericaljps question definition class.
 *
 * @package qtype_numericaljps
 * @copyright 2008 The Open University
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class question_test extends \advanced_testcase {
    /**
     * Verify the distinction between empty and complete responses.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_is_complete_response(): void {
        $question = \test_question_maker::make_question('numericaljps');

        $this->assertFalse($question->is_complete_response([]));
        $this->assertTrue($question->is_complete_response(['answer' => '0']));
        $this->assertTrue($question->is_complete_response(['answer' => 0]));
        $this->assertFalse($question->is_complete_response(['answer' => 'test']));
    }

    /**
     * Verify which submitted responses Moodle may grade.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_is_gradable_response(): void {
        $question = \test_question_maker::make_question('numericaljps');

        $this->assertFalse($question->is_gradable_response([]));
        $this->assertTrue($question->is_gradable_response(['answer' => '0']));
        $this->assertTrue($question->is_gradable_response(['answer' => 0]));
        $this->assertTrue($question->is_gradable_response(['answer' => 'test']));
    }

    /**
     * Verify fractions and states for exact, partial and wrong numeric answers.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_grading(): void {
        $question = \test_question_maker::make_question('numericaljps');

        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '1.0'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '3.14'])
        );
    }

    /**
     * Verify answer expressions are opt in and used for grading and validation.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_answer_expressions_are_opt_in_and_used_for_grading_and_validation(): void {
        $question = \test_question_maker::make_question('numericaljps');
        $this->assertFalse($question->is_complete_response(['answer' => '=3 + 0.14']));

        $question->allowanswerexpressions = true;
        $this->assertTrue($question->is_complete_response(['answer' => '=3 + 0.14']));
        $this->assertSame('', $question->get_validation_error(['answer' => '=3 + 0.14']));
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '=3 + 0.14'])
        );
        $this->assertNotSame('', $question->get_validation_error(['answer' => '=unknown + 1']));
    }

    /**
     * Verify answer expressions keep existing unit processing.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_answer_expressions_keep_existing_unit_processing(): void {
        $question = \test_question_maker::make_question('numericaljps');
        $question->allowanswerexpressions = true;
        $question->unitgradingtype = qtype_numericaljps::UNITGRADED;
        $question->ap = new qtype_numericaljps_answer_processor(['m' => 1, 'cm' => 100], false, '.', ',');

        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '=314 / 100 m'])
        );
    }

    /**
     * Verify grading with units.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_grading_with_units(): void {
        $question = \test_question_maker::make_question('numericaljps');
        $question->unitgradingtype = qtype_numericaljps::UNITOPTIONAL;
        $question->ap = new qtype_numericaljps_answer_processor(
            ['m' => 1, 'cm' => 100],
            false,
            '.',
            ','
        );

        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '3.14 frogs'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '3.14'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '3.14 m'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '314cm'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '314000000x10^-8m'])
        );
    }

    /**
     * Verify grading with units graded.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_grading_with_units_graded(): void {
        $question = \test_question_maker::make_question('numericaljps');
        $question->unitgradingtype = qtype_numericaljps::UNITGRADED;
        $question->ap = new qtype_numericaljps_answer_processor(
            ['m' => 1, 'cm' => 100],
            false,
            '.',
            ','
        );

        $this->assertEquals(
            [0.8, question_state::$gradedpartial],
            $question->grade_response(['answer' => '3.14 frogs'])
        );
        $this->assertEquals(
            [0.8, question_state::$gradedpartial],
            $question->grade_response(['answer' => '3.14'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '3.14 m'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '314cm'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '314000000x10^-8m'])
        );
        $this->assertEquals(
            [0.8, question_state::$gradedpartial],
            $question->grade_response(['answer' => '3.14 cm'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '314 m'])
        );
    }

    /**
     * Verify grading unit.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_grading_unit(): void {
        $question = \test_question_maker::make_question('numericaljps', 'unit');

        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '2', 'unit' => 'm'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '2', 'unit' => 'cm'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '2', 'unit' => ''])
        );

        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '1.25', 'unit' => 'm'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '125', 'unit' => 'cm'])
        );
        $this->assertEquals(
            [0.5, question_state::$gradedpartial],
            $question->grade_response(['answer' => '1.25', 'unit' => ''])
        );

        $this->assertEquals(
            [0.5, question_state::$gradedpartial],
            $question->grade_response(['answer' => '1.23', 'unit' => 'm'])
        );
        $this->assertEquals(
            [0.5, question_state::$gradedpartial],
            $question->grade_response(['answer' => '123', 'unit' => 'cm'])
        );
        $this->assertEquals(
            [0.25, question_state::$gradedpartial],
            $question->grade_response(['answer' => '1.23', 'unit' => ''])
        );
    }

    /**
     * Verify grading of a numeric answer with a left-side currency unit.
     *
     * Correct dollar-prefixed forms receive full credit. A missing or unknown
     * prefix receives the configured unit penalty when the numeric part is
     * correct. A suffix, an unknown suffix or an incorrect number is graded as
     * wrong because this fixture only permits `$` before the value.
     */
    public function test_grading_currency(): void {
        $question = \test_question_maker::make_question('numericaljps', 'currency');

        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '$1332'])
        );
        $this->assertEquals(
            [1, question_state::$gradedright],
            $question->grade_response(['answer' => '$ 1332'])
        );
        $this->assertEquals(
            [0.8, question_state::$gradedpartial],
            $question->grade_response(['answer' => 'frog 1332'])
        );
        $this->assertEquals(
            [0.8, question_state::$gradedpartial],
            $question->grade_response(['answer' => '1332'])
        );
        $this->assertEquals(
            [0.8, question_state::$gradedpartial],
            $question->grade_response(['answer' => ' 1332'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '1332 $'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '1332 frogs'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $question->grade_response(['answer' => '$1'])
        );
    }

    /**
     * Verify the plain numeric model answer returned by the question.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_get_correct_response(): void {
        $question = \test_question_maker::make_question('numericaljps');

        $this->assertEquals(
            ['answer' => '3.14'],
            $question->get_correct_response()
        );
    }

    /**
     * Verify that the model answer includes the configured unit field.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_get_correct_response_units(): void {
        $question = \test_question_maker::make_question('numericaljps', 'unit');

        $this->assertEquals(
            ['answer' => '1.25', 'unit' => 'm'],
            $question->get_correct_response()
        );
    }

    /**
     * Verify that the model answer includes the left-side currency unit.
     *
     * The stored answer is numeric (`1332`), while the answer processor owns the
     * `$` unit. The public correct response must combine both components in the
     * same format Moodle renders for a student.
     */
    public function test_get_correct_response_currency(): void {
        $question = \test_question_maker::make_question('numericaljps', 'currency');

        $this->assertEquals(
            ['answer' => '$ 1332'],
            $question->get_correct_response()
        );
    }

    /**
     * Verify the concise question summary stored in attempt reports.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_get_question_summary(): void {
        $num = \test_question_maker::make_question('numericaljps');
        $qsummary = $num->get_question_summary();
        $this->assertEquals('What is pi to two d.p.?', $qsummary);
    }

    /**
     * Verify response summaries for ordinary numeric input.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_summarise_response(): void {
        $num = \test_question_maker::make_question('numericaljps');
        $this->assertEquals('3.1', $num->summarise_response(['answer' => '3.1']));
    }

    /**
     * Verify that zero is retained as a submitted response.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_summarise_response_zero(): void {
        $num = \test_question_maker::make_question('numericaljps');
        $this->assertEquals('0', $num->summarise_response(['answer' => '0']));
    }

    /**
     * Verify response summaries with attached and spaced units.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_summarise_response_unit(): void {
        $num = \test_question_maker::make_question('numericaljps', 'unit');
        $this->assertEquals('3.1', $num->summarise_response(['answer' => '3.1']));
        $this->assertEquals('3.1m', $num->summarise_response(['answer' => '3.1m']));
        $this->assertEquals('3.1 cm', $num->summarise_response(['answer' => '3.1 cm']));
    }

    /**
     * Verify that response summaries preserve the student's original unit text.
     *
     * Summarisation is descriptive rather than corrective: it retains absent,
     * attached, spaced and even unknown prefixes or suffixes so attempt history
     * accurately records what the student entered.
     */
    public function test_summarise_response_currency(): void {
        $num = \test_question_maker::make_question('numericaljps', 'currency');
        $this->assertEquals('100', $num->summarise_response(['answer' => '100']));
        $this->assertEquals('$100', $num->summarise_response(['answer' => '$100']));
        $this->assertEquals('$ 100', $num->summarise_response(['answer' => '$ 100']));
        $this->assertEquals('100 frogs', $num->summarise_response(['answer' => '100 frogs']));
    }

    /**
     * Verify classification of correct, incorrect and invalid responses.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_classify_response(): void {
        $num = \test_question_maker::make_question('numericaljps');
        $num->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [
                new question_classified_response(15, '3.1', 0.0)],
            $num->classify_response(['answer' => '3.1'])
        );
        $this->assertEquals(
            [
                new question_classified_response(17, '42', 0.0)],
            $num->classify_response(['answer' => '42'])
        );
        $this->assertEquals(
            [
                new question_classified_response(13, '3.14', 1.0)],
            $num->classify_response(['answer' => '3.14'])
        );
        // Invalid response.
        $this->assertEquals(
            [
                new question_classified_response(null, 'abc', 0.0)],
            $num->classify_response(['answer' => 'abc'])
        );
    }

    /**
     * Verify classification when no wildcard answer is configured.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_classify_response_no_star(): void {
        $num = \test_question_maker::make_question('numericaljps');
        unset($num->answers[17]);
        $num->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [
                new question_classified_response(15, '3.1', 0.0)],
            $num->classify_response(['answer' => '3.1'])
        );
        $this->assertEquals(
            [
                new question_classified_response(0, '42', 0.0)],
            $num->classify_response(['answer' => '42'])
        );
        // Invalid response.
        $this->assertEquals(
            [
                new question_classified_response(null, 'abc', 0.0)],
            $num->classify_response(['answer' => 'abc'])
        );
    }

    /**
     * Verify response classification with unit conversion and penalties.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_classify_response_unit(): void {
        $num = \test_question_maker::make_question('numericaljps', 'unit');
        $num->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [
                new question_classified_response(13, '1.25', 0.5)],
            $num->classify_response(['answer' => '1.25', 'unit' => ''])
        );
        $this->assertEquals(
            [
                new question_classified_response(13, '1.25 m', 1.0)],
            $num->classify_response(['answer' => '1.25', 'unit' => 'm'])
        );
        $this->assertEquals(
            [
                new question_classified_response(13, '125 cm', 1.0)],
            $num->classify_response(['answer' => '125', 'unit' => 'cm'])
        );
        $this->assertEquals(
            [
                new question_classified_response(14, '123 cm', 0.5)],
            $num->classify_response(['answer' => '123', 'unit' => 'cm'])
        );
        $this->assertEquals(
            [
                new question_classified_response(14, '1.27 m', 0.5)],
            $num->classify_response(['answer' => '1.27', 'unit' => 'm'])
        );
        $this->assertEquals(
            [
                new question_classified_response(17, '3.0 m', 0)],
            $num->classify_response(['answer' => '3.0', 'unit' => 'm'])
        );
        $this->assertEquals(
            [
                question_classified_response::no_response()],
            $num->classify_response(['answer' => ''])
        );
        // Invalid response.
        $this->assertEquals(
            [
                new question_classified_response(null, 'abc m', 0.0)],
            $num->classify_response(['answer' => 'abc', 'unit' => 'm'])
        );
    }

    /**
     * Verify unit response classification without a wildcard answer.
     *
     * This test exercises the runtime question model for validation, grading, units and response reporting using the
     * concrete fixture values below.
     * Its assertions protect against student responses receiving inconsistent states, fractions or summaries.
     */
    public function test_classify_response_unit_no_star(): void {
        $num = \test_question_maker::make_question('numericaljps', 'unit');
        unset($num->answers[17]);
        $num->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [
                new question_classified_response(0, '42 cm', 0)],
            $num->classify_response(['answer' => '42', 'unit' => 'cm'])
        );
        $this->assertEquals(
            [
                new question_classified_response(0, '3.0', 0)],
            $num->classify_response(['answer' => '3.0', 'unit' => ''])
        );
        $this->assertEquals(
            [
                new question_classified_response(0, '3.0 m', 0)],
            $num->classify_response(['answer' => '3.0', 'unit' => 'm'])
        );
        $this->assertEquals(
            [
                question_classified_response::no_response()],
            $num->classify_response(['answer' => '', 'unit' => ''])
        );
        // Invalid response.
        $this->assertEquals(
            [
                            new question_classified_response(null, 'abc m', 0.0)],
            $num->classify_response(['answer' => 'abc', 'unit' => 'm'])
        );
    }

    /**
     * Verify response classification for reporting and response analysis.
     *
     * The test distinguishes an incorrect numeric value with a valid `$` unit,
     * a correct value without the required unit and a syntactically invalid
     * value. It checks the matched answer ID, normalized response text and
     * awarded fraction produced for each category.
     */
    public function test_classify_response_currency(): void {
        $num = \test_question_maker::make_question('numericaljps', 'currency');
        $num->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [
                new question_classified_response(14, '$100', 0)],
            $num->classify_response(['answer' => '$100'])
        );
        $this->assertEquals(
            [
                new question_classified_response(13, '1 332', 0.8)],
            $num->classify_response(['answer' => '1 332'])
        );
        // Invalid response.
        $this->assertEquals(
            [
                new question_classified_response(null, '$abc', 0.0)],
            $num->classify_response(['answer' => '$abc'])
        );
    }

    /**
     * Verify the question definition exposed to external renderers.
     *
     * After starting an attempt, the external payload must contain the unit display,
     * grading mode and penalty required by clients to reproduce Moodle's response UI
     * and grading rules without reading internal question properties directly.
     */
    public function test_get_question_definition_for_external_rendering(): void {
        $this->resetAfterTest();

        $question = \test_question_maker::make_question('numericaljps', 'unit');
        $question->start_attempt(new question_attempt_step(), 1);
        $qa = \test_question_maker::get_a_qa($question);
        $displayoptions = new question_display_options();

        $options = $question->get_question_definition_for_external_rendering($qa, $displayoptions);
        $this->assertNotEmpty($options);
        $this->assertEquals(1, $options['unitgradingtype']);
        $this->assertEquals(0.5, $options['unitpenalty']);
        $this->assertEquals(qtype_numericaljps::UNITSELECT, $options['unitdisplay']);
        $this->assertEmpty($options['unitsleft']);
    }
}
