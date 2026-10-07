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
 * End-to-end flow through the router with a fake platform: login, launch, submit (AGS + xAPI),
 * review, Deep Linking.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Lti\DeepLinkController;
use MockMexcbt\Lti\LaunchChecks;
use MockMexcbt\Tests\Support\Harness;
use MockMexcbt\Util;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class LaunchFlowTest extends TestCase {
    /** Learner UUID. */
    private const SUB = 'b331f313-3f8f-11eb-9630-6eb233e8f309';
    /** Teacher UUID. */
    private const TEACHER = 'afa038a9-4717-11eb-ba87-6b492f12c9ba';
    /** Deployment id. */
    private const DEPLOYMENT = 'S_C113210000012';
    /** Line item URL. */
    private const LINEITEM = 'https://platform.test/mod/mexcbt/ags.php/2/lineitems/c4d5fef2-5101-11ec-bb1e-48fa0e5788a5';

    /** @var Harness Harness. */
    private Harness $h;

    /** @var array<int,array<string,mixed>> Scores the fake platform received. */
    private array $scores = [];

    protected function setUp(): void {
        $this->h = new Harness();
        $this->scores = [];
        $this->h->http->on('POST', Harness::TOKEN, function (string $url, array $headers, string $body): array {
            parse_str($body, $form);
            $claims = Jwt::verify($form['client_assertion'], $this->h->app->jwks->tool_jwks());
            $ok = $claims['iss'] === 'MDAwMDAx' && $claims['sub'] === 'MDAwMDAx' && $claims['aud'] === Harness::TOKEN
                && $form['scope'] === LaunchChecks::SCOPE_SCORE
                && $claims['https://purl.imsglobal.org/spec/lti/claim/deployment_id'] === self::DEPLOYMENT;
            return $ok ? ['status' => 200, 'headers' => [], 'body' => '{"access_token":"platform-token-123456",'
                . '"token_type":"bearer","expires_in":3600,"scope":"' . LaunchChecks::SCOPE_SCORE . '"}']
                : ['status' => 400, 'headers' => [], 'body' => '{"error":"invalid_client"}'];
        });
        $this->h->http->on('POST', self::LINEITEM . '/scores', function (string $url, array $headers, string $body): array {
            $this->assertSame('Bearer platform-token-123456', $headers['Authorization']);
            $this->assertSame('application/vnd.ims.lis.v1.score+json', $headers['Content-Type']);
            $this->scores[] = json_decode($body, true);
            return ['status' => 204, 'headers' => [], 'body' => ''];
        });
    }

    protected function tearDown(): void {
        $this->h->cleanup();
    }

    /**
     * Runs the OIDC login and returns the auth-request parameters.
     *
     * @param string $target target_link_uri.
     * @return array<string,string>
     */
    private function login(string $target): array {
        $res = $this->h->call('GET', '/lti/login', [
            'iss' => Harness::ISSUER,
            'login_hint' => 'opaque-hint',
            'target_link_uri' => $target,
            'lti_message_hint' => 'msg-hint',
            'lti_deployment_id' => self::DEPLOYMENT,
            'client_id' => 'MDAwMDAx',
        ]);
        $this->assertSame(302, $res->status, $res->body);
        $location = $res->headers['Location'];
        $this->assertStringStartsWith('https://platform.test/mod/mexcbt/auth.php?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('openid', $params['scope']);
        $this->assertSame('id_token', $params['response_type']);
        $this->assertSame('form_post', $params['response_mode']);
        $this->assertSame('none', $params['prompt']);
        $this->assertSame(Harness::BASE . '/lti/launch', $params['redirect_uri']);
        $this->assertSame('msg-hint', $params['lti_message_hint']);
        return $params;
    }

    /**
     * Common id_token claims.
     *
     * @param array<string,string> $auth Auth-request params.
     * @param string $target target_link_uri.
     * @param string $sub Subject.
     * @param array<int,string> $roles Roles.
     * @return array<string,mixed>
     */
    private function claims(array $auth, string $target, string $sub, array $roles): array {
        return [
            'iss' => Harness::ISSUER,
            'sub' => $sub,
            'aud' => ['MDAwMDAx'],
            'iat' => $this->h->now(),
            'exp' => $this->h->now() + 300,
            'nonce' => $auth['nonce'],
            LaunchChecks::LTI . 'message_type' => 'LtiResourceLinkRequest',
            LaunchChecks::LTI . 'version' => '1.3.0',
            LaunchChecks::LTI . 'deployment_id' => self::DEPLOYMENT,
            LaunchChecks::LTI . 'target_link_uri' => $target,
            LaunchChecks::LTI . 'roles' => $roles,
            LaunchChecks::LTI . 'context' => ['id' => '2', 'title' => '6年1組'],
            LaunchChecks::LTI . 'resource_link' => ['id' => 'ba629a2c-5101-11ec-bb1e-48fa0e5788a5', 'title' => '算数'],
            LaunchChecks::AGS => ['scope' => [LaunchChecks::SCOPE_SCORE], 'lineitem' => self::LINEITEM],
            LaunchChecks::LTI . 'custom' => new \stdClass(),
        ];
    }

    /**
     * Extracts the hidden launch_id from a page.
     *
     * @param string $html Page.
     * @return string
     */
    private function launch_id(string $html): string {
        $this->assertMatchesRegularExpression('/name="launch_id" value="([^"]+)"/', $html);
        preg_match('/name="launch_id" value="([^"]+)"/', $html, $m);
        return $m[1];
    }

    public function test_full_test_flow(): void {
        $target = Harness::BASE . LaunchChecks::PATH_TEST . '?delivery=' . rawurlencode(Harness::DELIVERY);
        $auth = $this->login($target);
        $learner = ['http://purl.imsglobal.org/vocab/lis/v2/institution/person#Student',
            'http://purl.imsglobal.org/vocab/lis/v2/membership#Learner'];
        $idtoken = Harness::sign($this->claims($auth, $target, self::SUB, $learner));
        $res = $this->h->call('POST', '/lti/launch', [], ['id_token' => $idtoken, 'state' => $auth['state']]);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertStringContainsString('mock-test-form', $res->body);
        $launchid = $this->launch_id($res->body);

        $report = $this->h->call('GET', '/_mock/checks/last')->decoded();
        $this->assertTrue($report['ok'], json_encode($report));
        $this->assertSame('test', $report['kind']);

        // Replaying the same form post fails: state used, nonce used.
        $replay = $this->h->call('POST', '/lti/launch', [], ['id_token' => $idtoken, 'state' => $auth['state']]);
        $this->assertSame(401, $replay->status);

        $res = $this->h->call('POST', '/lti/submit', [], ['launch_id' => $launchid,
            'answer' => [1 => 'choice_6', 2 => 'choice_9', 3 => 'choice_12', 4 => 'choice_1']]);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertStringContainsString('<strong>15</strong>', $res->body);
        $this->assertCount(1, $this->scores);
        $score = $this->scores[0];
        $this->assertSame(self::SUB, $score['userId']);
        $this->assertEquals(15, $score['scoreGiven']);
        $this->assertEquals(20, $score['scoreMaximum']);
        $this->assertSame('Completed', $score['activityProgress']);
        $this->assertSame('FullyGraded', $score['gradingProgress']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $score['timestamp']);

        $again = $this->h->call('POST', '/lti/submit', [], ['launch_id' => $launchid, 'answer' => []]);
        $this->assertSame(409, $again->status);

        $this->h->ms += 100;
        $body = $this->h->call('GET', '/v2/xAPI/statements', ['since' => '2000-01-01T00:00:00.000Z'], [],
            ['Authorization' => 'Bearer ' . $this->h->token()])->decoded();
        $verbs = array_map(fn($s) => basename($s['verb']['id']), $body['statements']);
        $this->assertSame(['attempted', 'answered', 'answered', 'answered', 'answered', 'completed'], $verbs);
        foreach ($body['statements'] as $statement) {
            $this->assertSame(['objectType' => 'Agent', 'account' => ['homePage' => Harness::ISSUER, 'name' => self::SUB]],
                $statement['actor']);
            $this->assertSame(Harness::DELIVERY,
                $statement['context']['extensions']['https://mexcbt.mext.go.jp/deliveryId']);
        }
        $completed = end($body['statements']);
        $this->assertEquals(['scaled' => 0.75, 'max' => 20, 'raw' => 15], $completed['result']['score']);

        // Teacher review of that learner (資料6 shape).
        $reviewtarget = Harness::BASE . LaunchChecks::PATH_REVIEW . '?delivery=' . rawurlencode(Harness::DELIVERY);
        $auth = $this->login($reviewtarget);
        $claims = $this->claims($auth, $reviewtarget, self::TEACHER, [
            'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Faculty',
            'http://purl.imsglobal.org/vocab/lis/v2/membership#Instructor']);
        $claims[LaunchChecks::LTI . 'custom'] = ['for_user_id' => self::SUB, 'for_roles' => $learner,
            'custom_show_score' => true, 'custom_show_correct' => true];
        $res = $this->h->call('POST', '/lti/launch', [], ['id_token' => Harness::sign($claims), 'state' => $auth['state']]);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertStringContainsString('id="mock-review-score"', $res->body);
        $this->assertTrue($this->h->call('GET', '/_mock/checks/last')->decoded()['ok']);
    }

    public function test_unknown_issuer_login_refused(): void {
        $res = $this->h->call('GET', '/lti/login', ['iss' => 'https://evil.test', 'login_hint' => 'x',
            'target_link_uri' => Harness::BASE . '/deep-linking-launch']);
        $this->assertSame(400, $res->status);
    }

    public function test_bad_signature_is_refused_and_reported(): void {
        $target = Harness::BASE . LaunchChecks::PATH_TEST . '?delivery=' . rawurlencode(Harness::DELIVERY);
        $auth = $this->login($target);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $idtoken = Jwt::encode($this->claims($auth, $target, self::SUB, []), $pem, 'platform-kid-1');
        $res = $this->h->call('POST', '/lti/launch', [], ['id_token' => $idtoken, 'state' => $auth['state']]);
        $this->assertSame(401, $res->status);
        $report = $this->h->call('GET', '/_mock/checks/last')->decoded();
        $this->assertFalse($report['ok']);
        $this->assertFalse(LaunchChecks::result($report, 'sig'));
    }

    /**
     * Runs a Deep Linking launch and returns the verified response claims.
     *
     * @return array<string,mixed>
     */
    private function deep_link(): array {
        $target = Harness::BASE . '/deep-linking-launch';
        $auth = $this->login($target);
        $claims = $this->claims($auth, $target, self::TEACHER, [
            'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Faculty',
            'http://purl.imsglobal.org/vocab/lis/v2/membership#Instructor']);
        $claims[LaunchChecks::LTI . 'message_type'] = 'LtiDeepLinkingRequest';
        unset($claims[LaunchChecks::LTI . 'resource_link'], $claims[LaunchChecks::AGS], $claims[LaunchChecks::LTI . 'custom']);
        $claims[LaunchChecks::DL] = [
            'deep_link_return_url' => 'https://platform.test/mod/mexcbt/deeplinkreturn.php',
            'accept_types' => ['ltiResourceLink'],
            'accept_presentation_document_targets' => ['window'],
            'data' => 'csrf-data-123',
        ];
        $res = $this->h->call('POST', '/lti/launch', [], ['id_token' => Harness::sign($claims), 'state' => $auth['state']]);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertStringContainsString('mock-picker-form', $res->body);
        $this->assertTrue($this->h->call('GET', '/_mock/checks/last')->decoded()['ok']);
        $launchid = $this->launch_id($res->body);
        $res = $this->h->call('POST', '/lti/deeplink/select', [], ['launch_id' => $launchid,
            'delivery' => [Harness::DELIVERY]]);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertStringContainsString('action="https://platform.test/mod/mexcbt/deeplinkreturn.php"', $res->body);
        preg_match('/name="JWT" value="([^"]+)"/', $res->body, $m);
        $again = $this->h->call('POST', '/lti/deeplink/select', [], ['launch_id' => $launchid,
            'delivery' => [Harness::DELIVERY]]);
        $this->assertSame(409, $again->status);
        return Jwt::verify($m[1], $this->h->app->jwks->tool_jwks());
    }

    public function test_deep_linking_response(): void {
        $claims = $this->deep_link();
        $this->assertSame('MDAwMDAx', $claims['iss']);
        $this->assertSame(Harness::ISSUER, $claims['aud']);
        $this->assertNotEmpty($claims['nonce']);
        $this->assertSame('LtiDeepLinkingResponse', $claims[LaunchChecks::LTI . 'message_type']);
        $this->assertSame(self::DEPLOYMENT, $claims[LaunchChecks::LTI . 'deployment_id']);
        $this->assertSame('csrf-data-123', $claims['https://purl.imsglobal.org/spec/lti-dl/claim/data']);
        $items = $claims['https://purl.imsglobal.org/spec/lti-dl/claim/content_items'];
        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame('ltiResourceLink', $item['type']);
        $this->assertSame(Harness::BASE . LaunchChecks::PATH_TEST
            . '?delivery=http%3A%2F%2Fcbt.mock.local%2Ftao.rdf%23i0001', $item['url']);
        $this->assertSame(20, $item['lineItem']['scoreMaximum']);
        $meta = $item['custom'][DeepLinkController::METADATA_KEY];
        $this->assertSame(['Submitted', 'Completed'], $meta['testReview']['reviewableStatus']);
        $this->assertStringContainsString(LaunchChecks::PATH_REVIEW, $meta['testReview']['url']);
        $this->assertSame(['custom_show_score' => true, 'custom_show_correct' => true], $meta['testReview']['custom']);
        $this->assertSame(1, $meta['maxAttempts']);
        $this->assertSame(['8260263111100000'], $meta['academicStandardCodes']);
    }

    public function test_json_string_metadata_and_non_reviewable(): void {
        $tests = $this->h->app->config->tests();
        $tests[0]['reviewable'] = false;
        unset($tests[0]['max_attempts']);
        $this->h->cleanup();
        $this->h = new Harness(['dl_metadata_encoding' => 'json-string', 'tests' => $tests]);
        $item = DeepLinkController::content_item($this->h->app->config, $tests[0]);
        $raw = $item['custom'][DeepLinkController::METADATA_KEY];
        $this->assertIsString($raw);
        $meta = json_decode($raw, true);
        $this->assertArrayHasKey('testReview', $meta);
        $this->assertNull($meta['testReview']);
        $this->assertArrayHasKey('maxAttempts', $meta);
        $this->assertNull($meta['maxAttempts']);
    }

    public function test_tool_jwks_is_public_only(): void {
        $jwks = $this->h->call('GET', '/.well-known/jwks.json')->decoded();
        $this->assertCount(1, $jwks['keys']);
        $this->assertSame(['kty', 'alg', 'use', 'kid', 'e', 'n'], array_keys($jwks['keys'][0]));
        $this->assertSame(0, preg_match('/PRIVATE/', Util::json($jwks)));
    }
}
