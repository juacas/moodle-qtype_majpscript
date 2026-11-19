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
use qtype_numericaljps_edit_form;
use question_possible_response;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/numericaljps/questiontype.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/numericaljps/edit_numericaljps_form.php');

/**
 * Unit tests for question/type/numericaljps/questiontype.php.
 *
 * @package    qtype_numericaljps
 * @copyright  2006 The Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\question_type::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_numericaljps::class)]
final class question_type_test extends \advanced_testcase {
    /**
     * Tolerance used by answer grading assertions.
     * @var float
     */
    protected $tolerance = 0.00000001;

    /**
     * Question type instance under test.
     * @var qtype_numericaljps
     */
    protected $qtype;

    protected function setUp(): void {
        parent::setUp();
        $this->qtype = new qtype_numericaljps();
    }

    protected function tearDown(): void {
        $this->qtype = null;
        parent::tearDown();
    }

    /**
     * Build the standard question options fixture used by this test class.
     */
    protected function get_test_question_data(): \stdClass {
        $q = new \stdClass();
        $q->id = 1;
        $q->options = new \stdClass();
        $q->options->unitpenalty = 0;
        $q->options->answers[13] = (object) [
            'id' => 13,
            'answer' => 42,
            'fraction' => 1,
            'feedback' => 'yes',
            'feedbackformat' => FORMAT_MOODLE,
            'tolerance' => 0.5,
        ];
        $q->options->answers[14] = (object) [
            'id' => 14,
            'answer' => '*',
            'fraction' => 0.1,
            'feedback' => 'no',
            'feedbackformat' => FORMAT_MOODLE,
            'tolerance' => '',
        ];

        $q->options->units = [
            (object) ['unit' => 'm', 'multiplier' => 1],
            (object) ['unit' => 'cm', 'multiplier' => 0.01],
        ];

        return $q;
    }

    /**
     * Verify that the question type exposes the `numericaljps` component name.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_name(): void {
        $this->assertEquals($this->qtype->name(), 'numericaljps');
    }

    /**
     * Verify that Moodle can request response analysis from this question type.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_can_analyse_responses(): void {
        $this->assertTrue($this->qtype->can_analyse_responses());
    }

    /**
     * Verify the random-guess score reported to Moodle statistics.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_get_random_guess_score(): void {
        $q = $this->get_test_question_data();
        $this->assertEquals(0.1, $this->qtype->get_random_guess_score($q));
    }

    /**
     * Verify response-analysis alternatives when a wildcard answer exists.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_get_possible_responses(): void {
        $q = $this->get_test_question_data();

        $this->assertEquals([
            $q->id => [
                13 => new question_possible_response('42 m (41.5..42.5)', 1),
                14 => new question_possible_response('*', 0.1),
                null => question_possible_response::no_response(),
            ],
        ], $this->qtype->get_possible_responses($q));
    }

    /**
     * Verify response-analysis alternatives without a wildcard answer.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_get_possible_responses_no_star(): void {
        $q = $this->get_test_question_data();
        unset($q->options->answers[14]);

        $this->assertEquals([
            $q->id => [
                13 => new question_possible_response('42 m (41.5..42.5)', 1),
                0 => new question_possible_response(
                    get_string('didnotmatchanyanswer', 'question'),
                    0
                ),
                null => question_possible_response::no_response(),
            ],
        ], $this->qtype->get_possible_responses($q));
    }

    /**
     * Verify that saving the representative pi question persists all qtype options.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_question_saving_pi(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $questiondata = \test_question_maker::get_question_data('numericaljps');
        $formdata = \test_question_maker::get_question_form_data('numericaljps');

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category([]);

        $formdata->category = "{$cat->id},{$cat->contextid}";
        qtype_numericaljps_edit_form::mock_submit((array)$formdata);

        $form = \qtype_numericaljps_test_helper::get_question_editing_form($cat, $questiondata);

        $this->assertTrue($form->is_validated());

        $fromform = $form->get_data();

        $returnedfromsave = $this->qtype->save_question($questiondata, $fromform);
        $actualquestionsdata = question_load_questions([$returnedfromsave->id], 'qbe.idnumber');
        $actualquestiondata = end($actualquestionsdata);

        foreach ($questiondata as $property => $value) {
            if (!in_array($property, ['options'])) {
                $this->assertEquals($value, $actualquestiondata->$property);
            }
        }

        foreach ($questiondata->options as $optionname => $value) {
            if (!in_array($optionname, ['answers'])) {
                $this->assertEquals($value, $actualquestiondata->options->$optionname);
            }
        }

        foreach ($questiondata->options->answers as $ansindex => $answer) {
            $actualanswer = array_shift($actualquestiondata->options->answers);
            foreach ($answer as $ansproperty => $ansvalue) {
                // This question does not use 'answerformat', will ignore it.
                if (!in_array($ansproperty, ['id', 'question', 'answerformat'])) {
                    $this->assertEquals($ansvalue, $actualanswer->$ansproperty);
                }
            }
        }
    }

    /**
     * Verify accepted numeric, placeholder and expression answer syntax.
     *
     * This test exercises the qtype integration layer used when Moodle saves and analyses questions using the concrete
     * fixture values below.
     * Its assertions protect against question metadata, possible responses or save-time validation changing
     * unexpectedly.
     */
    public function test_is_valid_number(): void {
        $this->assertTrue(qtype_numericaljps::is_valid_number('1,001'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('1.001'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('1'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('1,e8'));
        $this->assertFalse(qtype_numericaljps::is_valid_number('1001 xxx'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('1.e8'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('[result]'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('[param.m]'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('[param.tolerances.0]'));
        $this->assertTrue(qtype_numericaljps::is_valid_number('[param.E3]'));
        $this->assertFalse(qtype_numericaljps::is_valid_number('[param..m]'));
        $this->assertFalse(qtype_numericaljps::is_valid_number('[param.m'));
        $this->assertFalse(qtype_numericaljps::is_valid_number('[param.m]+1'));
    }
}
