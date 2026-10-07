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
 * RS256 JWS compact serialisation with openssl_*, written from RFC 7515/7517/7518/7638.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Jwt;

use MockMexcbt\Util;

/**
 * Sign and verify RS256 JWTs; convert between PEM and RSA JWKs.
 *
 * Only RS256 is accepted on verification: `none`, HS* and every other `alg` are refused
 * (1EdTech Security Framework §6.1; RFC 8725 §3.1).
 */
final class Jwt {
    /** DER of AlgorithmIdentifier { rsaEncryption (1.2.840.113549.1.1.1), NULL }. */
    private const RSA_ALGID = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";

    /**
     * Base64url-encodes without padding (RFC 7515 §2).
     *
     * @param string $data Bytes.
     * @return string
     */
    public static function b64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base64url-decodes, strictly.
     *
     * @param string $data Text.
     * @return string
     * @throws JwtException When the input is not base64url.
     */
    public static function b64url_decode(string $data): string {
        if (preg_match('/^[A-Za-z0-9_-]*$/', $data) !== 1) {
            throw new JwtException('malformed', 'Not base64url');
        }
        $pad = strlen($data) % 4;
        if ($pad === 1) {
            throw new JwtException('malformed', 'Bad base64url length');
        }
        if ($pad) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $out = base64_decode(strtr($data, '-_', '+/'), true);
        if ($out === false) {
            throw new JwtException('malformed', 'Not base64url');
        }
        return $out;
    }

    /**
     * Signs a payload as an RS256 JWT.
     *
     * @param array<string,mixed> $payload Claims.
     * @param string $privatepem PEM private key.
     * @param string $kid Key id placed in the header.
     * @return string Compact JWS.
     */
    public static function encode(array $payload, string $privatepem, string $kid): string {
        $header = ['typ' => 'JWT', 'alg' => 'RS256', 'kid' => $kid];
        $input = self::b64url_encode(Util::json($header)) . '.' . self::b64url_encode(Util::json($payload));
        $key = openssl_pkey_get_private($privatepem);
        if ($key === false) {
            throw new JwtException('key', 'Private key unreadable');
        }
        $signature = '';
        if (!openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new JwtException('key', 'openssl_sign failed');
        }
        return $input . '.' . self::b64url_encode($signature);
    }

