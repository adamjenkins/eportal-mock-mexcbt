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
 * OIDC third-party login initiation (INTL §2.1 step 1 → step 2).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Lti;

use MockMexcbt\App;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Util;

/**
 * `GET|POST /lti/login`.
 */
final class LoginController {
    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * Records the login (including `lti_deployment_id`) and redirects to the platform's auth URL.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function login(Request $request): Response {
        $config = $this->app->config;
        $iss = $request->str('iss');
        $loginhint = $request->str('login_hint');
        $target = $request->str('target_link_uri');
        $clientid = $request->str('client_id');
        if ($iss === '' || $loginhint === '' || $target === '') {
            return $this->app->error_page('ログイン開始に必要なパラメータ（iss, login_hint, target_link_uri）がありません。', 400);
        }
        if ($iss !== $config->issuer()) {
            return $this->app->error_page('未登録の発行者（iss）です: ' . $iss . '（設定値: ' . $config->issuer() . '）', 400);
        }
        if ($clientid !== '' && $clientid !== $config->client_id()) {
            return $this->app->error_page('client_id が登録値と一致しません: ' . $clientid, 400);
        }
        $authurl = (string) $config->get('platform.auth_url', '');
        if ($authurl === '') {
            return $this->app->error_page('platform.auth_url が設定されていません。', 500);
        }
        if (!$config->get('allow_insecure_http', false) && !str_starts_with($authurl, 'https://')) {
            return $this->app->error_page('allow_insecure_http が false のため、HTTPS 以外の認可エンドポイントは使えません。', 400);
        }
        $state = Util::token();
        $nonce = Util::token();
        $messagehint = $request->param('lti_message_hint');
        $deployment = $request->param('lti_deployment_id');
        $this->app->store->run('INSERT INTO logins (state, nonce, iss, login_hint, lti_message_hint, deployment_id,
                target_link_uri, client_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $state, $nonce, $iss, $loginhint, is_string($messagehint) ? $messagehint : null,
            is_string($deployment) ? $deployment : null, $target, $clientid !== '' ? $clientid : null, $this->app->now(),
        ]);
        $params = [
            'scope' => 'openid',
            'response_type' => 'id_token',
            'response_mode' => 'form_post',
            'prompt' => 'none',
            'client_id' => $config->client_id(),
            'redirect_uri' => $config->base_url() . '/lti/launch',
            'login_hint' => $loginhint,
            'state' => $state,
            'nonce' => $nonce,
        ];
        if (is_string($messagehint)) {
            $params['lti_message_hint'] = $messagehint;
        }
        $separator = str_contains($authurl, '?') ? '&' : '?';
        return Response::redirect($authurl . $separator . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }
}
