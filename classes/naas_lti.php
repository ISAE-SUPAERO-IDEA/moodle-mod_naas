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
 * Moodle Nugget Plugin : LTI connector
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 */
namespace mod_naas;

/**
 * LTI connector
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 */
class naas_lti {
    /**
     * Launch LTI content.
     * @param int $naasinstanceid
     * @param string $language
     * @param naas_client|null $client Optional client. Tests pass a double so launch stays offline.
     * @return string HTML for the launch form, or an inline error
     * @throws \Random\RandomException
     */
    public static function lti_launch($naasinstanceid, $language = "", ?naas_client $client = null) {
        global $PAGE;
        global $DB;
        global $CFG;
        global $USER;
        global $OUTPUT;
        $cm = get_coursemodule_from_id('naas', $naasinstanceid, 0, false, MUST_EXIST);
        $naasinstance = $DB->get_record('naas', ['id' => $cm->instance], '*', MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);

        // Learners cannot start another attempt once every allowed attempt received its outcome.
        // Users who can edit the activity (teachers) preview it without limit, like mod_quiz.
        if (
            attempts::is_exhausted((int) $naasinstance->attempts, $cm->id, $USER->id)
            && !has_capability('mod/naas:addinstance', $context)
        ) {
            return $OUTPUT->notification(get_string('nomoreattempts', 'naas'), \core\output\notification::NOTIFY_ERROR);
        }

        // Retrieve LTI config from NaaS server.
        $config = (object) array_merge((array) \get_config('naas'), (array) $CFG);
        if ($client === null) {
            $client = \mod_naas\naas_client::create($config);
        }
        // Any NaaS API failure here (eg. an invalid institute / structure_id) must be
        // rendered as a clean inline message in place of the nugget, not bubble up as
        // Moodle's raw exception page.
        try {
            // Shared for a minute with every learner opening this Nugget (and with the learner page).
            $nuggetdata = nugget_open::nugget((string) $naasinstance->nugget_id, $config, $client);
            $nuggetconfig = nugget_open::lti((string) $naasinstance->nugget_id, $config, $client);
            if (
                $language != ""
                && isset($nuggetdata)
                && is_object($nuggetdata)
                && property_exists($nuggetdata, 'multilanguages')
            ) {
                $matchingnugget = null;
                foreach ($nuggetdata->multilanguages as $item) {
                    if (isset($item->language) && $item->language === $language) {
                        $matchingnugget = $item;
                        break;
                    }
                }
                if ($matchingnugget != null && isset($matchingnugget->nugget_id)) {
                    $nuggetconfig = nugget_open::lti((string) $matchingnugget->nugget_id, $config, $client);
                }
            }
        } catch (\moodle_exception $e) {
            // Expected when the site has no valid NaaS login. Render it inline.
            // debugging() would fail Behat, which treats this page as a smoke test.
            return self::render_launch_error($e->getMessage());
        }

        // No Nugget in the NaaS answer: nothing to launch (and no version to sign).
        if ($nuggetdata === null || $nuggetconfig == null || isset($nuggetconfig->error)) {
            $errormessage = get_string("cannot_get_nugget", "naas");
            return $OUTPUT->notification($errormessage, \core\output\notification::NOTIFY_ERROR);
        }

        // Skip when this request already selected the same course.
        // Calling set_course() again throws once the theme has been initialised.
        if ((int) $PAGE->course->id !== (int) $course->id) {
            $PAGE->set_course($course);
        }

        // See: https://moodle.org/mod/forum/discuss.php?d=335734.
        // Configure launch data.
        $launchurl = clean_param($nuggetconfig->url, PARAM_URL);
        if (empty($launchurl)) {
            $errormessage = get_string("cannot_get_nugget", "naas");
            return $OUTPUT->notification($errormessage, \core\output\notification::NOTIFY_ERROR);
        }
        $key = $nuggetconfig->key;
        $secret = $nuggetconfig->secret;

        // To store in database: user id, activity id, secret.
        $userid = $USER->id;
        $activityid = $cm->id;
        $sourcedid = bin2hex(random_bytes(16)); // 16 bytes to obtain a 32-character hexadecimal string.

        // Insert a record in the database. It becomes a completed attempt once NaaS posts the
        // outcome for this sourced id (see \mod_naas\attempts); a bare launch counts for nothing.
        $newrecord = new \stdClass();
        $newrecord->user_id = $userid;
        $newrecord->activity_id = $activityid;
        $newrecord->sourced_id = $sourcedid;
        $newrecord->date_added = time(); // UNIX timestamp format.
        $DB->insert_record('naas_activity_outcome', $newrecord);

        $now = new \DateTime();

        $secret = urlencode($secret) . "&";
        $resourcelinkid = base64_encode(
            hash_hmac(
                "sha1",
                $_SERVER['SERVER_NAME'] . $USER->email . $nuggetdata->version_id,
                $secret,
                false
            )
        );

        $custom = self::lti_custom_options($config);

        $launchdata = [
            "lti_version" => "LTI-1p0",
            "lti_message_type" => "basic-lti-launch-request",

            "oauth_callback" => "about:blank",
            "oauth_consumer_key" => $key,
            "oauth_version" => "1.0",
            "oauth_nonce" => uniqid('', true),
            "oauth_timestamp" => $now->getTimestamp(),
            "oauth_signature_method" => "HMAC-SHA1",

            "context_id" => $cm->id,

            "lis_result_sourcedid" => $sourcedid,
            "lis_outcome_service_url" => $CFG->wwwroot . "/mod/naas/outcome.php?id=" . $cm->id,
            "resource_link_id" => $resourcelinkid,
            // Learner interface language, so naas_api can resolve ui_language.
            "launch_presentation_locale" => current_language(),
            "custom_naas" => json_encode($custom),
        ];

        // Personalised session only when both options are on; with either one off the
        // learner stays anonymous on NaaS, as the Privacy section of the settings says.
        if (!empty($config->naas_privacy_learner_name) && !empty($config->naas_privacy_learner_mail)) {
            $launchdata["lis_person_name_full"] = $USER->firstname . " " . $USER->lastname;
            $launchdata["lis_person_contact_email_primary"] = $USER->email;
        }

        // LTI.
        // Basic LTI uses OAuth to sign requests.
        // OAuth Core 1.0 spec: http://oauth.net/core/1.0/.

        // In OAuth, request parameters must be sorted by name.
        $launchdatakeys = array_keys($launchdata);
        sort($launchdatakeys);

        // Compute launch parameters.
        $launchparams = [];
        foreach ($launchdatakeys as $key) {
            array_push($launchparams, $key . "=" . rawurlencode($launchdata[$key]));
        }
        $basestring = "POST&" . urlencode($launchurl) . "&" . rawurlencode(implode("&", $launchparams));

        $signature = base64_encode(hash_hmac("sha1", $basestring, $secret, true));

        // Session php variable avec le resource_link_id.
        $_SESSION["resource_link_id"] = $resourcelinkid;

        // Render the LTI launch form.
        $launchdata['oauth_signature'] = $signature;

        $fields = [];
        foreach ($launchdata as $key => $value) {
            $fields[] = [
                'name' => $key,
                'value' => $value,
            ];
        }

        $form = new \mod_naas\output\lti_launch_form($launchurl, $fields);
        return $OUTPUT->render_from_template('mod_naas/lti_launch_form', $form->export_for_template($OUTPUT));
    }

