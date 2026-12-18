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
 * Tests for the pages of Nuggets under a licence filter.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/routing_naas_client.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\catalogue_pages::class)]
/**
 * Tests for catalogue_pages: a page the licence filter left short is completed with the following ones.
 *
 * NaaS is never reached: the client answers from a callback and records its calls.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\catalogue_pages
 */
final class catalogue_pages_test extends \advanced_testcase {
    /**
     * Configuration requiring the commercial right for the institute 'isae'.
     *
     * @return object
     */
    private static function commercial(): object {
        return (object) [
            'naas_structure_id' => 'isae',
            'naas_license_filter' => catalogue_filters::LICENSE_COMMERCIAL,
        ];
    }

    /**
     * A Nugget whose licence for the institute 'isae' has $right.
     *
     * @param string $id
     * @param string $right
     * @return array
     */
    private static function nugget(string $id, string $right = 'co'): array {
        return [
            'nugget_id' => $id,
            'access_licences' => [
                // Another institute may use it commercially: NaaS finds the Nugget for that licence.
                ['structure_id' => 'other', 'rights' => ['co']],
                ['structure_id' => 'isae', 'rights' => [$right, 'uu']],
            ],
        ];
    }

    /**
     * A page of a NaaS search answer.
     *
     * @param int $page Page number
     * @param int $pages Pages NaaS found
     * @param array $items Nuggets of the page
     * @param array $more Other keys of the answer, replacing the default ones
     * @return string JSON
     */
    private static function page(int $page, int $pages, array $items, array $more = []): string {
        return json_encode(['payload' => $more + [
            'items' => $items,
            'aggregations' => ['producers' => ['buckets' => []]],
            'page' => $page,
            'pages' => $pages,
            'results_count' => 20,
            'entities' => new \stdClass(),
        ]]);
    }

    /**
     * A page as the search service hands it over: reduced to cards, then through the licence filter.
     *
     * @param string $json NaaS answer
     * @return string JSON
     */
    private static function filtered(string $json): string {
        return catalogue_filters::constrain_search_json(catalogue_response::search_json($json), self::commercial());
    }

    /**
     * A client answering the page asked from $pages, a list of NaaS answers.
     *
     * @param string[] $pages
     * @return routing_naas_client
     */
    private static function client(array $pages = []): routing_naas_client {
        return new routing_naas_client(function (string $protocol, string $service, $params) use ($pages): string {
            return $pages[(int) $params['page']];
        });
    }

    /**
     * Ids of the Nuggets of an answer.
     *
     * @param array $body Decoded list
     * @return string[]
     */
    private static function ids(array $body): array {
        return array_column($body['items'], 'nugget_id');
    }

    /**
     * Without a licence filter no page is thinned out: the answer is left alone.
     */
    public function test_fill_json_needs_a_licence_filter(): void {
        $json = self::page(0, 3, [self::nugget('a')]);
        $naas = self::client();

        $result = catalogue_pages::fill_json($json, ['page_size' => 9], (object) ['naas_structure_id' => 'isae'], $naas);

        $this->assertSame($json, $result);
        $this->assertSame([], $naas->calls);
    }

    /**
     * A full page, the last page and a search without a page size are left alone.
     */
    public function test_fill_json_leaves_a_page_that_needs_nothing(): void {
        $naas = self::client();
        $full = self::filtered(self::page(0, 3, [self::nugget('a'), self::nugget('b')]));
        $last = self::filtered(self::page(2, 3, [self::nugget('a'), self::nugget('b', 'nc')]));

        $this->assertSame($full, catalogue_pages::fill_json($full, ['page_size' => 2], self::commercial(), $naas));
        $this->assertSame($last, catalogue_pages::fill_json($last, ['page_size' => 2, 'page' => 2], self::commercial(), $naas));
        $this->assertSame($last, catalogue_pages::fill_json($last, [], self::commercial(), $naas));
        $this->assertSame([], $naas->calls);
    }

