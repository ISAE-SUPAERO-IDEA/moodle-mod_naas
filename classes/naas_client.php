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

namespace mod_naas;

// @codeCoverageIgnoreStart
// Runs once when the file is included, outside the class that the PHPUnit covers annotations attribute lines to.
defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');
// @codeCoverageIgnoreEnd

/**
 * Enables interaction with a NaaS Server
 *
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 */
class naas_client {
    /**
     * Config
     * @var object
     */
    protected $config;

    /**
     * Debug mode
     * @var bool
     */
    protected $debug;

    /**
     * Optional factory that returns a curl-like client. Tests inject this so requests stay offline.
     * @var callable|null
     */
    private $curlfactory;

    /**
     * Initialize the NaaS client
     * @param object $config
     * @param callable|null $curlfactory Returns an object with the curl methods this client uses
     */
    public function __construct($config, ?callable $curlfactory = null) {
        $this->config = $config;
        $this->debug = property_exists($config, "naas_debug") ? $this->config->naas_debug : false;
        $this->curlfactory = $curlfactory;
    }

    /**
     * The client every caller should use.
     *
     * On a Behat test site this is a fake NaaS that answers from fixtures
     * (tests/behat/fixtures), so acceptance tests never reach a real server.
     *
     * @param object $config Merged plugin and site configuration.
     * @return naas_client
     */
    public static function create(object $config): naas_client {
        global $CFG;
        if (defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING) {
            // @codeCoverageIgnoreStart
            // Behat sites only (covered by the Behat suite): PHPUnit cannot define BEHAT_SITE_RUNNING in-process.
            require_once($CFG->dirroot . '/mod/naas/tests/behat/fixtures/behat_naas_client.php');
            return new behat_naas_client($config);
            // @codeCoverageIgnoreEnd
        }
        return new naas_client($config);
    }

    /**
     * Build the HTTP client for one request.
     *
     * @return object
     */
    private function new_curl() {
        if ($this->curlfactory !== null) {
            return ($this->curlfactory)();
        }
        return new \curl(['proxy' => true]);
    }

