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
 * Tests for the mod_naas_view_nugget web service.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/naas_client_stubs.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\view_nugget::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\naas_external_base::class)]
/**
 * Tests for view_nugget: login and capability gates, the stored Nugget id check and the shared answer.
 *
 * NaaS is never reached: the NaaS client is injected through proxy_using().
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\external\view_nugget
 * @covers \mod_naas\external\naas_external_base
 */
final class view_nugget_test extends \advanced_testcase {
    use naas_client_stubs;

    /**
     * view_nugget for an unauthenticated user must throw.
     */
    public function test_view_nugget_requires_login(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $naas   = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $this->setUser(null);

        $this->expectException(\Exception::class);
        view_nugget::execute($naas->cmid);
    }

    /**
     * A user who cannot enter the course is refused, even with the capability from a
     * direct role assignment: validate_context() runs require_login (requireloginerror).
     */
    public function test_view_nugget_refuses_a_user_who_cannot_enter_the_course(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $naas   = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $user   = $this->getDataGenerator()->create_user();

        $roles = get_archetype_roles('student');
        $this->assertNotEmpty($roles);
        $role = reset($roles);
        \role_assign($role->id, $user->id, \context_course::instance($course->id)->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($user);

        try {
            view_nugget::execute($naas->cmid);
            $this->fail('Expected access exception: the user cannot enter the course');
        } catch (\moodle_exception $e) {
            // Validate_context() runs require_login without redirect, which throws require_login_exception.
            $this->assertSame('requireloginerror', $e->errorcode);
        }
    }

    /**
     * A site administrator who is not enrolled may view the activity (as on view.php), so gets its Nugget.
     */
    public function test_view_nugget_serves_a_non_enrolled_admin(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $this->setAdminUser();
        $client = $this->routing_client(function (): string {
            return '{"payload":{"nugget":{"nugget_id":"n-1","name":"Wings"},"entities":{}}}';
        });

        $result = json_decode($this->proxy_using($client)::execute($naas->cmid), true);

        $this->assertSame('Wings', $result['name']);
        $this->assertSame(['/catalogue/nuggets/' . $naas->nugget_id], $client->services());
    }

    /**
     * A guest of a course open to guests may view the activity, so gets its Nugget.
     */
    public function test_view_nugget_serves_a_guest_of_a_guest_access_course(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($instance, ENROL_INSTANCE_ENABLED);
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $this->setGuestUser();
        $client = $this->routing_client(function (): string {
            return '{"payload":{"nugget":{"nugget_id":"n-1","name":"Wings"},"entities":{}}}';
        });

        $result = json_decode($this->proxy_using($client)::execute($naas->cmid), true);

        $this->assertSame('Wings', $result['name']);
    }

    /**
     * A student whose role prohibits mod/naas:view cannot open the activity.
     */
    public function test_view_nugget_requires_capability(): void {
        global $DB;
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/naas:view', CAP_PROHIBIT, $roleid, \context_course::instance($course->id)->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($user);

        $this->expectException(\require_login_exception::class);
        view_nugget::execute($naas->cmid);
    }

    /**
     * An enrolled student reaches NaaS, whose failure is reported.
     */
    public function test_view_nugget_executes(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $proxy = $this->proxy_using($this->failing_client());
        try {
            $proxy::execute($naas->cmid);
            $this->fail('The NaaS failure must reach the caller');
        } catch (\moodle_exception $e) {
            // Errors other than "not found" are passed on unchanged.
            $this->assertSame('error:proxy_naas_api:curl', $e->errorcode);
        }
    }

    /**
     * NaaS 404 on the default version means the Nugget was unpublished or deleted.
     */
    public function test_view_nugget_reports_a_missing_nugget(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $client = $this->routing_client(function (): string {
            throw new \moodle_exception('error:naas_api:not_found', 'naas', '', null, '{"code":404,"error":""}');
        });
        try {
            $this->proxy_using($client)::execute($naas->cmid);
            $this->fail('A missing Nugget must be reported');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_nugget_not_found', $e->errorcode);
            // With debugging on, Moodle appends the debug info to the message.
            $this->assertStringStartsWith(get_string('error_nugget_not_found', 'naas'), $e->getMessage());
            $this->assertSame('{"code":404,"error":""}', $e->debuginfo);
        }
    }

    /**
     * A NaaS without the catalogue routes is reported as such, not as a missing Nugget.
     */
    public function test_view_nugget_reports_a_naas_without_the_catalogue(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $debuginfo = json_encode([
            'code' => 404,
            'error' => '{"title":"Not Found","status":404,"detail":"No endpoint matches GET /api/catalogue/nuggets/x"}',
            'is_naas_api' => true,
        ]);

        $client = $this->routing_client(function () use ($debuginfo): string {
            throw new \moodle_exception('error:naas_api:not_found', 'naas', '', null, $debuginfo);
        });
        try {
            $this->proxy_using($client)::execute($naas->cmid);
            $this->fail('A NaaS without the catalogue must be reported');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:catalogue_unavailable', $e->errorcode);
            $this->assertSame($debuginfo, $e->debuginfo);
        }
    }

    /**
     * A stored nugget_id with path characters is rejected before any NaaS request.
     */
    public function test_view_nugget_rejects_path_in_stored_nugget_id(): void {
        global $DB;
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $DB->set_field('naas', 'nugget_id', '../auth', ['id' => $naas->id]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $client = $this->answering_client('{}');
        $proxy = $this->proxy_using($client);
        try {
            $proxy::execute($naas->cmid);
            $this->fail('A nugget_id containing a path must be rejected');
        } catch (\invalid_parameter_exception $e) {
            $this->assertSame([], $client->captured);
        }
    }

    /**
     * The learner gets the Nugget with its labels; learners opening it within a minute share one NaaS call.
     */
    public function test_view_nugget_shares_one_naas_call_per_minute(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $client = $this->routing_client(function (string $service): string {
            return json_encode(['payload' => [
                'nugget' => ['nugget_id' => 'n-1', 'version_id' => 'v-1', 'name' => 'Wings'],
                'entities' => ['persons' => ['enc' => ['firstname' => 'Ada', 'lastname' => 'Lovelace']]],
            ]]);
        });
        $proxy = $this->proxy_using($client);

        foreach (['first', 'second'] as $name) {
            $user = $this->getDataGenerator()->create_user(['username' => $name]);
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            $this->setUser($user);
            $result = json_decode($proxy::execute($naas->cmid), true);
            $this->assertSame('Wings', $result['name']);
            $this->assertSame('Lovelace', $result['entities']['persons']['enc']['lastname']);
        }
        $this->assertSame(['/catalogue/nuggets/' . $naas->nugget_id], $client->services());
    }

    /**
     * The launch that follows the learner page reads the Nugget from the same cache: only /lti reaches NaaS.
     */
    public function test_view_nugget_and_the_launch_share_the_nugget(): void {
        $this->resetAfterTest(true);
        $_SERVER['SERVER_NAME'] = 'localhost';
        $course = $this->getDataGenerator()->create_course();
        $naas = $this->getDataGenerator()->create_module('naas', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $client = $this->routing_client(function (string $service): string {
            if (substr($service, -4) === '/lti') {
                return '{"payload":{"url":"https://player.example/lti","key":"k","secret":"s"}}';
            }
            return '{"payload":{"nugget":{"nugget_id":"n-1","version_id":"v-1"},"entities":{}}}';
        });

        $this->proxy_using($client)::execute($naas->cmid);
        $output = \mod_naas\naas_lti::lti_launch($naas->cmid, '', $client);

        $this->assertStringContainsString('https://player.example/lti', $output);
        $this->assertSame(
            ['/catalogue/nuggets/' . $naas->nugget_id, '/nuggets/' . $naas->nugget_id . '/lti'],
            $client->services()
        );
    }

    /**
     * Name of a view_nugget subclass whose NaaS client is $client.
     *
     * @param \mod_naas\naas_client $client
     * @return string
     */
    private function proxy_using(\mod_naas\naas_client $client): string {
        $proxy = new class extends view_nugget {
            use injected_naas_client;
        };
        return $proxy::using($client);
    }
}
