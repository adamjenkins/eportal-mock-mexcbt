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
 * Dependency-free self-test (no PHPUnit needed).
 *
 *     php bin/selftest.php              # in-process checks only
 *     php bin/selftest.php --http       # also starts the mock and a fake platform with `php -S`
 *     php bin/selftest.php --http --port=8391   # mock port (fake platform = port + 1)
 *
 * The --http run uses temporary config/state directories and never touches var/ or config/.
 * Exit status 0 = every check passed.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/tests/bootstrap.php';

use MockMexcbt\Config;
use MockMexcbt\Http\StreamHttpClient;
use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Jwt\JwtException;
use MockMexcbt\Lti\LaunchChecks;
use MockMexcbt\StudyLog\TokenController;
use MockMexcbt\Tests\Support\Harness;
use MockMexcbt\Util;

$results = ['pass' => 0, 'fail' => 0];
$check = static function (string $name, bool $ok, string $detail = '') use (&$results): void {
    $results[$ok ? 'pass' : 'fail']++;
    fwrite(STDOUT, ($ok ? "ok    " : "FAIL  ") . $name . ($ok || $detail === '' ? '' : "\n      " . $detail) . "\n");
};
$throws = static function (\Closure $fn, string $reason): bool {
    try {
        $fn();
        return false;
    } catch (JwtException $e) {
        return $e->reason === $reason;
    }
};

// 1. JWT.
$key = Harness::platform_key();
$jwks = ['keys' => [Jwt::pem_to_jwk($key['pem'], $key['kid'])]];
$jwt = Harness::sign(['sub' => 'x', 'name' => '学習']);
$check('jwt: RS256 round trip', Jwt::verify($jwt, $jwks) === ['sub' => 'x', 'name' => '学習']);
[$hd, , $sg] = explode('.', $jwt);
$check('jwt: tampered payload rejected', $throws(fn() => Jwt::verify($hd . '.' . Jwt::b64url_encode('{"sub":"y"}') . '.' . $sg,
    $jwks), 'signature'));
$check('jwt: alg none rejected', $throws(fn() => Jwt::verify(Jwt::b64url_encode('{"alg":"none","kid":"platform-kid-1"}')
    . '.' . Jwt::b64url_encode('{}') . '.', $jwks), 'alg'));
$rebuilt = openssl_pkey_get_details(openssl_pkey_get_public(Jwt::jwk_to_pem($jwks['keys'][0])));
$check('jwt: JWK → PEM preserves the modulus',
    $rebuilt['rsa']['n'] === openssl_pkey_get_details(openssl_pkey_get_private($key['pem']))['rsa']['n']);

// 2. Launch checks on the V6 samples.
foreach (['v6-appx5' => 'test', 'v6-appx6' => 'review', 'v6-appx7' => 'deeplink'] as $prefix => $kind) {
    $claims = Harness::fixture($prefix);
    if (isset($claims[LaunchChecks::LTI . 'resource link'])) {
        $claims[LaunchChecks::LTI . 'resource_link'] = $claims[LaunchChecks::LTI . 'resource link'];
        unset($claims[LaunchChecks::LTI . 'resource link']);
    }
    $env = ['sig_ok' => true, 'issuer' => $claims['iss'], 'client_id' => 'MDAwMDAx', 'now' => $claims['iat'],
        'state_ok' => true, 'nonce_fresh' => true, 'login' => ['nonce' => $claims['nonce'],
        'deployment_id' => 'S_C113210000010', 'target_link_uri' => $claims[LaunchChecks::LTI . 'target_link_uri']]];
    $report = (new LaunchChecks())->run($claims, $env);
    $check("checks: {$prefix} sample passes as {$kind}", $report['ok'] && $report['kind'] === $kind, Util::json($report));
    if ($prefix === 'v6-appx5') {
        $claims[LaunchChecks::LTI . 'roles'] = ['Learner'];
        $check('checks: short-form role fails roles_full_uri',
            LaunchChecks::result((new LaunchChecks())->run($claims, $env), 'roles_full_uri') === false);
    }
}

// 3. In-process flow with a fake platform.
$h = new Harness();
$scores = [];
$h->http->on('POST', Harness::TOKEN, static fn() => ['status' => 200, 'headers' => [],
    'body' => '{"access_token":"tok-123456789012345","token_type":"bearer","expires_in":3600}']);
