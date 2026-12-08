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
 * JSON configuration (`config/config.dist.json` documents the keys).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt;

/**
 * Read-only view of config/config.json (or the file named by MOCK_CONFIG).
 *
 * Keys beyond those in config.dist.json are optional, with defaults:
 * `platform.studylog_jwks_url`, `swap_scopes`, `admin_token`, `token_ttl`, `jwks_cache_seconds`,
 * `clock_skew_seconds`, `var_dir`, `verify_tls`, `debug` (send exception messages to clients).
 */
final class Config {
    /** Study-log scope (V6 p.61, p.70). */
    public const SCOPE_STUDYLOG = 'https://mexcbt.mext.go.jp/auth/scope/studylog.readonly';
    /** Question-metadata scope (V6 p.61, p.70). */
    public const SCOPE_TESTMETA = 'https://mexcbt.mext.go.jp/auth/scope/testmeta.readonly';

    /** @var array<string,mixed> Raw decoded config. */
    private array $data;

    /** @var string Directory holding state (SQLite, tool key). */
    private string $vardir;

    /**
     * Constructor.
     *
     * @param array<string,mixed> $data Decoded JSON config.
     * @param string $vardir State directory.
     */
    public function __construct(array $data, string $vardir) {
        $this->data = $data;
        $this->vardir = rtrim($vardir, '/');
    }

    /**
     * Loads the config file: MOCK_CONFIG env, else config/config.json, else config/config.dist.json.
     *
     * @param string $root Repository root.
     * @return self
     */
    public static function load(string $root): self {
        $path = getenv('MOCK_CONFIG') ?: '';
        if ($path === '') {
            $path = $root . '/config/config.json';
            if (!is_file($path)) {
                $path = $root . '/config/config.dist.json';
                error_log('eportal-mock-mexcbt: WARNING: config/config.json missing, using config.dist.json. '
                    . 'Copy it to config/config.json and set platform.* to your Moodle site.');
            }
        }
        if (!is_readable($path)) {
            throw new \RuntimeException('Config file not readable: ' . $path);
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new \RuntimeException('Config file is not a JSON object: ' . $path);
        }
        $vardir = getenv('MOCK_VAR') ?: (is_string($data['var_dir'] ?? null) && $data['var_dir'] !== ''
            ? $data['var_dir'] : $root . '/var');
        return new self($data, $vardir);
    }

    /**
     * Returns a top-level or dotted key (e.g. `platform.issuer`).
     *
     * @param string $key Key.
     * @param mixed $default Default.
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed {
        $node = $this->data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return $default;
            }
            $node = $node[$part];
        }
        return $node;
    }

    /**
     * Base URL of the mock without trailing slash.
     *
     * @return string
     */
    public function base_url(): string {
        return rtrim((string) $this->get('base_url', 'http://127.0.0.1:8301'), '/');
    }

    /**
     * Tool client id issued by the platform (aud of id_tokens, iss of tool JWTs).
     *
     * @return string
     */
    public function client_id(): string {
        return (string) $this->get('client_id', '');
    }

    /**
     * Platform issuer (iss of id_tokens and of study-log client assertions).
     *
     * @return string
     */
    public function issuer(): string {
        return (string) $this->get('platform.issuer', '');
    }

    /**
     * JWKS URL used to verify study-log client assertions (defaults to the LTI JWKS: V6 p.60-61 says
     * the portal uses the same key pair as for LTI).
     *
     * @return string
     */
    public function studylog_jwks_url(): string {
        $url = (string) $this->get('platform.studylog_jwks_url', '');
        return $url !== '' ? $url : (string) $this->get('platform.jwks_url', '');
    }

    /**
     * Scope that grants the study-log API, honouring `swap_scopes` (the V6 p.61 table pairs the two
     * scopes the other way round from p.70).
     *
     * @return string
     */
    public function studylog_scope(): string {
        return $this->get('swap_scopes', false) ? self::SCOPE_TESTMETA : self::SCOPE_STUDYLOG;
    }

    /**
     * Scope that grants the metadata API, honouring `swap_scopes` (see studylog_scope()).
     *
     * @return string
     */
    public function testmeta_scope(): string {
        return $this->get('swap_scopes', false) ? self::SCOPE_STUDYLOG : self::SCOPE_TESTMETA;
    }

    /**
     * Configured tests.
     *
     * @return array<int,array<string,mixed>>
     */
    public function tests(): array {
        $tests = $this->get('tests', []);
        return is_array($tests) ? array_values(array_filter($tests, 'is_array')) : [];
    }

    /**
     * Finds a configured test by delivery id.
     *
     * @param string $deliveryid Delivery id.
     * @return array<string,mixed>|null
     */
    public function find_test(string $deliveryid): ?array {
        foreach ($this->tests() as $test) {
            if (($test['delivery_id'] ?? null) === $deliveryid) {
                return $test;
            }
        }
        return null;
    }

    /**
     * State directory.
     *
     * @return string
     */
    public function var_dir(): string {
        return $this->vardir;
    }

    /**
     * Allowed clock skew for exp/iat checks.
     *
     * @return int
     */
    public function skew(): int {
        return (int) $this->get('clock_skew_seconds', 60);
    }

    /**
     * Summary for /_mock/status (no secrets: the config holds none, but be explicit).
     *
     * @return array<string,mixed>
     */
    public function summary(): array {
        $data = $this->data;
        unset($data['admin_token']);
        $data['effective'] = [
            'var_dir' => $this->vardir,
            'studylog_jwks_url' => $this->studylog_jwks_url(),
            'studylog_scope' => $this->studylog_scope(),
            'testmeta_scope' => $this->testmeta_scope(),
        ];
        return $data;
    }
}
