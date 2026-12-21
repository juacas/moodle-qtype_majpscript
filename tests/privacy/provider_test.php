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
 * Privacy tests for MAJPScript's shared JPScript contexts.
 *
 * @package    qtype_majpscript
 * @copyright  2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace qtype_majpscript\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\user_preference_provider;
use core_privacy\local\request\writer;
use qtype_numericaljps\jpscontext;
use qtype_numericaljps\jpscontextmanager;

defined('MOODLE_INTERNAL') || die();

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Verify MAJPScript delegates context data without numerical preferences.
 *
 * @package    qtype_majpscript
 * @copyright  2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \qtype_majpscript\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Declare shared tables, but no Numerical JPScript preferences.
     */
    public function test_metadata_is_shared_without_numerical_preferences(): void {
        $collection = provider::get_metadata(new collection('qtype_majpscript'));
        $names = array_map(static fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertSame(['qtype_numericaljps_context', 'qtype_numericaljps_run'], $names);
        $this->assertFalse(is_subclass_of(provider::class, user_preference_provider::class));
    }

    /**
     * Export an owner's context and log, then erase every linked record.
     *
     * Another owner's context in the same course must remain untouched.
     */
    public function test_owned_context_export_and_erasure(): void {
        global $DB;
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $stored = $this->create_context($owner, $course->id, 'Owned model');
        $unrelated = $this->create_context($other, $course->id, 'Other model');
        $runid = $DB->insert_record('qtype_numericaljps_run', (object)[
            'contextid' => $stored->id,
            'contextversion' => 1,
            'durationus' => 128,
            'steps' => 4,
            'failed' => 1,
            'errormessage' => 'The execution exceeded its step limit.',
            'timecreated' => time(),
        ]);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => $coursecontext->id]);
        $question = $questiongenerator->create_question('shortanswer', null, [
            'category' => $category->id . ',' . $category->contextid,
        ]);
        $DB->insert_record('qtype_majpscript_options', (object)[
            'question' => $question->id,
            'sequence' => '1',
            'jpscontextid' => $stored->id,
        ]);
        $DB->insert_record('qtype_numericaljps_context_map', (object)[
            'questionid' => $question->id,
            'contextid' => $stored->id,
        ]);

        $contextlist = provider::get_contexts_for_userid($owner->id);
        $this->assertContains((string)$coursecontext->id, $contextlist->get_contextids());
        $userlist = new userlist($coursecontext, 'qtype_majpscript');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$owner->id, $other->id], $userlist->get_userids());

        $approved = new approved_contextlist($owner, 'qtype_majpscript', [$coursecontext->id]);
        provider::export_user_data($approved);
        $exportpath = [get_string('privacy:pathcontexts', 'qtype_majpscript'), 'Owned model-' . $stored->uuid];
        $export = writer::with_context($coursecontext)->get_data($exportpath);
        $this->assertSame('Owned model', $export->name);
        $this->assertCount(1, $export->executions);
        $this->assertEquals($runid, $export->executions[0]->id);
        $this->assertSame('The execution exceeded its step limit.', $export->executions[0]->errormessage);

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('qtype_numericaljps_context', ['id' => $stored->id]));
        $this->assertFalse($DB->record_exists('qtype_numericaljps_run', ['id' => $runid]));
        $this->assertFalse($DB->record_exists('qtype_numericaljps_context_map', ['contextid' => $stored->id]));
        $this->assertNull($DB->get_field('qtype_majpscript_options', 'jpscontextid', ['question' => $question->id]));
        $this->assertTrue($DB->record_exists('qtype_numericaljps_context', ['id' => $unrelated->id]));
    }

    /**
     * A bulk user request erases only the approved owner in the selected course.
     */
    public function test_erasure_for_approved_userlist(): void {
        global $DB;
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $stored = $this->create_context($owner, $course->id, 'Erase me');
        $unrelated = $this->create_context($other, $course->id, 'Keep me');

        provider::delete_data_for_users(new approved_userlist(
            \context_course::instance($course->id),
            'qtype_majpscript',
            [$owner->id]
        ));

        $this->assertFalse($DB->record_exists('qtype_numericaljps_context', ['id' => $stored->id]));
        $this->assertTrue($DB->record_exists('qtype_numericaljps_context', ['id' => $unrelated->id]));
    }

    /**
     * Erasing all data in one course removes every owner there, but no other course.
     */
    public function test_erasure_for_all_users_is_limited_to_context(): void {
        global $DB;
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $stored = $this->create_context($owner, $course->id, 'Course model');
        $unrelated = $this->create_context($owner, $othercourse->id, 'Other course model');

        provider::delete_data_for_all_users_in_context(\context_course::instance($course->id));

        $this->assertFalse($DB->record_exists('qtype_numericaljps_context', ['id' => $stored->id]));
        $this->assertTrue($DB->record_exists('qtype_numericaljps_context', ['id' => $unrelated->id]));
    }

    /**
     * Create a shared context owned by a particular user.
     *
     * @param \stdClass $owner Moodle user.
     * @param int $courseid Moodle course ID.
     * @param string $name Context name.
     * @return jpscontext Stored context.
     */
    private function create_context(\stdClass $owner, int $courseid, string $name): jpscontext {
        $context = new jpscontext();
        $context->name = $name;
        $context->script = 'answer = 42;';
        return jpscontextmanager::store_as_new_version($context, $owner, $courseid);
    }
}
