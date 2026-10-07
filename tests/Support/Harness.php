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
 * Test harness: an App with an in-memory store, a frozen clock and a fake platform.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests\Support;

use MockMexcbt\App;
use MockMexcbt\Config;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Store;
use MockMexcbt\Util;

/**
 * Builds apps and platform-signed JWTs for the tests.
 */
final class Harness {
    /** Fake platform issuer. */
    public const ISSUER = 'https://platform.test';
    /** Fake platform JWKS URL. */
    public const JWKS = 'https://platform.test/mod/mexcbt/certs.php';
    /** Fake platform token URL. */
    public const TOKEN = 'https://platform.test/mod/mexcbt/token.php';
    /** Mock base URL in tests. */
    public const BASE = 'http://mock.test';
    /** Delivery id of the configured test. */
    public const DELIVERY = 'http://cbt.mock.local/tao.rdf#i0001';

    /** @var array{pem:string,kid:string}|null Platform key (generated once per process). */
    private static ?array $platformkey = null;

    /** @var App The app. */
    public App $app;

    /** @var FakeHttpClient Fake network. */
    public FakeHttpClient $http;

    /** @var int Frozen clock (ms). */
    public int $ms = 1_790_000_000_000;

    /** @var string Temporary state directory. */
    public string $vardir;

    /**
     * Constructor.
     *
     * @param array<string,mixed> $overrides Config overrides (top-level keys).
     */
    public function __construct(array $overrides = []) {
        $data = array_replace([
            'base_url' => self::BASE,
            'client_id' => 'MDAwMDAx',
            'portal_id' => 'portal-0001',
            'allow_insecure_http' => true,
            'platform' => [
                'issuer' => self::ISSUER,
                'auth_url' => 'https://platform.test/mod/mexcbt/auth.php',
                'jwks_url' => self::JWKS,
                'token_url' => self::TOKEN,
            ],
            'studylog_delay_seconds' => 0,
            'dl_metadata_encoding' => 'object',
            'tests' => [[
                'delivery_id' => self::DELIVERY,
                'test_id' => 'http://cbt.mock.local/tao.rdf#t0001',
                'title' => '全国学力・学習状況調査 練習 小6 算数',
                'score_maximum' => 20,
                'items' => 4,
                'academic_standard_codes' => ['8260263111100000'],
                'max_attempts' => 1,
                'reviewable' => true,
                'metadata_public' => true,
            ]],
        ], $overrides);
        $this->vardir = sys_get_temp_dir() . '/mockmexcbt-test-' . bin2hex(random_bytes(6));
        mkdir($this->vardir, 0700, true);
        $this->http = new FakeHttpClient();
        $jwks = ['keys' => [Jwt::pem_to_jwk(self::platform_key()['pem'], self::platform_key()['kid'])]];
        $this->http->on('GET', self::JWKS, static fn() => ['status' => 200, 'headers' => [],
            'body' => Util::json($jwks)]);
        $this->app = new App(new Config($data, $this->vardir), new Store('sqlite::memory:'), $this->http,
            fn(): int => $this->ms);
    }

    /**
     * Removes the temporary directory.
     */
    public function cleanup(): void {
        foreach (glob($this->vardir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->vardir);
    }

    /**
     * The fake platform's key (one per test process: RSA generation is slow).
     *
     * @return array{pem:string,kid:string}
     */
    public static function platform_key(): array {
        if (self::$platformkey === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $pem);
            self::$platformkey = ['pem' => $pem, 'kid' => 'platform-kid-1'];
        }
        return self::$platformkey;
    }

    /**
     * Signs claims as the platform.
     *
     * @param array<string,mixed> $claims Claims.
     * @return string
     */
    public static function sign(array $claims): string {
        $key = self::platform_key();
        return Jwt::encode($claims, $key['pem'], $key['kid']);
    }

    /**
     * Unix time of the frozen clock.
     *
     * @return int
     */
    public function now(): int {
        return intdiv($this->ms, 1000);
    }

    /**
     * Sends a request through the router.
     *
     * @param string $method Method.
     * @param string $path Path.
     * @param array<string,mixed> $query Query.
     * @param array<string,mixed> $post Form fields.
     * @param array<string,string> $headers Headers.
     * @param string $body Raw body.
     * @return Response
     */
    public function call(string $method, string $path, array $query = [], array $post = [], array $headers = [],
            string $body = ''): Response {
        return $this->app->handle(new Request($method, $path, $query, $post, array_change_key_case($headers), $body));
    }

    /**
     * Inserts an access token directly.
     *
     * @param string $scope Scope string.
     * @param int $ttl Lifetime.
     * @return string Token.
     */
    public function token(string $scope = Config::SCOPE_STUDYLOG . ' ' . Config::SCOPE_TESTMETA, int $ttl = 3600): string {
        $token = Util::token(32);
        $this->app->store->run('INSERT INTO tokens (token, scope, expires_at, created_at) VALUES (?, ?, ?, ?)',
            [$token, $scope, $this->now() + $ttl, $this->now()]);
        return $token;
    }

    /**
     * Loads a spec fixture.
     *
     * @param string $prefix File name prefix in tests/fixtures.
     * @return array<string,mixed>
     */
    public static function fixture(string $prefix): array {
        $files = glob(dirname(__DIR__) . '/fixtures/' . $prefix . '*.json') ?: [];
        if (count($files) !== 1) {
            throw new \RuntimeException('Fixture prefix not unique: ' . $prefix);
        }
        return json_decode((string) file_get_contents($files[0]), true, 512, JSON_THROW_ON_ERROR);
    }
}
