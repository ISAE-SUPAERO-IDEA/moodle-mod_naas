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
 * The catalogue landing under a licence filter.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

/**
 * Under a licence filter, make the catalogue landing offer only what this institute may open.
 *
 * NaaS cannot search on "this institute's licence has this right" (see {@see catalogue_filters}):
 * the producers it lists and the total it counts include Nuggets the plugin drops afterwards.
 * The landing then offered producers, and All Nuggets, that opened on an empty list.
 *
 * For the landing search only (first page, no text, no facet), the plugin reads the Nuggets
 * NaaS found, in large pages, and keeps the producers managing at least one Nugget this
 * institute may use, with their exact counts and the exact total. Nothing is stored: the
 * Nuggets are read again each time the landing is shown.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalogue_landing {
    /** Nuggets asked per NaaS call while reading what NaaS found. */
    public const PAGE_SIZE = 200;

    /** Most NaaS calls for one landing: past them, NaaS's own producers and total are kept. */
    public const MAX_PAGES = 10;

    /** Search options that narrow the catalogue: a search carrying one is not the landing. */
    private const FACET_OPTIONS = ['related_domains', 'structure', 'language', 'level', 'tags', 'producers', 'authors', 'type'];

    /**
     * Whether these options are the landing search: first page, no text and no facet.
     *
     * @param array $options Search options of the web service
     * @return bool
     */
    public static function is_landing_search(array $options): bool {
        if ((int) ($options['page'] ?? 0) > 0 || trim((string) ($options['fulltext'] ?? '')) !== '') {
            return false;
        }
        foreach (self::FACET_OPTIONS as $name) {
            if (!empty($options[$name])) {
                return false;
            }
        }
        return true;
    }

    /**
     * The landing answer with the producers, and the total, of the Nuggets this institute may use.
     *
     * The answer is returned as it is when no licence filter is set, when the search is not the
     * landing search, when it has no Nugget list, and when what NaaS found cannot be read to
     * its end within {@see MAX_PAGES} calls.
     *
     * @param string $json Search answer, already reduced to this institute's Nuggets
     * @param array $options Options the search was sent with
     * @param object $config Plugin configuration
     * @param naas_client $naas Client reading what NaaS found
     * @return string JSON
     */
    public static function constrain_json(string $json, array $options, object $config, naas_client $naas): string {
        if (!catalogue_filters::required_rights($config) || !self::is_landing_search($options)) {
            return $json;
        }
        $decoded = json_decode($json);
        $body = is_object($decoded->payload ?? null) ? $decoded->payload : $decoded;
        if (!is_object($body) || !is_array($body->items ?? null)) {
            return $json;
        }
        $buckets = self::producer_buckets($body);
        if (isset($body->pages) && (int) $body->pages <= 1) {
            // NaaS found one page at most: its Nuggets, already filtered, are all there is.
            $found = self::tally(json_decode(json_encode($body->items), true), $config);
        } else {
            $found = self::read_all($options, $config, array_column($buckets, 'key'), $naas);
        }
        if ($found === null) {
            return $json;
        }
        if (is_object($body->aggregations->producers ?? null)) {
            $body->aggregations->producers->buckets = self::kept_buckets($buckets, $found['producers']);
        }
        $body->results_count = $found['total'];
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Producer buckets of a search answer.
     *
     * @param object $body Search answer
     * @return array[] Buckets as arrays; empty when the answer has none
     */
    private static function producer_buckets(object $body): array {
        $buckets = $body->aggregations->producers->buckets ?? null;
        if (!is_array($buckets)) {
            return [];
        }
        $list = [];
        foreach ($buckets as $bucket) {
            if (is_object($bucket) && isset($bucket->key)) {
                $list[] = (array) $bucket;
            }
        }
        return $list;
    }

    /**
     * The buckets of the producers that manage a Nugget this institute may use, with their count.
     *
     * @param array[] $buckets Producer buckets of NaaS
     * @param int[] $counts Usable Nuggets per producer id
     * @return array[]
     */
    private static function kept_buckets(array $buckets, array $counts): array {
        $kept = [];
        foreach ($buckets as $bucket) {
            $key = (string) $bucket['key'];
            if (isset($counts[$key])) {
                $bucket[array_key_exists('doc_count', $bucket) ? 'doc_count' : 'docCount'] = $counts[$key];
                $kept[] = $bucket;
            }
        }
        return $kept;
    }

    /**
     * Read every Nugget NaaS found for the landing search and count the ones this institute may use.
     *
     * Reading stops early, with no count, once every producer NaaS lists is known to manage a
     * usable Nugget: nothing would be removed from the landing.
     *
     * @param array $options Options of the landing search
     * @param object $config Plugin configuration
     * @param string[] $listed Producer ids NaaS lists
     * @param naas_client $naas
     * @return array|null ['total' => int, 'producers' => int[] by producer id]; null when nothing
     *         is to be changed or when NaaS found more than can be read
     */
    private static function read_all(array $options, object $config, array $listed, naas_client $naas): ?array {
        $found = ['total' => 0, 'producers' => []];
        $options['page_size'] = self::PAGE_SIZE;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $options['page'] = $page;
            $decoded = json_decode($naas->catalogue_search($options), true);
            $list = is_array($decoded['payload'] ?? null) ? $decoded['payload'] : $decoded;
            if (!is_array($list['items'] ?? null)) {
                return null;
            }
            $found = self::tally($list['items'], $config, $found);
            if (!$list['items'] || $page + 1 >= (int) ($list['pages'] ?? 0)) {
                return $found;
            }
            if ($found['total'] > 0 && !array_diff($listed, array_keys($found['producers']))) {
                return null;
            }
        }
        return null;
    }

    /**
     * Add the Nuggets this institute may use to a count: their number, and per managing structure.
     *
     * @param array $nuggets Nuggets of one NaaS page
     * @param object $config Plugin configuration
     * @param array $found Count so far
     * @return array ['total' => int, 'producers' => int[] by producer id]
     */
    private static function tally(array $nuggets, object $config, array $found = ['total' => 0, 'producers' => []]): array {
        foreach ($nuggets as $nugget) {
            if (!is_array($nugget) || !catalogue_filters::nugget_matches($nugget, $config)) {
                continue;
            }
            $found['total']++;
            $producers = is_array($nugget['managing_structures'] ?? null) ? $nugget['managing_structures'] : [];
            foreach (array_unique(array_filter($producers, 'is_string')) as $id) {
                $found['producers'][$id] = ($found['producers'][$id] ?? 0) + 1;
            }
        }
        return $found;
    }
}
