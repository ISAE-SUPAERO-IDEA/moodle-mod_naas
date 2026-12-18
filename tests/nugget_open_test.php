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
 * Tests for {@see \mod_naas\nugget_open}.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_naas;

use advanced_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_naas\nugget_open::class)]
/**
 * The one-minute cache of what NaaS returns when an activity opens.
 *
 * NaaS is never reached: the client is a PHPUnit mock.
 *
 * @package    mod_naas
 * @copyright  2026 onwards ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_naas\nugget_open
 */
final class nugget_open_test extends advanced_testcase {
    /** What naas_client::catalogue_nugget() returns for n-1, with spaces the cache must not keep. */
    private const BODY = '{ "payload" : {"nugget":{"nugget_id":"n-1","version_id":"v-1"},'
        . '"entities":{"domains":{"aero":{"label":"Aéro"}}}}}';

    /**
     * Fresh MUC area for each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        \cache::make('mod_naas', nugget_open::CACHE_AREA)->purge();
    }

    /**
     * Plugin settings of one site.
     *
     * @param string $structureid
     * @return object
     */
    private static function config(string $structureid = 'inst-1'): object {
        return (object) [
            'naas_endpoint' => 'https://api.naas.example/api',
            'naas_username' => 'moodle',
            'naas_structure_id' => $structureid,
        ];
    }

    /**
     * The area is declared with a one-minute lifetime.
     */
    public function test_cache_area_lives_one_minute(): void {
        global $CFG;
        $definitions = [];
        require($CFG->dirroot . '/mod/naas/db/caches.php');
        $this->assertSame(60, $definitions[nugget_open::CACHE_AREA]['ttl']);
        $this->assertSame(\cache_store::MODE_APPLICATION, $definitions[nugget_open::CACHE_AREA]['mode']);
        foreach (['catalogue_snapshot', 'search_results', 'nugget_documents', 'vocabulary_entries', 'media'] as $removed) {
            $this->assertArrayNotHasKey($removed, $definitions);
        }
    }

