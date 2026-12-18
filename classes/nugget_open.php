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
 * What NaaS returns when a Nugget is opened, shared for one minute.
 *
 * A class opening the same activity together would otherwise send the same
 * calls once per learner: the Nugget with its names (learner page), then the
 * Nugget again and its LTI configuration (launch). Neither depends on the
 * learner: the launch signs the learner's own parameters after reading them.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

/**
 * One-minute cache of the Nugget and LTI configuration read when an activity opens.
 *
 * @package   mod_naas
 * @copyright 2026 ISAE-SUPAERO
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nugget_open {
    /** MUC area name from db/caches.php (TTL 60 s). */
    public const CACHE_AREA = 'nugget_open';

    /**
     * Body of naas_client::catalogue_nugget(): payload {nugget, entities}.
     *
     * Only a body with a Nugget is kept: any other answer (empty, HTML, no Nugget) is
     * returned as it is and asked again on the next opening.
     *
     * @param string $nuggetid
     * @param object $config Plugin settings
     * @param naas_client $naas
     * @return string JSON
     */
    public static function catalogue_json(string $nuggetid, object $config, naas_client $naas): string {
        $cache = \cache::make('mod_naas', self::CACHE_AREA);
        $key = self::key('nugget', $nuggetid, $config);
        $json = $cache->get($key);
        if (is_string($json)) {
            return $json;
        }
        $json = external\naas_external_base::sanitise_json_response($naas->catalogue_nugget($nuggetid));
        if (is_object(json_decode($json)->payload->nugget ?? null)) {
            $cache->set($key, $json);
        }
        return $json;
    }

    /**
     * The Nugget's default version, as /nuggets/{id}/default_version returns it.
     *
     * @param string $nuggetid
     * @param object $config
     * @param naas_client $naas
     * @return object|null
     */
    public static function nugget(string $nuggetid, object $config, naas_client $naas): ?object {
        $decoded = json_decode(self::catalogue_json($nuggetid, $config, $naas));
        $nugget = $decoded->payload->nugget ?? null;
        return is_object($nugget) ? $nugget : null;
    }

    /**
     * LTI launch configuration (url, key, secret) of a Nugget for this institute.
     *
     * Only a usable answer is kept: an error is asked again on the next opening.
     *
     * @param string $nuggetid
     * @param object $config
     * @param naas_client $naas
     * @return mixed What naas_client::get_nugget_lti_config() returns
     */
    public static function lti(string $nuggetid, object $config, naas_client $naas) {
        $cache = \cache::make('mod_naas', self::CACHE_AREA);
        $key = self::key('lti', $nuggetid, $config);
        $json = $cache->get($key);
        if (is_string($json)) {
            return json_decode($json);
        }
        $lti = $naas->get_nugget_lti_config($nuggetid);
        if (is_object($lti) && !isset($lti->error) && !empty($lti->url)) {
            $cache->set($key, json_encode($lti));
        }
        return $lti;
    }

    /**
     * Cache key, scoped to the NaaS connection and the institute.
     *
     * @param string $kind 'nugget' or 'lti'
     * @param string $nuggetid
     * @param object $config
     * @return string
     */
    private static function key(string $kind, string $nuggetid, object $config): string {
        return $kind . '_' . sha1(implode('|', [
            (string) ($config->naas_endpoint ?? ''),
            (string) ($config->naas_username ?? ''),
            (string) ($config->naas_structure_id ?? ''),
            $nuggetid,
        ]));
    }
}
