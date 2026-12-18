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
 * External Service to send xAPI statements to the NaaS platform.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */

namespace mod_naas\external;

// @codeCoverageIgnoreStart
// Runs once when the file is included, outside the class that the PHPUnit covers annotations attribute lines to.
defined('MOODLE_INTERNAL') || die();
// Moodle 4.2+ provides the core_external classes. On Moodle 4.1 they only exist under their
// old global names: load them and give them the new names, so one code base runs on both.
// (Including lib/externallib.php on 4.2+ would force every unit test into a separate process.)
if (!class_exists('\\core_external\\external_api')) {
    global $CFG;
    require_once($CFG->libdir . '/externallib.php');
    $legacyclasses = [
        'external_api', 'external_description', 'external_value', 'external_single_structure',
        'external_multiple_structure', 'external_function_parameters',
    ];
    foreach ($legacyclasses as $legacyclass) {
        if (!class_exists('\\core_external\\' . $legacyclass, false)) {
            class_alias($legacyclass, 'core_external\\' . $legacyclass);
        }
    }
}
// @codeCoverageIgnoreEnd

/**
 * External Service to send xAPI statements to the NaaS platform.
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 * @author John Tranier
 * @author Bruno Ilponse
 */
class xapi extends \core_external\external_api {
    /** Allowed xAPI verbs forwarded to the NaaS API. */
    private const ALLOWED_VERBS = ['experienced', 'completed', 'rated'];

    /** Maximum allowed size of the JSON body in bytes (4 kB). */
    private const MAX_BODY_BYTES = 4096;

    /**
     * Parameters definition for post_xapi_statement
     */
    public static function post_xapi_statement_parameters() {
        return new \core_external\external_function_parameters([
            'verb' => new \core_external\external_value(PARAM_TEXT, 'XAPI verb'),
            'version_id' => new \core_external\external_value(PARAM_TEXT, 'Version ID'),
            'id' => new \core_external\external_value(PARAM_INT, 'Course Module ID'),
            'body' => new \core_external\external_value(PARAM_RAW, 'XAPI statement body', VALUE_DEFAULT, null),
        ]);
    }

    /**
     * Returns description
     */
    public static function post_xapi_statement_returns() {
        return new \core_external\external_single_structure([
            'statusCode' => new \core_external\external_value(PARAM_INT, 'HTTP status code of the response'),
            'statusMessage' => new \core_external\external_value(PARAM_TEXT, 'HTTP status message of the response'),
        ]);
    }

    /**
     * Post XAPI statement method
     * @param string $verb
     * @param string $versionid
     * @param int $id
     * @param string $body
     */
    public static function post_xapi_statement($verb, $versionid, $id, $body = null) {
        global $CFG, $DB, $USER;

        $params = self::validate_parameters(self::post_xapi_statement_parameters(), [
            'verb' => $verb,
            'version_id' => $versionid,
            'id' => $id,
            'body' => $body,
        ]);

        // Validate verb against allowlist.
        if (!in_array($params['verb'], self::ALLOWED_VERBS, true)) {
            throw new \invalid_parameter_exception(get_string('error:invalid_xapi_verb', 'naas', $params['verb']));
        }

        // Validate version_id format.
        if (!preg_match('/^[a-zA-Z0-9_\-]{1,128}$/', $params['version_id'])) {
            throw new \invalid_parameter_exception(get_string('error:invalid_param', 'naas', 'version_id'));
        }

        // Validate body size.
        if ($params['body'] !== null && strlen($params['body']) > self::MAX_BODY_BYTES) {
            throw new \invalid_parameter_exception(get_string('error:xapi_body_too_large', 'naas'));
        }

        // Get course module and check permissions.
        $cm = get_coursemodule_from_id('naas', $params['id'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/naas:view', $context);

        // Verify the calling user is enrolled in the module's course.
        self::require_active_course_enrolment((int) $cm->course);

        // Get user info.
        $config = (object) array_merge((array) \get_config('naas'), (array) $CFG);
        $user = new \stdClass();
        $user->name = $config->naas_privacy_learner_name ? $USER->firstname . ' ' . $USER->lastname : "Anonymous User";
        $user->email = $config->naas_privacy_learner_mail ? $USER->email : 'anonymous@naas-edu.eu';

        // Prepare data.
        $data = new \stdClass();
        $data->user = $user;
        if (!$params['body']) {
            $data->body = new \stdClass();
        } else {
            $data->body = json_decode($params['body']);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \invalid_parameter_exception(get_string('error:xapi_body_invalid', 'naas'));
            }
        }

        if (isset($_SESSION["resource_link_id"])) {
            $data->resource_link_id = $_SESSION["resource_link_id"];
        }

        // Send to NaaS.
        $config = (object) array_merge((array) get_config('naas'), (array) $CFG);
        $naas = static::make_naas_client($config);
        $response = $naas->post_xapi_statement($params['verb'], $params['version_id'], $data);
        if (!is_object($response) || !isset($response->statusCode)) {
            throw new \moodle_exception('error:naas_server_unexpected', 'naas');
        }

        return [
          "statusCode" => $response->statusCode,
          "statusMessage" => $response->statusMessage,
        ];
    }

    /**
     * Factory so tests can stub the NaaS HTTP client.
     *
     * @param object $config Merged plugin and site configuration.
     * @return \mod_naas\naas_client
     */
    protected static function make_naas_client(object $config): \mod_naas\naas_client {
        return \mod_naas\naas_client::create($config);
    }

    /**
     * Reject callers who hold no active enrolment in the course.
     *
     * @param int $courseid Course the activity belongs to.
     * @throws \moodle_exception error:not_enrolled when the current user is not actively enrolled.
     */
    protected static function require_active_course_enrolment(int $courseid): void {
        $coursecontext = \context_course::instance($courseid);
        if (!is_enrolled($coursecontext, null, '', true)) {
            throw new \moodle_exception('error:not_enrolled', 'naas');
        }
    }
}
