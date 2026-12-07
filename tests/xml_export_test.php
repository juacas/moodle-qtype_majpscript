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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/majpscript/questiontype.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * XML export tests for qtype_majpscript.
 *
 * @package qtype_majpscript
 * @copyright 2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class xml_export_test extends \advanced_testcase {
    public function test_writequestion_preserves_cloze_source(): void {
        $question = (object)[
            'id' => 14710,
            'qtype' => 'majpscript',
            'contextid' => \context_system::instance()->id,
            'name' => 'MAJPSCRIPT XML export',
            'questiontext' => 'First {#1} and second {#2}',
            'questiontextformat' => FORMAT_HTML,
            'generalfeedback' => '',
            'generalfeedbackformat' => FORMAT_HTML,
            'defaultmark' => 1,
            'penalty' => 0.3333333,
            'status' => 0,
            'idnumber' => '',
            'hints' => [],
            'options' => (object)[
                'jpscontextid' => 0,
                'questions' => [
                    1 => (object)['questiontext' => '{1:SHORTANSWER:=Paris}'],
                    2 => (object)['questiontext' => '{1:MULTICHOICE_S:=Madrid~Lisbon}'],
                ],
            ],
        ];

        $xml = (new \qformat_xml())->writequestion($question);

        $this->assertNotSame('', $xml);
        $this->assertStringContainsString('<question type="majpscript">', $xml);
        $this->assertMatchesRegularExpression(
            '@<clozesource>First \{1:SHORTANSWER:=Paris\} and second ' .
                '\{1:MULTICHOICE_S:=Madrid~Lisbon\}</clozesource>@',
            $xml
        );
        $this->assertStringContainsString('<jpscontext></jpscontext>', $xml);

        $imported = (new \qformat_xml())->readquestions(['<quiz>', $xml, '</quiz>']);
        $this->assertCount(1, $imported);
        $this->assertSame('{1:SHORTANSWER:=Paris}', $imported[0]->options->questions[1]->questiontext['text']);
        $this->assertSame('{1:MULTICHOICE_S:=Madrid~Lisbon}', $imported[0]->options->questions[2]->questiontext['text']);
    }
}
