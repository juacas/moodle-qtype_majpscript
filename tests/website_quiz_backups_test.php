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

defined('MOODLE_INTERNAL') || die();

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Verify that downloadable website quizzes can be restored and started.
 *
 * @copyright 2026 Juan Pablo de Castro
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @package qtype_majpscript
 * @coversNothing
 */
final class website_quiz_backups_test extends \advanced_testcase {
    /**
     * Verify backups restore and start attempts.
     *
     * This test exercises the downloadable example quiz backups shipped by the website using the concrete fixture
     * values below.
     * Its assertions protect against published tutorial backups failing to restore or start an attempt.
     */
    public function test_backups_restore_and_start_attempts(): void {
        global $CFG, $USER, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $assets = $CFG->dirroot . '/question/type/numericaljps/website/assets';
        if (!is_dir($assets)) {
            $this->markTestSkipped('Website assets are not included in the Moodle plugin package.');
        }
        $files = glob($assets . '/backups/*.mbz');
        sort($files);
        $this->assertCount(7, $files);
        $files[] = $assets . '/backup-telematics.mbz';
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach ($files as $i => $file) {
            $course = $this->getDataGenerator()->create_course();
            $backupid = md5(random_bytes(16));
            $path = $CFG->tempdir . '/backup/' . $backupid;
            mkdir($path, 0777, true);
            $this->assertNotEmpty(get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($file, $path));
            // Force a cross-site restore without altering the downloadable backup.
            $metadata = $path . '/moodle_backup.xml';
            $xml = file_get_contents($metadata);
            $xml = preg_replace(
                '~<original_site_identifier_hash>[^<]+</original_site_identifier_hash>~',
                '<original_site_identifier_hash>00000000000000000000000000000000</original_site_identifier_hash>',
                $xml
            );
            file_put_contents($metadata, $xml);
            $restore = new \restore_controller(
                $backupid,
                $course->id,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id,
                \backup::TARGET_EXISTING_ADDING
            );
            // A backup made on a newer Moodle produces a warning on 4.5, so the precheck returns false.
            // Warnings still leave the controller ready to restore; the checks below verify the actual result.
            $restore->execute_precheck();
            $precheck = $restore->get_precheck_results();
            $this->assertEmpty($precheck['errors'] ?? [], basename($file) . ': ' . json_encode($precheck));
            $restore->execute_plan();
            $restore->destroy();
            $quiz = $DB->get_record('quiz', ['course' => $course->id], '*', MUST_EXIST);
            $slots = $DB->get_records('quiz_slots', ['quizid' => $quiz->id]);
            $this->assertCount($i === 7 ? 4 : 1, $slots, basename($file));
            $this->assertEqualsWithDelta(
                array_sum(array_map(fn($slot) => (float)$slot->maxmark, $slots)),
                (float)$quiz->sumgrades,
                0.00001,
                basename($file)
            );
            $this->assertGreaterThan(0, (float)$quiz->sumgrades, basename($file));
            $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $USER->id);
            $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
            $quba->set_preferred_behaviour($quiz->preferredbehaviour);
            $now = time();
            $attempt = quiz_create_attempt($quizobj, 1, null, $now, false, $USER->id);
            quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
            quiz_attempt_save_started($quizobj, $quba, $attempt);
            $this->assertNotEmpty($attempt->id, basename($file));
            $this->assertCount(count($slots), $quba->get_slots(), basename($file));
            foreach ($quba->get_slots() as $slot) {
                $this->assertSame(
                    \question_state::$todo,
                    $quba->get_question_attempt($slot)->get_state(),
                    basename($file)
                );
            }
        }
    }
}
