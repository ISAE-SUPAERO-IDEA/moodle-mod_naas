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
 * Web service mod_naas_get_nugget.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */

namespace mod_naas\external;

/**
 * Get the default version of a Nugget and the names it shows, from NaaS.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */
class get_nugget extends naas_external_base {
    /**
     * Get nugget parameters description.
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters(): \core_external\external_function_parameters {
        return new \core_external\external_function_parameters(
            [
                'courseId' => new \core_external\external_value(PARAM_INT, 'Course ID'),
                'nuggetId' => new \core_external\external_value(PARAM_TEXT, 'Nugget ID'),
            ]
        );
    }

    /**
     * Get nugget return description.
     * @return \core_external\external_value
     */
    public static function execute_returns() {
        return new \core_external\external_value(PARAM_RAW, 'API response');
    }

    /**
     * Get nugget method: the Nugget with its `entities` (one NaaS call).
     *
     * @param int $courseid
     * @param string $nuggetid
     * @return string the JSON encoded response.
     */
    public static function execute(int $courseid, string $nuggetid) {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseId' => $courseid, 'nuggetId' => $nuggetid]
        );

        // Context validation.
        $context = \context_course::instance($params['courseId']);
        self::validate_context($context);
        require_capability('mod/naas:addinstance', $context);

        self::validate_id_param($params['nuggetId'], 'nuggetId');

        self::release_session();
        $naas = static::make_naas_client(self::naas_config());
        return self::nugget_with_entities($naas->catalogue_nugget($params['nuggetId']));
    }
}