    /**
     * Makes an HTTP request and return the response.
     * @param string $protocol
     * @param string $service
     * @param object $data
     * @param array $params
     * @return string the JSON response provided by the NaaS API
     */
    public function request_raw($protocol, $service, $data = null, $params = null) {
        $url = $this->config->naas_endpoint . $service;
        if ($params != null) {
            $query = self::query_string($params);
            if ($query !== '') {
                $url .= "?" . $query;
            }
        }

        $timeout = property_exists($this->config, "naas_timeout") ? $this->config->naas_timeout : 30;

        // Log the request and the connection settings. Never the configuration itself: it holds
        // the whole site configuration, database and NaaS passwords included.
        if ($this->debug) {
            debugging("NAAS: Connecting to " . $url, DEBUG_DEVELOPER);
            debugging("NAAS: Configuration: " . json_encode([
                'naas_endpoint' => $this->config->naas_endpoint,
                'naas_username' => $this->config->naas_username ?? null,
                'naas_structure_id' => $this->config->naas_structure_id ?? null,
                'naas_timeout' => $timeout,
                'naas_ssl_noverify' => !empty($this->config->naas_ssl_noverify),
            ], JSON_UNESCAPED_SLASHES), DEBUG_DEVELOPER);
        }

        // Allow the password to be supplied via environment variable so production
        // deployments can avoid storing the secret in the Moodle database.
        $password = getenv('NAAS_API_PASSWORD') ?: $this->config->naas_password;

        // SSL peer verification is enabled by default; disable only when explicitly
        // configured (e.g. local dev environments with self-signed certificates).
        $verifypeer = empty($this->config->naas_ssl_noverify);

        $curl = $this->new_curl();
        $headers = [];
        $options = [
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_USERPWD' => $this->config->naas_username . ":" . $password,
            'CURLOPT_CONNECTTIMEOUT' => 10, // Connection timeout.
            'CURLOPT_HTTPPROXYTUNNEL' => false,
            'CURLOPT_SSL_VERIFYPEER' => $verifypeer,
            'CURLOPT_TIMEOUT' => $timeout, // 30 seconds unless configured.
        ];

        if (property_exists($this->config, "naas_impersonate")) {
            $headers[] = "X-NaaS-Impersonate:" . $this->config->naas_impersonate;
        }

        if (property_exists($this->config, "wwwroot")) {
            $headers[] = "X-Host:" . $this->config->wwwroot;
        }

        // Set request method and data.
        $options['CURLOPT_CUSTOMREQUEST'] = $protocol;

        // Set custom headers.
        if (!empty($headers)) {
            $options['CURLOPT_HTTPHEADER'] = $headers;
        }

        $curl->setopt($options);

        // Log before making the request.
        if ($this->debug) {
            debugging("NAAS: About to make request.", DEBUG_DEVELOPER);
        }

        // Send the request.
        switch ($protocol) {
            case "GET":
                $response = $curl->get($url);
                break;
            case "POST":
                $response = $curl->post($url, json_encode($data));
                break;
            default:
                throw new \invalid_parameter_exception("Unsupported HTTP method: $protocol");
        }

        // Log after making the request.
        if ($this->debug) {
            debugging("NAAS: Request completed.", DEBUG_DEVELOPER);
        }

        $info = $curl->get_info();
        $code = $info['http_code'] ?? 0;
        $errno = $curl->get_errno();
        $error = $curl->error;

        $isnaasapi = false;
        if (method_exists($curl, 'getResponse')) {
            $responseheaders = $curl->getResponse();
            if (is_array($responseheaders)) {
                foreach ($responseheaders as $name => $value) {
                    if (strtolower((string) $name) === 'x-naas-api') {
                        $isnaasapi = true;
                        break;
                    }
                }
            }
        }

        if ($errno || $error) {
            $message = "Curl error: $error";
            if ($this->debug) {
                debugging("NAAS ERROR: $message (Code: $errno)", DEBUG_DEVELOPER);
            }

            throw new \moodle_exception(
                'error:proxy_naas_api:curl',
                'naas',
                '',
                $error,
                json_encode([
                    "errno" => $errno,
                    "error" => $error,
                    "url" => $url,
                ])
            );
        }

        if ($code < 200 || $code > 299) {
            if ($isnaasapi) {
                switch ($code) {
                    case 400:
                        $errormessage = "error:naas_api:bad_request";
                        // Surface a specific message when the configured institute
                        // (structure_id) is unknown, so the user gets actionable feedback.
                        $body = json_decode($response);
                        $naaserror = (is_object($body) && property_exists($body, "error_code"))
                            ? $body->error_code
                            : null;
                        if ($naaserror === "error_structure_not_found") {
                            $errormessage = "error:naas_api:invalid_structure";
                        } else if ($naaserror === "error_nugget_not_found") {
                            // Unpublished or deleted Nugget: say so instead of a generic failure.
                            $errormessage = "error_nugget_not_found";
                        }
                        break;
                    case 401:
                    case 403:
                        $errormessage = "error:naas_api:invalid_credentials";
                        break;
                    case 404:
                        $errormessage = "error:naas_api:not_found";
                        break;
                    default:
                        $errormessage = "error:naas_api:unknown";
                }
            } else {
                $errormessage = "error:naas_api:invalid_endpoint";
            }

            throw new \moodle_exception(
                $errormessage,
                'naas',
                '',
                null,
                json_encode([
                    "code" => $code,
                    "error" => $response,
                    "is_naas_api" => $isnaasapi,
                ])
            );
        }

        return $response;
    }

    /**
     * Query string of a request.
     *
     * A list (keys 0, 1, ...) becomes the same parameter repeated: producers=a&producers=b.
     * Each pair is encoded by http_build_query() (spaces as +, booleans as 1/0, null left out),
     * joined with '&' since Moodle sets arg_separator.output to '&amp;'.
     *
     * @param array $params
     * @return string
     */
    private static function query_string(array $params): string {
        $pairs = [];
        foreach ($params as $key => $value) {
            $values = (is_array($value) && $value === array_values($value)) ? $value : [$value];
            foreach ($values as $item) {
                $pair = http_build_query([$key => $item], '', '&');
                if ($pair !== '') {
                    $pairs[] = $pair;
                }
            }
        }
        return implode('&', $pairs);
    }

    /**
     * Send a request
     * @param string $protocol
     * @param string $service
     * @param array|object|null $data
     * @param array|null $params
     * @return mixed
     */
    public function request($protocol, $service, $data = null, $params = null) {
        $response = $this->request_raw($protocol, $service, $data, $params);
        $result = json_decode($response);
        return $this->handle_result($result);
    }

