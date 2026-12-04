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
 * Unit tests for mod_naas\naas_client.
 *
 * The real HTTP layer (curl) is bypassed via a testable subclass that
 * overrides request_raw().  This lets us unit-test handle_result() logic,
 * URL construction, and all public API methods without a live NaaS endpoint.
 *
 * Tests that require actual network access belong to the external group and
 * are skipped in offline environments.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;
use mod_naas\naas_client;
use stdClass;

require_once(__DIR__ . '/fixtures/testable_naas_client.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\naas_client::class)]
/**
 * Tests for mod_naas\naas_client.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/).
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 * @covers \mod_naas\naas_client
 */
final class naas_client_test extends advanced_testcase {
    // Constructor / debug flag.

    /**
     * The constructor must store the config object.
     */
    public function test_constructor_stores_config(): void {
        $config         = new stdClass();
        $config->naas_endpoint = 'https://api.example.com';

        $client = new testable_naas_client($config);

        // Access via reflection because $config is protected.
        $ref = new \ReflectionProperty(naas_client::class, 'config');
        $ref->setAccessible(true);
        $this->assertSame($config, $ref->getValue($client));
    }

    /**
     * Debug flag defaults to false when naas_debug is absent from config.
     */
    public function test_debug_flag_defaults_false(): void {
        $client = $this->make_client();

        $ref = new \ReflectionProperty(naas_client::class, 'debug');
        $ref->setAccessible(true);
        $this->assertFalse($ref->getValue($client));
    }

    /**
     * Debug flag is set to true when naas_debug is truthy in config.
     */
    public function test_debug_flag_set_from_config(): void {
        $config             = $this->base_config();
        $config->naas_debug = true;

        $client = new testable_naas_client($config);

        $ref = new \ReflectionProperty(naas_client::class, 'debug');
        $ref->setAccessible(true);
        $this->assertTrue($ref->getValue($client));
    }

    // Handle_result (exercised via request()).

    /**
     * When the response has a payload property, request() returns the payload.
     */
    public function test_request_returns_payload_when_present(): void {
        $client            = $this->make_client();
        $client->stubjson = json_encode(['payload' => ['id' => 'nugget-xyz']]);

        $result = $client->request('GET', '/nuggets/nugget-xyz/default_version');

        $this->assertIsObject($result);
        $this->assertTrue(property_exists($result, 'id'));
        $this->assertSame('nugget-xyz', $result->id);
    }

    /**
     * When the payload is an object, request() returns the decoded stdClass.
     */
    public function test_request_returns_stdclass_payload(): void {
        $payload        = new stdClass();
        $payload->title = 'Aerodynamics 101';

        $client            = $this->make_client();
        $client->stubjson = json_encode(['payload' => $payload]);

        $result = $client->request('GET', '/test');

        $this->assertInstanceOf(stdClass::class, $result);
        $this->assertSame('Aerodynamics 101', $result->title);
    }

    /**
     * When the payload is null, request() falls through and returns the full
     * response object.
     */
    public function test_request_returns_full_response_when_payload_is_null(): void {
        $client            = $this->make_client();
        $client->stubjson = json_encode(['payload' => null]);

        // Payload is null → condition fails → handle_result returns $res.
        $result = $client->request('GET', '/test');

        $this->assertInstanceOf(stdClass::class, $result);
        $this->assertTrue(property_exists($result, 'payload'));
    }

    /**
     * When the response contains an error property (no payload), request()
     * returns the full response without throwing.
     */
    public function test_request_returns_response_on_error_property(): void {
        $client            = $this->make_client();
        $client->stubjson = json_encode(['error' => 'Something went wrong']);

        $result = $client->request('GET', '/test');

        $this->assertInstanceOf(stdClass::class, $result);
        $this->assertSame('Something went wrong', $result->error);
    }

    /**
     * When the JSON response is empty object, request() returns the decoded
     * object (neither payload nor error).
     */
    public function test_request_returns_empty_object_for_empty_json(): void {
        $client            = $this->make_client();
        $client->stubjson = '{}';

        $result = $client->request('GET', '/test');

        $this->assertInstanceOf(stdClass::class, $result);
    }

    // Request_raw routing (via captured args).

    /**
     * get_api_info() issues a GET request to the root endpoint.
     */
    public function test_get_api_info_sends_get_to_root(): void {
        $client            = $this->make_client();
        $client->stubjson = '{"payload": {"status": "ok"}}';

        $client->get_api_info();

        $this->assertSame('GET', $client->captured['protocol']);
        $this->assertSame('', $client->captured['service']);
    }

    /**
     * get_nugget_data() issues a GET request to the correct endpoint.
     */
    public function test_get_nugget_data_sends_get_to_correct_url(): void {
        $client            = $this->make_client();
        $client->stubjson = '{"payload": null}';

        $client->get_nugget_data('my-nugget-id');

        $this->assertSame('GET', $client->captured['protocol']);
        $this->assertSame('/nuggets/my-nugget-id/default_version', $client->captured['service']);
    }

    /**
     * get_nugget_lti_config() issues a GET with the structure_id param.
     */
    public function test_get_nugget_lti_config_sends_structure_id(): void {
        $config                    = $this->base_config();
        $config->naas_structure_id = 'my-structure';
        $client                    = new testable_naas_client($config);
        $client->stubjson         = '{"payload": null}';

        $client->get_nugget_lti_config('nugget-abc');

        $this->assertSame('GET', $client->captured['protocol']);
        $this->assertStringContainsString('/nuggets/nugget-abc/lti', $client->captured['service']);
        $this->assertSame('my-structure', $client->captured['params']['structure_id']);
    }

    /**
     * The Nugget id stays inside its path segment on the two Nugget routes.
     */
    public function test_nugget_routes_encode_the_id(): void {
        $client = $this->make_client();
        $client->stubjson = '{"payload": null}';

        $client->get_nugget_lti_config('a b/c?d');
        $this->assertSame('/nuggets/a%20b%2Fc%3Fd/lti', $client->captured['service']);

        $client->get_nugget_data('a b/c?d');
        $this->assertSame('/nuggets/a%20b%2Fc%3Fd/default_version', $client->captured['service']);
        $this->assertSame('a b/c?d', $client->captured['params']['nugget_id']);
    }

    /**
     * get_nugget_lti_config() uses an explicit structure_id when provided.
     */
    public function test_get_nugget_lti_config_uses_explicit_structure_id(): void {
        $client            = $this->make_client();
        $client->stubjson = '{"payload": null}';

        $client->get_nugget_lti_config('nugget-abc', 'override-structure');

        $this->assertSame('override-structure', $client->captured['params']['structure_id']);
    }

    /**
     * post_xapi_statement() issues a POST to the correct versioned endpoint.
     */
    public function test_post_xapi_statement_sends_post_to_correct_url(): void {
        $client            = $this->make_client();
        $client->stubjson = '{"payload": {"statusCode": 200, "statusMessage": "OK"}}';

        $data          = new stdClass();
        $data->user    = (object)['name' => 'Test', 'email' => 'test@example.com'];
        $data->body    = new stdClass();

        $client->post_xapi_statement('experienced', 'version-abc', $data);

        $this->assertSame('POST', $client->captured['protocol']);
        $this->assertSame('/versions/version-abc/records/experienced', $client->captured['service']);
    }

    /**
     * get_connected_user() issues a GET to /auth.
     */
    public function test_get_connected_user_calls_auth_endpoint(): void {
        $client            = $this->make_client();
        $client->stubjson = '{"payload": {"username": "admin"}}';

        $client->get_connected_user();

        $this->assertSame('GET', $client->captured['protocol']);
        $this->assertSame('/auth', $client->captured['service']);
    }

    // Error propagation.

    /**
     * When request_raw() throws (curl error), request() must propagate the
     * moodle_exception.
     */
    public function test_request_propagates_curl_exception(): void {
        $client             = $this->make_client();
        $client->stuberror = true;

        $this->expectException(\moodle_exception::class);
        $client->request('GET', '/test');
    }

    /**
     * A transport error thrown by get_nugget_data() is not swallowed.
     */
    public function test_get_nugget_data_propagates_exception(): void {
        $client             = $this->make_client();
        $client->stuberror = true;

        $this->expectException(\moodle_exception::class);
        $client->get_nugget_data('nugget-id');
    }

    // Tests for request_raw using injected curl factory.

    public function test_request_raw_executes_successfully(): void {
        $config = $this->base_config();

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('setopt');
        $mockcurl->expects($this->once())->method('get')->willReturn('{"status": "ok"}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        $response = $client->request_raw('GET', '/test');
        $this->assertEquals('{"status": "ok"}', $response);
    }

    /**
     * With naas_debug enabled, request_raw must log the URL and the connection settings, never a password.
     */
    public function test_request_raw_with_debug_logs_url_and_configuration(): void {
        $this->resetDebugging();

        $config = $this->base_config();
        $config->naas_debug = true;
        // The configuration the services pass holds the whole site configuration.
        $config->dbpass = 'database-secret';

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('setopt');
        $mockcurl->expects($this->once())->method('get')->willReturn('{}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        $client->request_raw('GET', '/instrumented');

        $debugging = $this->getDebuggingMessages();
        $this->resetDebugging();

        $this->assertCount(4, $debugging);
        $this->assertStringStartsWith('NAAS: Connecting to ', $debugging[0]->message);
        $this->assertStringContainsString('/instrumented', $debugging[0]->message);
        $this->assertStringStartsWith('NAAS: Configuration: ', $debugging[1]->message);
        $this->assertSame(
            [
                'naas_endpoint' => 'https://Naas.example.com/api',
                'naas_username' => 'testuser',
                'naas_structure_id' => 'default-structure',
                'naas_timeout' => 30,
                'naas_ssl_noverify' => false,
            ],
            json_decode(substr($debugging[1]->message, strlen('NAAS: Configuration: ')), true)
        );
        $this->assertSame('NAAS: About to make request.', $debugging[2]->message);
        $this->assertSame('NAAS: Request completed.', $debugging[3]->message);
        foreach ($debugging as $entry) {
            $this->assertSame(DEBUG_DEVELOPER, $entry->level);
            $this->assertStringNotContainsString('testpass', $entry->message);
            $this->assertStringNotContainsString('database-secret', $entry->message);
        }
    }

    public function test_request_raw_executes_post_successfully(): void {
        $config = $this->base_config();

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('setopt');
        $mockcurl->expects($this->once())->method('post')->with(
            $this->anything(),
            $this->equalTo('{"foo":"bar"}')
        )->willReturn('{"status": "posted"}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 201]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        $response = $client->request_raw('POST', '/test', ['foo' => 'bar']);
        $this->assertEquals('{"status": "posted"}', $response);
    }

    public function test_request_raw_handles_curl_error(): void {
        $config = $this->base_config();

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('get')->willReturn('');
        $mockcurl->method('get_info')->willReturn(['http_code' => 0]);
        $mockcurl->method('get_errno')->willReturn(28); // CURLE_OPERATION_TIMEDOUT.

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        $this->expectException(\moodle_exception::class);
        $client->request_raw('GET', '/test');
    }

    public function test_request_raw_handles_http_error(): void {
        $config = $this->base_config();

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('get')->willReturn('Not Found');
        $mockcurl->method('get_info')->willReturn(['http_code' => 404]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        $this->expectException(\moodle_exception::class);
        $client->request_raw('GET', '/test');
    }

    /**
     * Test SSL peer verification configuration.
     */
    public function test_request_raw_ssl_verification(): void {
        $config = $this->base_config();
        $config->naas_ssl_noverify = true;

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('setopt')->with($this->callback(function ($options) {
            return $options['CURLOPT_SSL_VERIFYPEER'] === false;
        }));
        $mockcurl->method('get')->willReturn('{}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });
        $client->request_raw('GET', '/test');
    }

    /**
     * Without naas_ssl_noverify, the client must verify the NaaS certificate.
     */
    public function test_request_raw_verifies_ssl_by_default(): void {
        $options = $this->curl_options_for($this->base_config());
        $this->assertTrue($options['CURLOPT_SSL_VERIFYPEER']);
    }

    /**
     * NAAS_API_PASSWORD in the environment replaces the password stored in the database.
     */
    public function test_request_raw_prefers_the_password_from_the_environment(): void {
        putenv('NAAS_API_PASSWORD=from-env');
        try {
            $options = $this->curl_options_for($this->base_config());
        } finally {
            putenv('NAAS_API_PASSWORD');
        }
        $this->assertSame('testuser:from-env', $options['CURLOPT_USERPWD']);
    }

    /**
     * Without NAAS_API_PASSWORD, the configured password is used.
     */
    public function test_request_raw_uses_the_configured_password_without_environment(): void {
        putenv('NAAS_API_PASSWORD');
        $options = $this->curl_options_for($this->base_config());
        $this->assertSame('testuser:testpass', $options['CURLOPT_USERPWD']);
    }

    /**
     * Test timeout configuration.
     */
    public function test_request_raw_timeout(): void {
        $config = $this->base_config();
        $config->naas_timeout = 45;

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('setopt')->with($this->callback(function ($options) {
            return $options['CURLOPT_TIMEOUT'] === 45;
        }));
        $mockcurl->method('get')->willReturn('{}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });
        $client->request_raw('GET', '/test');
    }

    /**
     * Test impersonation and host headers.
     */
    public function test_request_raw_custom_headers(): void {
        $config = $this->base_config();
        $config->naas_impersonate = 'user123';
        $config->wwwroot = 'https://Moodle.example.com';

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('setopt')->with($this->callback(function ($options) {
            $headers = $options['CURLOPT_HTTPHEADER'];
            return in_array('X-NaaS-Impersonate:user123', $headers) &&
                   in_array('X-Host:https://Moodle.example.com', $headers);
        }));
        $mockcurl->method('get')->willReturn('{}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });
        $client->request_raw('GET', '/test');
    }

    // Live catalogue: Nugget lists asked with include=entities.

    /**
     * catalogue_search() sends GET /nuggets/search with list options as repeated parameters and include=entities.
     */
    public function test_catalogue_search_sends_repeated_parameters(): void {
        $url = $this->url_requested_by(function (naas_client $client) {
            return $client->catalogue_search([
                'fulltext' => 'flight mechanics',
                'is_default_version' => 'true',
                'page_size' => 6,
                'producers' => ['isae', 'onera'],
                'language' => ['fr', 'en'],
            ]);
        }, '{"payload":{"items":[],"entities":{}}}');

        $this->assertSame(
            'https://Naas.example.com/api/nuggets/search?fulltext=flight+mechanics&is_default_version=true&page_size=6'
                . '&producers=isae&producers=onera&language=fr&language=en&include=entities',
            $url
        );
    }

    /**
     * The site NQL filter and the licence rights reach NaaS encoded once, and the widget licence option does not.
     */
    public function test_catalogue_search_sends_the_site_filters(): void {
        $options = catalogue_filters::apply(
            ['page_size' => 6, 'license' => ['cc-by']],
            (object) [
                'naas_filter' => 'type:video',
                'naas_license_filter' => catalogue_filters::LICENSE_COMMERCIAL,
            ]
        );
        $url = $this->url_requested_by(function (naas_client $client) use ($options) {
            return $client->catalogue_search($options);
        }, '{}');

        $this->assertStringContainsString('nql=%28type%3Avideo%29+AND+%28nugget%3Aaccess_licences', $url);
        $this->assertStringNotContainsString('license=', $url);
        $this->assertStringNotContainsString('%2528', $url);
    }

    /**
     * catalogue_search() returns the raw body: the web service reduces and filters it.
     */
    public function test_catalogue_search_returns_the_raw_body(): void {
        $client = $this->make_client();
        $client->stubjson = '{ "payload" : {"items": [], "entities": {}} }';

        $this->assertSame('{ "payload" : {"items": [], "entities": {}} }', $client->catalogue_search(['page' => 0]));
        $this->assertSame(
            [
                'protocol' => 'GET',
                'service' => '/nuggets/search',
                'data' => null,
                'params' => ['page' => 0, 'include' => 'entities'],
            ],
            $client->captured
        );
    }

    /**
     * A body that is not a Nugget list (proxy page, empty answer) is returned as it is: its caller decides.
     */
    public function test_catalogue_search_returns_a_body_that_is_not_a_list(): void {
        $client = $this->make_client();
        foreach (['<html>proxy</html>', '', '{"payload":"text"}', '[]'] as $body) {
            $client->stubjson = $body;
            $this->assertSame($body, $client->catalogue_search([]));
        }
    }

    /**
     * A Nugget list without entities, wrapped in a payload or not, comes from a NaaS that ignores include.
     */
    public function test_catalogue_search_without_entities_is_an_old_naas(): void {
        $client = $this->make_client();
        foreach (['{"payload":{"items":[]}}', '{"items":[]}', '{"items":[],"entities":[]}'] as $body) {
            $client->stubjson = $body;
            try {
                $client->catalogue_search([]);
                $this->fail('Expected catalogue_unavailable for ' . $body);
            } catch (\moodle_exception $e) {
                $this->assertSame('error:naas_api:catalogue_unavailable', $e->errorcode, $body);
            }
        }
    }

    /**
     * catalogue_nugget() asks GET /nuggets for the default version with include=entities.
     */
    public function test_catalogue_nugget_asks_the_default_version_with_entities(): void {
        $body = '{"payload":{"items":[{"nugget_id":"n-1"}],"page":0,"entities":{"structures":{},"domains":{"d":{"label":"D"}}}}}';
        $url = $this->url_requested_by(function (naas_client $client) {
            $this->assertSame(
                '{"payload":{"nugget":{"nugget_id":"n-1"},"entities":{"structures":{},"domains":{"d":{"label":"D"}}}}}',
                $client->catalogue_nugget('n-1')
            );
        }, $body);

        $this->assertSame('https://Naas.example.com/api/nuggets?nugget_id=n-1&is_default_version=true&include=entities', $url);
    }

    /**
     * An id with URL characters stays inside its query parameter.
     */
    public function test_catalogue_nugget_encodes_the_id(): void {
        $url = $this->url_requested_by(function (naas_client $client) {
            $client->catalogue_nugget('a b/c?d&e');
        }, '{}');
        $this->assertStringStartsWith('https://Naas.example.com/api/nuggets?nugget_id=a+b%2Fc%3Fd%26e&', $url);
    }

    /**
     * A body that is not a Nugget list is returned as it is.
     */
    public function test_catalogue_nugget_returns_a_body_that_is_not_a_list(): void {
        $client = $this->make_client();
        $client->stubjson = '<html>proxy</html>';
        $this->assertSame('<html>proxy</html>', $client->catalogue_nugget('n-1'));
    }

    /**
     * No item in the list: the Nugget has no default version (unpublished or deleted).
     */
    public function test_catalogue_nugget_without_item_is_not_found(): void {
        $client = $this->make_client();
        $client->stubjson = '{"payload":{"items":["not a Nugget"],"entities":{}}}';
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:naas_api:not_found', 'naas'));
        $client->catalogue_nugget('n-1');
    }

    /**
     * A NaaS failure on the Nugget list reaches the caller.
     */
    public function test_catalogue_nugget_propagates_exception(): void {
        $client = $this->make_client();
        $client->stuberror = true;
        $this->expectException(\moodle_exception::class);
        $client->catalogue_nugget('n-1');
    }

    /**
     * Test query parameter sanitization (stripping array indices).
     */
    public function test_request_raw_sanitizes_query_params(): void {
        $config = $this->base_config();

        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('get')->with($this->callback(function ($url) {
            // PHPUnit may XML-escape "&" as "&amp;" in failure output; normalise for assertions.
            $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // A list becomes the same parameter repeated: tags=a&tags=b.
            return strpos($url, 'tags=a') !== false && strpos($url, 'tags=b') !== false;
        }))->willReturn('{}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });
        $client->request_raw('GET', '/test', null, ['tags' => ['a', 'b']]);
    }

    /**
     * Square brackets in a value reach NaaS: only list keys become repeated parameters.
     */
    public function test_request_raw_keeps_brackets_in_values(): void {
        $url = $this->url_requested_by(function (naas_client $client) {
            return $client->request_raw('GET', '/test', null, [
                'fulltext' => 'ISO [9001] & co',
                'tags' => ['[1]', 'b c'],
                'empty' => [],
                'missing' => null,
                'on' => true,
                'off' => false,
                'range' => ['min' => 1, 'max' => '[2]'],
            ]);
        }, '{}');

        $this->assertSame(
            'https://Naas.example.com/api/test?fulltext=ISO+%5B9001%5D+%26+co&tags=%5B1%5D&tags=b+c&on=1&off=0'
                . '&range%5Bmin%5D=1&range%5Bmax%5D=%5B2%5D',
            $url
        );
    }

    /**
     * Parameters that are all left out add no query string.
     */
    public function test_request_raw_without_any_value_adds_no_query_string(): void {
        $url = $this->url_requested_by(function (naas_client $client) {
            return $client->request_raw('GET', '/test', null, ['missing' => null, 'empty' => []]);
        }, '{}');

        $this->assertSame('https://Naas.example.com/api/test', $url);
    }

    /**
     * Unsupported HTTP verbs must throw invalid_parameter_exception.
     */
    public function test_request_raw_rejects_unsupported_protocol(): void {
        $config = $this->base_config();
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('setopt');
        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        $this->expectException(\invalid_parameter_exception::class);
        $client->request_raw('DELETE', '/svc');
    }

    /**
     * HTTP 400 must map to error:naas_api:bad_request.
     */
    public function test_request_raw_http_400_maps_to_bad_request(): void {
        $config = $this->base_config();
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('setopt');
        $mockcurl->method('get')->willReturn('Bad');
        $mockcurl->method('get_info')->willReturn(['http_code' => 400]);
        $mockcurl->method('get_errno')->willReturn(0);
        $mockcurl->method('getResponse')->willReturn(['x-naas-api' => '1']);
        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        try {
            $client->request_raw('GET', '/svc');
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:bad_request', $e->errorcode);
        }
    }

    /**
     * HTTP 401 must map to error:naas_api:invalid_credentials.
     */
    public function test_request_raw_http_401_maps_to_invalid_credentials(): void {
        $config = $this->base_config();
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('setopt');
        $mockcurl->method('get')->willReturn('Unauthorized');
        $mockcurl->method('get_info')->willReturn(['http_code' => 401]);
        $mockcurl->method('get_errno')->willReturn(0);
        $mockcurl->method('getResponse')->willReturn(['x-naas-api' => '1']);
        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        try {
            $client->request_raw('GET', '/svc');
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:invalid_credentials', $e->errorcode);
        }
    }

    /**
     * HTTP 403 must map to error:naas_api:invalid_credentials.
     */
    public function test_request_raw_http_403_maps_to_invalid_credentials(): void {
        $config = $this->base_config();
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('setopt');
        $mockcurl->method('get')->willReturn('Forbidden');
        $mockcurl->method('get_info')->willReturn(['http_code' => 403]);
        $mockcurl->method('get_errno')->willReturn(0);
        $mockcurl->method('getResponse')->willReturn(['x-naas-api' => '1']);
        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        try {
            $client->request_raw('GET', '/svc');
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:invalid_credentials', $e->errorcode);
        }
    }

    /**
     * HTTP codes outside the explicit switch must map to error:naas_api:unknown.
     */
    public function test_request_raw_http_502_maps_to_unknown(): void {
        $config = $this->base_config();
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('setopt');
        $mockcurl->method('get')->willReturn('Bad Gateway');
        $mockcurl->method('get_info')->willReturn(['http_code' => 502]);
        $mockcurl->method('get_errno')->willReturn(0);
        $mockcurl->method('getResponse')->willReturn(['x-naas-api' => '1']);
        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });

        try {
            $client->request_raw('GET', '/svc');
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:unknown', $e->errorcode);
        }
    }

    /**
     * With naas_debug enabled, a curl transport error must log at DEBUG_DEVELOPER before throwing.
     */
    public function test_request_raw_curl_error_with_debug_logs_naas_error(): void {
        $this->resetDebugging();

        $config = $this->base_config();
        $config->naas_debug = true;

        $stubtransport = new class {
            /** @var string */
            public $error = 'connection reset';

            /**
             * Ignore curl option assignment.
             *
             * @param array $options
             */
            public function setopt($options): void {
            }

            /**
             * Return an empty transport body.
             *
             * @param string $url
             */
            public function get($url) {
                return '';
            }

            /**
             * Return the stubbed curl info.
             */
            public function get_info() {
                return ['http_code' => 0];
            }

            /**
             * Return the stubbed curl error number.
             */
            public function get_errno() {
                return 56;
            }
        };

        $client = new naas_client($config, static function () use ($stubtransport) {
            return $stubtransport;
        });

        try {
            $client->request_raw('GET', '/svc');
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:proxy_naas_api:curl', $e->errorcode);
        }

        $debugging = $this->getDebuggingMessages();
        $this->resetDebugging();
        $this->assertNotEmpty($debugging);
        $last = end($debugging);
        $this->assertStringStartsWith('NAAS ERROR: Curl error: connection reset (Code: 56)', $last->message);
        $this->assertSame(DEBUG_DEVELOPER, $last->level);
    }

    /**
     * Invalid JSON response yields null decoded value and handle_result null branch.
     */
    public function test_request_invalid_json_body_returns_null(): void {
        $client = $this->make_client();
        $client->stubjson = 'not-valid-json-{';

        $this->assertNull($client->request('GET', '/svc'));
    }

    /**
     * With debug enabled, null JSON still flows through handle_result else-branch.
     */
    public function test_request_invalid_json_with_debug(): void {
        $this->resetDebugging();

        $config = $this->base_config();
        $config->naas_debug = true;
        $client = new testable_naas_client($config);
        $client->stubjson = 'not-valid-json-{';

        $this->assertNull($client->request('GET', '/svc'));

        $this->assertDebuggingCalled(
            get_string('error:naas_server_unexpected', 'naas'),
            DEBUG_NORMAL
        );
    }

    /**
     * Error payload with debug enabled exercises handle_result error branch logging.
     */
    public function test_request_error_payload_with_debug(): void {
        $config = $this->base_config();
        $config->naas_debug = true;
        $client = new testable_naas_client($config);
        $client->stubjson = json_encode(['error' => 'server-side']);

        $result = $client->request('GET', '/svc');
        $this->assertIsObject($result);
        $this->assertSame('server-side', $result->error);

        // Handle_result() logs twice in the error branch (NORMAL + DEVELOPER).
        $this->assertDebuggingCalledCount(2, [
            get_string('error:naas_server', 'naas'),
            json_encode('server-side', JSON_PRETTY_PRINT),
        ], [DEBUG_NORMAL, DEBUG_DEVELOPER]);
    }

    /**
     * Successful payload with naas_debug must log the payload at DEBUG_DEVELOPER.
     */
    public function test_request_payload_with_debug_logs_pretty_payload(): void {
        $this->resetDebugging();

        $config = $this->base_config();
        $config->naas_debug = true;
        $client = new testable_naas_client($config);
        $client->stubjson = json_encode(['payload' => ['k' => 'v']]);

        $result = $client->request('GET', '/svc');
        $this->assertIsObject($result);
        $this->assertSame('v', $result->k);

        $res = json_decode($client->stubjson);
        $expected = 'Payload: ' . json_encode($res->payload, JSON_PRETTY_PRINT);
        $this->assertDebuggingCalled($expected, DEBUG_DEVELOPER);
    }

    /**
     * Response without usable payload and without error key must log naas_server_unexpected at DEBUG_NORMAL.
     */
    public function test_request_unexpected_shape_with_debug_logs_unexpected(): void {
        $this->resetDebugging();

        $config = $this->base_config();
        $config->naas_debug = true;
        $client = new testable_naas_client($config);
        $client->stubjson = json_encode(['status' => 'orphan']);

        $result = $client->request('GET', '/svc');
        $this->assertIsObject($result);
        $this->assertSame('orphan', $result->status);

        $this->assertDebuggingCalled(
            get_string('error:naas_server_unexpected', 'naas'),
            DEBUG_NORMAL
        );
    }

    // Helpers.

    /**
     * Build a testable client with minimal config.
     *
     * @return testable_naas_client
     */
    private function make_client(): testable_naas_client {
        return new testable_naas_client($this->base_config());
    }

    /**
     * Run $call on a client whose curl answers $body, and return the URL requested.
     *
     * @param callable $call fn(naas_client $client)
     * @param string $body
     * @return string
     */
    private function url_requested_by(callable $call, string $body): string {
        $requested = [];
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->expects($this->once())->method('get')->willReturnCallback(function ($url) use (&$requested, $body) {
            $requested[] = $url;
            return $body;
        });
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);
        $call(new naas_client($this->base_config(), function () use ($mockcurl) {
            return $mockcurl;
        }));
        return $requested[0];
    }

    /**
     * Run one request through a mocked curl and return the options it received.
     *
     * @param stdClass $config
     * @return array
     */
    private function curl_options_for(stdClass $config): array {
        $captured = [];
        $mockcurl = $this->createMock(\curl::class);
        $mockcurl->method('setopt')->willReturnCallback(function ($options) use (&$captured) {
            $captured = $options;
        });
        $mockcurl->method('get')->willReturn('{}');
        $mockcurl->method('get_info')->willReturn(['http_code' => 200]);
        $mockcurl->method('get_errno')->willReturn(0);

        $client = new naas_client($config, function () use ($mockcurl) {
            return $mockcurl;
        });
        $client->request_raw('GET', '/test');
        return $captured;
    }

    /**
     * Minimal config object needed to construct naas_client.
     *
     * @return stdClass
     */
    private function base_config(): stdClass {
        $config                   = new stdClass();
        $config->naas_endpoint    = 'https://Naas.example.com/api';
        $config->naas_username    = 'testuser';
        $config->naas_password    = 'testpass';
        $config->naas_structure_id = 'default-structure';
        return $config;
    }
}