    /**
     * Answers without a list of items or without paging.
     *
     * @return array[]
     */
    public static function unusable_answers(): array {
        return [
            'not JSON' => ['upstream error'],
            'not an object' => ['[1, 2]'],
            'no items' => ['{"payload":{"page":0,"pages":3}}'],
            'items not a list' => ['{"payload":{"items":{"a":1},"page":0,"pages":3}}'],
            'no page' => ['{"payload":{"items":[],"pages":3}}'],
            'no pages' => ['{"payload":{"items":[],"page":0}}'],
        ];
    }

    /**
     * An answer without a list or without paging is passed through.
     *
     * @dataProvider unusable_answers
     * @param string $json
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_answers')]
    public function test_fill_json_passes_an_unusable_answer_through(string $json): void {
        $naas = self::client();

        $this->assertSame($json, catalogue_pages::fill_json($json, ['page_size' => 9], self::commercial(), $naas));
        $this->assertSame([], $naas->calls);
    }

    /**
     * A short page is completed with the following pages, until it holds a full page.
     */
    public function test_fill_json_reads_on_until_the_page_is_full(): void {
        $names = function (array $structures): array {
            return ['entities' => ['structures' => $structures, 'persons' => new \stdClass()]];
        };
        $first = self::page(0, 6, [self::nugget('a'), self::nugget('b', 'nc')], $names(['s-a' => ['name' => 'A']]));
        $naas = self::client([
            1 => self::page(1, 6, [self::nugget('c', 'nc'), self::nugget('d', 'nc')], $names(['s-c' => ['name' => 'C']])),
            2 => self::page(
                2,
                6,
                [self::nugget('e'), self::nugget('f')],
                $names(['s-e' => ['name' => 'E'], '7' => ['name' => 'F']])
            ),
        ]);
        $options = ['page_size' => 2, 'fulltext' => 'wing', 'nql' => "nugget:access_licences/*/rights = 'co'"];

        $result = json_decode(catalogue_pages::fill_json(self::filtered($first), $options, self::commercial(), $naas), true);
        $body = $result['payload'];

        // A full page after page 2: pages 3 to 5 are left for the next call.
        $this->assertSame(['a', 'e', 'f'], self::ids($body));
        $this->assertSame(2, $body['page']);
        $this->assertSame(6, $body['pages']);
        // NaaS counted 20: one Nugget was dropped on the first page, two on the second.
        $this->assertSame(17, $body['results_count']);
        $this->assertSame(
            ['s-a' => ['name' => 'A'], 's-c' => ['name' => 'C'], 's-e' => ['name' => 'E'], '7' => ['name' => 'F']],
            $body['entities']['structures']
        );
        $this->assertArrayHasKey('aggregations', $body);
        $this->assertSame(
            [$options + ['page' => 1, 'include' => 'entities'], $options + ['page' => 2, 'include' => 'entities']],
            array_column($naas->calls, 'params')
        );
    }

    /**
     * A list with too few usable Nuggets is read to its last page, in one call.
     */
    public function test_fill_json_reads_to_the_last_page(): void {
        $first = self::page(3, 6, [self::nugget('a', 'nc')], ['results_count' => 2]);
        $naas = self::client([
            4 => self::page(4, 6, [], ['results_count' => 2]),
            5 => self::page(5, 6, [self::nugget('b')], ['results_count' => 2]),
        ]);

        $result = json_decode(
            catalogue_pages::fill_json(self::filtered($first), ['page_size' => 9, 'page' => 3], self::commercial(), $naas),
            true
        );

        $this->assertSame(['b'], self::ids($result['payload']));
        $this->assertSame(5, $result['payload']['page']);
        $this->assertSame(1, $result['payload']['results_count']);
        $this->assertSame([4, 5], array_column(array_column($naas->calls, 'params'), 'page'));
    }

