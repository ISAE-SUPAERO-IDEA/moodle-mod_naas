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
 * Tests for mod_naas\naas_lti.
 *
 * naas_lti::lti_launch() is tightly coupled to a live naas_client (no HTTP
 * adapter injection yet).  Tests are therefore split
 * into two groups:
 *
 *  - Tests that exercise code paths BEFORE the first HTTP call (module
 *    resolution, config fetch): these run offline.
 *  - Tests that cover the full launch path (DB insertion, form rendering,
 *    OAuth signature): they belong to the external group.  Until the HttpAdapter
 *    refactor lands these are marked incomplete so they appear in the report
 *    as a reminder rather than failures.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/naas/lib.php');

use advanced_testcase;
use mod_naas\naas_lti;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\naas_lti::class)]
/**
 * Tests for mod_naas\naas_lti.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/).
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 * @covers \mod_naas\naas_lti
 */
final class naas_lti_test extends advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    // Module resolution — offline (no HTTP needed).

    /**
     * lti_launch() must throw a dml_missing_record_exception when the
     * course-module ID does not exist in the database.
     */
    public function test_lti_launch_throws_on_invalid_module_id(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Module ID 999999 does not exist in the test DB.
        $this->expectException(\dml_missing_record_exception::class);
        naas_lti::lti_launch(999999);
    }

    /**
     * custom_naas JSON must expose feature.nugbot as a boolean for the NaaS player.
     */
    public function test_lti_custom_options_include_nugbot_flag(): void {
        global $CFG;

        $this->resetAfterTest(true);
        $CFG->wwwroot = 'https://Moodle.example.test';

        $off = naas_lti::lti_custom_options((object) [
            'naas_css' => '',
            'naas_feedback' => '1',
            'naas_nugbot' => '0',
        ]);
        $this->assertFalse($off['feature.nugbot']);
        $this->assertSame('on', $off['feedback']);

        $on = naas_lti::lti_custom_options((object) [
            'naas_css' => '',
            'naas_feedback' => '0',
            'naas_nugbot' => '1',
        ]);
        $this->assertTrue($on['feature.nugbot']);
        $this->assertSame('off', $on['feedback']);

        $encoded = json_encode($on);
        $decoded = json_decode($encoded, true);
        $this->assertTrue($decoded['feature.nugbot']);
    }

    // DB interaction — requires HTTP stub (incomplete until refactor).

    /**
     * A successful LTI launch must insert exactly one naas_activity_outcome row.
     *
     */
    public function test_lti_launch_records_session_in_db(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'http://Example.com/lti',
            'key' => 'k',
            'secret' => 's',
        ]);

        naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertEquals(1, $DB->count_records('naas_activity_outcome', ['user_id' => $user->id, 'activity_id' => $naas->cmid]));
    }

    /**
     * A second launch for the same user+activity must insert a second distinct
     * row (each launch gets a fresh nonce / sourced_id).
     *
     */
    public function test_lti_launch_creates_separate_session_per_call(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'http://Example.com/lti',
            'key' => 'k',
            'secret' => 's',
        ]);

        naas_lti::lti_launch($naas->cmid, '', $client);
        naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertEquals(2, $DB->count_records('naas_activity_outcome', ['user_id' => $user->id, 'activity_id' => $naas->cmid]));
    }

    /**
     * lti_launch() with a valid nugget config must render an HTML form
     * containing the oauth_signature field.
     *
     */
    public function test_lti_launch_includes_oauth_signature(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'http://Example.com/lti',
            'key' => 'k',
            'secret' => 's',
        ]);

        $output = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString('name="oauth_signature"', $output);
    }

    /**
     * Each launch for the same nugget must produce a different oauth_nonce.
     *
     */
    public function test_oauth_nonce_changes_per_request(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'http://Example.com/lti',
            'key' => 'k',
            'secret' => 's',
        ]);

        $output1 = naas_lti::lti_launch($naas->cmid, '', $client);

        $output2 = naas_lti::lti_launch($naas->cmid, '', $client);

        preg_match('/name="oauth_nonce" value="([^"]+)"/', $output1, $matches1);
        preg_match('/name="oauth_nonce" value="([^"]+)"/', $output2, $matches2);

        $this->assertNotEmpty($matches1[1]);
        $this->assertNotEmpty($matches2[1]);
        $this->assertNotSame($matches1[1], $matches2[1]);
    }

    /**
     * Test language resolution in lti_launch.
     */
    public function test_lti_launch_resolves_language(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $nuggetdata = (object)[
            'version_id' => 'v1',
            'multilanguages' => [
                (object)['language' => 'fr', 'nugget_id' => 'nugget-fr'],
            ],
        ];
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body($nuggetdata));

        // It should call get_nugget_lti_config with 'nugget-fr' because we pass 'fr'.
        $client->expects($this->atLeastOnce())
            ->method('get_nugget_lti_config')
            ->with($this->logicalOr($this->equalTo($naas->nugget_id), $this->equalTo('nugget-fr')))
            ->willReturn((object)['url' => 'http://Example.fr/lti', 'key' => 'k', 'secret' => 's']);

        $output = naas_lti::lti_launch($naas->cmid, 'fr', $client);

        $this->assertStringContainsString('http://Example.fr/lti', $output);
    }

    /**
     * Test privacy settings in lti_launch.
     */
    public function test_lti_launch_respects_privacy(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'John', 'lastname' => 'Doe', 'email' => 'john@example.com']);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'http://Example.com/lti',
            'key' => 'k',
            'secret' => 's',
        ]);

        // 1. Privacy ON (defaults).
        set_config('naas_privacy_learner_name', 1, 'naas');
        set_config('naas_privacy_learner_mail', 1, 'naas');

        $output1 = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString('John Doe', $output1);
        $this->assertStringContainsString('john@example.com', $output1);

        // 2. Privacy OFF.
        set_config('naas_privacy_learner_name', 0, 'naas');
        set_config('naas_privacy_learner_mail', 0, 'naas');

        $output2 = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringNotContainsString('John Doe', $output2);
        $this->assertStringNotContainsString('john@example.com', $output2);

        // 3. Only one option on: the session stays anonymous, neither field is sent.
        $onlyone = [
            ['naas_privacy_learner_name', 'naas_privacy_learner_mail'],
            ['naas_privacy_learner_mail', 'naas_privacy_learner_name'],
        ];
        foreach ($onlyone as [$on, $off]) {
            set_config($on, 1, 'naas');
            set_config($off, 0, 'naas');

            $output = naas_lti::lti_launch($naas->cmid, '', $client);

            $this->assertStringNotContainsString('John Doe', $output, "$on alone");
            $this->assertStringNotContainsString('john@example.com', $output, "$on alone");
            $this->assertStringNotContainsString('lis_person_', $output, "$on alone");
        }
    }

    /**
     * lti_launch() with a config error must display a notification.
     */
    public function test_lti_launch_handles_config_error(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn(null);

        $output = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString(get_string('cannot_get_nugget', 'naas'), $output);
    }

    /**
     * An answer without a Nugget must display a notification, not read a missing version.
     */
    public function test_lti_launch_handles_an_answer_without_nugget(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(json_encode(['payload' => ['entities' => []]]));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'https://naas.test/lti', 'key' => 'k', 'secret' => 's',
        ]);

        $output = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString(get_string('cannot_get_nugget', 'naas'), $output);
    }

    /**
     * A NaaS API failure must render an inline error and must not call debugging().
     *
     * Behat fails the launch smoke test if debugging() runs on this path.
     */
    public function test_lti_launch_renders_api_error_without_debugging(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willThrowException(
            new \moodle_exception('error:naas_api:invalid_credentials', 'naas')
        );

        $output = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString(get_string('error:naas_api:invalid_credentials', 'naas'), $output);
        $this->assertStringContainsString('alert-danger', $output);
        $this->assertStringContainsString('naas-launch-error', $output);
        $this->assertStringNotContainsString('<style', $output);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Blank launch URL after cleaning must show the same error as missing config.
     */
    public function test_lti_launch_rejects_blank_launch_url(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object)['url' => '   ', 'key' => 'k', 'secret' => 's']);

        $output = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString(get_string('cannot_get_nugget', 'naas'), $output);
    }

    // Attempts allowed: only launches that received an LTI outcome are attempts.

    /**
     * A learner who completed every allowed attempt is refused: no LTI form, no new row, NaaS not called.
     */
    public function test_lti_launch_refused_for_student_when_attempts_exhausted(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id, 'attempts' => 1]);

        /** @var \mod_naas_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_naas');
        $gen->create_completed_attempt($user->id, $naas->cmid, 0.3);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->expects($this->never())->method('catalogue_nugget');
        $client->expects($this->never())->method('get_nugget_lti_config');

        $output = naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString(get_string('nomoreattempts', 'naas'), $output);
        $this->assertStringNotContainsString('name="oauth_signature"', $output);
        $this->assertEquals(1, $DB->count_records('naas_activity_outcome', ['user_id' => $user->id, 'activity_id' => $naas->cmid]));
    }

    /**
     * Launches without an outcome do not consume attempts: reloading the page never blocks the learner.
     */
    public function test_lti_launch_allowed_while_launches_have_no_outcome(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id, 'attempts' => 1]);

        /** @var \mod_naas_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_naas');
        $gen->create_activity_outcome($user->id, $naas->cmid);
        $gen->create_activity_outcome($user->id, $naas->cmid);

        $output = naas_lti::lti_launch($naas->cmid, '', $this->launch_client());

        $this->assertStringContainsString('name="oauth_signature"', $output);
        $this->assertStringNotContainsString(get_string('nomoreattempts', 'naas'), $output);
        $this->assertEquals(3, $DB->count_records('naas_activity_outcome', ['user_id' => $user->id, 'activity_id' => $naas->cmid]));
    }

    /**
     * The learner may launch until the last allowed attempt is completed, not after.
     */
    public function test_lti_launch_allowed_until_last_attempt_completed(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id, 'attempts' => 2]);

        /** @var \mod_naas_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_naas');
        $gen->create_completed_attempt($user->id, $naas->cmid, 0.5);

        $output = naas_lti::lti_launch($naas->cmid, '', $this->launch_client());
        $this->assertStringContainsString('name="oauth_signature"', $output);

        $gen->create_completed_attempt($user->id, $naas->cmid, 0.6);

        $output = naas_lti::lti_launch($naas->cmid, '', $this->launch_client());
        $this->assertStringContainsString(get_string('nomoreattempts', 'naas'), $output);
        $this->assertStringNotContainsString('name="oauth_signature"', $output);
    }

    /**
     * Users who can edit the activity (mod/naas:addinstance) preview it without limit, like mod_quiz.
     */
    public function test_lti_launch_allowed_for_teacher_when_attempts_exhausted(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id, 'attempts' => 1]);

        /** @var \mod_naas_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_naas');
        $gen->create_completed_attempt($teacher->id, $naas->cmid, 1.0);

        $output = naas_lti::lti_launch($naas->cmid, '', $this->launch_client());

        $this->assertStringContainsString('name="oauth_signature"', $output);
        $this->assertStringNotContainsString(get_string('nomoreattempts', 'naas'), $output);
        $this->assertEquals(2, $DB->count_records('naas_activity_outcome', [
            'user_id' => $teacher->id,
            'activity_id' => $naas->cmid,
        ]));
    }

    /**
     * attempts = 0 means unlimited: the learner is never blocked.
     */
    public function test_lti_launch_unlimited_attempts_never_blocks(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id, 'attempts' => 0]);

        /** @var \mod_naas_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_naas');
        $gen->create_completed_attempt($user->id, $naas->cmid, 0.1);
        $gen->create_completed_attempt($user->id, $naas->cmid, 0.2);
        $gen->create_completed_attempt($user->id, $naas->cmid, 0.3);

        $output = naas_lti::lti_launch($naas->cmid, '', $this->launch_client());

        $this->assertStringContainsString('name="oauth_signature"', $output);
    }

    /**
     * Learners opening the same Nugget within a minute share one NaaS read of the Nugget and of its LTI.
     */
    public function test_lti_launch_reads_naas_once_per_minute(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->expects($this->once())->method('catalogue_nugget')
            ->with((string) $naas->nugget_id)
            ->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->expects($this->once())->method('get_nugget_lti_config')
            ->with((string) $naas->nugget_id)
            ->willReturn((object) ['url' => 'http://Example.com/lti', 'key' => 'k', 'secret' => 's']);
        $client->expects($this->never())->method('get_nugget_data');

        foreach (['alice', 'bob'] as $name) {
            $user = $this->getDataGenerator()->create_user(['username' => $name]);
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            $this->setUser($user);
            $this->assertStringContainsString('name="oauth_signature"', naas_lti::lti_launch($naas->cmid, '', $client));
        }
    }

    /**
     * A language variant still launches the LTI of the matching Nugget id, through the shared cache.
     */
    public function test_lti_launch_language_variant_asks_the_lti_of_the_matching_nugget(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) [
            'version_id' => 'v1',
            'multilanguages' => [
                (object) ['language' => 'en', 'nugget_id' => 'nugget-en'],
                (object) ['language' => 'fr', 'nugget_id' => 'nugget-fr'],
            ],
        ]));
        $asked = [];
        $client->method('get_nugget_lti_config')->willReturnCallback(function ($id) use (&$asked) {
            $asked[] = $id;
            return (object) ['url' => "http://Example.com/lti/{$id}", 'key' => 'k', 'secret' => 's'];
        });

        $output = naas_lti::lti_launch($naas->cmid, 'fr', $client);
        $this->assertStringContainsString('http://Example.com/lti/nugget-fr', $output);
        $this->assertSame([(string) $naas->nugget_id, 'nugget-fr'], $asked);

        // Second learner, same language: both LTI answers come from the cache.
        $this->assertStringContainsString('lti/nugget-fr', naas_lti::lti_launch($naas->cmid, 'fr', $client));
        $this->assertSame([(string) $naas->nugget_id, 'nugget-fr'], $asked);

        // A language without a variant keeps the activity's own Nugget.
        $output = naas_lti::lti_launch($naas->cmid, 'de', $client);
        $this->assertStringContainsString('lti/' . $naas->nugget_id, $output);
        $this->assertStringNotContainsString('lti/nugget-fr', $output);
    }

    /**
     * An LTI answer NaaS could not give is asked again at the next opening.
     */
    public function test_lti_launch_retries_an_lti_error(): void {
        global $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        // Two launches in one PHP request: the error notification sets up the theme, so set the course first.
        $PAGE->set_course($course);

        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->expects($this->once())->method('catalogue_nugget')
            ->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->expects($this->exactly(2))->method('get_nugget_lti_config')->willReturnOnConsecutiveCalls(
            (object) ['error' => 'structure_not_licensed'],
            (object) ['url' => 'http://Example.com/lti', 'key' => 'k', 'secret' => 's']
        );

        $this->assertStringContainsString(get_string('cannot_get_nugget', 'naas'), naas_lti::lti_launch($naas->cmid, '', $client));
        $this->assertStringContainsString('name="oauth_signature"', naas_lti::lti_launch($naas->cmid, '', $client));
    }

    /**
     * What naas_client::catalogue_nugget() returns for a Nugget.
     *
     * @param object $nugget Default version
     * @return string
     */
    private static function catalogue_body(object $nugget): string {
        $labels = ['structures' => [], 'persons' => [], 'domains' => []];
        return json_encode(['payload' => ['nugget' => $nugget, 'entities' => $labels]]);
    }

    /**
     * Client double returning a valid LTI config so lti_launch() stays offline.
     *
     * @return \mod_naas\naas_client
     */
    private function launch_client(): \mod_naas\naas_client {
        $client = $this->createMock(\mod_naas\naas_client::class);
        $client->method('catalogue_nugget')->willReturn(self::catalogue_body((object) ['version_id' => 'v1']));
        $client->method('get_nugget_lti_config')->willReturn((object) [
            'url' => 'http://Example.com/lti',
            'key' => 'k',
            'secret' => 's',
        ]);
        return $client;
    }
}
