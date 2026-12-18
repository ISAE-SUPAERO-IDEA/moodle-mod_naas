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
 * Fake NaaS for Behat: answers the plugin's requests from naas_catalogue.json.
 *
 * Loaded only by naas_client::create() on a Behat test site.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

defined('MOODLE_INTERNAL') || die();

/**
 * A NaaS client that never leaves the test site.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_naas_client extends naas_client {
    /** The one password this fake NaaS refuses, so a scenario can test a refused connection. */
    public const WRONG_PASSWORD = 'behat-wrong-password';

    /** @var array|null Fixture catalogue, read once. */
    private static $catalogue = null;

    /**
     * Answer a NaaS request from the fixture catalogue.
     *
     * @param string $protocol
     * @param string $service Path, possibly with a query string.
     * @param mixed $data
     * @param array|null $params
     * @return string JSON body
     * @throws \moodle_exception error:naas_api:not_found for anything the fixtures do not know,
     *         error:naas_api:invalid_credentials when the configured password is WRONG_PASSWORD.
     */
    public function request_raw($protocol, $service, $data = null, $params = null): string {
        if (($this->config->naas_password ?? '') === self::WRONG_PASSWORD) {
            throw new \moodle_exception('error:naas_api:invalid_credentials', 'naas');
        }
        $path = (string) parse_url($service, PHP_URL_PATH);
        $query = [];
        parse_str((string) parse_url($service, PHP_URL_QUERY), $query);
        $query += (array) $params;
        $catalogue = self::catalogue();

        if ($protocol === 'POST' && preg_match('#^/versions/[^/]+/records/[a-z]+$#', $path)) {
            return self::payload(['statusCode' => 202, 'statusMessage' => 'Accepted']);
        }
        if ($path === '' || $path === '/') {
            return self::payload(['name' => 'NaaS Behat fixture', 'version' => 'behat']);
        }
        if ($path === '/auth') {
            return self::payload(['login' => 'behat', 'name' => 'Behat']);
        }
        $withentities = ($query['include'] ?? '') === 'entities';
        if ($path === '/nuggets/search') {
            $result = self::search($catalogue['nuggets'], $query);
            return self::payload($withentities ? self::with_entities($catalogue, $result, $query) : $result);
        }
        if ($path === '/nuggets' && isset($query['nugget_id'])) {
            $nugget = self::find_nugget($catalogue['nuggets'], (string) $query['nugget_id']);
            $result = ['items' => [$nugget], 'aggregations' => [], 'results_count' => 1];
            return self::payload($withentities ? self::with_entities($catalogue, $result, ['page_size' => 1]) : $result);
        }
        if (preg_match('#^/nuggets/([^/]+)/(default_version|lti)$#', $path, $m)) {
            $nugget = self::find_nugget($catalogue['nuggets'], rawurldecode($m[1]));
            if ($m[2] === 'lti') {
                return self::payload(['url' => 'https://naas.behat.test/lti', 'key' => 'behat-key', 'secret' => 'behat-secret']);
            }
            return self::payload($nugget);
        }
        if (preg_match('#^/versions/([^/]+)/preview_url$#', $path, $m)) {
            return self::payload('https://naas.behat.test/preview/' . rawurlencode($m[1]));
        }
        throw new \moodle_exception('error:naas_api:not_found', 'naas');
    }

    /**
     * Search the fixture nuggets: keyword on the name, then the facet filters.
     *
     * @param array $nuggets
     * @param array $query
     * @return array NaaS search body
     */
    private static function search(array $nuggets, array $query): array {
        $fulltext = trim((string) ($query['fulltext'] ?? ''));
        $items = array_values(array_filter($nuggets, function (array $nugget) use ($fulltext, $query): bool {
            if ($fulltext !== '' && stripos($nugget['name'], $fulltext) === false) {
                return false;
            }
            foreach (['producers', 'authors', 'related_domains', 'language', 'level', 'type'] as $facet) {
                if (!isset($query[$facet]) || $query[$facet] === '' || $query[$facet] === []) {
                    continue;
                }
                $wanted = (array) $query[$facet];
                $values = (array) ($nugget[$facet] ?? []);
                if (!array_intersect($wanted, $values)) {
                    return false;
                }
            }
            return true;
        }));
        $aggregations = [];
        foreach (['producers', 'authors', 'related_domains', 'language', 'level', 'type'] as $facet) {
            $counts = [];
            foreach ($items as $nugget) {
                foreach ((array) ($nugget[$facet] ?? []) as $value) {
                    $counts[$value] = ($counts[$value] ?? 0) + 1;
                }
            }
            $buckets = [];
            foreach ($counts as $key => $count) {
                $buckets[] = ['key' => (string) $key, 'docCount' => $count];
            }
            $aggregations[$facet] = ['buckets' => $buckets];
        }
        $size = max(1, (int) ($query['page_size'] ?? 9));
        $page = max(0, (int) ($query['page'] ?? 0));
        return [
            'items' => array_slice($items, $page * $size, $size),
            'aggregations' => $aggregations,
            'results_count' => count($items),
        ];
    }

    /**
     * A Nugget list asked with include=entities: paging and the entities its Nuggets and facets name.
     *
     * @param array $catalogue
     * @param array $result Nugget list
     * @param array $query
     * @return array
     */
    private static function with_entities(array $catalogue, array $result, array $query): array {
        $size = max(1, (int) ($query['page_size'] ?? 9));
        $result['page'] = max(0, (int) ($query['page'] ?? 0));
        $result['pages'] = (int) ceil($result['results_count'] / $size);
        $result['entities'] = self::entities($catalogue, $result['items'], $result['aggregations']);
        return $result;
    }

    /**
     * Names of the producers, authors and domains shown by these cards and facet buckets.
     *
     * @param array $catalogue
     * @param array $items
     * @param array $aggregations
     * @return array {structures, persons, domains}
     */
    private static function entities(array $catalogue, array $items, array $aggregations): array {
        $ids = ['structures' => [], 'persons' => [], 'domains' => []];
        $fields = [
            'producers' => 'structures',
            'managing_structures' => 'structures',
            'authors' => 'persons',
            'related_domains' => 'domains',
            'domains' => 'domains',
        ];
        foreach ($items as $nugget) {
            foreach ($fields as $field => $kind) {
                foreach ((array) ($nugget[$field] ?? []) as $id) {
                    $ids[$kind][] = (string) $id;
                }
            }
        }
        foreach (['producers' => 'structures', 'authors' => 'persons', 'related_domains' => 'domains'] as $facet => $kind) {
            foreach ($aggregations[$facet]['buckets'] ?? [] as $bucket) {
                $ids[$kind][] = (string) $bucket['key'];
            }
        }
        $labels = ['structures' => [], 'persons' => [], 'domains' => []];
        foreach (array_unique($ids['structures']) as $id) {
            if (isset($catalogue['structures'][$id])) {
                $structure = $catalogue['structures'][$id];
                $labels['structures'][$id] = [
                    'structure_id' => $id,
                    'name' => $structure['name'],
                    'acronym' => $structure['acronym'],
                ];
            }
        }
        foreach (array_unique($ids['persons']) as $id) {
            if (isset($catalogue['persons'][$id])) {
                $labels['persons'][$id] = $catalogue['persons'][$id];
            }
        }
        foreach (array_unique($ids['domains']) as $id) {
            if (isset($catalogue['domains'][$id])) {
                $labels['domains'][$id] = ['label' => $catalogue['domains'][$id]['label']];
            }
        }
        // NaaS sends empty maps as objects.
        return array_map(function (array $map) {
            return (object) $map;
        }, $labels);
    }

    /**
     * A nugget by id, or "not found".
     *
     * @param array $nuggets
     * @param string $id
     * @return array
     */
    private static function find_nugget(array $nuggets, string $id): array {
        foreach ($nuggets as $nugget) {
            if ($nugget['nugget_id'] === $id) {
                return $nugget;
            }
        }
        throw new \moodle_exception('error:naas_api:not_found', 'naas');
    }

    /**
     * Wrap a value in the NaaS response envelope.
     *
     * @param mixed $value
     * @return string
     */
    private static function payload($value): string {
        return json_encode(['payload' => $value], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The fixture catalogue.
     *
     * @return array
     */
    private static function catalogue(): array {
        if (self::$catalogue === null) {
            self::$catalogue = json_decode((string) file_get_contents(__DIR__ . '/naas_catalogue.json'), true);
        }
        return self::$catalogue;
    }
}