    /**
     * Reading stops after MAX_READS pages: the picker asks for the pages after them.
     */
    public function test_fill_json_stops_after_the_most_pages_it_may_read(): void {
        $pages = catalogue_pages::MAX_READS + 5;
        $naas = new routing_naas_client(function (string $protocol, string $service, $params) use ($pages): string {
            return self::page((int) $params['page'], $pages, [self::nugget('n-' . $params['page'], 'nc')]);
        });
        $first = self::filtered(self::page(0, $pages, [self::nugget('n-0', 'nc')]));

        $result = json_decode(catalogue_pages::fill_json($first, ['page_size' => 9], self::commercial(), $naas), true);

        $this->assertSame([], $result['payload']['items']);
        $this->assertSame(catalogue_pages::MAX_READS, $result['payload']['page']);
        $this->assertCount(catalogue_pages::MAX_READS, $naas->calls);
    }

    /**
     * A following page NaaS answers without a list ends the reading; what was read is kept.
     */
    public function test_fill_json_stops_at_a_page_without_a_list(): void {
        $first = self::filtered(self::page(0, 6, [self::nugget('a')]));
        $naas = self::client([
            1 => self::page(1, 6, [self::nugget('b')]),
            2 => '{"payload":{"error":"broken"}}',
        ]);

        $result = json_decode(catalogue_pages::fill_json($first, ['page_size' => 9], self::commercial(), $naas), true);

        $this->assertSame(['a', 'b'], self::ids($result['payload']));
        $this->assertSame(1, $result['payload']['page']);
        $this->assertCount(2, $naas->calls);

        // Nothing could be read at all: the answer is the one received.
        $broken = self::client([1 => 'upstream error']);
        $this->assertSame($first, catalogue_pages::fill_json($first, ['page_size' => 9], self::commercial(), $broken));
        $this->assertCount(1, $broken->calls);
    }

    /**
     * A NaaS error on a following page is the error of the search.
     */
    public function test_fill_json_lets_a_naas_error_through(): void {
        $first = self::filtered(self::page(0, 6, [self::nugget('a')]));
        $naas = new routing_naas_client(function (): string {
            throw routing_naas_client::naas_error('error:naas_api:unavailable');
        });

        $this->expectException(\moodle_exception::class);
        catalogue_pages::fill_json($first, ['page_size' => 9], self::commercial(), $naas);
    }

    /**
     * An answer without a payload, without a count and with untidy names is completed all the same.
     */
    public function test_fill_json_copes_with_untidy_answers(): void {
        $first = json_encode([
            'items' => [],
            'page' => 0,
            'pages' => 4,
            'entities' => ['structures' => 'none', 'persons' => ['p-1' => ['lastname' => 'One']]],
        ]);
        $naas = self::client([
            // No names at all.
            1 => json_encode(['items' => [self::nugget('a')], 'page' => 1, 'pages' => 4, 'entities' => new \stdClass()]),
            // A kind of names that is not a map, one that replaces 'none', one that is added to.
            2 => json_encode(['items' => [self::nugget('b')], 'page' => 2, 'pages' => 4, 'entities' => [
                'domains' => 'none',
                'structures' => ['s-b' => ['name' => 'B']],
                'persons' => ['p-2' => ['lastname' => 'Two']],
            ]]),
        ]);

        $result = json_decode(catalogue_pages::fill_json($first, ['page_size' => 2], self::commercial(), $naas), true);

        $this->assertSame(['a', 'b'], self::ids($result));
        $this->assertSame(2, $result['page']);
        $this->assertArrayNotHasKey('results_count', $result);
        $this->assertSame([
            'structures' => ['s-b' => ['name' => 'B']],
            'persons' => ['p-1' => ['lastname' => 'One'], 'p-2' => ['lastname' => 'Two']],
        ], $result['entities']);

        // The first answer had no names: they come from the page read.
        $bare = json_encode(['items' => [], 'page' => 1, 'pages' => 4]);
        $named = json_decode(catalogue_pages::fill_json($bare, ['page_size' => 1], self::commercial(), $naas), true);
        $this->assertSame(['s-b' => ['name' => 'B']], $named['entities']['structures']);
    }
}
