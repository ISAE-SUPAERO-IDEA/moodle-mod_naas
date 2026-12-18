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
 * Tests for the catalogue landing under a licence filter.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/routing_naas_client.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\catalogue_landing::class)]
/**
 * Tests for catalogue_landing: which search is the landing, and the producers and total it keeps.
 *
 * NaaS is never reached: the client answers from a callback and records its calls.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\catalogue_landing
 */
final class catalogue_landing_test extends \advanced_testcase {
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
     * A Nugget managed by $producers whose licence for the institute 'isae' has $right.
     *
     * @param string $id
     * @param mixed $producers
     * @param string $right
     * @return array
     */
    private static function nugget(string $id, $producers, string $right = 'co'): array {
        return [
            'nugget_id' => $id,
            'managing_structures' => $producers,
            'access_licences' => [
                // Another institute may use it commercially: NaaS finds the Nugget for that licence.
                ['structure_id' => 'other', 'rights' => ['co']],
                ['structure_id' => 'isae', 'rights' => [$right, 'uu']],
            ],
        ];
    }

    /**
     * A NaaS search answer.
     *
     * @param array $items Nuggets of the page
     * @param array $producers Producer buckets: count by producer id
     * @param array $more Other keys of the answer (pages, results_count…)
     * @return string JSON
     */
    private static function answer(array $items, array $producers = [], array $more = []): string {
        $buckets = [];
        foreach ($producers as $key => $count) {
            $buckets[] = ['key' => $key, 'docCount' => $count];
        }
        return json_encode(['payload' => $more + [
            'items' => $items,
            'aggregations' => ['producers' => ['id' => 'producers', 'buckets' => $buckets], 'language' => ['buckets' => []]],
            'page' => 0,
            'pages' => 1,
            'results_count' => count($items),
            'entities' => ['structures' => new \stdClass(), 'persons' => new \stdClass()],
        ]]);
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
     * Producer buckets of an answer: count by producer id.
     *
     * @param string $json
     * @return array
     */
    private static function producers(string $json): array {
        $buckets = json_decode($json, true)['payload']['aggregations']['producers']['buckets'];
        return array_column($buckets, 'docCount', 'key');
    }

    /**
     * Search options and whether they are the landing search.
     *
     * @return array[]
     */
    public static function landing_search_provider(): array {
        return [
            'no option' => [[], true],
            'the widget landing' => [['page_size' => 9, 'fulltext' => '', 'is_default_version' => 'true'], true],
            'first page' => [['page' => 0], true],
            'blank text' => [['fulltext' => '  '], true],
            'site NQL' => [['nql' => "nugget:language = 'fr'"], true],
            'empty facets' => [['producers' => [], 'type' => []], true],
            'next page' => [['page' => 1], false],
            'text' => [['fulltext' => 'wing'], false],
            'domains' => [['related_domains' => ['07']], false],
            'structure' => [['structure' => 'isae'], false],
            'language' => [['language' => ['fr']], false],
            'level' => [['level' => ['advanced']], false],
            'tags' => [['tags' => ['uav']], false],
            'producers' => [['producers' => ['isae']], false],
            'authors' => [['authors' => ['a-1']], false],
            'type' => [['type' => ['lesson']], false],
        ];
    }

    /**
     * The landing search is the first page with no text and no facet.
     *
     * @dataProvider landing_search_provider
     * @param array $options
     * @param bool $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('landing_search_provider')]
    public function test_is_landing_search(array $options, bool $expected): void {
        $this->assertSame($expected, catalogue_landing::is_landing_search($options));
    }

    /**
     * Without a licence filter the answer is not touched and NaaS is not asked again.
     */
    public function test_constrain_json_needs_a_licence_filter(): void {
        $json = self::answer([self::nugget('n-1', ['isae'], 'nc')], ['isae' => 1], ['pages' => 4]);
        $naas = self::client();

        $this->assertSame($json, catalogue_landing::constrain_json($json, [], (object) ['naas_structure_id' => 'isae'], $naas));
        $this->assertSame([], $naas->calls);
    }

    /**
     * A search that is not the landing keeps NaaS's producers: the widget does not show them.
     */
    public function test_constrain_json_only_changes_the_landing_search(): void {
        $json = self::answer([], ['isae' => 1], ['pages' => 4]);
        $naas = self::client();

        $this->assertSame($json, catalogue_landing::constrain_json($json, ['fulltext' => 'wing'], self::commercial(), $naas));
        $this->assertSame($json, catalogue_landing::constrain_json($json, ['page' => 2], self::commercial(), $naas));
        $this->assertSame([], $naas->calls);
    }

    /**
     * Answers without a Nugget list.
     *
     * @return array[]
     */
    public static function unusable_answer_provider(): array {
        return [
            'not JSON' => ['upstream error'],
            'a JSON string' => ['"error"'],
            'a list' => ['[1,2]'],
            'no items' => ['{"payload":{"results_count":3}}'],
            'items not a list' => ['{"items":"none"}'],
        ];
    }

    /**
     * An answer without a Nugget list is passed through.
     *
     * @dataProvider unusable_answer_provider
     * @param string $json
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_answer_provider')]
    public function test_constrain_json_passes_an_unusable_answer_through(string $json): void {
        $naas = self::client();

        $this->assertSame($json, catalogue_landing::constrain_json($json, [], self::commercial(), $naas));
        $this->assertSame([], $naas->calls);
    }

    /**
     * When NaaS found one page, its Nuggets tell the producers and the total: no other call.
     */
    public function test_constrain_json_counts_a_single_page_without_asking_again(): void {
        // The page as catalogue_filters left it: the Nuggets this institute may use.
        $json = self::answer(
            [self::nugget('n-1', ['isae', 'enac']), self::nugget('n-2', ['isae'])],
            ['isae' => 9, 'enac' => 4, 'onera' => 2],
            ['results_count' => 7]
        );
        $naas = self::client();

        $result = catalogue_landing::constrain_json($json, ['page_size' => 9, 'fulltext' => ''], self::commercial(), $naas);

        $this->assertSame(['isae' => 2, 'enac' => 1], self::producers($result));
        $payload = json_decode($result)->payload;
        $this->assertSame(2, $payload->results_count);
        $this->assertSame(['n-1', 'n-2'], array_column($payload->items, 'nugget_id'));
        $this->assertSame('producers', $payload->aggregations->producers->id);
        $this->assertEquals((object) ['buckets' => []], $payload->aggregations->language);
        $this->assertStringContainsString('"structures":{}', $result);
        $this->assertSame([], $naas->calls);
    }

    /**
     * No usable Nugget at all: no producer is offered and the total is zero.
     */
    public function test_constrain_json_empties_the_landing_when_nothing_is_usable(): void {
        $json = self::answer([], ['isae' => 9, 'enac' => 4], ['results_count' => 0]);

        $result = catalogue_landing::constrain_json($json, [], self::commercial(), self::client());

        $this->assertSame([], self::producers($result));
        $this->assertSame(0, json_decode($result)->payload->results_count);
    }

    /**
     * When NaaS found several pages, every Nugget is read in large pages with the search's own options.
     */
    public function test_constrain_json_reads_every_page_naas_found(): void {
        $first = self::answer([self::nugget('n-1', ['isae'])], ['isae' => 3, 'enac' => 2, 'onera' => 1], [
            'pages' => 2, 'results_count' => 5,
        ]);
        $naas = self::client([
            self::answer([self::nugget('n-1', ['isae']), self::nugget('n-2', ['enac'], 'nc')], [], ['pages' => 2]),
            self::answer([self::nugget('n-3', ['isae']), self::nugget('n-4', ['onera'], 'nc')], [], ['pages' => 2]),
        ]);
        $options = ['page_size' => 9, 'fulltext' => '', 'is_default_version' => 'true', 'nql' => 'site'];

        $result = catalogue_landing::constrain_json($first, $options, self::commercial(), $naas);

        $this->assertSame(['isae' => 2], self::producers($result));
        $payload = json_decode($result)->payload;
        $this->assertSame(2, $payload->results_count);
        $this->assertSame(['n-1'], array_column($payload->items, 'nugget_id'));
        $this->assertSame(2, $payload->pages);
        $this->assertSame(['/nuggets/search', '/nuggets/search'], $naas->services());
        $this->assertSame(
            [
                'page_size' => catalogue_landing::PAGE_SIZE,
                'fulltext' => '',
                'is_default_version' => 'true',
                'nql' => 'site',
                'page' => 1,
                'include' => 'entities',
            ],
            $naas->calls[1]['params']
        );
        $this->assertSame(0, $naas->calls[0]['params']['page']);
    }

    /**
     * An answer that says nothing of its pages is read from NaaS, and its total corrected
     * even without facets. The body is not always wrapped in a payload.
     */
    public function test_constrain_json_reads_naas_when_the_pages_are_unknown(): void {
        $json = json_encode(['items' => [self::nugget('n-1', ['isae'])], 'results_count' => 40]);
        $naas = self::client([json_encode([
            'items' => [self::nugget('n-1', ['isae']), self::nugget('n-2', ['isae'], 'nc'), 'not a Nugget'],
            'entities' => new \stdClass(),
        ])]);

        $result = json_decode(catalogue_landing::constrain_json($json, [], self::commercial(), $naas), true);

        $this->assertSame(1, $result['results_count']);
        $this->assertArrayNotHasKey('aggregations', $result);
        $this->assertCount(1, $naas->calls);
    }

    /**
     * Reading stops as soon as every producer NaaS lists has a usable Nugget: nothing is to be removed.
     */
    public function test_constrain_json_stops_reading_once_every_producer_is_confirmed(): void {
        $first = self::answer([self::nugget('n-1', ['isae'])], ['isae' => 300, 'enac' => 200], ['pages' => 60]);
        $naas = self::client([
            self::answer([self::nugget('n-1', ['isae']), self::nugget('n-2', ['enac'])], [], ['pages' => 3]),
        ]);

        $this->assertSame($first, catalogue_landing::constrain_json($first, [], self::commercial(), $naas));
        $this->assertCount(1, $naas->calls);
    }

    /**
     * Past MAX_PAGES calls the catalogue is too large to be read: NaaS's producers and total are kept.
     */
    public function test_constrain_json_gives_up_on_a_catalogue_too_large(): void {
        $first = self::answer([], ['isae' => 300, 'enac' => 200], ['pages' => 900, 'results_count' => 8000]);
        $page = self::answer([self::nugget('n', ['isae'])], [], ['pages' => 40]);
        $naas = self::client(array_fill(0, catalogue_landing::MAX_PAGES, $page));

        $this->assertSame($first, catalogue_landing::constrain_json($first, [], self::commercial(), $naas));
        $this->assertCount(catalogue_landing::MAX_PAGES, $naas->calls);
    }

    /**
     * A page NaaS answers without a Nugget list leaves the landing as it was.
     */
    public function test_constrain_json_keeps_the_answer_when_a_page_cannot_be_read(): void {
        $first = self::answer([], ['isae' => 3], ['pages' => 2]);

        foreach (['upstream error', '{"payload":{"entities":{}}}'] as $unreadable) {
            $naas = self::client([$unreadable]);
            $this->assertSame($first, catalogue_landing::constrain_json($first, [], self::commercial(), $naas));
        }
    }

    /**
     * NaaS answering an empty page ends the reading: what was counted so far is the whole.
     */
    public function test_constrain_json_ends_on_an_empty_page(): void {
        $first = self::answer([], ['isae' => 3, 'enac' => 1], ['pages' => 3, 'results_count' => 12]);
        $naas = self::client([
            self::answer([self::nugget('n-1', ['enac'])], [], ['pages' => 3]),
            self::answer([], [], ['pages' => 3]),
        ]);

        $result = catalogue_landing::constrain_json($first, [], self::commercial(), $naas);

        $this->assertSame(['enac' => 1], self::producers($result));
        $this->assertSame(1, json_decode($result)->payload->results_count);
        $this->assertCount(2, $naas->calls);
    }

    /**
     * Producers are read from the managing structures, whatever NaaS sends there; a bucket keeps
     * the name of its count, and a bucket without a key is dropped.
     */
    public function test_constrain_json_reads_untidy_producers_and_buckets(): void {
        $json = json_encode(['payload' => [
            'items' => [
                self::nugget('n-1', ['isae', 'isae', 12, null]),
                self::nugget('n-2', 'isae'),
                self::nugget('n-3', null),
            ],
            'aggregations' => ['producers' => ['buckets' => [
                ['key' => 'isae', 'doc_count' => 30],
                ['docCount' => 4],
                'not a bucket',
                ['key' => 'enac', 'docCount' => 2],
            ]]],
            'pages' => 1,
            'results_count' => 30,
        ]]);

        $payload = json_decode(catalogue_landing::constrain_json($json, [], self::commercial(), self::client()), true)['payload'];

        $this->assertSame([['key' => 'isae', 'doc_count' => 1]], $payload['aggregations']['producers']['buckets']);
        $this->assertSame(3, $payload['results_count']);
    }

    /**
     * A producers facet without a bucket list gets an empty one.
     */
    public function test_constrain_json_handles_a_producers_facet_without_buckets(): void {
        $json = '{"items":[],"aggregations":{"producers":{"id":"producers"}},"pages":0,"results_count":0}';

        $result = json_decode(catalogue_landing::constrain_json($json, [], self::commercial(), self::client()), true);

        $this->assertSame(['id' => 'producers', 'buckets' => []], $result['aggregations']['producers']);
    }
}
