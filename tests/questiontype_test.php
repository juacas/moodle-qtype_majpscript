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

namespace qtype_majpscript;

use qtype_numericaljps\local\jps_context_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/majpscript/questiontype.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests for saving and parsing MAJPScript Cloze questions.
 *
 * @package qtype_majpscript
 * @copyright 2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class questiontype_test extends \advanced_testcase {
    /**
     * The parent expression setting must reach numerical Cloze fields after a database load.
     * Wrapped numerical questions have their own options row, which may have this flag unset.
     */
    public function test_parent_answer_expression_setting_reaches_loaded_numerical_fields(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => 'Numerical expression in Cloze',
            'questiontext' => [
                'text' => 'Calculate {1:NUMERICAL:=27500:0}',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
            'defaultmark' => 1,
            'jpscontextid' => 0,
            'allowanswerexpressions' => 1,
        ];
        $saved = \question_bank::get_qtype('majpscript')->save_question(
            (object)['qtype' => 'majpscript'],
            $form
        );
        $childid = (int)$DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $saved->id], MUST_EXIST);
        $this->assertEquals(0, $DB->get_field(
            'qtype_numericaljps_options',
            'allowanswerexpressions',
            ['questionid' => $childid],
            MUST_EXIST
        ));

        $loaded = \question_bank::load_question($saved->id);
        $this->assertTrue($loaded->allowanswerexpressions);
        $this->assertTrue($loaded->subquestions[1]->allowanswerexpressions);
        $this->assertSame('', $loaded->subquestions[1]->get_validation_error(['answer' => '=55000/2']));
        $this->assertSame('', $loaded->get_validation_error(['sub1_answer' => '=55000/2']));
        $this->assertEquals(27500, $loaded->subquestions[1]->process_response_value('=55000/2')[0]);
    }

    /**
     * MAJPScript's shared renderer must give text subquestions a plain vector
     * answer while retaining the formatted table in visible question text.
     */
    public function test_text_subquestion_vector_answer_uses_plain_text(): void {
        $subquestion = (object)[
            'questiontext' => 'Vector [vector]',
            'generalfeedback' => '',
            'answers' => [(object)['answer' => '[vector]', 'feedback' => '']],
            'hints' => [],
        ];
        $snapshot = jps_context_service::empty_attempt_snapshot(['vector' => [1, 3, 1]]);

        jps_context_service::render_snapshot_question($subquestion, $snapshot);

        $this->assertStringContainsString('<table', $subquestion->questiontext);
        $this->assertSame('[1,3,1]', $subquestion->answers[0]->answer);
    }

    /**
     * Editing a Cloze question gives every wrapped question the parent's version.
     * A reused wrapped bank entry may already contain that version after an older
     * import or restore. The save must create a new bank entry in that case.
     */
    public function test_edit_avoids_duplicate_wrapped_question_version(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => 'Versioned Cloze',
            'questiontext' => [
                'text' => 'Value {1:SHORTANSWER:=alpha}',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
            'defaultmark' => 1,
            'jpscontextid' => 0,
        ];
        $qtype = \question_bank::get_qtype('majpscript');
        $first = $qtype->save_question((object)['qtype' => 'majpscript'], clone $form);
        $firstchild = (int)$DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $first->id], MUST_EXIST);
        $firstbank = (int)$DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $firstchild],
            MUST_EXIST
        );

        // Ordinary edits keep the wrapped bank entry and create the next version.
        $second = $qtype->save_question($first, clone $form);
        $secondchild = (int)$DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $second->id], MUST_EXIST);
        $this->assertSame($firstbank, (int)$DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $secondchild],
            MUST_EXIST
        ));

        // Simulate a historical wrapped version ahead of its parent. Version 3
        // already exists in the child bank when the parent is edited to version 3.
        $DB->set_field('question_versions', 'version', 3, ['questionid' => $secondchild]);
        $third = $qtype->save_question($second, clone $form);
        $thirdchild = (int)$DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $third->id], MUST_EXIST);
        $thirdbank = (int)$DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $thirdchild],
            MUST_EXIST
        );
        $this->assertNotSame($firstbank, $thirdbank);
        $this->assertSame(3, (int)$DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $thirdchild],
            MUST_EXIST
        ));
    }

    /**
     * Changing a wrapped question's type creates a new version without deleting
     * the options needed to load and regrade the previous numericaljps version.
     */
    public function test_edit_preserves_old_wrapped_type_options(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => 'Changing Cloze type',
            'questiontext' => [
                'text' => 'Value {1:NUMERICAL:=42:0}',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
            'defaultmark' => 1,
            'jpscontextid' => 0,
        ];
        $qtype = \question_bank::get_qtype('majpscript');
        $first = $qtype->save_question((object)['qtype' => 'majpscript'], clone $form);
        $firstchild = (int)$DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $first->id], MUST_EXIST);
        $this->assertTrue($DB->record_exists('qtype_numericaljps_options', ['questionid' => $firstchild]));

        $form->questiontext['text'] = 'Value {1:SHORTANSWER:=forty-two}';
        $second = $qtype->save_question($first, clone $form);
        $secondchild = (int)$DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $second->id], MUST_EXIST);

        $this->assertNotSame($firstchild, $secondchild);
        $this->assertTrue($DB->record_exists('qtype_numericaljps_options', ['questionid' => $firstchild]));
        $this->assertTrue($DB->record_exists('qtype_numericaljps_answers', ['question' => $firstchild]));
        $this->assertSame('numericaljps', \question_bank::load_question($first->id)->subquestions[1]->qtype->name());
        $this->assertSame('shortanswer', \question_bank::load_question($second->id)->subquestions[1]->qtype->name());
    }

    /**
     * Removing a subquestion from a new version must not delete the previous
     * version's child question or its answers.
     */
    public function test_edit_preserves_removed_subquestion_in_old_version(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => 'Shorter Cloze',
            'questiontext' => [
                'text' => 'Value {1:NUMERICAL:=42:0} and city {1:SHORTANSWER:=Paris}',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
            'defaultmark' => 2,
            'jpscontextid' => 0,
        ];
        $qtype = \question_bank::get_qtype('majpscript');
        $first = $qtype->save_question((object)['qtype' => 'majpscript'], clone $form);
        $firstchildren = explode(',', $DB->get_field(
            'qtype_majpscript_options',
            'sequence',
            ['question' => $first->id],
            MUST_EXIST
        ));

        $form->questiontext['text'] = 'Value {1:NUMERICAL:=42:0}';
        $second = $qtype->save_question($first, clone $form);

        $this->assertTrue($DB->record_exists('question', ['id' => $firstchildren[1]]));
        $this->assertTrue($DB->record_exists('qtype_shortanswer_options', ['questionid' => $firstchildren[1]]));
        $this->assertCount(2, \question_bank::load_question($first->id)->subquestions);
        $this->assertCount(1, \question_bank::load_question($second->id)->subquestions);
    }

    public function test_shuffled_choice_is_saved_and_restored_from_cloze_source(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => 'Shuffled choices',
            'questiontext' => [
                'text' => 'Choose {1:MULTICHOICE_S:=Alpha~Beta~Gamma~Delta}',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
            'defaultmark' => 1,
            'jpscontextid' => 0,
        ];
        $question = (object)['qtype' => 'majpscript'];
        $saved = \question_bank::get_qtype('majpscript')->save_question($question, $form);
        $childid = $DB->get_field('qtype_majpscript_options', 'sequence', ['question' => $saved->id], MUST_EXIST);

        $this->assertEquals(1, $DB->get_field(
            'qtype_multichoice_options',
            'shuffleanswers',
            ['questionid' => $childid],
            MUST_EXIST
        ));

        // Older questions have the _S source but were saved with this flag off.
        $DB->set_field('qtype_multichoice_options', 'shuffleanswers', 0, ['questionid' => $childid]);
        $loaded = \question_bank::load_question($saved->id);
        $this->assertEquals(1, $loaded->subquestions[1]->shuffleanswers);

        $orders = [];
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $step = new \question_attempt_step();
            $loaded->start_attempt($step, 1);
            $orders[] = $step->get_qt_var('_sub1_order');
        }
        $this->assertGreaterThan(1, count(array_unique($orders)));
    }

    public function test_extracts_and_normalises_multiple_subquestions(): void {
        $result = qtype_majpscript_extract_question([
            'text' => 'Area {4:NUMERICAL:2:=12.5:0.1#ok~10#wrong} and {SHORTANSWER:=Paris}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);

        $this->assertSame('Area {#1} and {#2}', $result->questiontext['text']);
        $this->assertCount(2, $result->options->questions);
        $this->assertSame('numericaljps', $result->options->questions[1]->qtype);
        $this->assertSame('shortanswer', $result->options->questions[2]->qtype);
        $this->assertSame(2.0, $result->options->questions[1]->defaultmark);
        $this->assertSame('12.5', $result->options->questions[1]->answer[0]);
        $this->assertSame(0.1, $result->options->questions[1]->tolerance[0]);
        $this->assertSame(3.0, $result->defaultmark);
    }

    public function test_extracts_fractions_feedback_and_escaped_delimiters(): void {
        $result = qtype_majpscript_extract_question([
            'text' => 'Choose {MULTICHOICE_S:%50%Yes#right~No#wrong\\#hash}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);

        $subquestion = $result->options->questions[1];
        $this->assertSame('multichoice', $subquestion->qtype);
        $this->assertSame(0.5, $subquestion->fraction[0]);
        $this->assertSame('right', $subquestion->feedback[0]['text']);
        $this->assertSame('wrong#hash', $subquestion->feedback[1]['text']);
        $this->assertSame(0, $subquestion->layout);
    }

    public function test_extracts_multireponse_fractions(): void {
        $result = qtype_majpscript_extract_question([
            'text' => '{MULTIRESPONSE_SHUFFLED:=A~B~C}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);

        $subquestion = $result->options->questions[1];
        $this->assertSame('multichoice', $subquestion->qtype);
        $this->assertSame(0, $subquestion->single);
        $this->assertSame([1.0, -1.0, -1.0], array_values($subquestion->fraction));
    }

    public function test_ignores_braces_in_latex_formula_while_extracting_cloze(): void {
        $formula = '\\[ m(t) = [Mamp] \\cdot \\frac{\\sin([Mamp]\\,\\pi\\,t)}{[Mamp]\\,\\pi\\,t} \\]';
        $result = qtype_majpscript_extract_question([
            'text' => $formula . ' {1:NUMERICAL:=[W]:0}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);

        $this->assertSame($formula . ' {#1}', $result->questiontext['text']);
        $this->assertCount(1, $result->options->questions);
        $this->assertSame('[W]', $result->options->questions[1]->answer[0]);
    }

    public function test_rejects_unknown_type(): void {
        $this->expectException(\moodle_exception::class);
        qtype_majpscript_extract_question([
            'text' => '{NOT_A_TYPE:=answer}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);
    }

    public function test_validation_rejects_invalid_numerical_answer(): void {
        $question = qtype_majpscript_extract_question([
            'text' => '{NUMERICAL:=not-a-number}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);

        $errors = qtype_majpscript_validate_question($question);
        $this->assertArrayHasKey('sub_1_answer[0]', $errors);
    }

    /**
     * All standard non-numerical Cloze spellings must retain core behaviour.
     *
     * @return array
     */
    public static function standard_types_provider(): array {
        $types = [
            'MULTICHOICE', 'MC', 'MULTICHOICE_S', 'MCS',
            'MULTICHOICE_V', 'MCV', 'MULTICHOICE_VS', 'MCVS',
            'MULTICHOICE_H', 'MCH', 'MULTICHOICE_HS', 'MCHS',
            'MULTIRESPONSE', 'MR', 'MULTIRESPONSE_S', 'MRS',
            'MULTIRESPONSE_H', 'MRH', 'MULTIRESPONSE_HS', 'MRHS',
            'SHORTANSWER', 'SA', 'MW', 'SHORTANSWER_C', 'SAC', 'MWC',
        ];
        return array_combine($types, array_map(fn($type) => [$type], $types));
    }

    /** Verify supported Cloze types match Moodle's standard parser.
     *
     * @param string $type Cloze type or alias.
     * @dataProvider standard_types_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('standard_types_provider')]
    public function test_standard_types_match_multianswer(string $type): void {
        $text = [
            'text' => 'Choose {3:' . $type . ':=[correct]#Yes~[wrong]#No}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ];
        $expected = qtype_multianswer_extract_question($text);
        $actual = qtype_majpscript_extract_question($text);
        $this->assertEquals($expected->options, $actual->options);
        $this->assertEquals($expected->defaultmark, $actual->defaultmark);
        $this->assertSame($expected->questiontext, $actual->questiontext);
    }

    public function test_numerical_alias_preserves_placeholders_and_weights(): void {
        $result = qtype_majpscript_extract_question([
            'text' => '{3:NM:=[result]:[tolerance]#Expected [result]} and {:SA:=[name]}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);
        $subquestion = $result->options->questions[1];
        $this->assertSame('numericaljps', $subquestion->qtype);
        $this->assertSame('[result]', $subquestion->answer[0]);
        $this->assertSame('[tolerance]', $subquestion->tolerance[0]);
        $this->assertSame(3.0, $subquestion->defaultmark);
        $this->assertSame(4.0, $result->defaultmark);
        $this->assertSame([], qtype_majpscript_validate_question($result));
    }

    public function test_plain_numerical_answer_is_not_interpreted_as_a_weight(): void {
        $result = qtype_majpscript_extract_question([
            'text' => '{2:NUMERICAL:2:0.1~=3:0.2}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);
        $subquestion = $result->options->questions[1];
        $this->assertSame(['2', '3'], $subquestion->answer);
        $this->assertSame([0.1, 0.2], $subquestion->tolerance);
        $this->assertSame(2.0, $subquestion->defaultmark);
    }

    public function test_numerical_object_attributes_validate_and_resolve(): void {
        $source = '{3:NM:=[param.m]:[param.tolerances.0]~%50%[param.E3]:0.1}';
        $result = qtype_majpscript_extract_question([
            'text' => $source,
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);
        $subquestion = $result->options->questions[1];
        $this->assertSame(['[param.m]', '[param.E3]'], $subquestion->answer);
        $this->assertSame(['[param.tolerances.0]', 0.1], $subquestion->tolerance);
        $this->assertSame([], qtype_majpscript_validate_question($result));

        $vars = ['param' => ['m' => 12, 'E3' => 10, 'tolerances' => [0.2]]];
        $resolved = jps_context_service::render_text($source, $vars);
        $this->assertSame('{3:NM:=12:0.2~%50%10:0.1}', $resolved);
        $parsed = qtype_majpscript_extract_question([
            'text' => $resolved,
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ]);
        $this->assertSame([], qtype_majpscript_validate_question($parsed));
    }

    public function test_escaped_delimiters_match_multianswer(): void {
        $text = [
            'text' => '{1:MCHS:=A\}B\#C\~D#Feedback\} with \#hash~other}',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ];
        $expected = qtype_multianswer_extract_question($text);
        $actual = qtype_majpscript_extract_question($text);
        $this->assertCount(1, $actual->options->questions);
        $this->assertEquals($expected->options, $actual->options);
        $this->assertSame($expected->questiontext, $actual->questiontext);
    }
}
