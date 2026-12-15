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
     * Settings the test may receive from the settings page before they are saved:
     * setting name => [type the setting is saved with, string key of its label].
     *
     * These are the settings the test search reads.
     */
    private const FORM_SETTINGS = [
        'naas_endpoint' => [PARAM_URL, 'naas_settings_endpoint'],
        'naas_username' => [PARAM_TEXT, 'naas_settings_username'],
        'naas_password' => [PARAM_RAW, 'naas_settings_password'],
        'naas_license_filter' => [PARAM_ALPHA, 'naas_settings_license_filter'],
        'naas_access_filter' => [PARAM_ALPHA, 'naas_settings_access_filter'],
        'naas_filter' => [PARAM_TEXT, 'naas_settings_filter'],
        'naas_timeout' => [PARAM_INT, 'naas_settings_timeout'],
        'naas_ssl_noverify' => [PARAM_BOOL, 'naas_settings_ssl_noverify'],
    ];

    /**
     * Test config parameters description.
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters(): \core_external\external_function_parameters {
        $keys = [];
        foreach (array_keys(self::FORM_SETTINGS) as $name) {
            // Checked in execute(), so that a wrong value is reported with the name of its setting.
            $keys[$name] = new \core_external\external_value(PARAM_RAW, "Value of $name to test", VALUE_OPTIONAL);
        }
        return new \core_external\external_function_parameters([
            'settings' => new \core_external\external_single_structure(
                $keys,
                'Settings as the settings page shows them, saved or not; a setting left out keeps its saved value',
                VALUE_DEFAULT,
                []
            ),
        ]);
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
     * Runs a one-card catalogue search with the site filters, so a malformed NQL filter
     * fails here too, and a NaaS that does not add the entities of the catalogue says it
     * must be updated (error:naas_api:catalogue_unavailable).
     *
     * The settings page sends the values of its form, so the administrator tests what
     * the page shows before saving it. Nothing is saved.
     *
     * @param array $settings Values to test in place of the saved ones, see execute_parameters().
     * @return string the JSON encoded response.
     */
    public static function execute(array $settings = []) {
        $params = self::validate_parameters(self::execute_parameters(), ['settings' => $settings]);

        // Context validation.
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('mod/naas:admin', $context);

        $config = self::naas_config();
        if ($params['settings']) {
            // Unsaved values are those of the settings page, which needs this capability. Without
            // it, a typed URL would receive the saved credentials.
            require_capability('moodle/site:config', $context);
            self::apply_form_settings($config, $params['settings']);
        }
        $naas = static::make_naas_client($config);
        $options = \mod_naas\catalogue_filters::apply(['is_default_version' => 'true', 'page_size' => 1], $config);
        $raw = $naas->catalogue_search($options);

        // Any HTTP 200 is not enough: a wrong URL can reach a proxy or web page that
        // answers 200 with an empty or HTML body. Only a Nugget search result counts.
        if (!self::is_nugget_list($raw)) {
            throw new \moodle_exception('error:naas_api:not_a_nugget_list', 'naas');
        }

        return \mod_naas\catalogue_response::search_json($raw);
    }

    /**
     * Replace saved settings with the values of the settings page.
     *
     * A value is accepted when saving the page would accept it. A setting forced in
     * config.php keeps its value, as it does when the page is saved.
     *
     * @param object $config Configuration given to the NaaS client, changed in place.
     * @param array $settings Setting name => value typed on the page.
     * @throws \moodle_exception error:invalid_param naming the setting whose value is refused
     */
    private static function apply_form_settings(object $config, array $settings): void {
        global $CFG;
        $forced = $CFG->forced_plugin_settings['naas'] ?? [];
        foreach (self::FORM_SETTINGS as $name => [$type, $label]) {
            if (!array_key_exists($name, $settings) || array_key_exists($name, $forced)) {
                continue;
            }
            $value = (string) $settings[$name];
            $cleaned = clean_param($value, $type);
            if ($value === '' && $cleaned === 0) {
                // The settings page saves an empty number as 0.
                $value = '0';
            }
            if ((string) $cleaned !== $value) {
                throw new \moodle_exception('error:invalid_param', 'naas', '', get_string($label, 'naas'));
            }
            $config->{$name} = $value;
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
