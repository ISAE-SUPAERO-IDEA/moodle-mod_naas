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
 * Tests for mod_naas\external\naas_external_base.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/naas_external_base_test_proxy.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\naas_external_base::class)]
/**
 * Tests for the helpers shared by the NaaS web services: no HTTP request is sent.
 *
 * The protected helpers are called through naas_external_base_test_proxy.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\external\naas_external_base
 */
final class naas_external_base_test extends \advanced_testcase {
    // Nugget with its names (naas_client::catalogue_nugget()).

    /**
     * The Nugget comes out of the payload wrapper with the labels added to it.
     */
    public function test_nugget_with_entities_unwraps_the_payload(): void {
        $labels = [
            'structures' => ['isae' => ['name' => 'ISAE-SUPAERO', 'acronym' => 'ISAE']],
            'persons' => ['enc-1' => ['firstname' => 'Ada', 'lastname' => 'Lovelace']],
            'domains' => ['aero' => ['label' => 'Aéronautique']],
        ];
        $json = json_encode([
            'payload' => ['nugget' => ['nugget_id' => 'n-1', 'url' => 'https://x/y'], 'entities' => $labels],
        ]);

        $out = naas_external_base::nugget_with_entities($json);

        $this->assertSame(['nugget_id' => 'n-1', 'url' => 'https://x/y', 'entities' => $labels], json_decode($out, true));
        $this->assertStringContainsString('"https://x/y"', $out);
        $this->assertStringContainsString('Aéronautique', $out);
    }

    /**
     * A body without the payload wrapper is read the same way; missing labels become an empty list.
     */
    public function test_nugget_with_entities_reads_an_unwrapped_body(): void {
        $out = naas_external_base::nugget_with_entities('{"nugget":{"nugget_id":"n-2"},"entities":"none"}');
        $this->assertSame(['nugget_id' => 'n-2', 'entities' => []], json_decode($out, true));

        $out = naas_external_base::nugget_with_entities('{"payload":{"nugget":{"nugget_id":"n-3"}}}');
        $this->assertSame(['nugget_id' => 'n-3', 'entities' => []], json_decode($out, true));
    }

    /**
     * Without a Nugget the body is only sanitised, so the caller sees NaaS's own answer.
     */
    public function test_nugget_with_entities_passes_a_body_without_nugget_through(): void {
        $this->assertSame('{"error":"gone"}', naas_external_base::nugget_with_entities(' {"error" : "gone"} '));
        $nonugget = '{"payload":{"nugget":null}}';
        $this->assertSame($nonugget, naas_external_base::nugget_with_entities($nonugget));
        $this->assertSame('not-json', naas_external_base::nugget_with_entities('not-json'));
        $this->assertSame('"text"', naas_external_base::nugget_with_entities('"text"'));
    }

    /**
     * The account fields of the Nugget never reach the browser: authors appear by name only.
     */
    public function test_nugget_with_entities_drops_the_account_fields(): void {
        $json = json_encode(['payload' => [
            'nugget' => [
                'nugget_id' => 'n-4',
                'owner' => 'owner@example.org',
                'last_contributor' => 'contributor@example.org',
                'authors' => ['enc-1'],
                'access_licences' => [
                    ['structure_id' => 'isae', 'rights' => ['co'], 'creator' => 'creator@example.org'],
                    ['structure_id' => 'onera', 'rights' => ['nc']],
                    'not-a-licence',
                ],
            ],
            'entities' => [],
        ]]);

        $out = naas_external_base::nugget_with_entities($json);

        $this->assertSame([
            'nugget_id' => 'n-4',
            'authors' => ['enc-1'],
            'access_licences' => [
                ['structure_id' => 'isae', 'rights' => ['co']],
                ['structure_id' => 'onera', 'rights' => ['nc']],
                'not-a-licence',
            ],
            'entities' => [],
        ], json_decode($out, true));
        $this->assertStringNotContainsString('@example.org', $out);

        $out = naas_external_base::nugget_with_entities('{"nugget":{"nugget_id":"n-5","access_licences":"none"}}');
        $this->assertSame(['nugget_id' => 'n-5', 'access_licences' => 'none', 'entities' => []], json_decode($out, true));
    }

    // Session lock.

    /**
     * Releasing the session before a NaaS call leaves no session open, and may be done twice.
     */
    public function test_release_session_closes_the_session(): void {
        naas_external_base_test_proxy::invoke_release_session();
        naas_external_base_test_proxy::invoke_release_session();
        $this->assertNotSame(PHP_SESSION_ACTIVE, session_status());
    }

    // JSON sanitiser.

    /**
     * sanitise_json_response must return the original string when it is not valid JSON.
     */
    public function test_sanitise_json_response_returns_original_when_invalid(): void {
        $raw = "not-json-{";
        $this->assertSame($raw, naas_external_base::sanitise_json_response($raw));
    }

    /**
     * sanitise_json_response must re-encode valid JSON (normalised representation).
     */
    public function test_sanitise_json_response_returns_a_compact_canonical_encoding(): void {
        $raw = " {\n  \"b\" : 2,\n  \"a\" : \"x\\/y\",\n  \"c\" : \"\\u00e9t\\u00e9\"\n} ";
        $this->assertSame('{"b":2,"a":"x/y","c":"été"}', naas_external_base::sanitise_json_response($raw));
    }

    /**
     * sanitise_json_response keeps every field of valid JSON.
     */
    public function test_sanitise_json_response_reencodes_valid_json(): void {
        $out = naas_external_base::sanitise_json_response('{"b":2,"a":1}');
        $this->assertEquals(['b' => 2, 'a' => 1], json_decode($out, true));
    }

    // Identifier check.

    /**
     * Slugs and UUIDs pass the identifier check.
     */
    public function test_validate_id_param_accepts_slug(): void {
        // The validator returns nothing and throws on refusal: getting past it is the check.
        $this->expectNotToPerformAssertions();
        naas_external_base_test_proxy::invoke_validate_id_param('valid_slug-01', 'testParam');
        naas_external_base_test_proxy::invoke_validate_id_param('3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f', 'testParam');
    }

    /**
     * A value with a path separator fails the identifier check.
     */
    public function test_validate_id_param_rejects_invalid(): void {
        $this->expectException(\invalid_parameter_exception::class);
        naas_external_base_test_proxy::invoke_validate_id_param('bad/id', 'testParam');
    }

    // Client factory.

    /**
     * make_naas_client must build naas_client from merged plugin + global config (no HTTP).
     */
    public function test_make_naas_client_returns_naas_client(): void {
        $config = naas_external_base_test_proxy::invoke_naas_config();
        $client = naas_external_base_test_proxy::invoke_make_naas_client($config);
        $this->assertInstanceOf(\mod_naas\naas_client::class, $client);
    }

    /**
     * The configuration given to the client holds the plugin settings and the site configuration.
     */
    public function test_naas_config_merges_plugin_settings_into_site_config(): void {
        global $CFG;
        $this->resetAfterTest(true);
        set_config('naas_endpoint', 'https://api.naas.example/api', 'naas');

        $config = naas_external_base_test_proxy::invoke_naas_config();

        $this->assertSame('https://api.naas.example/api', $config->naas_endpoint);
        $this->assertSame($CFG->wwwroot, $config->wwwroot);
    }
}