    /**
     * Handle the HTTP result
     * @param object $res
     * @return array|mixed
     */
    private function handle_result($res) {
        if ($res != null) {
            if (property_exists($res, "payload") && ($res->payload != null || is_array($res->payload))) {
                if ($this->debug) {
                    debugging("Payload: " . json_encode($res->payload, JSON_PRETTY_PRINT), DEBUG_DEVELOPER);
                }
                return $res->payload;
            } else if (property_exists($res, "error")) {
                if ($this->debug) {
                    debugging(get_string("error:naas_server", "naas"), DEBUG_NORMAL);
                    debugging(json_encode($res->error, JSON_PRETTY_PRINT), DEBUG_DEVELOPER);
                }
            } else {
                if ($this->debug) {
                    debugging(get_string("error:naas_server_unexpected", "naas"), DEBUG_NORMAL);
                }
            }
        } else {
            if ($this->debug) {
                debugging(get_string("error:naas_server_unexpected", "naas"), DEBUG_NORMAL);
            }
        }
        return $res;
    }

    /**
     * Retrieve the NAAS API info.
     * @return array|mixed
     */
    public function get_api_info() {
        $protocol = "GET";
        return $this->request($protocol, "");
    }

    /**
     * Retrieve the LTI config of a nugget from the NaaS.
     * @param string $nuggetid
     * @param string|null $structureid Institute the launch is for; the configured one when null
     * @return array|mixed
     */
    public function get_nugget_lti_config($nuggetid, $structureid = null) {
        if ($structureid == null) {
            $structureid = $this->config->naas_structure_id;
        }
        $protocol = "GET";
        $params = [ "structure_id" => $structureid ];
        $service = "/nuggets/" . rawurlencode($nuggetid) . "/lti";
        return $this->request($protocol, $service, null, $params);
    }

    /**
     * Retrieve data of a nugget from the NaaS.
     * @param string $nuggetid
     * @return array|mixed
     */
    public function get_nugget_data($nuggetid) {
        $protocol = "GET";
        $params = [ "nugget_id" => $nuggetid ];
        $service = "/nuggets/" . rawurlencode($nuggetid) . "/default_version";
        return $this->request($protocol, $service, null, $params);
    }

    /**
     * Search the catalogue: cards, facets and the names they show, in one NaaS call.
     *
     * @param array $params Search options; list values are sent as repeated parameters
     * @return string JSON body of GET /catalogue/search
     * @throws \moodle_exception error:naas_api:catalogue_unavailable when this NaaS has no catalogue routes
     */
    public function catalogue_search(array $params): string {
        try {
            return $this->request_raw('GET', '/catalogue/search', null, $params);
        } catch (\moodle_exception $e) {
            // A search has no resource to miss: a 404 means this NaaS has no such route.
            if ($e->errorcode === 'error:naas_api:not_found') {
                throw self::catalogue_unavailable($e);
            }
            throw $e;
        }
    }

    /**
     * Default version of a Nugget and the names it shows, in one NaaS call.
     *
     * @param string $nuggetid
     * @return string JSON body of GET /catalogue/nuggets/{id}: payload {nugget, entities}
     * @throws \moodle_exception error:naas_api:not_found (Nugget gone) or error:naas_api:catalogue_unavailable (no such route)
     */
    public function catalogue_nugget(string $nuggetid): string {
        try {
            return $this->request_raw('GET', '/catalogue/nuggets/' . rawurlencode($nuggetid));
        } catch (\moodle_exception $e) {
            // NaaS answers a missing Nugget with an empty 404, and a missing route with a problem document.
            if ($e->errorcode === 'error:naas_api:not_found' && self::error_body($e) !== '') {
                throw self::catalogue_unavailable($e);
            }
            throw $e;
        }
    }

    /**
     * The error raised when NaaS does not offer the catalogue routes this plugin needs.
     *
     * @param \moodle_exception $e The NaaS error, whose debug information is kept
     * @return \moodle_exception
     */
    private static function catalogue_unavailable(\moodle_exception $e): \moodle_exception {
        return new \moodle_exception('error:naas_api:catalogue_unavailable', 'naas', '', null, $e->debuginfo);
    }

    /**
     * Body of the NaaS answer an error carries in its debug information.
     *
     * @param \moodle_exception $e
     * @return string Trimmed body, '' when there is none
     */
    private static function error_body(\moodle_exception $e): string {
        $debug = json_decode((string) $e->debuginfo, true);
        return is_array($debug) ? trim((string) ($debug['error'] ?? '')) : '';
    }

    /**
     * Authenticate
     * @return array|mixed
     */
    public function get_connected_user() {
        $protocol = "GET";
        $service = "/auth";
        return $this->request($protocol, $service);
    }

    /**
     * Post an xAPI statements.
     * @param string $verb
     * @param int $versionid
     * @param object $data
     */
    public function post_xapi_statement($verb, $versionid, $data) {
        $protocol = "POST";
        $service = "/versions/{$versionid}/records/{$verb}";

        return $this->request($protocol, $service, ((array)$data));
    }
}
