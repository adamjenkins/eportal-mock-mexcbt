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
 * Tests for the `/_mock/*` endpoints: the access guard, statement seeding and reset.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Tests\Support\Harness;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 *
 * The client address is passed as the seventh positional argument of Request so that the guard
 * test runs (and fails on the open endpoint, not on a signature error) against a Request that does
 * not know about client addresses yet.
 */
final class MockControllerTest extends TestCase {
    /** @var Harness|null Harness. */
    private ?Harness $h = null;

    protected function tearDown(): void {
        $this->h?->cleanup();
    }

    /**
     * Sends a request from a given client address.
     *
     * @param string $method Method.
     * @param string $path Path.
     * @param string $remote Client address.
     * @param array<string,string> $headers Headers (lower-case names).
     * @param array<string,mixed> $post Form fields.
     * @return Response
     */
    private function from(string $method, string $path, string $remote, array $headers = [],
            array $post = []): Response {
        return $this->h->app->handle(new Request($method, $path, [], $post, $headers, '', $remote));
    }

    /**
     * Without admin_token, `/_mock/*` refuses clients that are not on the loopback interface.
     */
    public function test_mock_endpoints_refuse_non_loopback_client_without_admin_token(): void {
        $this->h = new Harness();
        $this->h->app->store->add_statement(['id' => 'a', 'actor' => [], 'verb' => ['id' => 'v'],
            'object' => ['id' => 'o']], $this->h->ms);
        foreach (['203.0.113.7', '192.0.2.1', '2001:db8::7', ''] as $remote) {
            $this->assertSame(403, $this->from('GET', '/_mock/status', $remote)->status, 'client ' . $remote);
            $this->assertSame(403, $this->from('GET', '/_mock/checks/last', $remote)->status, 'client ' . $remote);
            $this->assertSame(403, $this->from('POST', '/_mock/reset', $remote)->status, 'client ' . $remote);
            $this->assertSame(403, $this->from('POST', '/_mock/statements', $remote)->status, 'client ' . $remote);
        }
        // Nothing was reset.
        $this->assertSame(1, $this->h->app->store->counts()['statements']);
    }

    /**
     * Without admin_token, loopback clients keep working (local development).
     */
    public function test_mock_endpoints_open_to_loopback_client_without_admin_token(): void {
        $this->h = new Harness();
        $this->assertSame(200, $this->h->call('GET', '/_mock/status')->status);
        foreach (['127.0.0.1', '127.0.0.2', '::1', '::ffff:127.0.0.1'] as $remote) {
            $this->assertSame(200, $this->from('GET', '/_mock/status', $remote)->status, 'client ' . $remote);
        }
    }

    /**
     * With admin_token, every client needs the X-Mock-Token header.
     */
    public function test_admin_token_guard(): void {
        $this->h = new Harness(['admin_token' => 's3cret-token']);
        $this->assertSame(403, $this->h->call('GET', '/_mock/status')->status);
        $this->assertSame(403, $this->h->call('GET', '/_mock/status', [], [], ['X-Mock-Token' => 'wrong'])->status);
        $res = $this->h->call('GET', '/_mock/status', [], [], ['X-Mock-Token' => 's3cret-token']);
        $this->assertSame(200, $res->status);
        $this->assertArrayNotHasKey('admin_token', $res->decoded()['config']);
        $this->assertSame(200, $this->from('GET', '/_mock/status', '203.0.113.7',
            ['x-mock-token' => 's3cret-token'])->status);
        $this->assertSame(403, $this->from('GET', '/_mock/status', '203.0.113.7')->status);
    }

    /**
     * POST /_mock/statements validates and seeds statements; `stored` sets the availability time.
     */
    public function test_seed_statements(): void {
        $this->h = new Harness();
        $statement = static fn(string $id): array => [
            'id' => $id,
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => 'https://example.platform.jp',
                'name' => '1fcdd088-66fc-41ec-b362-ebfd340b9cee']],
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/answered'],
            'object' => ['id' => Harness::DELIVERY],
        ];
        $bad = $statement('22222222-2222-4222-8222-222222222222');
        unset($bad['verb']);
        $res = $this->h->call('POST', '/_mock/statements', [], [], [],
            json_encode([$statement('11111111-1111-4111-8111-111111111111'), $bad]));
        $this->assertSame(400, $res->status);
        $this->assertSame(0, $this->h->app->store->counts()['statements']);

        $this->assertSame(400, $this->h->call('POST', '/_mock/statements', [], [], [], 'not json')->status);

        $one = $statement('11111111-1111-4111-8111-111111111111');
        $one['stored'] = '2026-06-01T01:00:00.000Z';
        $res = $this->h->call('POST', '/_mock/statements', [], [], [], json_encode([$one,
            $statement('33333333-3333-4333-8333-333333333333')]));
        $this->assertSame(200, $res->status);
        $this->assertSame(['ids' => ['11111111-1111-4111-8111-111111111111', '33333333-3333-4333-8333-333333333333'],
            'inserted' => 2], $res->decoded());
        $this->assertSame(2, $this->h->app->store->counts()['statements']);

        // A single object is accepted; a known id is not inserted twice.
        $res = $this->h->call('POST', '/_mock/statements', [], [], [], json_encode($one));
        $this->assertSame(['ids' => ['11111111-1111-4111-8111-111111111111'], 'inserted' => 0], $res->decoded());
    }

    /**
     * POST /_mock/reset clears state and keeps the tool key unless keys=1.
     */
    public function test_reset_keeps_tool_key_unless_keys_1(): void {
        $this->h = new Harness();
        $keyfile = $this->h->vardir . '/tool.key';
        $this->h->app->jwks->tool_key();
        $this->assertFileExists($keyfile);
        $this->h->call('POST', '/_mock/statements', [], [], [], json_encode(['actor' => [],
            'verb' => ['id' => 'v'], 'object' => ['id' => 'o']]));
        $this->assertSame(1, $this->h->app->store->counts()['statements']);

        $res = $this->h->call('POST', '/_mock/reset');
        $this->assertSame(['reset' => true, 'keys_removed' => false], $res->decoded());
        $this->assertSame(0, $this->h->app->store->counts()['statements']);
        $this->assertFileExists($keyfile);

        $res = $this->h->call('POST', '/_mock/reset', [], ['keys' => '1']);
        $this->assertSame(['reset' => true, 'keys_removed' => true], $res->decoded());
        $this->assertFileDoesNotExist($keyfile);
    }
}
