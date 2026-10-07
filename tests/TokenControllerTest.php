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
 * Tests for the study-log token endpoint.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Config;
use MockMexcbt\Jwt\Jwt;
use MockMexcbt\StudyLog\TokenController;
use MockMexcbt\Tests\Support\Harness;
use MockMexcbt\Util;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class TokenControllerTest extends TestCase {
    /** @var Harness Harness. */
    private Harness $h;

    /** Token endpoint path. */
    private const PATH = '/api/Lti/AccessToken/portal-0001';

    protected function setUp(): void {
        $this->h = new Harness();
    }

    protected function tearDown(): void {
        $this->h->cleanup();
    }

    /**
     * A valid assertion's claims (V6 p.61): iss = sub = the LTI issuer, aud = token URL.
     *
     * @return array<string,mixed>
     */
    private function claims(): array {
        return [
            'iss' => Harness::ISSUER,
            'sub' => Harness::ISSUER,
            'aud' => Harness::BASE . self::PATH,
            'iat' => $this->h->now(),
            'exp' => $this->h->now() + 300,
            'jti' => Util::uuid4(),
        ];
    }

    /**
     * Posts a token request.
     *
     * @param array<string,mixed> $overrides Form overrides (null removes a field).
     * @param string $path Path.
     * @return \MockMexcbt\Http\Response
     */
    private function post(array $overrides = [], string $path = self::PATH) {
        $form = array_replace([
            'grant_type' => 'client_credentials',
            'client_assertion_type' => TokenController::ASSERTION_TYPE,
            'client_assertion' => Harness::sign($this->claims()),
            'scope' => Config::SCOPE_STUDYLOG . ' ' . Config::SCOPE_TESTMETA,
        ], $overrides);
        return $this->h->call('POST', $path, [], array_filter($form, fn($v) => $v !== null));
    }

    public function test_success(): void {
        $res = $this->post();
        $this->assertSame(200, $res->status, $res->body);
        $body = $res->decoded();
        $this->assertSame('Bearer', $body['token_type']);
        $this->assertSame(3600, $body['expires_in']);
        $this->assertGreaterThanOrEqual(15, strlen($body['access_token']));
        $this->assertSame('no-store', $res->headers['Cache-Control']);
        $api = $this->h->call('GET', '/v2/xAPI/statements', ['since' => '2000-01-01T00:00:00.000Z'], [],
            ['Authorization' => 'Bearer ' . $body['access_token']]);
        $this->assertSame(200, $api->status);
    }

    public function test_url_encoded_assertion_type_accepted(): void {
        $res = $this->post(['client_assertion_type' => rawurlencode(TokenController::ASSERTION_TYPE)]);
        $this->assertSame(200, $res->status, $res->body);
    }

    public function test_unknown_portal_is_400_invalid_request(): void {
        $res = $this->post([], '/api/Lti/AccessToken/other');
        $this->assertSame(400, $res->status);
        $this->assertSame('invalid_request', $res->decoded()['error']);
    }

    public function test_missing_assertion_and_bad_grant(): void {
        $this->assertSame(400, $this->post(['client_assertion' => null])->status);
        $this->assertSame(400, $this->post(['grant_type' => 'password'])->status);
        $this->assertSame(400, $this->post(['scope' => 'https://example.test/other'])->status);
        $this->assertSame(400, $this->post(['scope' => ''])->status);
    }

    public function test_expired_assertion_is_401(): void {
        $claims = $this->claims();
        $claims['iat'] -= 1000;
        $claims['exp'] = $this->h->now() - 120;
        $res = $this->post(['client_assertion' => Harness::sign($claims)]);
        $this->assertSame(401, $res->status);
    }

    public function test_wrong_iss_sub_aud(): void {
        foreach (['iss' => 'MDAwMDAx', 'sub' => 'https://evil.test', 'aud' => Harness::TOKEN] as $claim => $value) {
            $claims = $this->claims();
            $claims[$claim] = $value;
            $res = $this->post(['client_assertion' => Harness::sign($claims)]);
            $this->assertSame(400, $res->status, $claim);
            $this->assertSame('invalid_request', $res->decoded()['error']);
        }
    }

    public function test_jti_replay_rejected_until_exp(): void {
        $claims = $this->claims();
        $this->assertSame(200, $this->post(['client_assertion' => Harness::sign($claims)])->status);
        $this->assertSame(400, $this->post(['client_assertion' => Harness::sign($claims)])->status);
        $claims['jti'] = '';
        $this->assertSame(400, $this->post(['client_assertion' => Harness::sign($claims)])->status);
    }

    public function test_assertion_signed_by_unknown_key_rejected(): void {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $res = $this->post(['client_assertion' => Jwt::encode($this->claims(), $pem, 'platform-kid-1')]);
        $this->assertSame(400, $res->status);
    }

    public function test_swapped_scopes_switch(): void {
        $this->h->cleanup();
        $this->h = new Harness(['swap_scopes' => true]);
        $token = $this->h->token(Config::SCOPE_STUDYLOG);
        $res = $this->h->call('GET', '/v2/xAPI/statements', ['since' => '2000-01-01T00:00:00.000Z'], [],
            ['Authorization' => 'Bearer ' . $token]);
        $this->assertSame(403, $res->status);
        $token = $this->h->token(Config::SCOPE_TESTMETA);
        $res = $this->h->call('GET', '/v2/xAPI/statements', ['since' => '2000-01-01T00:00:00.000Z'], [],
            ['Authorization' => 'Bearer ' . $token]);
        $this->assertSame(200, $res->status);
    }
}
