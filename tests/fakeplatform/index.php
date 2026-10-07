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
 * A tiny fake platform for bin/selftest.php --http: JWKS, AGS token endpoint, score sink.
 *
 * Environment: FAKE_PLATFORM_DIR (holds platform.key, kid.txt; scores are appended to scores.jsonl),
 * FAKE_TOOL_JWKS (the mock's JWKS URL), FAKE_CLIENT_ID.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use MockMexcbt\Http\StreamHttpClient;
use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Jwt\JwtException;

$dir = (string) getenv('FAKE_PLATFORM_DIR');
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$send = static function (int $status, mixed $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES);
};

if ($path === '/jwks') {
    $pem = (string) file_get_contents($dir . '/platform.key');
    $send(200, ['keys' => [Jwt::pem_to_jwk($pem, trim((string) file_get_contents($dir . '/kid.txt')))]]);
    return;
}
if ($path === '/token' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $base = 'http://' . $_SERVER['HTTP_HOST'];
    try {
        $res = (new StreamHttpClient())->request('GET', (string) getenv('FAKE_TOOL_JWKS'));
        $claims = Jwt::verify((string) ($_POST['client_assertion'] ?? ''), json_decode($res['body'], true) ?: []);
    } catch (JwtException $e) {
        $send(400, ['error' => 'invalid_client', 'error_description' => $e->getMessage()]);
        return;
    }
    $client = (string) getenv('FAKE_CLIENT_ID');
    if (($claims['iss'] ?? null) !== $client || ($claims['sub'] ?? null) !== $client
            || ($claims['aud'] ?? null) !== $base . '/token') {
        $send(400, ['error' => 'invalid_client', 'error_description' => 'iss/sub/aud']);
        return;
    }
    $send(200, ['access_token' => 'fake-platform-token-' . bin2hex(random_bytes(8)), 'token_type' => 'bearer',
        'expires_in' => 3600, 'scope' => (string) ($_POST['scope'] ?? '')]);
    return;
}
if (preg_match('#^/ags/[^/]+/lineitems/[^/]+/scores$#', $path) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!str_starts_with((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 'Bearer fake-platform-token-')) {
        $send(401, ['error' => 'invalid_token']);
        return;
    }
    file_put_contents($dir . '/scores.jsonl', file_get_contents('php://input') . "\n", FILE_APPEND | LOCK_EX);
    $send(204, null);
    return;
}
$send(404, ['error' => 'not_found', 'path' => $path]);
