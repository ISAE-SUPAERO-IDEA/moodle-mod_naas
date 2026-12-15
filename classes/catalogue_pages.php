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
 * Full pages of Nuggets under a licence filter.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

/**
 * Reads on past a page the licence filter has thinned out.
 *
 * NaaS finds the Nuggets that carry the wanted right on any licence; Moodle then keeps those
 * whose licence for this institute carries it ({@see catalogue_filters}). A page can lose most
 * of its Nuggets that way, or all of them, and the picker asked for the next page, then the
 * next, one call each. Here Moodle asks NaaS for the following pages itself, until it has as
 * many Nuggets as the page asked for, or the list ends. The answer says which page was read
 * last (`page`), and the picker goes on after it. Nothing is kept between two calls.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalogue_pages {
    /** Most pages read after the one asked for, in one call: the picker asks again past them. */
    public const MAX_READS = 10;

    /**
     * Add the Nuggets of the following pages to a search answer the licence filter left short.
     *
     * The answer is returned as it is without a licence filter, when it already holds a full
     * page, when it is the last page, or when it has no list or no paging. A following page
     * NaaS answers without a list ends the reading: the picker asks for that page itself.
     *
     * @param string $json Search answer, already through {@see catalogue_filters::constrain_search_json()}
     * @param array $options Options the answer was asked with (`page_size` is the size of a full page)
     * @param object $config Plugin configuration
     * @param naas_client $naas Client the answer came from
     * @return string JSON
     * @throws \moodle_exception when NaaS fails on a following page
     */
    public static function fill_json(string $json, array $options, object $config, naas_client $naas): string {
        if (!catalogue_filters::required_rights($config)) {
            return $json;
        }
        $decoded = json_decode($json);
        $body = self::listing($decoded);
        if ($body === null || !isset($body->page, $body->pages)) {
            return $json;
        }
        $wanted = (int) ($options['page_size'] ?? 0);
        $page = (int) $body->page;
        $pages = (int) $body->pages;
        $dropped = 0;
        $reads = 0;
        while (count($body->items) < $wanted && $page + 1 < $pages && $reads < self::MAX_READS) {
            $options['page'] = $page + 1;
            $sanitised = catalogue_response::search_json($naas->catalogue_search($options));
            $raw = self::listing(json_decode($sanitised));
            $next = self::listing(json_decode(catalogue_filters::constrain_search_json($sanitised, $config)));
            if ($raw === null || $next === null) {
                break;
            }
            $reads++;
            $page++;
            $dropped += count($raw->items) - count($next->items);
            $body->items = array_merge($body->items, $next->items);
            self::add_entities($body, $next);
        }
        if ($reads === 0) {
            return $json;
        }
        $body->page = $page;
        if (isset($body->results_count)) {
            $body->results_count = max(count($body->items), (int) $body->results_count - $dropped);
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The list of a search answer, wrapped in a payload or not.
     *
     * @param mixed $decoded Decoded answer
     * @return object|null null when the answer holds no list of items
     */
    private static function listing($decoded): ?object {
        if (!is_object($decoded)) {
            return null;
        }
        $body = is_object($decoded->payload ?? null) ? $decoded->payload : $decoded;
        return is_array($body->items ?? null) ? $body : null;
    }

    /**
     * Add the names a following page brings (producers, authors, domains) to the answer.
     *
     * @param object $body List the picker receives
     * @param object $next List of the page just read
     */
    private static function add_entities(object $body, object $next): void {
        if (!is_object($next->entities ?? null)) {
            return;
        }
        if (!is_object($body->entities ?? null)) {
            $body->entities = new \stdClass();
        }
        foreach ($next->entities as $kind => $names) {
            if (!is_object($names)) {
                continue;
            }
            if (!is_object($body->entities->$kind ?? null)) {
                $body->entities->$kind = new \stdClass();
            }
            foreach ($names as $id => $name) {
                $body->entities->$kind->$id = $name;
            }
        }
    }
}
