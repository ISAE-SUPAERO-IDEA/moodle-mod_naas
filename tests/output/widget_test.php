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
 * Unit tests for mod_naas\output\widget.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas\output;

use advanced_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\output\widget::class)]
/**
 * Tests for the widget configuration exported to window.NAAS.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\output\widget
 */
final class widget_test extends advanced_testcase {
    /**
     * Decoded window.NAAS configuration for a component.
     *
     * @param string $component
     * @return array
     */
    private function exported_config(string $component): array {
        global $PAGE;
        $widget = new widget('nugget-1', SITEID, null, $component);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));
        $config = json_decode($data->config, true);
        $this->assertIsArray($config);
        return $config;
    }

    /**
     * The catalogue is searched live: no form or learner page carries a copy of it.
     */
    public function test_no_catalogue_snapshot_is_exported(): void {
        $this->resetAfterTest(true);

        foreach (['NuggetSearchWidget', 'NuggetView'] as $component) {
            $this->assertArrayNotHasKey('catalogue_snapshot', $this->exported_config($component));
        }
    }

    /**
     * The browser loads NaaS images through media.php: it no longer gets the NaaS API URL.
     */
    public function test_naas_endpoint_is_not_exported(): void {
        $this->resetAfterTest(true);
        set_config('naas_endpoint', 'https://api.naas.example/api', 'naas');

        foreach (['NuggetSearchWidget', 'NuggetView'] as $component) {
            $config = $this->exported_config($component);
            $this->assertArrayNotHasKey('naas_endpoint', $config);
        }
    }

    /**
     * The About sheet gets the configured institute, to show its licence.
     */
    public function test_structure_id_is_exported_for_the_about_sheet(): void {
        $this->resetAfterTest(true);
        set_config('naas_structure_id', 'institute-42', 'naas');

        $config = $this->exported_config('NuggetSearchWidget');

        $this->assertSame('institute-42', $config['structure_id']);
        $this->assertSame('Commercial use', $config['labels']['metadata']['license_right_co']);
        $this->assertSame('Producer', $config['labels']['metadata']['producer']);
    }

    /**
     * The completion modal shows the rating only when "Allow learners to rate Nuggets" is on.
     */
    public function test_rating_enabled_follows_the_feedback_setting(): void {
        $this->resetAfterTest(true);

        set_config('naas_feedback', '1', 'naas');
        $this->assertTrue($this->exported_config('NuggetView')['rating_enabled']);

        set_config('naas_feedback', '0', 'naas');
        $this->assertFalse($this->exported_config('NuggetView')['rating_enabled']);

        unset_config('naas_feedback', 'naas');
        $this->assertFalse($this->exported_config('NuggetView')['rating_enabled']);
    }
}