    /**
     * A miss asks NaaS and keeps the compacted body; the next opening reads it back without NaaS.
     */
    public function test_catalogue_json_miss_then_hit(): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->once())->method('catalogue_nugget')->with('n-1')->willReturn(self::BODY);

        $first = nugget_open::catalogue_json('n-1', self::config(), $naas);
        $second = nugget_open::catalogue_json('n-1', self::config(), $naas);

        $compact = '{"payload":{"nugget":{"nugget_id":"n-1","version_id":"v-1"},'
            . '"entities":{"domains":{"aero":{"label":"Aéro"}}}}}';
        $this->assertSame($compact, $first);
        $this->assertSame($first, $second);
    }

    /**
     * nugget() reads the default version out of the shared body, so the learner page and the launch share one call.
     */
    public function test_nugget_shares_the_catalogue_body(): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->once())->method('catalogue_nugget')->willReturn(self::BODY);

        nugget_open::catalogue_json('n-1', self::config(), $naas);
        $nugget = nugget_open::nugget('n-1', self::config(), $naas);

        $this->assertEquals((object) ['nugget_id' => 'n-1', 'version_id' => 'v-1'], $nugget);
    }

    /**
     * Without a Nugget in the answer, nugget() returns null.
     */
    public function test_nugget_is_null_without_a_nugget(): void {
        $naas = $this->createMock(naas_client::class);
        $naas->method('catalogue_nugget')->willReturnMap([
            ['gone', '{"error":"gone"}'],
            ['flat', '{"nugget_id":"flat"}'],
            ['text', 'not json'],
        ]);

        $this->assertNull(nugget_open::nugget('gone', self::config(), $naas));
        $this->assertNull(nugget_open::nugget('flat', self::config(), $naas));
        $this->assertNull(nugget_open::nugget('text', self::config(), $naas));
    }

    /**
     * A NaaS failure is not kept: the next opening asks again.
     */
    public function test_catalogue_json_failure_is_not_cached(): void {
        $naas = $this->createMock(naas_client::class);
        $calls = 0;
        $naas->expects($this->exactly(2))->method('catalogue_nugget')->willReturnCallback(function () use (&$calls) {
            if (++$calls === 1) {
                throw new \moodle_exception('error:naas_api:unknown', 'naas');
            }
            return self::BODY;
        });

        try {
            nugget_open::catalogue_json('n-1', self::config(), $naas);
            $this->fail('The NaaS failure must reach the caller');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:naas_api:unknown', $e->errorcode);
        }
        $this->assertStringContainsString('"v-1"', nugget_open::catalogue_json('n-1', self::config(), $naas));
    }

    /**
     * 2xx answers without a Nugget, which must not break the Nugget for a minute.
     *
     * @return array
     */
    public static function unusable_body_provider(): array {
        return [
            'empty' => [''],
            'HTML' => ['<html><body>Maintenance</body></html>'],
            'null payload' => ['{"payload":null}'],
            'null nugget' => ['{"payload":{"nugget":null,"entities":{}}}'],
            'nugget not an object' => ['{"payload":{"nugget":"n-1"}}'],
            'payload not an object' => ['{"payload":"n-1"}'],
            'no payload' => ['{"nugget":{"nugget_id":"n-1"}}'],
            'list' => ['[1,2]'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_body_provider')]
    /**
     * A body without a Nugget is returned but not kept: the next opening asks NaaS again.
     *
     * @dataProvider unusable_body_provider
     * @param string $body
     */
    public function test_catalogue_json_body_without_a_nugget_is_not_cached(string $body): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->exactly(2))->method('catalogue_nugget')->willReturn($body);

        $expected = external\naas_external_base::sanitise_json_response($body);
        $this->assertSame($expected, nugget_open::catalogue_json('n-1', self::config(), $naas));
        $this->assertSame($expected, nugget_open::catalogue_json('n-1', self::config(), $naas));
    }

    /**
     * A usable LTI configuration is kept and read back as the same object.
     */
    public function test_lti_miss_then_hit(): void {
        $lti = (object) ['url' => 'https://player.example/lti', 'key' => 'k', 'secret' => 's'];
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->once())->method('get_nugget_lti_config')->with('n-1')->willReturn($lti);

        $this->assertSame($lti, nugget_open::lti('n-1', self::config(), $naas));
        $this->assertEquals($lti, nugget_open::lti('n-1', self::config(), $naas));
    }

    /**
     * An error, a missing URL or no answer at all is returned but asked again next time.
     *
     * @return array
     */
    public static function unusable_lti_provider(): array {
        return [
            'error' => [(object) ['error' => 'not licensed', 'url' => 'https://player.example/lti']],
            'no url' => [(object) ['key' => 'k', 'secret' => 's']],
            'empty url' => [(object) ['url' => '', 'key' => 'k']],
            'null' => [null],
            'not an object' => [['url' => 'https://player.example/lti']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_lti_provider')]
    /**
     * An LTI answer that cannot launch is not cached.
     *
     * @dataProvider unusable_lti_provider
     * @param mixed $answer
     */
    public function test_lti_unusable_answer_is_not_cached($answer): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->exactly(2))->method('get_nugget_lti_config')->willReturn($answer);

        $this->assertSame($answer, nugget_open::lti('n-1', self::config(), $naas));
        $this->assertSame($answer, nugget_open::lti('n-1', self::config(), $naas));
    }

    /**
     * Each institute, NaaS account and NaaS server has its own entries: an LTI signed for one is never served to another.
     */
    public function test_keys_are_scoped_by_connection_and_institute(): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->exactly(4))->method('get_nugget_lti_config')->willReturnCallback(function () {
            return (object) ['url' => 'https://player.example/lti', 'key' => 'k', 'secret' => 's'];
        });
        $naas->expects($this->exactly(2))->method('catalogue_nugget')->willReturn(self::BODY);

        $base = self::config('inst-1');
        $otherinstitute = self::config('inst-2');
        $otheraccount = (object) (['naas_username' => 'other'] + (array) $base);
        $otherserver = (object) (['naas_endpoint' => 'https://other.example/api'] + (array) $base);
        foreach ([$base, $otherinstitute, $otheraccount, $otherserver, $base] as $config) {
            nugget_open::lti('n-1', $config, $naas);
        }
        nugget_open::catalogue_json('n-1', $base, $naas);
        nugget_open::catalogue_json('n-1', $otherinstitute, $naas);
        nugget_open::catalogue_json('n-1', $base, $naas);
    }

    /**
     * The Nugget and its LTI configuration never share an entry, and neither do two Nuggets.
     */
    public function test_keys_are_scoped_by_kind_and_nugget(): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->exactly(2))->method('catalogue_nugget')->willReturn(self::BODY);
        $naas->expects($this->once())->method('get_nugget_lti_config')
            ->willReturn((object) ['url' => 'https://player.example/lti']);

        nugget_open::catalogue_json('n-1', self::config(), $naas);
        $this->assertEquals((object) ['url' => 'https://player.example/lti'], nugget_open::lti('n-1', self::config(), $naas));
        nugget_open::catalogue_json('n-2', self::config(), $naas);
    }

    /**
     * A config without the connection settings still gets a key.
     */
    public function test_key_tolerates_missing_settings(): void {
        $naas = $this->createMock(naas_client::class);
        $naas->expects($this->once())->method('catalogue_nugget')->willReturn(self::BODY);

        nugget_open::catalogue_json('n-1', (object) [], $naas);
        nugget_open::catalogue_json('n-1', (object) [], $naas);
    }
}