$lineitem = 'https://platform.test/ags/2/lineitems/li1';
$h->http->on('POST', $lineitem . '/scores', function (string $u, array $hd, string $body) use (&$scores): array {
    $scores[] = json_decode($body, true);
    return ['status' => 204, 'headers' => [], 'body' => ''];
});
$target = Harness::BASE . LaunchChecks::PATH_TEST . '?delivery=' . rawurlencode(Harness::DELIVERY);
$res = $h->call('GET', '/lti/login', ['iss' => Harness::ISSUER, 'login_hint' => 'h', 'target_link_uri' => $target,
    'lti_deployment_id' => 'S_C113210000012', 'client_id' => 'MDAwMDAx']);
parse_str((string) parse_url($res->headers['Location'] ?? '', PHP_URL_QUERY), $auth);
$check('flow: login redirects with state and nonce', $res->status === 302 && isset($auth['state'], $auth['nonce']));
$sub = Util::uuid4();
$claims = [
    'iss' => Harness::ISSUER, 'sub' => $sub, 'aud' => ['MDAwMDAx'], 'iat' => $h->now(), 'exp' => $h->now() + 300,
    'nonce' => $auth['nonce'] ?? '',
    LaunchChecks::LTI . 'message_type' => 'LtiResourceLinkRequest', LaunchChecks::LTI . 'version' => '1.3.0',
    LaunchChecks::LTI . 'deployment_id' => 'S_C113210000012', LaunchChecks::LTI . 'target_link_uri' => $target,
    LaunchChecks::LTI . 'roles' => ['http://purl.imsglobal.org/vocab/lis/v2/institution/person#Student',
        'http://purl.imsglobal.org/vocab/lis/v2/membership#Learner'],
    LaunchChecks::LTI . 'context' => ['id' => '2', 'title' => '6年1組'],
    LaunchChecks::LTI . 'resource_link' => ['id' => 'rl1', 'title' => '算数'],
    LaunchChecks::AGS => ['scope' => [LaunchChecks::SCOPE_SCORE], 'lineitem' => $lineitem],
];
$res = $h->call('POST', '/lti/launch', [], ['id_token' => Harness::sign($claims), 'state' => $auth['state'] ?? '']);
preg_match('/name="launch_id" value="([^"]+)"/', $res->body, $m);
$check('flow: launch shows the test page', $res->status === 200 && isset($m[1]), substr($res->body, 0, 300));
$check('flow: /_mock/checks/last ok', ($h->call('GET', '/_mock/checks/last')->decoded()['ok'] ?? false) === true);
$res = $h->call('POST', '/lti/submit', [], ['launch_id' => $m[1] ?? '', 'answer' => [1 => 'choice_6', 2 => 'choice_9']]);
$check('flow: submit returns a score by AGS', $res->status === 200 && count($scores) === 1
    && ($scores[0]['scoreGiven'] ?? null) == 10 && ($scores[0]['userId'] ?? null) === $sub, Util::json($scores));
$h->ms += 100;
$assertion = static fn(array $over = []) => Harness::sign($over + ['iss' => Harness::ISSUER, 'sub' => Harness::ISSUER,
    'aud' => Harness::BASE . '/api/Lti/AccessToken/portal-0001', 'iat' => $h->now(), 'exp' => $h->now() + 300,
    'jti' => Util::uuid4()]);
$form = ['grant_type' => 'client_credentials', 'client_assertion_type' => TokenController::ASSERTION_TYPE,
    'scope' => Config::SCOPE_STUDYLOG . ' ' . Config::SCOPE_TESTMETA];
