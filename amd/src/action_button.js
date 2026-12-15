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
 * Action buttons of the plugin settings page (Test connection).
 *
 * The button carries the web service, the result region, the string keys and
 * the settings to send in data attributes (see templates/admin_action_button.mustache).
 *
 * @module     mod_naas/action_button
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('mod_naas/action_button', ['core/ajax', 'core/str'], function(Ajax, Str) {

    /**
     * User-facing text from a Moodle ajax exception. Never returns debuginfo.
     *
     * @param {*} error
     * @return {string}
     */
    function getUserMessage(error) {
        if (!error) {
            return '';
        }
        if (typeof error === 'string') {
            return error;
        }
        if (typeof error.error === 'string' && error.error !== '') {
            return error.error;
        }
        if (typeof error.message === 'string' && error.message !== '') {
            return error.message;
        }
        return '';
    }

    /**
     * Show a status banner in the result region using textContent (no HTML).
     *
     * @param {HTMLElement} resultDiv
     * @param {string} cssClass
     * @param {string} message
     */
    function showResult(resultDiv, cssClass, message) {
        resultDiv.className = 'connection-result mt-2 ' + cssClass;
        resultDiv.textContent = message;
        resultDiv.hidden = false;
    }

    /**
     * Show a failure banner. Falls back if the language string cannot be loaded.
     *
     * @param {HTMLElement} resultDiv
     * @param {*} error
     * @param {string} stringKey
     * @return {Promise<null>}
     */
    function showFailure(resultDiv, error, stringKey) {
        const detail = getUserMessage(error);
        return Str.get_string(stringKey, 'naas')
            .catch(function() {
                return '';
            })
            .then(function(failedMessage) {
                showResult(resultDiv, 'alert alert-danger', detail || failedMessage || 'Failed!');
                return null;
            });
    }

    /**
     * Arguments of the web service: the settings named by data-fields, as the page
     * shows them, saved or not.
     *
     * A setting without an editable field (forced in config.php) is left out, so the
     * server keeps its saved value.
     *
     * @param {HTMLElement} button
     * @return {Object}
     */
    function readArgs(button) {
        if (!button.dataset.fields) {
            return {};
        }
        const fields = JSON.parse(button.dataset.fields);
        const settings = {};
        Object.keys(fields).forEach(function(setting) {
            // A checkbox comes after a hidden field of the same name that holds its "off" value.
            const inputs = Array.prototype.filter.call(document.getElementsByName(fields[setting]), function(input) {
                return input.type !== 'hidden' && !input.disabled;
            });
            if (!inputs.length) {
                return;
            }
            const input = inputs[0];
            if (input.type === 'checkbox') {
                settings[setting] = input.checked ? '1' : '0';
            } else {
                settings[setting] = input.value;
            }
        });
        return {settings: settings};
    }

    return {
        /**
         * Bind one action button.
         *
         * @param {string} buttonId HTML id of the button rendered by admin_action_button.
         */
        init: function(buttonId) {
            const button = document.getElementById(buttonId);
            if (!button || button.dataset.naasBound) {
                return;
            }
            const resultDiv = document.getElementById(button.dataset.resultId);
            const methodname = button.dataset.methodname;
            if (!resultDiv || !methodname) {
                return;
            }
            button.dataset.naasBound = '1';

            let inFlight = false;

            button.addEventListener('click', function(e) {
                e.preventDefault();
                if (inFlight) {
                    return;
                }

                inFlight = true;
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');

                const originalLabel = button.textContent;
                const testingLabel = button.getAttribute('data-testing-label');
                if (testingLabel) {
                    button.textContent = testingLabel;
                }

                resultDiv.className = 'connection-result mt-2';
                resultDiv.textContent = '';
                resultDiv.hidden = true;

                const reset = function() {
                    inFlight = false;
                    button.disabled = false;
                    button.removeAttribute('aria-busy');
                    button.textContent = originalLabel;
                };

                Ajax.call([{
                    methodname: methodname,
                    args: readArgs(button),
                }])[0]
                    .then(function() {
                        return Str.get_string(button.dataset.successString, 'naas');
                    })
                    .then(function(successString) {
                        showResult(resultDiv, 'alert alert-success', successString);
                        return null;
                    })
                    .catch(function(error) {
                        return showFailure(resultDiv, error, button.dataset.failureString);
                    })
                    .always(reset)
                    // End on catch so the Moodle 4.1 promise lint accepts the chain.
                    .catch(function() {
                        return null;
                    });
            });
        }
    };
});
