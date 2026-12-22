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
use qtype_numericaljps\local\attempt_initializer;

defined('MOODLE_INTERNAL') || die();

#[\PHPUnit\Framework\Attributes\CoversClass(attempt_initializer::class)]
/**
 * MAJPScript quiz attempts receive their persisted Moodle usage identifiers.
 *
 * @package qtype_majpscript
 * @copyright 2026 Juan Pablo de Castro
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \qtype_numericaljps\local\attempt_initializer
 */
final class attempt_initializer_test extends \advanced_testcase {
    /**
     * Verify the root context gets the saved attempt and step IDs once.
     *
     * Nested Cloze questions and unrelated question types must not create
     * independent JPScript snapshots.
     */
    public function test_majpscript_receives_persisted_attempt_id(): void {
        global $CFG, $DB, $SITE, $USER;

        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $quiz = $generator->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $SITE->id,
            'seb_program_autocomplete_program_quiz' => [],
        ]);
        $context = new jpscontext();
        $context->name = 'Embedded attempt ID test';
        $context->script = 'value = attemptid;';
        $context = jpscontextmanager::store_as_new_version($context, $USER, $SITE->id);
        $category = $generator->get_plugin_generator('core_question')->create_question_category();

        $question = $generator->get_plugin_generator('core_question')->create_question('multianswer', 'twosubq', [
            'category' => $category->id,
            'questiontext' => [
                'text' => 'Usage [value] {1:SHORTANSWER:=yes}',
                'format' => FORMAT_HTML,
            ],
        ]);
        $sequence = $DB->get_field('question_multianswer', 'sequence', ['question' => $question->id]);
        $DB->set_field('question', 'qtype', 'majpscript', ['id' => $question->id]);
        $DB->insert_record('qtype_majpscript_options', (object)[
            'question' => $question->id,
            'sequence' => $sequence,
            'jpscontextid' => $context->id,
        ]);
        quiz_add_quiz_question($question->id, $quiz, 0, 1);
        $standard = $generator->get_plugin_generator('core_question')->create_question('truefalse', 'true', [
            'category' => $category->id,
        ]);
        quiz_add_quiz_question($standard->id, $quiz, 0, 1);
        $DB->set_field('quiz', 'sumgrades', 2, ['id' => $quiz->id]);

        $student = $generator->create_user();
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, time(), false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, time());
        $attempt = quiz_attempt_save_started($quizobj, $quba, $attempt);

        $qa = \question_engine::load_questions_usage_by_activity($attempt->uniqueid)->get_question_attempt(1);
        $step = $qa->get_step(0);
        $vars = json_decode($step->get_qt_var('_jps_vars'), true);
        $this->assertSame((int)$attempt->uniqueid, (int)$vars['attemptid']);
        $this->assertSame((int)$step->get_id(), (int)$vars['attemptstepid']);
        $this->assertNull($step->get_qt_var('sub1__jps_vars'));
        $this->assertStringContainsString((string)$attempt->uniqueid, $qa->get_question_summary());
        $standardstep = \question_engine::load_questions_usage_by_activity($attempt->uniqueid)
            ->get_question_attempt(2)->get_step(0);
        $this->assertNull($standardstep->get_qt_var('_jps_attemptid'));
    }
}
