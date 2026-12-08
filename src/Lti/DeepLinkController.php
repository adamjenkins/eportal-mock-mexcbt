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
 * Deep Linking response (`POST /lti/deeplink/select`).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Lti;

use MockMexcbt\App;
use MockMexcbt\Config;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Util;

/**
 * Builds the signed LtiDeepLinkingResponse and auto-posts it to the platform.
 */
final class DeepLinkController {
    /** MEXCBT metadata key inside `custom` (V6 p.53-54; the nesting is inferred: V6 gives a table, no JSON sample). */
    public const METADATA_KEY = 'https://mexcbt.mext.go.jp/lti/metadata';

    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * The `ltiResourceLink` content item for one configured test (Deep Linking 2.0 §3.2; V6 p.53-54).
     *
     * @param Config $config Config.
     * @param array<string,mixed> $test Test config.
     * @return array<string,mixed>
     */
    public static function content_item(Config $config, array $test): array {
        $base = $config->base_url();
        $delivery = rawurlencode((string) $test['delivery_id']);
        $title = (string) ($test['title'] ?? '');
        $review = null;
        if (!empty($test['reviewable'])) {
            $review = [
                'reviewableStatus' => ['Submitted', 'Completed'],
                'url' => $base . LaunchChecks::PATH_REVIEW . '?delivery=' . $delivery,
                'custom' => ['custom_show_score' => true, 'custom_show_correct' => true],
            ];
        }
        $metadata = [
            'testReview' => $review,
            'maxAttempts' => isset($test['max_attempts']) && is_int($test['max_attempts']) ? $test['max_attempts'] : null,
            'academicStandardCodes' => array_values(array_map('strval', (array) ($test['academic_standard_codes'] ?? []))),
        ];
        $encoded = $config->get('dl_metadata_encoding', 'object') === 'json-string' ? Util::json($metadata) : $metadata;
        return [
            'type' => 'ltiResourceLink',
            'title' => $title,
            'url' => $base . LaunchChecks::PATH_TEST . '?delivery=' . $delivery,
            'lineItem' => ['scoreMaximum' => (int) ($test['score_maximum'] ?? 1), 'label' => $title],
            'custom' => [self::METADATA_KEY => $encoded],
        ];
    }

    /**
     * Builds the response JWT claims.
     *
     * @param App $app Application.
     * @param array<string,mixed> $request DL request claims.
     * @param array<int,array<string,mixed>> $items Content items.
     * @return array<string,mixed>
     */
    public static function response_claims(App $app, array $request, array $items): array {
        $now = $app->now();
        $settings = $request[LaunchChecks::DL] ?? [];
        $claims = [
            'iss' => $app->config->client_id(),
            'aud' => $request['iss'] ?? $app->config->issuer(),
            'iat' => $now,
            'exp' => $now + 300,
            'nonce' => Util::token(),
            LaunchChecks::LTI . 'message_type' => 'LtiDeepLinkingResponse',
            LaunchChecks::LTI . 'version' => '1.3.0',
            LaunchChecks::LTI . 'deployment_id' => $request[LaunchChecks::LTI . 'deployment_id'] ?? '',
            'https://purl.imsglobal.org/spec/lti-dl/claim/content_items' => $items,
        ];
        if (is_array($settings) && array_key_exists('data', $settings)) {
            $claims['https://purl.imsglobal.org/spec/lti-dl/claim/data'] = $settings['data'];
        }
        if ($items === []) {
            $claims['https://purl.imsglobal.org/spec/lti-dl/claim/msg'] = 'テストは選択されませんでした。';
        }
        return $claims;
    }

    /**
     * Handles the picker form.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function select(Request $request): Response {
        $launchid = $request->str('launch_id');
        $launch = LaunchController::load_launch($this->app, $launchid, 'deeplink');
        if ($launch === null) {
            return $this->app->error_page('テスト選択セッションが無効か期限切れです。', 400);
        }
        if (!$this->app->store->use_once('dl:' . $launchid, $this->app->now() + LaunchController::LAUNCH_TTL,
                $this->app->now())) {
            return $this->app->error_page('このテスト選択はすでに送信されています。', 409);
        }
        $chosen = $request->param('delivery', []);
        $chosen = is_array($chosen) ? $chosen : [$chosen];
        $items = [];
        if ($request->str('cancel') === '') {
            foreach ($chosen as $deliveryid) {
                $test = is_string($deliveryid) ? $this->app->config->find_test($deliveryid) : null;
                if ($test !== null) {
                    $items[] = self::content_item($this->app->config, $test);
                }
            }
        }
        $claims = $launch['claims'];
        $settings = $claims[LaunchChecks::DL] ?? [];
        $returnurl = is_array($settings) ? (string) ($settings['deep_link_return_url'] ?? '') : '';
        if ($returnurl === '') {
            return $this->app->error_page('deep_link_return_url がありません。', 400);
        }
        $jwt = $this->app->jwks->sign(self::response_claims($this->app, $claims, $items));
        return $this->app->page('autopost', [
            'action' => $returnurl,
            'fields' => ['JWT' => $jwt],
            'message' => count($items) . ' 件のテストを学習eポータルに送信します。',
        ], '学習eポータルへ戻ります');
    }
}