    /**
     * Options sent to NaaS as the LTI custom_naas JSON body.
     *
     * NaaS copies this object onto the learner session. feature.nugbot is read
     * as a boolean when the player decides whether to load nugbot.js.
     *
     * @param object $config Plugin config merged with $CFG
     * @return array
     */
    public static function lti_custom_options(object $config): array {
        global $CFG;

        return [
            'hostname' => $CFG->wwwroot,
            'is_authenticated' => true,
            'css' => $config->naas_css ?? '',
            'feedback' => (!empty($config->naas_feedback) && (string) $config->naas_feedback === '1') ? 'on' : 'off',
            'feature.nugbot' => !empty($config->naas_nugbot) && (string) $config->naas_nugbot === '1',
        ];
    }

    /**
     * Render a NaaS API failure as a core error notification in place of the nugget.
     *
     * The naas-launch-error class lets Behat and tests tell this case apart.
     *
     * @param string $message Plain-text message, escaped here.
     * @return string
     */
    private static function render_launch_error(string $message): string {
        global $PAGE;
        $notification = new \core\output\notification(s($message), \core\output\notification::NOTIFY_ERROR);
        $notification->set_show_closebutton(false);
        $notification->set_extra_classes(['naas-launch-error']);
        // Render the template directly: the CLI renderer used by PHPUnit and cron
        // would otherwise print plain text and drop the marker class.
        $renderer = $PAGE->get_renderer('core');
        return $renderer->render_from_template(
            $notification->get_template_name(),
            $notification->export_for_template($renderer)
        );
    }
}
