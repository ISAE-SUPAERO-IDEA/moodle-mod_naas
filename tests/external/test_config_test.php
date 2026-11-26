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
 * Tests for the mod_naas_test_config web service.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/naas_client_stubs.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\test_config::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\naas_external_base::class)]
/**
 * Tests for the connection test of the plugin settings.
 *
 * NaaS is never reached: the NaaS client is injected through proxy_using().
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\external\test_config
 * @covers \mod_naas\external\naas_external_base
 */
final class test_config_test extends \advanced_testcase {
    use naas_client_stubs;

    /** A NaaS search answer with one Nugget and one producer bucket. */
    private const SEARCH = '{"payload":{"items":[{"nugget_id":"n-1","name":"First","modification_date":"2026-05-01"}],'
        . '"aggregations":{"producers":{"buckets":[{"key":"isae","docCount":1}]}},"results_count":1}}';

    /**
     * Only an administrator may test the configuration.
     */
    public function test_test_config_requires_admin(): void {
        $this->resetAfterTest(true);
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        test_config::execute();
    }

    /**
     * test_config surfaces the transport failure of an unreachable NaaS endpoint.
     */
    public function test_test_config_executes(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $proxy = $this->proxy_using($this->failing_client());
        $this->expectException(\moodle_exception::class);
        $proxy::execute();
    }

    /** The search of a NaaS older than the catalogue routes, probed after an empty 500. */
    private const OLD_SEARCH = '/nuggets/search?is_default_version=1&page_size=2';

    /**
     * Test connection runs the catalogue search the plugin uses, returns the compacted answer and sends no other request.
     */
    public function test_test_config_returns_the_answer_and_nothing_else(): void {
        $this->resetAfterTest(true);
        set_config('naas_endpoint', 'https://api.naas.example/api', 'naas');
        $this->setAdminUser();
        $naas = $this->routing_client(function (): string {
            return str_replace('{"items"', '{ "items"', self::SEARCH);
        });

        $result = $this->proxy_using($naas)::execute();

        $this->assertSame(self::SEARCH, $result);
        $this->assertSame(['/catalogue/search'], $naas->services());
        $this->assertSame(['is_default_version' => 'true', 'page_size' => 1], $naas->calls[0]['params']);
    }

    /**
     * The site filters go with the test search, so a malformed NQL filter fails the test.
     */
    public function test_test_config_sends_the_site_filters(): void {
        $this->resetAfterTest(true);
        set_config('naas_filter', 'type:video', 'naas');
        $this->setAdminUser();
        $naas = $this->routing_client(function (string $service, array $params): string {
            if ($params['nql'] === 'type:(') {
                throw new \moodle_exception('error:naas_api:bad_request', 'naas');
            }
            return self::SEARCH;
        });

        $this->proxy_using($naas)::execute();
        $this->assertSame('type:video', $naas->calls[0]['params']['nql']);

        set_config('naas_filter', 'type:(', 'naas');
        try {
            $this->proxy_using($naas)::execute();
            $this->fail('A malformed NQL filter must fail the test');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:bad_request', $e->errorcode);
        }
        $this->assertSame(['/catalogue/search', '/catalogue/search'], $naas->services());
    }

    /**
     * A current NaaS without the catalogue routes answers 404: the test says NaaS must be updated.
     */
    public function test_test_config_reports_a_missing_catalogue_route(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $naas = $this->routing_client(function (): string {
            throw new \moodle_exception('error:naas_api:not_found', 'naas', '', null, '{"code":404}');
        });

        try {
            $this->proxy_using($naas)::execute();
            $this->fail('A NaaS without the catalogue must fail the test');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:catalogue_unavailable', $e->errorcode);
            $this->assertSame('{"code":404}', $e->debuginfo);
        }
        $this->assertSame(['/catalogue/search'], $naas->services());
    }

