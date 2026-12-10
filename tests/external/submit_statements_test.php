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

namespace local_h5p_results_transfer\external;

use context_module;
use context_system;
use core_external\external_api;
use moodle_exception;
use required_capability_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for the submit_statements web service.
 *
 * @package    local_h5p_results_transfer
 * @category   test
 * @copyright  2023 Barry Mamadou Siradio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_h5p_results_transfer\external\submit_statements
 */
final class submit_statements_test extends \externallib_advanced_testcase {
    /** @var stdClass */
    private stdClass $course;
    /** @var stdClass */
    private stdClass $activity;
    /** @var stdClass enrolled learner */
    private stdClass $student;
    /** @var stdClass account of the external system */
    private stdClass $integration;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser(); // The H5P activity generator needs a current user.

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->activity = $generator->create_module('h5pactivity', ['course' => $this->course->id]);
        $this->student = $generator->create_and_enrol($this->course, 'student', ['email' => 'lea@example.com']);

        // The external system gets a dedicated role at system level.
        $this->integration = $generator->create_user();
        $roleid = create_role('Integration', 'integration', 'Account of the external H5P application');
        $system = context_system::instance();
        assign_capability('local/h5p_results_transfer:submit', CAP_ALLOW, $roleid, $system->id);
        assign_capability('moodle/course:view', CAP_ALLOW, $roleid, $system->id);
        assign_capability('mod/h5pactivity:view', CAP_ALLOW, $roleid, $system->id);
        role_assign($roleid, $this->integration->id, $system->id);
    }

    /**
     * An xAPI statement as an external H5P player would send it.
     *
     * @param string $email learner
     * @param string $objectid activity id in the external system
     * @param array|null $score score of the statement
     * @return stdClass
     */
    private function statement(string $email, string $objectid, ?array $score = null): stdClass {
        return (object) [
            'actor' => (object) ['objectType' => 'Agent', 'mbox' => 'mailto:' . $email],
            'verb' => (object) ['id' => 'http://adlnet.gov/expapi/verbs/completed'],
            'object' => (object) [
                'objectType' => 'Activity',
                'id' => $objectid,
                'definition' => (object) ['interactionType' => 'compound', 'correctResponsesPattern' => ['1']],
            ],
            'result' => (object) [
                'completion' => true,
                'success' => true,
                'score' => (object) ($score ?? ['min' => 0, 'max' => 4, 'raw' => 3, 'scaled' => 0.75]),
                'duration' => 'PT30S',
            ],
        ];
    }

    /**
     * Call the web service like a client does, including the return value cleaning.
     *
     * @param int $cmid
     * @param mixed $statements
     * @return array
     */
    private function submit(int $cmid, $statements): array {
        $result = submit_statements::execute($cmid, json_encode($statements));
        return external_api::clean_returnvalue(submit_statements::execute_returns(), $result);
    }

    public function test_results_are_stored_and_graded(): void {
        global $DB;
        $this->setUser($this->integration);

        $result = $this->submit($this->activity->cmid, [
            $this->statement('lea@example.com', 'https://h5p.example.com/content/42'),
            $this->statement(
                'lea@example.com',
                'https://h5p.example.com/content/42?subContentId=6f1c-22ab',
                ['min' => 0, 'max' => 1, 'raw' => 1, 'scaled' => 1]
            ),
        ]);

        $this->assertSame(2, $result['accepted']);
        $this->assertSame(1, $DB->count_records('h5pactivity_attempts', ['userid' => $this->student->id]));
        $this->assertSame(2, $DB->count_records('h5pactivity_attempts_results'));
        $this->assertSame(1, $DB->count_records('h5pactivity_attempts_results', ['subcontent' => '6f1c-22ab']));

        $grades = grade_get_grades($this->course->id, 'mod', 'h5pactivity', $this->activity->id, $this->student->id);
        $this->assertEquals(75.0, $grades->items[0]->grades[$this->student->id]->grade);
    }

    public function test_capability_is_required(): void {
        // A teacher can open the activity but must not submit results for others.
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->expectException(required_capability_exception::class);
        $this->submit($this->activity->cmid, $this->statement('lea@example.com', 'https://h5p.example.com/content/42'));
    }

    public function test_learner_must_be_enrolled(): void {
        global $DB;
        $this->getDataGenerator()->create_user(['email' => 'not.enrolled@example.com']);
        $this->setUser($this->integration);

        $result = $this->submit($this->activity->cmid, [
            $this->statement('not.enrolled@example.com', 'https://h5p.example.com/content/42'),
        ]);

        $this->assertSame(0, $result['accepted']);
        $this->assertFalse($result['statements'][0]['accepted']);
        $this->assertNotEmpty($result['statements'][0]['error']);
        $this->assertSame(0, $DB->count_records('h5pactivity_attempts'));
    }

    public function test_invalid_statements_do_not_block_valid_ones(): void {
        $this->setUser($this->integration);

        $result = $this->submit($this->activity->cmid, [
            $this->statement('unknown@example.com', 'https://h5p.example.com/content/42'),
            $this->statement('lea@example.com', 'https://h5p.example.com/content/42'),
        ]);

        $this->assertSame(1, $result['accepted']);
        $this->assertFalse($result['statements'][0]['accepted']);
        $this->assertTrue($result['statements'][1]['accepted']);
    }

    public function test_tracking_disabled_is_rejected(): void {
        $activity = $this->getDataGenerator()->create_module('h5pactivity', [
            'course' => $this->course->id,
            'enabletracking' => 0,
        ]);
        $this->setUser($this->integration);

        $result = $this->submit($activity->cmid, [$this->statement('lea@example.com', 'https://h5p.example.com/content/1')]);

        $this->assertSame(0, $result['accepted']);
    }

    public function test_only_h5p_activities(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->setUser($this->integration);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:notanh5pactivity', 'local_h5p_results_transfer', $page->cmid));
        $this->submit($page->cmid, [$this->statement('lea@example.com', 'https://h5p.example.com/content/42')]);
    }

    public function test_invalid_json(): void {
        $this->setUser($this->integration);
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessageMatches('/not valid JSON/');
        submit_statements::execute($this->activity->cmid, '{not json');
    }

    public function test_batch_size_is_limited(): void {
        $this->setUser($this->integration);
        $statements = array_fill(
            0,
            submit_statements::MAX_STATEMENTS + 1,
            $this->statement('lea@example.com', 'https://h5p.example.com/content/42')
        );

        $this->expectException(moodle_exception::class);
        $message = get_string('error:toomanystatements', 'local_h5p_results_transfer', submit_statements::MAX_STATEMENTS);
        $this->expectExceptionMessage($message);
        $this->submit($this->activity->cmid, $statements);
    }
}
