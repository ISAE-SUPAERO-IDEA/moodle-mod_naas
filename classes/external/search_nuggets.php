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
 * Web service mod_naas_search_nuggets.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */

namespace mod_naas\external;

/**
 * Search the NaaS catalogue live: one GET /nuggets/search with include=entities per call.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */
class search_nuggets extends naas_external_base {
    /** Cards per page when the widget asks for none. */
    public const DEFAULT_PAGE_SIZE = 6;

    /** Most cards per page: NaaS answers page_size=0 with the whole catalogue. */
    public const MAX_PAGE_SIZE = 50;

    /**
     * Search nuggets parameters description.
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters(): \core_external\external_function_parameters {
        return new \core_external\external_function_parameters(
            [
                'courseId' => new \core_external\external_value(PARAM_INT, 'Course ID'),
                'searchOptions' => new \core_external\external_single_structure(
                    [
                        'fulltext' => new \core_external\external_value(PARAM_TEXT, 'Full text search', VALUE_OPTIONAL),
                        'page_size' => new \core_external\external_value(PARAM_INT, 'Number of results per page', VALUE_OPTIONAL),
                        'page' => new \core_external\external_value(PARAM_INT, 'Page number', VALUE_OPTIONAL),
                        'related_domains' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single domain value'),
                            'Domain filter',
                            VALUE_OPTIONAL
                        ),
                        'structure' => new \core_external\external_value(PARAM_TEXT, 'Structure filter', VALUE_OPTIONAL),
                        'language' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single language value'),
                            'Language filter',
                            VALUE_OPTIONAL
                        ),
                        'level' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single level value', VALUE_OPTIONAL),
                            'Level filter',
                            VALUE_OPTIONAL
                        ),
                        'tags' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single tag value'),
                            'Tags filter',
                            VALUE_OPTIONAL
                        ),
                        'producers' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single producer value'),
                            'Producers filter',
                            VALUE_OPTIONAL
                        ),
                        'authors' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single author value'),
                            'Authors filter',
                            VALUE_OPTIONAL
                        ),
                        'type' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single type value'),
                            'Type filter',
                            VALUE_OPTIONAL
                        ),
                        'license' => new \core_external\external_multiple_structure(
                            new \core_external\external_value(PARAM_TEXT, 'Single licence value'),
                            'Licence filter',
                            VALUE_OPTIONAL
                        ),
                    ],
                    'Search options',
                    VALUE_DEFAULT,
                    []
                ),
            ]
        );
    }

    /**
     * Search nuggets returns description.
     * @return \core_external\external_value
     */
    public static function execute_returns() {
        return new \core_external\external_value(PARAM_RAW, 'API response');
    }

    /**
     * Search nuggets method.
     *
     * One NaaS call returns the page of Nuggets, the facets and the producers, authors
     * and domains they name; the widget gets the cards and the six facets of the catalogue.
     * Under a licence filter a page the filter left short is completed with the following pages
     * (see {@see \mod_naas\catalogue_pages}), and the landing search reads on, so that it lists
     * only the producers this institute may open (see {@see \mod_naas\catalogue_landing}).
     *
     * @param int $courseid
     * @param array $searchoptions
     * @return string the JSON encoded response.
     */
    public static function execute(int $courseid, array $searchoptions) {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseId' => $courseid, 'searchOptions' => $searchoptions]
        );

        $context = \context_course::instance($params['courseId']);
        self::validate_context($context);
        require_capability('mod/naas:addinstance', $context);

        $config = self::naas_config();
        $options = $params['searchOptions'];
        $options['is_default_version'] = 'true';
        $pagesize = (int) ($options['page_size'] ?? 0);
        $options['page_size'] = $pagesize < 1 ? self::DEFAULT_PAGE_SIZE : min($pagesize, self::MAX_PAGE_SIZE);
        $options = \mod_naas\catalogue_filters::apply($options, $config);

        self::release_session();
        $naas = static::make_naas_client($config);
        $json = \mod_naas\catalogue_filters::constrain_search_json(
            \mod_naas\catalogue_response::search_json($naas->catalogue_search($options)),
            $config
        );
        $json = \mod_naas\catalogue_pages::fill_json($json, $options, $config, $naas);
        return \mod_naas\catalogue_landing::constrain_json($json, $options, $config, $naas);
    }
}
