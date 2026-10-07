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
 * Tests for the RS256 JWT implementation.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Jwt\JwtException;
use MockMexcbt\Tests\Support\Harness;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class JwtTest extends TestCase {
    /**
     * JWKS of the harness platform key.
     *
     * @return array<string,mixed>
     */
    private function jwks(): array {
        $key = Harness::platform_key();
        return ['keys' => [Jwt::pem_to_jwk($key['pem'], $key['kid'])]];
    }

    public function test_round_trip(): void {
        $claims = ['iss' => 'https://platform.test', 'sub' => 'b331f313-3f8f-11eb-9630-6eb233e8f309', 'n' => 'テスト'];
        $jwt = Harness::sign($claims);
        $parsed = Jwt::parse($jwt);
        $this->assertSame(['typ' => 'JWT', 'alg' => 'RS256', 'kid' => 'platform-kid-1'], $parsed['header']);
        $this->assertSame($claims, Jwt::verify($jwt, $this->jwks()));
    }

    public function test_tampered_payload_fails(): void {
        $jwt = Harness::sign(['sub' => 'a']);
        [$h, , $s] = explode('.', $jwt);
        $forged = $h . '.' . Jwt::b64url_encode('{"sub":"b"}') . '.' . $s;
        $this->expect_reason('signature', fn() => Jwt::verify($forged, $this->jwks()));
    }

    public function test_other_key_fails(): void {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($other, $pem);
        $jwt = Jwt::encode(['sub' => 'a'], $pem, 'platform-kid-1');
        $this->expect_reason('signature', fn() => Jwt::verify($jwt, $this->jwks()));
    }

    public function test_alg_none_and_hs256_rejected(): void {
        $payload = Jwt::b64url_encode('{"sub":"a"}');
        $none = Jwt::b64url_encode('{"alg":"none","kid":"platform-kid-1"}') . '.' . $payload . '.';
        $this->expect_reason('alg', fn() => Jwt::verify($none, $this->jwks()));
        $hs = Jwt::b64url_encode('{"alg":"HS256","kid":"platform-kid-1"}') . '.' . $payload;
        $hs .= '.' . Jwt::b64url_encode(hash_hmac('sha256', $hs, 'secret', true));
        $this->expect_reason('alg', fn() => Jwt::verify($hs, $this->jwks()));
    }

    public function test_missing_and_unknown_kid(): void {
        $key = Harness::platform_key();
        $nokid = Jwt::b64url_encode('{"alg":"RS256"}') . '.' . Jwt::b64url_encode('{"sub":"a"}');
        openssl_sign($nokid, $sig, $key['pem'], OPENSSL_ALGO_SHA256);
        $this->expect_reason('kid', fn() => Jwt::verify($nokid . '.' . Jwt::b64url_encode($sig), $this->jwks()));
        $unknown = Jwt::encode(['sub' => 'a'], $key['pem'], 'other-kid');
        $this->expect_reason('kid', fn() => Jwt::verify($unknown, $this->jwks()));
    }

    public function test_malformed(): void {
        $this->expect_reason('malformed', fn() => Jwt::parse('abc'));
        $this->expect_reason('malformed', fn() => Jwt::parse('a.b'));
        $this->expect_reason('malformed', fn() => Jwt::parse('***.***.***'));
    }

    public function test_jwk_to_pem_matches_openssl(): void {
        $key = Harness::platform_key();
        $jwk = Jwt::pem_to_jwk($key['pem']);
        $pem = Jwt::jwk_to_pem($jwk);
        $original = openssl_pkey_get_details(openssl_pkey_get_private($key['pem']));
        $rebuilt = openssl_pkey_get_details(openssl_pkey_get_public($pem));
        $this->assertSame($original['rsa']['n'], $rebuilt['rsa']['n']);
        $this->assertSame($original['rsa']['e'], $rebuilt['rsa']['e']);
        $this->assertSame($original['key'], $pem);
        $this->assertSame(Jwt::thumbprint($jwk['n'], $jwk['e']), $jwk['kid']);
        $this->assertSame(43, strlen($jwk['kid']));
        $this->assertSame(['kty', 'alg', 'use', 'kid', 'e', 'n'], array_keys($jwk));
    }

    public function test_time_error(): void {
        $this->assertNull(Jwt::time_error(['exp' => 1000, 'iat' => 900], 950, 0));
        $this->assertSame('expired', Jwt::time_error(['exp' => 1000], 1061, 60));
        $this->assertNull(Jwt::time_error(['exp' => 1000], 1060, 60));
        $this->assertSame('exp_missing', Jwt::time_error([], 1, 0));
        $this->assertSame('iat_future', Jwt::time_error(['exp' => 5000, 'iat' => 2000], 1000, 60));
    }

    /**
     * Asserts a JwtException with a reason.
     *
     * @param string $reason Expected reason.
     * @param \Closure $fn Code.
     */
    private function expect_reason(string $reason, \Closure $fn): void {
        try {
            $fn();
            $this->fail('No JwtException thrown');
        } catch (JwtException $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
        }
    }
}