    /**
     * A NaaS older than July 2026 answers an empty 500; when its old search works, only the routes are missing.
     */
    public function test_test_config_reports_an_old_naas(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $naas = $this->routing_client(function (string $service): string {
            if ($service === '/catalogue/search') {
                throw new \moodle_exception('error:naas_api:unknown', 'naas', '', null, '{"code":500,"error":""}');
            }
            return self::SEARCH;
        });

        try {
            $this->proxy_using($naas)::execute();
            $this->fail('An old NaaS must fail the test');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:catalogue_unavailable', $e->errorcode);
            $this->assertSame('{"code":500,"error":""}', $e->debuginfo);
        }
        $this->assertSame(['/catalogue/search', self::OLD_SEARCH], $naas->services());
    }

    /**
     * After an empty 500, an old search that fails too or does not list Nuggets leaves the first error.
     */
    public function test_test_config_keeps_the_first_error_when_the_old_search_fails(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $oldanswers = [
            'failing' => function (): string {
                throw new \moodle_exception('error:naas_api:invalid_credentials', 'naas');
            },
            'not a list' => function (): string {
                return '<html></html>';
            },
        ];
        foreach ($oldanswers as $label => $oldanswer) {
            $naas = $this->routing_client(function (string $service) use ($oldanswer): string {
                if ($service === '/catalogue/search') {
                    throw new \moodle_exception('error:naas_api:unknown', 'naas');
                }
                return $oldanswer();
            });
            try {
                $this->proxy_using($naas)::execute();
                $this->fail("Expected the first error: $label");
            } catch (\moodle_exception $e) {
                $this->assertSame('error:naas_api:unknown', $e->errorcode, $label);
            }
            $this->assertSame(['/catalogue/search', self::OLD_SEARCH], $naas->services(), $label);
        }
    }

    /**
     * Any other failure is reported without probing the old search.
     */
    public function test_test_config_reports_other_errors_without_the_old_search(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $naas = $this->routing_client(function (): string {
            throw new \moodle_exception('error:naas_api:invalid_credentials', 'naas');
        });

        try {
            $this->proxy_using($naas)::execute();
            $this->fail('Wrong credentials must fail the test');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:invalid_credentials', $e->errorcode);
        }
        $this->assertSame(['/catalogue/search'], $naas->services());
    }

    /**
     * Test connection only reads: it no longer fills any cache.
     */
    public function test_test_config_is_a_read_service(): void {
        global $CFG;
        $functions = [];
        require($CFG->dirroot . '/mod/naas/db/services.php');
        $this->assertSame('read', $functions['mod_naas_test_config']['type']);
    }

    /**
     * A 200 answer that is not a Nugget list (wrong URL behind a proxy, HTML page, other JSON) fails the test.
     */
    public function test_test_config_refuses_an_answer_that_is_not_a_nugget_list(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $answers = [
            '' => 'empty body',
            '<html><body>Welcome</body></html>' => 'HTML page',
            '{"payload":{"status":"ok"}}' => 'JSON without items',
            '{"items":"none"}' => 'items not a list',
        ];
        foreach ($answers as $body => $label) {
            $naas = $this->routing_client(function () use ($body): string {
                return $body;
            });
            try {
                $this->proxy_using($naas)::execute();
                $this->fail("Expected a failure for: $label");
            } catch (\moodle_exception $e) {
                $this->assertSame('error:naas_api:not_a_nugget_list', $e->errorcode, $label);
            }
        }
    }

    /**
     * A Nugget list at the top level (no payload wrapper) is accepted too.
     */
    public function test_test_config_accepts_a_top_level_item_list(): void {
        $this->resetAfterTest(true);
        set_config('naas_endpoint', 'https://api.naas.example/api', 'naas');
        $this->setAdminUser();
        $naas = $this->routing_client(function (): string {
            return '{"items":[],"results_count":0}';
        });

        $this->assertSame('{"items":[],"results_count":0}', $this->proxy_using($naas)::execute());
    }

    /**
     * test_config subclass that uses the given stub client instead of calling NaaS.
     *
     * @param \mod_naas\naas_client $client
     * @return string Class name to call execute() on
     */
    private function proxy_using(\mod_naas\naas_client $client): string {
        $proxy = new class extends test_config {
            use injected_naas_client;
        };
        return $proxy::using($client);
    }
}
