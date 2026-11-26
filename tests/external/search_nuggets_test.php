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
 * Tests for the mod_naas_search_nuggets web service.
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/naas_client_stubs.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\search_nuggets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\external\naas_external_base::class)]
/**
 * Tests for search_nuggets: access control, the search sent and its answer.
 *
 * NaaS is never reached: the NaaS client is injected through proxy_using().
 *
 * @package    mod_naas
 * @copyright  2019 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\external\search_nuggets
 * @covers \mod_naas\external\naas_external_base
 */
final class search_nuggets_test extends \advanced_testcase {
    use naas_client_stubs;

    /** A NaaS search answer with one Nugget and one producer bucket. */
    private const SEARCH = '{"payload":{"items":[{"nugget_id":"n-1","name":"First","modification_date":"2026-05-01"}],'
        . '"aggregations":{"producers":{"buckets":[{"key":"isae","docCount":1}]}},"results_count":1}}';

    // Access control.

    /**
     * search_nuggets called by an unauthenticated user must throw.
     */
    public function test_search_nuggets_requires_login(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $this->setUser(null);

        $this->expectException(\Exception::class);
        search_nuggets::execute($course->id, []);
    }

    /**
     * search_nuggets called by a plain student (no addinstance cap) must throw.
     */
    public function test_search_nuggets_requires_capability(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $this->expectException(\required_capability_exception::class);
        search_nuggets::execute($course->id, ['fulltext' => 'foo']);
    }

    /**
     * A teacher reaches NaaS, whose failure is reported.
     */
    public function test_search_nuggets_executes(): void {
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);
        $proxy = $this->proxy_using($this->failing_client());

