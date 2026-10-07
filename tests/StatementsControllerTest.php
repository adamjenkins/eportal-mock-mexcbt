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
 * Tests for the study-log statements API (since required/inclusive, cursor paging).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Config;
use MockMexcbt\Tests\Support\Harness;
use MockMexcbt\Util;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class StatementsControllerTest extends TestCase {
    /** @var Harness Harness. */
    private Harness $h;

    protected function setUp(): void {
        $this->h = new Harness();
    }

    protected function tearDown(): void {
        $this->h->cleanup();
    }

    /**
     * Seeds the 資料8 samples one second apart, starting at $startms.
     *
     * @param int $startms First stored time.
     * @return array<int,string> Statement ids in stored order.
     */
    private function seed(int $startms): array {
        $ids = [];
        $i = 0;
        foreach (glob(__DIR__ . '/fixtures/v6-appx8_*.json') as $file) {
            $statement = json_decode((string) file_get_contents($file), true);
            $this->h->app->store->add_statement($statement, $startms + 1000 * $i++);
            $ids[] = $statement['id'];
        }
        return $ids;
    }

    /**
     * GET with a bearer token.
     *
     * @param array<string,mixed> $query Query.
     * @param string|null $token Token (null = a fresh full-scope token).
     * @return \MockMexcbt\Http\Response
     */
    private function get(array $query, ?string $token = null) {
        return $this->h->call('GET', '/v2/xAPI/statements', $query, [], [
            'Authorization' => 'Bearer ' . ($token ?? $this->h->token()),
            'X-Experience-API-Version' => '1.0.3',
        ]);
    }

    public function test_since_is_required(): void {
        $res = $this->get([]);
        $this->assertSame(400, $res->status);
        $this->assertSame('1.0.3', $res->headers['X-Experience-API-Version']);
    }

    public function test_auth_required_and_scope_checked(): void {
        $res = $this->h->call('GET', '/v2/xAPI/statements', ['since' => '2020-01-01T00:00:00.000']);
        $this->assertSame(401, $res->status);
        $res = $this->get(['since' => '2020-01-01T00:00:00.000'], $this->h->token(Config::SCOPE_TESTMETA));
        $this->assertSame(403, $res->status);
        $res = $this->get(['since' => '2020-01-01T00:00:00.000'], 'not-a-token');
        $this->assertSame(401, $res->status);
    }

    public function test_since_and_until_are_inclusive(): void {
        $start = $this->h->ms - 60_000;
        $ids = $this->seed($start);
        $res = $this->get(['since' => Util::iso_ms($start + 1000, false), 'until' => Util::iso_ms($start + 3000, false)]);
        $this->assertSame(200, $res->status);
        $body = $res->decoded();
        $this->assertSame(array_slice($ids, 1, 3), array_column($body['statements'], 'id'));
        $this->assertArrayNotHasKey('more', $body);
        $this->assertSame(Util::iso_ms($start + 1000), $body['statements'][0]['stored']);
        $this->assertArrayHasKey('X-Experience-API-Consistent-Through', $res->headers);
    }

    public function test_cursor_paging_with_absolute_more(): void {
        $start = $this->h->ms - 60_000;
        $ids = $this->seed($start);
        $this->assertCount(6, $ids);
        $seen = [];
        $query = ['since' => Util::iso_ms($start), 'limit' => '4'];
        $pages = 0;
        while (true) {
            $body = $this->get($query)->decoded();
            $pages++;
            $seen = array_merge($seen, array_column($body['statements'], 'id'));
            if (!isset($body['more'])) {
                break;
            }
            $this->assertStringStartsWith(Harness::BASE . '/v2/xAPI/statements?', $body['more']);
            parse_str((string) parse_url($body['more'], PHP_URL_QUERY), $query);
            $this->assertArrayHasKey('cursor', $query);
            $this->assertSame('4', $query['limit']);
        }
        $this->assertSame(2, $pages);
        $this->assertSame($ids, $seen);
    }

    public function test_tampered_cursor_rejected(): void {
        $this->seed($this->h->ms - 60_000);
        $res = $this->get(['since' => '2000-01-01T00:00:00.000Z', 'cursor' => '%%%']);
        $this->assertSame(400, $res->status);
    }

    public function test_limit_zero_and_over_max_mean_server_max(): void {
        $this->seed($this->h->ms - 60_000);
        foreach (['0', '5000'] as $limit) {
            $body = $this->get(['since' => '2000-01-01T00:00:00.000Z', 'limit' => $limit])->decoded();
            $this->assertCount(6, $body['statements']);
            $this->assertArrayNotHasKey('more', $body);
        }
        $this->assertSame(400, $this->get(['since' => '2000-01-01T00:00:00.000Z', 'limit' => '-1'])->status);
    }

    public function test_statements_not_yet_available_are_hidden(): void {
        $statement = Harness::fixture('v6-appx8_p147-148');
        $this->h->app->store->add_statement($statement, $this->h->ms + 5000);
        $body = $this->get(['since' => '2000-01-01T00:00:00.000Z'])->decoded();
        $this->assertSame([], $body['statements']);
        $this->h->ms += 5000;
        $body = $this->get(['since' => '2000-01-01T00:00:00.000Z'])->decoded();
        $this->assertCount(1, $body['statements']);
    }

    public function test_head_returns_headers(): void {
        $res = $this->h->call('HEAD', '/v2/xAPI/statements', ['since' => '2000-01-01T00:00:00.000Z'], [],
            ['Authorization' => 'Bearer ' . $this->h->token()]);
        $this->assertSame(200, $res->status);
        $this->assertSame('1.0.3', $res->headers['X-Experience-API-Version']);
    }
}
