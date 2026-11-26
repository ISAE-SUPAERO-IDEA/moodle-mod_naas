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
 * Tests for {@see \mod_naas\integration_code}.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;

require_once(__DIR__ . '/fixtures/testable_naas_client.php');
require_once(__DIR__ . '/fixtures/routing_naas_client.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\integration_code::class)]
/**
 * Tests for the integration code of a Nugget.
 *
 * @covers \mod_naas\integration_code
 */
final class integration_code_test extends advanced_testcase {
    /**
     * Plugin settings shared by the tests.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        set_config('naas_endpoint', 'https://api.example.test/api', 'naas');
        set_config('naas_username', 'user', 'naas');
        set_config('naas_password', 'secret', 'naas');
        set_config('naas_structure_id', 'struct-1', 'naas');
    }

    /**
     * The codes the NaaS author app shows for these titles (docs/NUGGET_INTEGRATION_CODE_DRUPAL.md of 2026-10-22).
     *
     * @return array
     */
    public static function title_provider(): array {
        return [
            ['Introduction to flight mechanics', '878569'],
            ['introduction to flight mechanics', '637587'],
            ['Introduction to flight mechanics ', '005099'],
            ['Hello World', '786068'],
            ["École d'été", '956553'],
            ['Aérodynamique : les bases', '678476'],
            ['Mécanique du vol — partie 1', '316475'],
            ['Mécanique du vol - partie 1', '256180'],
            ['日本語のタイトル', '292531'],
            ['a', '926610'],
        ];
    }

    /**
     * The code is computed from the exact title, as in the author app.
     *
     * @dataProvider title_provider
     * @param string $title
     * @param string $code
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('title_provider')]
    public function test_from_title_matches_the_author_app(string $title, string $code): void {
        $this->assertSame($code, integration_code::from_title($title));
        $this->assertTrue(integration_code::matches($title, $code));
    }

    public function test_matches_refuses_other_codes_and_empty_titles(): void {
        $this->assertFalse(integration_code::matches('Hello World', '786069'));
        $this->assertFalse(integration_code::matches('Hello World', '78606'));
        $this->assertFalse(integration_code::matches('Hello World', '786068 '));
        $this->assertFalse(integration_code::matches('Hello World', 'abcdef'));
        $this->assertFalse(integration_code::matches('', integration_code::from_title('')));
    }

    public function test_is_public_reads_every_form_of_true(): void {
        foreach ([true, 1, '1', 'true'] as $value) {
            $this->assertTrue(integration_code::is_public(['is_public' => $value]));
        }
        $this->assertTrue(integration_code::is_public((object) ['is_public' => true]));
        foreach ([false, 0, '0', 'false', null, ''] as $value) {
            $this->assertFalse(integration_code::is_public(['is_public' => $value]));
        }
        $this->assertFalse(integration_code::is_public([]));
    }

    public function test_is_required_follows_the_setting(): void {
        $this->assertFalse(integration_code::is_required());
        set_config('naas_require_integration_code', 1, 'naas');
        $this->assertTrue(integration_code::is_required());
    }

    public function test_nothing_is_checked_without_the_setting_or_a_new_nugget(): void {
        $this->assertTrue(integration_code::is_valid_selection('', 'n-1', ''));
        set_config('naas_require_integration_code', 1, 'naas');
        $this->assertTrue(integration_code::is_valid_selection('', '', ''));
        $this->assertTrue(integration_code::is_valid_selection('n-1', 'n-1', ''));
    }

    public function test_a_nugget_needs_its_code_unless_public(): void {
        set_config('naas_require_integration_code', 1, 'naas');
        $client = new testable_naas_client((object) get_config('naas'));
        $client->stubjson = json_encode(['payload' => ['nugget_id' => 'n-1', 'name' => 'Hello World']]);

        $this->assertTrue(integration_code::is_valid_selection('', 'n-1', '786068', $client));
        $this->assertTrue(integration_code::is_valid_selection('n-0', 'n-1', '786068', $client));
        $this->assertFalse(integration_code::is_valid_selection('', 'n-1', '000000', $client));
        $this->assertFalse(integration_code::is_valid_selection('', 'n-1', '', $client));

        $client->stubjson = json_encode(['payload' => ['nugget_id' => 'n-2', 'name' => 'Open', 'is_public' => true]]);
        $this->assertTrue(integration_code::is_valid_selection('', 'n-2', '', $client));
    }

    public function test_each_check_asks_naas_for_the_nugget(): void {
        set_config('naas_require_integration_code', 1, 'naas');
        $client = new testable_naas_client((object) get_config('naas'));
        $client->stubjson = json_encode(['payload' => ['nugget_id' => 'n-3', 'name' => 'a']]);

        $this->assertTrue(integration_code::is_valid_selection('', 'n-3', '926610', $client));
        $this->assertSame('/nuggets/n-3/default_version', $client->captured['service']);
        $client->captured = [];
        $this->assertFalse(integration_code::is_valid_selection('', 'n-3', '926611', $client));
        $this->assertSame('/nuggets/n-3/default_version', $client->captured['service'], 'no copy kept between two saves');
    }

    public function test_a_nugget_that_cannot_be_loaded_is_refused(): void {
        set_config('naas_require_integration_code', 1, 'naas');
        $client = new testable_naas_client((object) get_config('naas'));
        $client->stuberror = true;
        $this->assertFalse(integration_code::is_valid_selection('', 'n-4', '926610', $client));

        $client->stuberror = false;
        $client->stubjson = json_encode(['error' => ['code' => 404]]);
        $this->assertFalse(integration_code::is_valid_selection('', 'n-4', '926610', $client));
        $this->assertSame('error:invalid_integration_code', integration_code::selection_error('', 'n-4', '926610', $client));
    }

    /**
     * selection_error() accepts what is_valid_selection() accepts, and names the reason of a refusal.
     */
    public function test_selection_error_names_a_wrong_code(): void {
        $this->assertNull(integration_code::selection_error('', 'n-1', ''));
        set_config('naas_require_integration_code', 1, 'naas');
        $this->assertNull(integration_code::selection_error('n-1', 'n-1', ''));
        $client = new testable_naas_client((object) get_config('naas'));
        $client->stubjson = json_encode(['payload' => ['nugget_id' => 'n-1', 'name' => 'Hello World']]);

        $this->assertNull(integration_code::selection_error('', 'n-1', '786068', $client));
        $this->assertSame('error:invalid_integration_code', integration_code::selection_error('', 'n-1', '000000', $client));
    }

    /**
     * NaaS errors and whether each one judges the code.
     *
     * @return array
     */
    public static function naas_error_provider(): array {
        return [
            'unpublished Nugget' => ['error_nugget_not_found', 'error:invalid_integration_code'],
            'unknown Nugget' => ['error:naas_api:not_found', 'error:invalid_integration_code'],
            'invalid Nugget id' => ['error:naas_api:bad_request', 'error:invalid_integration_code'],
            'unreachable' => ['error:proxy_naas_api:curl', 'error:integration_code_unchecked'],
            'server error' => ['error:naas_api:unknown', 'error:integration_code_unchecked'],
            'wrong credentials' => ['error:naas_api:invalid_credentials', 'error:integration_code_unchecked'],
            'wrong endpoint' => ['error:naas_api:invalid_endpoint', 'error:integration_code_unchecked'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('naas_error_provider')]
    /**
     * A code is judged wrong only when NaaS answered; when NaaS could not answer, the teacher is told to save again.
     *
     * @dataProvider naas_error_provider
     * @param string $naaserror
     * @param string $expected
     */
    public function test_selection_error_tells_a_naas_failure_from_a_wrong_code(string $naaserror, string $expected): void {
        set_config('naas_require_integration_code', 1, 'naas');
        $client = new routing_naas_client(function () use ($naaserror): string {
            throw routing_naas_client::naas_error($naaserror);
        });

        $this->assertSame($expected, integration_code::selection_error('', 'n-5', '926610', $client));
        $this->assertFalse(integration_code::is_valid_selection('', 'n-5', '926610', $client));
        $this->assertSame(['/nuggets/n-5/default_version', '/nuggets/n-5/default_version'], $client->services());
    }
}