        $this->expectException(\moodle_exception::class);
        $proxy::execute($course->id, ['fulltext' => 'foo']);
    }

    /**
     * search_nuggets called by a plain student (no addinstance cap) must throw.
     */
    public function test_search_nuggets_requires_addinstance_capability(): void {
        $this->resetAfterTest(true);

        $course  = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\Exception::class);
        search_nuggets::execute($course->id, []);
    }

    // Query shaping.

    /**
     * With no page_size in options, the proxy must default to 6 before calling the client.
     */
    public function test_search_nuggets_applies_default_page_size(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);
        $client = $this->failing_client();
        $proxy = $this->proxy_using($client);

        try {
            $proxy::execute($course->id, ['fulltext' => 'nugget']);
            $this->fail('Expected the stubbed transport failure');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:proxy_naas_api:curl', $e->errorcode);
        }
        $this->assertSame('/catalogue/search', $client->captured['service']);
        $this->assertSame(6, $client->captured['params']['page_size']);
    }

    /**
     * The page size sent to NaaS: 6 when missing or below 1 (NaaS answers 0 with the whole catalogue), at most 50.
     *
     * @return array
     */
    public static function page_size_provider(): array {
        return [
            'missing' => [[], 6],
            'zero' => [['page_size' => 0], 6],
            'negative' => [['page_size' => -3], 6],
            'widget' => [['page_size' => 9], 9],
            'maximum' => [['page_size' => 50], 50],
            'too large' => [['page_size' => 5000], 50],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('page_size_provider')]
    /**
     * The page size is kept between 1 and 50.
     *
     * @dataProvider page_size_provider
     * @param array $options
     * @param int $expected
     */
    public function test_search_nuggets_bounds_the_page_size(array $options, int $expected): void {
        $course = $this->log_in_as_teacher();
        $naas = $this->routing_client(function (): string {
            return self::SEARCH;
        });

        $this->proxy_using($naas)::execute($course->id, $options);

        $this->assertSame($expected, $naas->calls[0]['params']['page_size']);
    }

    /**
     * When naas_filter is configured, search must add an encoded nql parameter.
     */
    public function test_search_nuggets_adds_nql_when_filter_configured(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);
        set_config('naas_filter', 'type:video', 'naas');
        $client = $this->failing_client();
        $proxy = $this->proxy_using($client);

        try {
            $proxy::execute($course->id, []);
            $this->fail('Expected the stubbed transport failure');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:proxy_naas_api:curl', $e->errorcode);
        }
        $this->assertSame('type:video', $client->captured['params']['nql']);
    }

    // One live search per screen (GET /catalogue/search).

    /**
     * The options and the default version flag are sent in one call; NaaS chooses the facets.
     */
    public function test_search_nuggets_sends_the_options_in_one_call(): void {
        $course = $this->log_in_as_teacher();
        $naas = $this->routing_client(function (): string {
            return self::SEARCH;
        });
        $proxy = $this->proxy_using($naas);

        $proxy::execute($course->id, ['fulltext' => 'wing', 'page_size' => 12, 'producers' => ['isae', 'onera']]);

        $this->assertSame(['/catalogue/search'], $naas->services());
        $params = $naas->calls[0]['params'];
        $this->assertSame('wing', $params['fulltext']);
        $this->assertSame(12, $params['page_size']);
        $this->assertSame(['isae', 'onera'], $params['producers']);
        $this->assertSame('true', $params['is_default_version']);
        $this->assertArrayNotHasKey('aggregation', $params);
    }

    /**
     * Every search reaches NaaS and its answer, labels included, is returned compacted.
     */
    public function test_search_nuggets_returns_each_live_answer(): void {
        $course = $this->log_in_as_teacher();
        $body = '{"payload":{"items":[{"nugget_id":"n-1"}],"results_count":1,'
            . '"entities":{"structures":{"isae":{"name":"ISAE-SUPAERO","acronym":"ISAE"}},"persons":{},"domains":{}}}}';
        $naas = $this->routing_client(function () use ($body): string {
            return str_replace('{"nugget_id"', '{ "nugget_id"', $body);
        });
        $proxy = $this->proxy_using($naas);

        $this->assertSame($body, $proxy::execute($course->id, []));
        $this->assertSame($body, $proxy::execute($course->id, []));
        $this->assertCount(2, $naas->calls);
    }

    /**
     * The licence post-filter still drops the Nuggets this institute may not use, and keeps the labels.
     */
    public function test_search_nuggets_applies_the_licence_post_filter(): void {
        $course = $this->log_in_as_teacher();
        set_config('naas_structure_id', 'inst-1', 'naas');
        set_config('naas_license_filter', \mod_naas\catalogue_filters::LICENSE_COMMERCIAL, 'naas');
        $naas = $this->routing_client(function (): string {
            return json_encode(['payload' => [
                'items' => [
                    ['nugget_id' => 'ok', 'access_licences' => [['structure_id' => 'inst-1', 'rights' => ['co', 'uu']]]],
                    ['nugget_id' => 'nc', 'access_licences' => [['structure_id' => 'inst-1', 'rights' => ['nc']]]],
                ],
                'results_count' => 2,
                'entities' => ['domains' => ['aero' => ['label' => 'Aéronautique']]],
            ]]);
        });

        $result = json_decode($this->proxy_using($naas)::execute($course->id, ['license' => ['cc-by']]), true);

        $this->assertSame(['ok'], array_column($result['payload']['items'], 'nugget_id'));
        $this->assertSame(1, $result['payload']['results_count']);
        $this->assertSame('Aéronautique', $result['payload']['entities']['domains']['aero']['label']);
        $this->assertSame("nugget:access_licences/*/rights = 'co'", $naas->calls[0]['params']['nql']);
        $this->assertArrayNotHasKey('license', $naas->calls[0]['params']);
    }

    /**
     * A search answer that cannot be decoded is passed through.
     */
    public function test_search_nuggets_passes_an_unusable_answer_through(): void {
        $course = $this->log_in_as_teacher();
        $naas = $this->routing_client(function (): string {
            return 'upstream error';
        });
        $proxy = $this->proxy_using($naas);

        $this->assertSame('upstream error', $proxy::execute($course->id, []));
        $this->assertCount(1, $naas->calls);
    }

    /**
     * The removed `mode` parameter is no longer accepted.
     */
    public function test_search_nuggets_has_no_mode_parameter(): void {
        $this->assertSame(['courseId', 'searchOptions'], array_keys(search_nuggets::execute_parameters()->keys));
    }

    /**
     * Log in as an editing teacher of a fresh course.
     *
     * @return \stdClass The course.
     */
    private function log_in_as_teacher(): \stdClass {
        $this->resetAfterTest(true);
        set_config('naas_endpoint', 'https://api.naas.example/api', 'naas');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);
        return $course;
    }

    /**
     * Name of a search_nuggets subclass whose NaaS client is $client.
     *
     * @param \mod_naas\naas_client $client
     * @return string
     */
    private function proxy_using(\mod_naas\naas_client $client): string {
        $proxy = new class extends search_nuggets {
            use injected_naas_client;
        };
        return $proxy::using($client);
    }
}
