<?php
// This file is part of Moodle - http://moodle.org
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
 * Web service mod_naas_test_config.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */
namespace mod_naas\external;

/**
 * Test the plugin configuration: run the catalogue search this plugin uses on NaaS.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */
class test_config extends naas_external_base {
    /**
     * Test config parameters description.
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters(): \core_external\external_function_parameters {
        return new \core_external\external_function_parameters([]);
    }

    /**
     * Test config return description.
     * @return \core_external\external_value
     */
    public static function execute_returns() {
        return new \core_external\external_value(PARAM_RAW, 'API response');
    }

    /**
     * Test config method.
     *
     * Runs a one-card GET /catalogue/search with the site filters, so a malformed NQL
     * filter fails here too. A NaaS older than the catalogue routes answers an empty 500:
     * when its old search still works, the test says that NaaS must be updated.
     *
     * @return string the JSON encoded response.
     */
    public static function execute() {
        // Context validation.
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('mod/naas:admin', $context);

        $config = self::naas_config();
        $naas = static::make_naas_client($config);
        $options = \mod_naas\catalogue_filters::apply(['is_default_version' => 'true', 'page_size' => 1], $config);

        try {
            $raw = $naas->catalogue_search($options);
        } catch (\moodle_exception $e) {
            if ($e->errorcode === 'error:naas_api:unknown' && self::answers_the_old_search($naas)) {
                // The server and the credentials are fine: only the catalogue routes are missing.
                throw new \moodle_exception('error:naas_api:catalogue_unavailable', 'naas', '', null, $e->debuginfo);
            }
            throw $e;
        }

        // Any HTTP 200 is not enough: a wrong URL can reach a proxy or web page that
        // answers 200 with an empty or HTML body. Only a Nugget search result counts.
        if (!self::is_nugget_list($raw)) {
            throw new \moodle_exception('error:naas_api:not_a_nugget_list', 'naas');
        }

        return self::sanitise_json_response($raw);
    }

    /**
     * Whether NaaS answers its search of before the catalogue routes (GET /nuggets/search) with a Nugget list.
     *
     * @param \mod_naas\naas_client $naas
     * @return bool
     */
    private static function answers_the_old_search(\mod_naas\naas_client $naas): bool {
        $url = '/nuggets/search?' . http_build_query([
                'is_default_version' => true,
                'page_size' => 2,
            ], '', '&');
        try {
            return self::is_nugget_list((string) $naas->request_raw('GET', $url));
        } catch (\moodle_exception $e) {
            return false;
        }
    }

    /**
     * Whether a NaaS body is a Nugget search result: a list of items, wrapped in a payload or not.
     *
     * @param string $raw
     * @return bool
     */
    private static function is_nugget_list(string $raw): bool {
        $decoded = json_decode($raw, true);
        $body = (is_array($decoded) && isset($decoded['payload']) && is_array($decoded['payload']))
            ? $decoded['payload']
            : $decoded;
        return is_array($body) && isset($body['items']) && is_array($body['items']);
    }
}
