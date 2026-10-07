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
 * Tool key pair (var/tool.key) and remote JWKS fetching with a small cache.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Jwt;

use MockMexcbt\Config;
use MockMexcbt\Http\HttpClient;
use MockMexcbt\Store;

/**
 * Key material for the mock tool and verification against the platform's published keys.
 */
final class Jwks {
    /** @var array{pem:string,kid:string}|null Loaded tool key. */
    private ?array $toolkey = null;

    /**
     * Constructor.
     *
     * @param Config $config Config.
     * @param Store $store Store (JWKS cache).
     * @param HttpClient $http Outgoing client.
     * @param \Closure():int $clock Returns unix time.
     */
    public function __construct(
        private Config $config,
        private Store $store,
        private HttpClient $http,
        private \Closure $clock,
    ) {
    }

    /**
     * Generates a 2048-bit RSA key and writes it as PEM with mode 0600.
     *
     * @param string $path Target file.
     * @return string The PEM.
     */
    public static function generate(string $path): string {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || !openssl_pkey_export($key, $pem)) {
            throw new \RuntimeException('openssl could not generate an RSA key: ' . openssl_error_string());
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $old = umask(0077);
        try {
            if (file_put_contents($path, $pem, LOCK_EX) === false) {
                throw new \RuntimeException('Cannot write ' . $path);
            }
        } finally {
            umask($old);
        }
        @chmod($path, 0600);
        return $pem;
    }

    /**
     * The tool private key, generated on first use.
     *
     * @return array{pem:string,kid:string}
     */
    public function tool_key(): array {
        if ($this->toolkey === null) {
            $path = $this->config->var_dir() . '/tool.key';
            $pem = is_file($path) ? (string) file_get_contents($path) : self::generate($path);
            $jwk = Jwt::pem_to_jwk($pem);
            $this->toolkey = ['pem' => $pem, 'kid' => $jwk['kid']];
        }
        return $this->toolkey;
    }

    /**
     * Public JWKS of the tool.
     *
     * @return array{keys:array<int,array<string,string>>}
     */
    public function tool_jwks(): array {
        $key = $this->tool_key();
        return ['keys' => [Jwt::pem_to_jwk($key['pem'], $key['kid'])]];
    }

    /**
     * Signs claims with the tool key.
     *
     * @param array<string,mixed> $payload Claims.
     * @return string JWT.
     */
    public function sign(array $payload): string {
        $key = $this->tool_key();
        return Jwt::encode($payload, $key['pem'], $key['kid']);
    }

    /**
     * Fetches (or reads from cache) a remote JWKS.
     *
     * @param string $url JWKS URL.
     * @param bool $force Bypass the cache.
     * @return array<string,mixed>
     * @throws JwtException When the URL is unset, unreachable or not a JWKS.
     */
    public function fetch(string $url, bool $force = false): array {
        if ($url === '') {
            throw new JwtException('jwks', 'No JWKS URL configured');
        }
        $now = ($this->clock)();
        $ttl = (int) $this->config->get('jwks_cache_seconds', 300);
        if (!$force && $ttl > 0) {
            $row = $this->store->one('SELECT body, fetched_at FROM jwks_cache WHERE url = ?', [$url]);
            if ($row !== null && (int) $row['fetched_at'] + $ttl >= $now) {
                $cached = json_decode((string) $row['body'], true);
                if (is_array($cached)) {
                    return $cached;
                }
            }
        }
        $res = $this->http->request('GET', $url, ['Accept' => 'application/json']);
        if ($res['status'] !== 200) {
            throw new JwtException('jwks', 'JWKS fetch from ' . $url . ' returned HTTP ' . $res['status']
                . ($res['status'] === 0 ? ' (' . $res['body'] . ')' : ''));
        }
        $jwks = json_decode($res['body'], true);
        if (!is_array($jwks) || !is_array($jwks['keys'] ?? null)) {
            throw new JwtException('jwks', 'Response from ' . $url . ' is not a JWK Set');
        }
        $this->store->run('INSERT OR REPLACE INTO jwks_cache (url, body, fetched_at) VALUES (?, ?, ?)',
            [$url, $res['body'], $now]);
        return $jwks;
    }

    /**
     * Verifies a JWT against a remote JWKS, refetching once when the kid is unknown (key rotation).
     *
     * @param string $jwt Compact JWS.
     * @param string $url JWKS URL.
     * @return array<string,mixed> Payload.
     * @throws JwtException On failure.
     */
    public function verify_remote(string $jwt, string $url): array {
        try {
            return Jwt::verify($jwt, $this->fetch($url));
        } catch (JwtException $e) {
            if ($e->reason !== 'kid') {
                throw $e;
            }
            return Jwt::verify($jwt, $this->fetch($url, true));
        }
    }
}
