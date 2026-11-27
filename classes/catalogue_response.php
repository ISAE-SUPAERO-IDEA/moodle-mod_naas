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
 * What the catalogue keeps of a NaaS Nugget search.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

/**
 * Reduce a NaaS Nugget search to what the catalogue shows.
 *
 * NaaS answers a search with whole Nuggets and every facet it computes. The browser
 * only gets the card of each Nugget and the six facets of the catalogue: smaller pages,
 * and no account field of a Nugget (owner, contributors, licence creators) leaves Moodle.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalogue_response {
    /**
     * Card fields, the part of a Nugget a catalogue card shows. The About sheet opens from a card
     * without another call, so the card also carries learning outcomes, prerequisites and references.
     */
    public const CARD_FIELDS = [
        'nugget_id', 'version_id', 'name', 'resume', 'nugget_thumbnail_url', 'modification_date',
        'publication_date', 'is_public', 'authors', 'domains', 'managing_structures', 'duration', 'language',
        'level', 'type', 'tags', 'learning_outcomes', 'prerequisites', 'references',
    ];

    /** Facets of the catalogue, in the order of its filter panel. */
    public const FACETS = ['type', 'language', 'level', 'related_domains', 'producers', 'authors'];

    /**
     * A NaaS search body with card items and the catalogue facets only.
     *
     * Paging, the result count and the entities are kept as they are. JSON objects stay objects,
     * empty ones included.
     *
     * @param string $json NaaS search body, wrapped in a payload or not
     * @return string JSON; the sanitised body when it is not a JSON object
     */
    public static function search_json(string $json): string {
        $decoded = json_decode($json);
        if (!is_object($decoded)) {
            return external\naas_external_base::sanitise_json_response($json);
        }
        $list = is_object($decoded->payload ?? null) ? $decoded->payload : $decoded;
        if (is_array($list->items ?? null)) {
            $cards = [];
            foreach ($list->items as $nugget) {
                if (is_object($nugget)) {
                    $cards[] = self::card($nugget);
                }
            }
            $list->items = $cards;
        }
        if (is_object($list->aggregations ?? null)) {
            $facets = new \stdClass();
            foreach (self::FACETS as $facet) {
                if (property_exists($list->aggregations, $facet)) {
                    $facets->$facet = $list->aggregations->$facet;
                }
            }
            $list->aggregations = $facets;
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * A Nugget reduced to its card: the card fields, its licences to what the licence filter
     * reads, its partner to a name and a link.
     *
     * @param object $nugget Nugget as NaaS returns it
     * @return object
     */
    public static function card(object $nugget): object {
        $card = new \stdClass();
        foreach (self::CARD_FIELDS as $field) {
            if (property_exists($nugget, $field)) {
                $card->$field = $nugget->$field;
            }
        }
        $licences = [];
        foreach (is_array($nugget->access_licences ?? null) ? $nugget->access_licences : [] as $licence) {
            if (is_object($licence)) {
                $licences[] = (object) [
                    'structure_id' => $licence->structure_id ?? null,
                    'is_open_access' => ($licence->is_open_access ?? null) === true,
                    'rights' => $licence->rights ?? [],
                ];
            }
        }
        $card->access_licences = $licences;
        $partner = is_object($nugget->partner ?? null) ? $nugget->partner : new \stdClass();
        $card->partner = (object) ['name' => $partner->name ?? null, 'url' => $partner->url ?? null];
        return $card;
    }
}