$res = $h->call('POST', '/api/Lti/AccessToken/portal-0001', [], $form + ['client_assertion' => $assertion()]);
$token = $res->decoded()['access_token'] ?? '';
$check('token: issued for a valid assertion', $res->status === 200 && $token !== '', $res->body);
$res = $h->call('POST', '/api/Lti/AccessToken/portal-0001', [], $form + ['client_assertion' => $assertion(['exp' => $h->now() - 120])]);
$check('token: expired assertion → 401', $res->status === 401, $res->body);
$res = $h->call('GET', '/v2/xAPI/statements', [], [], ['Authorization' => 'Bearer ' . $token]);
$check('statements: since required → 400', $res->status === 400);
$all = [];
$query = ['since' => '2000-01-01T00:00:00.000', 'limit' => '2'];
for ($page = 0; $page < 10; $page++) {
    $body = $h->call('GET', '/v2/xAPI/statements', $query, [], ['Authorization' => 'Bearer ' . $token])->decoded();
    $all = array_merge($all, $body['statements'] ?? []);
    if (!isset($body['more'])) {
        break;
    }
    parse_str((string) parse_url($body['more'], PHP_URL_QUERY), $query);
}
$check('statements: 6 statements over 3 pages via absolute more URLs', count($all) === 6 && $page === 2,
    count($all) . ' statements, ' . ($page + 1) . ' pages');
$res = $h->call('GET', '/mjk/apis/getMetaInfo', ['delivery_id' => Harness::DELIVERY], [], ['Authorization' => 'Bearer ' . $token]);
$check('metainfo: 資料9-shaped document', $res->status === 200 && isset($res->decoded()['item_meta_list']));
$h->cleanup();

