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

namespace qtype_majpscript;

use advanced_testcase;
use backup;
use backup_controller;
use context_module;
use question_bank;
use qtype_numericaljps\jpscontext;
use qtype_numericaljps\local\jps_context_service;
use restore_controller;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Backup and restore coverage for MAJPSCRIPT question contexts.
 *
 * @package    qtype_majpscript
 * @copyright  2026 onwards EDUVALab, University of Valladolid
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
*/
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_qtype_majpscript_plugin::class)]
final class restore_test extends advanced_testcase {
    /**
     * A nested JPS context remains attached after a course restore.
     */
    public function test_restore_question_with_jps_context(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $sourcecourse = $generator->create_course();
        $targetcourse = $generator->create_course();
        $bank = $generator->create_module('qbank', ['course' => $sourcecourse->id]);
        $category = $generator->get_plugin_generator('core_question')->create_question_category([
            'contextid' => context_module::instance($bank->cmid)->id,
        ]);
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => 'MAJPSCRIPT restore question',
            'questiontext' => [
                'text' => 'Choose {1:SHORTANSWER:=Paris}',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
            'defaultmark' => 1,
            'jpscontextid' => 0,
        ];
        $question = question_bank::get_qtype('majpscript')->save_question(
            (object)['qtype' => 'majpscript'],
            $form
        );

        $context = new jpscontext();
        $context->uuid = '22222222-2222-4222-8222-222222222222';
        $context->name = 'MAJPSCRIPT restore context';
        $context->script = 'x = 1;';
        $context->inputvars = ['x' => 1];
        $storedcontext = jps_context_service::store($context, $USER, $sourcecourse->id);
        $DB->set_field('question_majpscript', 'jpscontextid', $storedcontext->id, ['question' => $question->id]);
        jps_context_service::map_question($question->id, (int)$storedcontext->id);

        $quiz = $generator->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $sourcecourse->id,
            'seb_program_autocomplete_program_quiz' => [],
        ]);
        quiz_add_quiz_question($question->id, $quiz);

        $backup = new backup_controller(
            backup::TYPE_1COURSE,
            $sourcecourse->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();

        $restore = new restore_controller(
            $backupid,
            $targetcourse->id,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id,
            backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();

        $questions = $DB->get_records('question', [
            'name' => 'MAJPSCRIPT restore question',
            'qtype' => 'majpscript',
        ], 'id ASC');
        $this->assertCount(2, $questions);
        $restoredquestion = end($questions);
        $restoredcontextid = $DB->get_field(
            'question_majpscript',
            'jpscontextid',
            ['question' => $restoredquestion->id],
            MUST_EXIST
        );
        $this->assertGreaterThan(0, $restoredcontextid);
        $this->assertTrue($DB->record_exists('qtype_numericaljps_context_map', [
            'questionid' => $restoredquestion->id,
            'contextid' => $restoredcontextid,
        ]));
        $this->assertSame(
            $context->uuid,
            $DB->get_field('qtype_numericaljps_context', 'uuid', ['id' => $restoredcontextid], MUST_EXIST)
        );
    }
}
