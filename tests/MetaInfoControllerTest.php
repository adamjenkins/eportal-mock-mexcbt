<?php
// This file is part of eportal-mock-mexcbt.
//
// eportal-mock-mexcbt is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// eportal-mock-mexcbt is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with eportal-mock-mexcbt.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for the question-metadata API.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Config;
use MockMexcbt\Tests\Support\Harness;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class MetaInfoControllerTest extends TestCase {
    public function test_shape_matches_appx9_keys(): void {
        $h = new Harness();
        $res = $h->call('GET', '/mjk/apis/getMetaInfo', ['delivery_id' => Harness::DELIVERY, 'need_interaction' => 'true'],
            [], ['Authorization' => 'Bearer ' . $h->token(Config::SCOPE_TESTMETA)]);
        $this->assertSame(200, $res->status);
        $doc = $res->decoded();
        $sample = Harness::fixture('v6-appx9');
        $this->assertSame(array_keys($sample), array_keys($doc));
        $this->assertSame(array_keys($sample['item_meta_list'][0]), array_keys($doc['item_meta_list'][0]));
        $this->assertCount(4, $doc['item_meta_list']);
        $this->assertSame('8260263111100000', $doc['item_meta_list'][0]['i_translation_cd_1']);
        $this->assertNotEmpty($doc['item_meta_list'][0]['interaction_meta_list']);
        $h->cleanup();
    }

    public function test_errors(): void {
        $tmp = new Harness();
        $tests = [$tmp->app->config->tests()[0]];
        $tmp->cleanup();
        $tests[0]['metadata_public'] = false;
        $h = new Harness(['tests' => $tests]);
        $auth = ['Authorization' => 'Bearer ' . $h->token(Config::SCOPE_TESTMETA)];
        $this->assertSame(406, $h->call('GET', '/mjk/apis/getMetaInfo', ['delivery_id' => Harness::DELIVERY], [], $auth)->status);
        $this->assertSame(400, $h->call('GET', '/mjk/apis/getMetaInfo', [], [], $auth)->status);
        $this->assertSame(400, $h->call('GET', '/mjk/apis/getMetaInfo', ['delivery_id' => 'x'], [], $auth)->status);
        $this->assertSame(403, $h->call('GET', '/mjk/apis/getMetaInfo', ['delivery_id' => Harness::DELIVERY], [],
            ['Authorization' => 'Bearer ' . $h->token(Config::SCOPE_STUDYLOG)])->status);
        $h->cleanup();
    }
}
