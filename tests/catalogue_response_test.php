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
 * Tests for {@see \mod_naas\catalogue_response}.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\catalogue_response::class)]
/**
 * What the catalogue keeps of a NaaS Nugget search.
 *
 * @covers \mod_naas\catalogue_response
 */
final class catalogue_response_test extends \basic_testcase {
    /**
     * A card keeps the card fields, slims the licences and the partner, and drops the rest.
     */
    public function test_card_keeps_card_fields_and_slims_licences_and_partner(): void {
        $nugget = (object) [
            'nugget_id' => 'n1',
            'name' => 'Orbits',
            'learning_outcomes' => ['Compute an orbit'],
            'prerequisites' => ["Newton's laws"],
            'references' => ['Vallado'],
            'contents' => [(object) ['type' => 'h5p']],
            'designers' => ['x'],
            'owner' => 'encrypted',
            'access_licences' => [
                (object) ['structure_id' => 's1', 'is_open_access' => true, 'rights' => ['nc'], 'creator' => 'someone'],
                'not an object',
            ],
            'partner' => (object) ['name' => 'P', 'url' => 'u', 'logo_url' => 'l'],
        ];

        $card = catalogue_response::card($nugget);

        $this->assertSame(
            [
                'nugget_id' => 'n1',
                'name' => 'Orbits',
                // The About sheet opens from the card: it needs these without another call.
                'learning_outcomes' => ['Compute an orbit'],
                'prerequisites' => ["Newton's laws"],
                'references' => ['Vallado'],
                'access_licences' => [['structure_id' => 's1', 'is_open_access' => true, 'rights' => ['nc']]],
                'partner' => ['name' => 'P', 'url' => 'u'],
            ],
            json_decode(json_encode($card), true)
        );
    }

    /**
     * A Nugget without licences or partner gets empty ones; a licence without flag or rights gets defaults.
     */
    public function test_card_defaults(): void {
        $card = catalogue_response::card((object) ['nugget_id' => 'n1', 'partner' => 'none', 'access_licences' => 'none']);
        $this->assertSame([], $card->access_licences);
        $this->assertEquals((object) ['name' => null, 'url' => null], $card->partner);
        $this->assertFalse(property_exists($card, 'resume'));

        $card = catalogue_response::card((object) ['access_licences' => [(object) ['structure_id' => 's1']]]);
        $this->assertEquals([(object) ['structure_id' => 's1', 'is_open_access' => false, 'rights' => []]], $card->access_licences);

        $card = catalogue_response::card((object) ['access_licences' => [(object) ['is_open_access' => 'yes']]]);
        $this->assertFalse($card->access_licences[0]->is_open_access);
    }

    /**
     * The search keeps the cards, the six catalogue facets, paging, count and entities, in a payload or not.
     */
    public function test_search_json_keeps_cards_and_catalogue_facets(): void {
        $list = [
            'items' => [['nugget_id' => 'n1', 'owner' => 'encrypted'], 'not a Nugget'],
            'aggregations' => ['tags' => ['buckets' => []], 'producers' => ['buckets' => []], 'type' => ['buckets' => []]],
            'page' => 0,
            'pages' => 2,
            'results_count' => 7,
            'entities' => ['structures' => new \stdClass(), 'persons' => new \stdClass(), 'domains' => new \stdClass()],
        ];
        $expected = '{"items":[{"nugget_id":"n1","access_licences":[],"partner":{"name":null,"url":null}}],'
            . '"aggregations":{"type":{"buckets":[]},"producers":{"buckets":[]}},"page":0,"pages":2,"results_count":7,'
            . '"entities":{"structures":{},"persons":{},"domains":{}}}';

        $this->assertSame('{"payload":' . $expected . '}', catalogue_response::search_json(json_encode(['payload' => $list])));
        $this->assertSame($expected, catalogue_response::search_json(json_encode($list)));
    }

    /**
     * Without items or aggregations, or with other types, the body is only compacted.
     */
    public function test_search_json_leaves_other_bodies(): void {
        $this->assertSame('{"payload":{"status":"ok"}}', catalogue_response::search_json('{ "payload" : {"status": "ok"} }'));
        $other = '{"items":"none","aggregations":[]}';
        $this->assertSame($other, catalogue_response::search_json($other));
        $this->assertSame('[1,2]', catalogue_response::search_json('[1, 2]'));
        $this->assertSame('upstream error', catalogue_response::search_json('upstream error'));
        $this->assertSame('', catalogue_response::search_json(''));
    }

    /**
     * The facets are those the widget's filter panel shows.
     */
    public function test_facets_are_the_six_of_the_catalogue(): void {
        $this->assertSame(['type', 'language', 'level', 'related_domains', 'producers', 'authors'], catalogue_response::FACETS);
    }
}