    /**
     * Splits and decodes a JWT without verifying it.
     *
     * @param string $jwt Compact JWS.
     * @return array{header:array<string,mixed>, payload:array<string,mixed>, input:string, signature:string}
     * @throws JwtException When malformed.
     */
    public static function parse(string $jwt): array {
        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            throw new JwtException('malformed', 'A JWS has three dot-separated parts');
        }
        $header = json_decode(self::b64url_decode($parts[0]), true);
        $payload = json_decode(self::b64url_decode($parts[1]), true);
        if (!is_array($header) || !is_array($payload) || array_is_list($payload) && $payload !== []) {
            throw new JwtException('malformed', 'Header and payload must be JSON objects');
        }
        return [
            'header' => $header,
            'payload' => $payload,
            'input' => $parts[0] . '.' . $parts[1],
            'signature' => self::b64url_decode($parts[2]),
        ];
    }

    /**
     * Verifies an RS256 JWT against a JWKS and returns its payload. Claims are NOT checked here.
     *
     * @param string $jwt Compact JWS.
     * @param array<string,mixed> $jwks JWK Set (`{"keys":[...]}`).
     * @return array<string,mixed> Payload.
     * @throws JwtException On any failure.
     */
    public static function verify(string $jwt, array $jwks): array {
        $parsed = self::parse($jwt);
        $header = $parsed['header'];
        if (($header['alg'] ?? null) !== 'RS256') {
            throw new JwtException('alg', 'Only RS256 is accepted, got ' . Util::json($header['alg'] ?? null));
        }
        $kid = $header['kid'] ?? null;
        if (!is_string($kid) || $kid === '') {
            throw new JwtException('kid', 'Header has no kid (1EdTech Security Framework §6.3)');
        }
        $jwk = self::find_key($jwks, $kid);
        if ($jwk === null) {
            throw new JwtException('kid', 'No key with kid ' . $kid . ' in the JWKS');
        }
        $pem = self::jwk_to_pem($jwk);
        $ok = openssl_verify($parsed['input'], $parsed['signature'], $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new JwtException('signature', 'Signature does not verify with kid ' . $kid);
        }
        return $parsed['payload'];
    }

    /**
     * Finds a usable RSA signing key in a JWKS.
     *
     * @param array<string,mixed> $jwks JWK Set.
     * @param string $kid Key id.
     * @return array<string,mixed>|null
     */
    public static function find_key(array $jwks, string $kid): ?array {
        foreach ((array) ($jwks['keys'] ?? []) as $jwk) {
            if (!is_array($jwk) || ($jwk['kid'] ?? null) !== $kid) {
                continue;
            }
            if (($jwk['kty'] ?? null) !== 'RSA') {
                continue;
            }
            if (isset($jwk['use']) && $jwk['use'] !== 'sig') {
                continue;
            }
            if (isset($jwk['alg']) && $jwk['alg'] !== 'RS256') {
                continue;
            }
            return $jwk;
        }
        return null;
    }

    /**
     * Converts an RSA public JWK to a PEM SubjectPublicKeyInfo.
     *
     * @param array<string,mixed> $jwk JWK with `n` and `e`.
     * @return string PEM.
     * @throws JwtException When `n`/`e` are missing.
     */
    public static function jwk_to_pem(array $jwk): string {
        if (!is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) {
            throw new JwtException('key', 'RSA JWK needs n and e');
        }
        $n = self::der_integer(self::b64url_decode($jwk['n']));
        $e = self::der_integer(self::b64url_decode($jwk['e']));
        $rsakey = self::der(0x30, $n . $e);
        $spki = self::der(0x30, self::RSA_ALGID . self::der(0x03, "\x00" . $rsakey));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Builds the public JWK for a PEM key (private or public).
     *
     * @param string $pem PEM key.
     * @param string|null $kid Key id; null = RFC 7638 thumbprint.
     * @return array<string,string>
     */
    public static function pem_to_jwk(string $pem, ?string $kid = null): array {
        $key = openssl_pkey_get_private($pem) ?: openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new JwtException('key', 'Key unreadable');
        }
        $details = openssl_pkey_get_details($key);
        if (!is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new JwtException('key', 'Not an RSA key');
        }
        $n = self::b64url_encode($details['rsa']['n']);
        $e = self::b64url_encode($details['rsa']['e']);
        return [
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => $kid ?? self::thumbprint($n, $e),
            'e' => $e,
            'n' => $n,
        ];
    }

    /**
     * RFC 7638 JWK thumbprint (SHA-256, base64url) of an RSA key.
     *
     * @param string $n Base64url modulus.
     * @param string $e Base64url exponent.
     * @return string
     */
    public static function thumbprint(string $n, string $e): string {
        return self::b64url_encode(hash('sha256', '{"e":"' . $e . '","kty":"RSA","n":"' . $n . '"}', true));
    }

    /**
     * DER INTEGER for an unsigned big-endian magnitude.
     *
     * @param string $bytes Magnitude.
     * @return string
     */
    private static function der_integer(string $bytes): string {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || ord($bytes[0]) & 0x80) {
            $bytes = "\x00" . $bytes;
        }
        return self::der(0x02, $bytes);
    }

    /**
     * DER TLV with definite length.
     *
     * @param int $tag Tag byte.
     * @param string $value Content.
     * @return string
     */
    private static function der(int $tag, string $value): string {
        $len = strlen($value);
        if ($len < 0x80) {
            $lenbytes = chr($len);
        } else {
            $raw = ltrim(pack('N', $len), "\x00");
            $lenbytes = chr(0x80 | strlen($raw)) . $raw;
        }
        return chr($tag) . $lenbytes . $value;
    }

    /**
     * Checks `exp`, `iat` and `nbf` against the clock.
     *
     * @param array<string,mixed> $payload Claims.
     * @param int $now Unix time.
     * @param int $skew Allowed skew in seconds.
     * @return string|null Null when fine, else `exp_missing`, `expired`, `iat_future`, `nbf`.
     */
    public static function time_error(array $payload, int $now, int $skew): ?string {
        if (!is_int($payload['exp'] ?? null) && !is_float($payload['exp'] ?? null)) {
            return 'exp_missing';
        }
        if ($payload['exp'] + $skew < $now) {
            return 'expired';
        }
        if (isset($payload['iat']) && is_numeric($payload['iat']) && $payload['iat'] - $skew > $now) {
            return 'iat_future';
        }
        if (isset($payload['nbf']) && is_numeric($payload['nbf']) && $payload['nbf'] - $skew > $now) {
            return 'nbf';
        }
        return null;
    }
}
