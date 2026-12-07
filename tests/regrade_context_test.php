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

use qtype_numericaljps\jpscontext;
use qtype_numericaljps\jpscontextmanager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/numericaljps/tests/helper.php');
require_once($CFG->dirroot . '/question/type/majpscript/question.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Regrading an embedded question after its shared JPScript context changes.
 *
 * @package qtype_majpscript
 * @copyright 2026 Juan Pablo de Castro
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class regrade_context_test extends \qbehaviour_walkthrough_test_base {
    /**
     * Build a wrapped Numerical JPScript question using a shared context.
     *
     * @param int $contextid Shared context ID.
     * @return \qtype_majpscript_question Wrapped question.
     */
    private function make_embedded_question(int $contextid): \qtype_majpscript_question {
        $subquestion = \test_question_maker::make_question('numericaljps', 'pi');
        $subquestion->jpscontextid = $contextid;
        $subquestion->questiontext = 'Value [value]';
        $subquestion->answers[13]->answer = '[value]';

        $question = new \qtype_majpscript_question();
        \test_question_maker::initialise_a_question($question);
        $question->qtype = \question_bank::get_qtype('majpscript');
        $question->jpscontextid = $contextid;
        $question->questiontext = 'Value [value] {#1}';
        $question->textfragments = ['Value [value] ', ''];
        $question->places = [1 => 1];
        $question->subquestions = [1 => $subquestion];
        $question->defaultmark = 1;
        return $question;
    }

    /**
     * Regrade the same question version after editing the shared context.
     */
    public function test_embedded_context_edit_regrades_answer(): void {
        global $USER;

        $context = new jpscontext();
        $context->name = 'Embedded regrade context';
        $context->script = 'value = 3.14;';
        $context = jpscontextmanager::store_as_new_version($context, $USER, SITEID);
        $this->start_attempt_at_question(
            $this->make_embedded_question((int)$context->id),
            'deferredfeedback',
            1
        );
        $this->process_submission(['sub1_answer' => '3.14']);
        $this->finish();
        $this->check_current_mark(1);

        $context->script = 'value = 2.5;';
        jpscontextmanager::store_as_new_version($context, $USER, SITEID);
        $this->quba->regrade_question(
            $this->slot,
            true,
            null,
            $this->make_embedded_question((int)$context->id)
        );

        $step = $this->get_question_attempt()->get_step(0);
        $this->assertSame(2, (int)$step->get_qt_var('_jps_version'));
        $this->assertNull($step->get_qt_var('_sub1_jps_vars'));
        $this->assertEquals(2.5, json_decode($step->get_qt_var('_jps_vars'), true)['value']);
        $this->check_current_mark(0);
        $this->assertStringContainsString('2.5', $this->get_question_attempt()->get_question_summary());
    }
}
