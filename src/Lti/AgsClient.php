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
 * AGS 2.0 client: platform token (JWT client assertion) + score POST (INTL §2.6, §4).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Lti;

use MockMexcbt\App;
use MockMexcbt\Util;

/**
 * Sends a learner's score back to the platform's line item.
 */
final class AgsClient {
    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * Builds the tool's client assertion for the platform token endpoint.
     *
     * @param string $tokenurl Platform token URL (aud).
     * @param string|null $deploymentid Deployment id (LTI Core §6.2.1 SHOULD).
     * @return string JWT.
     */
    public function client_assertion(string $tokenurl, ?string $deploymentid): string {
        $now = $this->app->now();
        $clientid = $this->app->config->client_id();
        $claims = [
            'iss' => $clientid,
            'sub' => $clientid,
            'aud' => $tokenurl,
            'iat' => $now,
            'exp' => $now + 300,
            'jti' => Util::uuid4(),
        ];
        if ($deploymentid !== null && $deploymentid !== '') {
            $claims['https://purl.imsglobal.org/spec/lti/claim/deployment_id'] = $deploymentid;
        }
        return $this->app->jwks->sign($claims);
    }

    /**
     * Gets an access token from the platform.
     *
     * @param string $scope Space-separated scopes.
     * @param string|null $deploymentid Deployment id.
     * @return array{ok:bool, token:string, detail:string}
     */
    public function token(string $scope, ?string $deploymentid): array {
        $tokenurl = (string) $this->app->config->get('platform.token_url', '');
        if ($tokenurl === '') {
            return ['ok' => false, 'token' => '', 'detail' => 'platform.token_url is not configured'];
        }
        $body = http_build_query([
            'grant_type' => 'client_credentials',
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $this->client_assertion($tokenurl, $deploymentid),
            'scope' => $scope,
        ], '', '&');
        $res = $this->app->http->request('POST', $tokenurl, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ], $body);
        $data = json_decode($res['body'], true);
        if ($res['status'] !== 200 || !is_array($data) || !is_string($data['access_token'] ?? null)) {
            return ['ok' => false, 'token' => '', 'detail' => 'token endpoint HTTP ' . $res['status'] . ': '
                . substr($res['body'], 0, 500)];
        }
        return ['ok' => true, 'token' => $data['access_token'], 'detail' => 'token scope ' . ($data['scope'] ?? $scope)];
    }

    /**
     * `{lineitem}/scores` keeping the line item's query string (AGS §3.4.1).
     *
     * @param string $lineitem Line item URL.
     * @return string
     */
    public static function scores_url(string $lineitem): string {
        $parts = explode('?', $lineitem, 2);
        return rtrim($parts[0], '/') . '/scores' . (isset($parts[1]) ? '?' . $parts[1] : '');
    }

    /**
     * Posts a Completed/FullyGraded score.
     *
     * @param string $lineitem Line item URL from the launch.
     * @param string $userid The learner's `sub`.
     * @param float $given Score.
     * @param float $maximum Maximum.
     * @param int $startedms Start time (ms).
     * @param int $timestampms Score timestamp (ms).
     * @param string|null $deploymentid Deployment id.
     * @return array{ok:bool, detail:string}
     */
    public function post_score(string $lineitem, string $userid, float $given, float $maximum, int $startedms,
            int $timestampms, ?string $deploymentid): array {
        $token = $this->token(LaunchChecks::SCOPE_SCORE, $deploymentid);
        if (!$token['ok']) {
            return ['ok' => false, 'detail' => $token['detail']];
        }
        $score = [
            'userId' => $userid,
            'scoreGiven' => $given,
            'scoreMaximum' => $maximum,
            'activityProgress' => 'Completed',
            'gradingProgress' => 'FullyGraded',
            'timestamp' => Util::iso_ms($timestampms),
            'submission' => [
                'startedAt' => Util::iso_ms($startedms),
                'submittedAt' => Util::iso_ms($timestampms),
            ],
        ];
        $url = self::scores_url($lineitem);
        $res = $this->app->http->request('POST', $url, [
            'Content-Type' => 'application/vnd.ims.lis.v1.score+json',
            'Authorization' => 'Bearer ' . $token['token'],
        ], Util::json($score));
        $ok = in_array($res['status'], [200, 201, 202, 204], true);
        return ['ok' => $ok, 'detail' => 'POST ' . $url . ' → HTTP ' . $res['status']
            . ($ok ? '' : ': ' . substr($res['body'], 0, 500))];
    }
}