// 4. Real HTTP run.
if (in_array('--http', $argv, true)) {
    $port = 8391;
    foreach ($argv as $arg) {
        if (preg_match('/^--port=(\d+)$/', $arg, $pm)) {
            $port = (int) $pm[1];
        }
    }
    $pport = $port + 1;
    $mockbase = "http://127.0.0.1:{$port}";
    $platbase = "http://127.0.0.1:{$pport}";
    $tmp = sys_get_temp_dir() . '/mockmexcbt-selftest-' . bin2hex(random_bytes(6));
    mkdir($tmp . '/var', 0700, true);
    mkdir($tmp . '/platform', 0700, true);
    file_put_contents($tmp . '/platform/platform.key', $key['pem']);
    file_put_contents($tmp . '/platform/kid.txt', $key['kid']);
    $config = json_decode((string) file_get_contents($root . '/config/config.dist.json'), true);
    $config['base_url'] = $mockbase;
    $config['platform'] = ['issuer' => $platbase, 'auth_url' => $platbase . '/auth', 'jwks_url' => $platbase . '/jwks',
        'token_url' => $platbase . '/token'];
    file_put_contents($tmp . '/config.json', Util::json($config, true));
    $env = getenv() + ['PHP_CLI_SERVER_WORKERS' => '4'];
    $null = ['file', '/dev/null', 'w'];
    $mock = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
        [0 => ['pipe', 'r'], 1 => $null, 2 => $null], $pipes1, $root,
        ['MOCK_CONFIG' => $tmp . '/config.json', 'MOCK_VAR' => $tmp . '/var'] + $env);
    $plat = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$pport}", '-t', $root . '/tests/fakeplatform',
        $root . '/tests/fakeplatform/index.php'], [0 => ['pipe', 'r'], 1 => $null, 2 => $null], $pipes2, $root,
        ['FAKE_PLATFORM_DIR' => $tmp . '/platform', 'FAKE_TOOL_JWKS' => $mockbase . '/.well-known/jwks.json',
        'FAKE_CLIENT_ID' => (string) $config['client_id']] + $env);
    try {
        foreach ([$port, $pport] as $p) {
            $up = false;
            for ($i = 0; $i < 50 && !$up; $i++) {
                $sock = @fsockopen('127.0.0.1', $p, $errno, $errstr, 0.2);
                if ($sock) {
                    fclose($sock);
                    $up = true;
                } else {
                    usleep(100000);
                }
            }
            $check("http: server on port {$p} is up", $up);
        }
        $http = new StreamHttpClient(true, 20);
        $res = $http->request('GET', $mockbase . '/.well-known/jwks.json');
        $check('http: tool JWKS served', $res['status'] === 200 && count(json_decode($res['body'], true)['keys'] ?? []) === 1);
        $target = $mockbase . LaunchChecks::PATH_TEST . '?delivery=' . rawurlencode($config['tests'][0]['delivery_id']);
        $res = $http->request('GET', $mockbase . '/lti/login?' . http_build_query(['iss' => $platbase, 'login_hint' => 'h',
            'target_link_uri' => $target, 'lti_deployment_id' => 'S_C113210000012', 'client_id' => $config['client_id']]));
        parse_str((string) parse_url($res['headers']['location'] ?? '', PHP_URL_QUERY), $auth);
        $check('http: login 302 to the platform auth URL', $res['status'] === 302
            && str_starts_with($res['headers']['location'] ?? '', $platbase . '/auth?'), $res['body']);
        $claims['iss'] = $platbase;
        $claims['aud'] = [$config['client_id']];
        $claims['iat'] = time();
        $claims['exp'] = time() + 300;
        $claims['nonce'] = $auth['nonce'] ?? '';
        $claims[LaunchChecks::LTI . 'target_link_uri'] = $target;
        $claims[LaunchChecks::AGS]['lineitem'] = $platbase . '/ags/2/lineitems/li1';
        $form = ['Content-Type' => 'application/x-www-form-urlencoded'];
        $res = $http->request('POST', $mockbase . '/lti/launch', $form,
            http_build_query(['id_token' => Harness::sign($claims), 'state' => $auth['state'] ?? '']));
        preg_match('/name="launch_id" value="([^"]+)"/', $res['body'], $m);
        $check('http: launch shows the test page', $res['status'] === 200 && isset($m[1]), substr($res['body'], 0, 500));
        $res = $http->request('GET', $mockbase . '/_mock/checks/last');
        $check('http: check report ok', (json_decode($res['body'], true)['ok'] ?? false) === true, $res['body']);
        $res = $http->request('POST', $mockbase . '/lti/submit', $form, http_build_query(['launch_id' => $m[1] ?? '',
            'answer' => [1 => 'choice_6']]));
        $check('http: submit posts the score through the platform token endpoint (needs server workers)',
            $res['status'] === 200 && str_contains($res['body'], 'id="mock-ags" class="ok"')
            && is_file($tmp . '/platform/scores.jsonl'), substr(strip_tags($res['body']), 0, 800));
        $assert = Harness::sign(['iss' => $platbase, 'sub' => $platbase, 'aud' => $mockbase . '/api/Lti/AccessToken/'
            . $config['portal_id'], 'iat' => time(), 'exp' => time() + 300, 'jti' => Util::uuid4()]);
        $res = $http->request('POST', $mockbase . '/api/Lti/AccessToken/' . $config['portal_id'], $form,
            http_build_query(['grant_type' => 'client_credentials', 'client_assertion_type' => TokenController::ASSERTION_TYPE,
            'client_assertion' => $assert, 'scope' => Config::SCOPE_STUDYLOG]));
        $token = json_decode($res['body'], true)['access_token'] ?? '';
        $check('http: study-log token issued', $res['status'] === 200 && $token !== '', $res['body']);
        usleep(50000);
        $res = $http->request('GET', $mockbase . '/v2/xAPI/statements?since=2000-01-01T00:00:00.000',
            ['Authorization' => 'Bearer ' . $token, 'X-Experience-API-Version' => '1.0.3']);
        $check('http: statements available', $res['status'] === 200
            && count(json_decode($res['body'], true)['statements'] ?? []) === 2 + (int) $config['tests'][0]['items']
            && ($res['headers']['x-experience-api-version'] ?? '') === '1.0.3', $res['body']);
        $res = $http->request('POST', $mockbase . '/_mock/reset');
        $status = json_decode($http->request('GET', $mockbase . '/_mock/status')['body'], true);
        $check('http: reset clears state', $res['status'] === 200 && ($status['counts']['statements'] ?? -1) === 0);
    } finally {
        foreach ([$mock, $plat] as $proc) {
            if (is_resource($proc)) {
                proc_terminate($proc);
                proc_close($proc);
            }
        }
        foreach (array_merge(glob($tmp . '/var/*') ?: [], glob($tmp . '/platform/*') ?: [], [$tmp . '/config.json']) as $f) {
            @unlink($f);
        }
        @rmdir($tmp . '/var');
        @rmdir($tmp . '/platform');
        @rmdir($tmp);
    }
}

fwrite(STDOUT, sprintf("\n%d passed, %d failed\n", $results['pass'], $results['fail']));
exit($results['fail'] === 0 ? 0 : 1);
