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
 * Web service mod_naas_view_nugget.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */

namespace mod_naas\external;

/**
 * Get the Nugget of an activity for a user who may view it.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */
class view_nugget extends naas_external_base {
    /**
     * View nugget parameters description.
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters(): \core_external\external_function_parameters {
        return new \core_external\external_function_parameters(
            [
                'cmId' => new \core_external\external_value(PARAM_INT, 'Course Module ID'),
            ]
        );
    }

    /**
     * View nugget returns description.
     * @return \core_external\external_value
     */
    public static function execute_returns() {
        return new \core_external\external_value(PARAM_RAW, 'API response');
    }

    /**
     * View nugget method.
     * @param int $cmid
     * @return string the JSON encoded response.
     */
    public static function execute(int $cmid) {
        global $DB;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmId' => $cmid]
        );

        $context = \context_module::instance($params['cmId']);
        self::validate_context($context);
        require_capability('mod/naas:view', $context);

        // Get course module and instance. No enrolment check, as on view.php: a manager, a site
        // administrator or a guest who may view the activity sees its Nugget too.
        $cm = get_coursemodule_from_id('naas', $params['cmId'], 0, false, MUST_EXIST);

        $naasinstance = $DB->get_record('naas', ['id' => $cm->instance], '*', MUST_EXIST);
        // The stored id comes from the activity form (PARAM_TEXT), so check it before it reaches the URL path.
        self::validate_id_param((string) $naasinstance->nugget_id, 'nugget_id');

        self::release_session();
        $config = self::naas_config();
        $naas = static::make_naas_client($config);
        try {
            // Shared for a minute: a class opening the activity together costs one NaaS call.
            return self::nugget_with_entities(
                \mod_naas\nugget_open::catalogue_json((string) $naasinstance->nugget_id, $config, $naas)
            );
        } catch (\moodle_exception $e) {
            // NaaS has no default version of a Nugget that was unpublished or deleted:
            // tell the learner that, not a generic "resource not found". A NaaS without
            // the catalogue entities (error:naas_api:catalogue_unavailable) is passed on as is.
            if ($e->errorcode === 'error:naas_api:not_found') {
                throw new \moodle_exception('error_nugget_not_found', 'naas', '', null, $e->debuginfo);
            }
            throw $e;
        }
    }
}
