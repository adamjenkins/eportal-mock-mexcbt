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
 * Study-log token endpoint `POST /api/Lti/AccessToken/{portal_id}` (V6 Ⅱ-1.3.2.2 ⅰ, pp.60-64; RFC 7523).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\StudyLog;

use MockMexcbt\App;
use MockMexcbt\Config;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Jwt\JwtException;
use MockMexcbt\Util;

/**
 * OAuth 2.0 client credentials with a JWT client assertion, the MEXCBT variant:
 * assertion iss = sub = the portal's LTI issuer, aud = this URL, jti single-use until exp;
 * errors 400 `{"error":"invalid_request"}`, 401 for an expired assertion (V6 p.62-63).
 */
final class TokenController {
    /** RFC 7523 assertion type. */
    public const ASSERTION_TYPE = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';

    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * The 400 error body of V6 p.63, plus an `error_description` for humans.
     *
     * @param string $why Description.
     * @param int $status Status.
     * @return Response
     */
    private function fail(string $why, int $status = 400): Response {
        return Response::json(['error' => $status === 401 ? 'invalid_client' : 'invalid_request',
            'error_description' => $why], $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /**
     * Issues an access token.
     *
     * @param Request $request Request.
     * @param string $portalid Path segment.
     * @return Response
     */
    public function token(Request $request, string $portalid): Response {
        $config = $this->app->config;
        $now = $this->app->now();
        if ($portalid !== (string) $config->get('portal_id', '')) {
            return $this->fail('unknown portal id');
        }
        if ($request->str('grant_type') !== 'client_credentials') {
            return $this->fail('grant_type must be client_credentials');
        }
        $type = $request->str('client_assertion_type');
        if ($type !== self::ASSERTION_TYPE && rawurldecode($type) !== self::ASSERTION_TYPE) {
            return $this->fail('client_assertion_type must be ' . self::ASSERTION_TYPE);
        }
        $assertion = $request->str('client_assertion');
        if ($assertion === '') {
            return $this->fail('client_assertion is missing (the V6 p.62 table omits it; RFC 7523 §2.2 requires it)');
        }
        $scopes = array_values(array_filter(explode(' ', $request->str('scope')), static fn($s) => $s !== ''));
        if ($scopes === []) {
            return $this->fail('scope is required');
        }
        foreach ($scopes as $scope) {
            if (!in_array($scope, [Config::SCOPE_STUDYLOG, Config::SCOPE_TESTMETA], true)) {
                return $this->fail('unknown scope ' . $scope);
            }
        }
        try {
            $claims = $this->app->jwks->verify_remote($assertion, $config->studylog_jwks_url());
        } catch (JwtException $e) {
            return $this->fail('client_assertion not verified: ' . $e->reason . ': ' . $e->getMessage());
        }
        $issuer = $config->issuer();
        if (($claims['iss'] ?? null) !== $issuer || ($claims['sub'] ?? null) !== $issuer) {
            return $this->fail('iss and sub must both be the registered issuer ' . $issuer);
        }
        $tokenurl = $config->base_url() . '/api/Lti/AccessToken/' . rawurlencode($portalid);
        $aud = $claims['aud'] ?? null;
        if (!in_array($tokenurl, is_array($aud) ? $aud : [$aud], true)) {
            return $this->fail('aud must be ' . $tokenurl);
        }
        $timeerror = Jwt::time_error($claims, $now, $config->skew());
        if ($timeerror === 'expired') {
            return $this->fail('client_assertion has expired', 401);
        }
        if ($timeerror !== null) {
            return $this->fail('client_assertion time claims invalid: ' . $timeerror);
        }
        if (!isset($claims['iat'])) {
            return $this->fail('iat is required (V6 p.61)');
        }
        $jti = $claims['jti'] ?? null;
        if (!is_string($jti) || $jti === '') {
            return $this->fail('jti is required');
        }
        if (!$this->app->store->use_once('jti:' . $jti, (int) $claims['exp'] + $config->skew(), $now)) {
            return $this->fail('jti replayed before exp');
        }
        $ttl = (int) $config->get('token_ttl', 3600);
        $token = Util::token(32);
        $this->app->store->run('DELETE FROM tokens WHERE expires_at < ?', [$now]);
        $this->app->store->run('INSERT INTO tokens (token, scope, expires_at, created_at) VALUES (?, ?, ?, ?)',
            [$token, implode(' ', $scopes), $now + $ttl, $now]);
        return Response::json(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $ttl], 200,
            ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /**
     * Checks the Bearer token of an API request for a scope.
     *
     * @param App $app Application.
     * @param Request $request Request.
     * @param string $scope Required scope.
     * @return Response|null Error response, or null when authorised.
     */
    public static function authorise(App $app, Request $request, string $scope): ?Response {
        $token = $request->bearer();
        $headers = ['WWW-Authenticate' => 'Bearer', 'X-Experience-API-Version' => '1.0.3'];
        if ($token === '') {
            return Response::json(['error' => 'invalid_token', 'error_description' => 'Bearer token required'], 401,
                $headers);
        }
        $row = $app->store->one('SELECT scope, expires_at FROM tokens WHERE token = ?', [$token]);
        if ($row === null || (int) $row['expires_at'] < $app->now()) {
            return Response::json(['error' => 'invalid_token', 'error_description' => 'unknown or expired token'], 401,
                $headers);
        }
        if (!in_array($scope, explode(' ', (string) $row['scope']), true)) {
            return Response::json(['error' => 'insufficient_scope', 'error_description' => 'needs ' . $scope], 403,
                $headers);
        }
        return null;
    }
}
