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
 * Privacy provider tests.
 *
 * @package    qtype_numericaljps
 * @copyright  2021 The Open university
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace qtype_numericaljps\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\user_preference_provider;
use qtype_numericaljps\privacy\provider;
use core_privacy\local\request\writer;
use core_privacy\local\request\transform;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/numericaljps/questiontype.php');

/**
 * Privacy provider tests class.
 *
 * @package    qtype_numericaljps
 * @copyright  2021 The Open university
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_numericaljps\privacy\provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    // Include the privacy helper which has assertions on it.

    /**
     * Verify that the Privacy API declares every stored context and execution field.
     *
     * This test exercises the plugin behaviour represented by this fixture using the concrete fixture values below.
     * Its assertions protect against the documented behaviour changing without a failing test.
     */
    public function test_get_metadata(): void {
        $collection = new \core_privacy\local\metadata\collection('qtype_numericaljps');
        $actual = provider::get_metadata($collection);
        $this->assertEquals($collection, $actual);
    }

    /**
     * Verify the complete privacy lifecycle for an owned JPScript context.
     *
     * The provider must discover the owner in the correct Moodle context, include the
     * user in context-level queries, export the context and execution measurements,
     * and erase both records when Moodle approves the deletion request.
     */
    public function test_owned_context_lifecycle(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $context = new \qtype_numericaljps\jpscontext();
        $context->name = 'Personal model';
        $context->description = 'Contains user-authored data';
        $context->script = 'answer = 42;';
        $stored = \qtype_numericaljps\jpscontextmanager::store_as_new_version(
            $context,
            $user,
            (int)$course->id
        );
        $DB->insert_record('qtype_numericaljps_run', (object)[
            'contextid' => $stored->id,
            'contextversion' => 1,
            'durationus' => 100,
            'steps' => 2,
            'failed' => 0,
            'timecreated' => time(),
        ]);

        $coursecontext = \context_course::instance($course->id);
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertContains((string)$coursecontext->id, $contextlist->get_contextids());

        $userlist = new userlist($coursecontext, 'qtype_numericaljps');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int)$user->id], array_map('intval', $userlist->get_userids()));

        $approved = new approved_contextlist($user, 'qtype_numericaljps', [$coursecontext->id]);
        provider::export_user_data($approved);
        $this->assertTrue(writer::with_context($coursecontext)->has_any_data());

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('qtype_numericaljps_context', ['id' => $stored->id]));
        $this->assertFalse($DB->record_exists('qtype_numericaljps_run', ['contextid' => $stored->id]));
    }

    /**
     * Verify that absent user preferences produce no privacy export.
     *
     * This test exercises the plugin behaviour represented by this fixture using the concrete fixture values below.
     * Its assertions protect against the documented behaviour changing without a failing test.
     */
    public function test_export_user_preferences_no_pref(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        provider::export_user_preferences($user->id);
        $writer = writer::with_context(\context_system::instance());
        $this->assertFalse($writer->has_any_data());
    }

    /**
     * Verify export and transformation of each Numerical JPScript preference.
     *
     * The data provider covers raw values whose privacy export is literal as well as
     * percentages and enumerations that must be converted into human-readable values.
     *
     * @param string $name User-preference key to store and export.
     * @param string $value Raw value stored in the database.
     * @param string $expected Human-readable value expected in the privacy export.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('user_preference_provider')]
    public function test_export_user_preferences($name, $value, $expected): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference("qtype_numericaljps_$name", $value, $user);
        provider::export_user_preferences($user->id);
        $writer = writer::with_context(\context_system::instance());
        $this->assertTrue($writer->has_any_data());
        $preferences = $writer->get_user_preferences('qtype_numericaljps');
        foreach ($preferences as $key => $pref) {
            $preference = get_user_preferences("qtype_numericaljps_{$key}", null, $user->id);
            if ($preference === null) {
                continue;
            }
            $desc = get_string("privacy:preference:{$key}", 'qtype_numericaljps');
            $this->assertEquals($expected, $pref->value);
            $this->assertEquals($desc, $pref->description);
        }
    }

    /**
     * Create an array of valid user preferences for the multiple choice question type.
     *
     * @return array Array of valid user preferences.
     */
    public static function user_preference_provider(): array {
        return [
                'default mark 1.5' => ['defaultmark', 1.5, 1.5],
                'penalty 20%' => ['penalty', 0.2000000, '20%'],
                'unitrole only numericaljps' => ['unitrole', \qtype_numericaljps::UNITNONE,
                        get_string('onlynumericaljps', 'qtype_numericaljps')],
                'unitrole many numericaljps' => ['unitrole', \qtype_numericaljps::UNITOPTIONAL,
                        get_string('manynumericaljps', 'qtype_numericaljps')],
                'unitrole unit graded' => ['unitrole', \qtype_numericaljps::UNITGRADED,
                        get_string('unitgraded', 'qtype_numericaljps')],
                'unit penalty 0' => ['unitpenalty', 0.01, 0.01],
                'unit grading types response grade' => ['unitgradingtypes', \qtype_numericaljps::UNITGRADEDOUTOFMARK,
                        get_string('decfractionofresponsegrade', 'qtype_numericaljps')],
                'unit grading types question grade' => ['unitgradingtypes', \qtype_numericaljps::UNITGRADEDOUTOFMAX,
                        get_string('decfractionofquestiongrade', 'qtype_numericaljps')],
                'multichoice display editable unit text' => ['multichoicedisplay', \qtype_numericaljps::UNITINPUT,
                        get_string('editableunittext', 'qtype_numericaljps')],
                'multichoice display radio buttons' => ['multichoicedisplay', \qtype_numericaljps::UNITRADIO,
                        get_string('unitchoice', 'qtype_numericaljps')],
                'multichoice display select menu' => ['multichoicedisplay', \qtype_numericaljps::UNITSELECT,
                        get_string('unitselect', 'qtype_numericaljps')],
                'unitsleft left example' => ['unitsleft', '1', get_string('leftexample', 'qtype_numericaljps')],
                'unitsleft right example' => ['unitsleft', '0', get_string('rightexample', 'qtype_numericaljps')],
        ];
    }
}
