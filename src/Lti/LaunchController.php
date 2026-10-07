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
 * redirect_uri (`/lti/launch`) and the fake test submission (`/lti/submit`).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Lti;

use MockMexcbt\App;
use MockMexcbt\FakeTest;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Jwt\Jwt;
use MockMexcbt\Jwt\JwtException;
use MockMexcbt\StudyLog\StatementFactory;
use MockMexcbt\Util;

/**
 * Verifies the id_token, records the check report and shows the test, review or picker page.
 */
final class LaunchController {
    /** Test-delivery target path (資料5). */
    public const PATH_TEST = LaunchChecks::PATH_TEST;
    /** Review target path (資料6). */
    public const PATH_REVIEW = LaunchChecks::PATH_REVIEW;
    /** Checks whose failure stops the launch (a real tool would refuse it). */
    public const FATAL = ['sig', 'iss', 'aud', 'nonce', 'exp', 'state'];
    /** Pending logins expire after this many seconds. */
    private const LOGIN_TTL = 600;
    /** A launch can be submitted or used for Deep Linking for this many seconds. */
    public const LAUNCH_TTL = 7200;

    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * Handles the platform's form post (`id_token`, `state`).
     *
     * @param Request $request Request.
     * @return Response
     */
    public function launch(Request $request): Response {
        $config = $this->app->config;
        $store = $this->app->store;
        $now = $this->app->now();
        $idtoken = $request->str('id_token');
        $state = $request->str('state');
        if ($request->str('error') !== '') {
            return $this->app->error_page('学習eポータルが認可エラーを返しました: ' . $request->str('error') . ' '
                . $request->str('error_description'), 400);
        }
        if ($idtoken === '') {
            return $this->app->error_page('id_token がありません。', 400);
        }
        $login = $state === '' ? null : $store->one('SELECT * FROM logins WHERE state = ? AND used = 0 AND created_at >= ?',
            [$state, $now - self::LOGIN_TTL]);
        if ($login !== null) {
            $store->run('UPDATE logins SET used = 1 WHERE state = ?', [$state]);
        }

        $sigok = false;
        $sigdetail = '';
        $claims = [];
        try {
            $claims = $this->app->jwks->verify_remote($idtoken, (string) $config->get('platform.jwks_url', ''));
            $sigok = true;
            $sigdetail = 'RS256 verified against ' . $config->get('platform.jwks_url');
        } catch (JwtException $e) {
            $sigdetail = $e->reason . ': ' . $e->getMessage();
            try {
                $claims = Jwt::parse($idtoken)['payload'];
            } catch (JwtException $e2) {
                $claims = [];
            }
        }
        $noncefresh = false;
        if ($sigok && is_string($claims['nonce'] ?? null)) {
            $expiry = is_numeric($claims['exp'] ?? null) ? (int) $claims['exp'] + $config->skew() : $now + 3600;
            $noncefresh = $store->use_once('nonce:' . $claims['nonce'], max($expiry, $now + 60), $now);
        }

        $report = (new LaunchChecks())->run($claims, [
            'sig_ok' => $sigok,
            'sig_detail' => $sigdetail,
            'issuer' => $config->issuer(),
            'client_id' => $config->client_id(),
            'now' => $now,
            'skew' => $config->skew(),
            'state_ok' => $login !== null,
            'login' => $login,
            'nonce_fresh' => $noncefresh,
        ]);
        $launchid = Util::token(18);
        $report = ['ok' => $report['ok'], 'launch_id' => $launchid, 'kind' => $report['kind'],
            'message_type' => $report['message_type'], 'at' => Util::iso_ms($this->app->now_ms()),
            'checks' => $report['checks']];
        $store->run('INSERT INTO launches (id, kind, message_type, claims, report, ok, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $launchid, $report['kind'], is_string($report['message_type']) ? $report['message_type'] : null,
            Util::json($claims), Util::json($report), $report['ok'] ? 1 : 0, $now,
        ]);

        if (!self::passes_fatal($report)) {
            return $this->app->error_page('起動を受け付けられません（id_token の検証に失敗しました）。', 401, $report);
        }
        return match ($report['kind']) {
            'test' => $this->show_test($launchid, $claims, $report),
            'review' => $this->show_review($claims, $report),
            'deeplink' => $this->app->page('picker', [
                'launchid' => $launchid,
                'tests' => $config->tests(),
                'report' => $report,
                'context' => $claims[LaunchChecks::LTI . 'context'] ?? [],
            ], 'テストの選択'),
            default => $this->app->error_page('この起動には対応していません（message_type / target_link_uri）。', 400, $report),
        };
    }

    /**
     * Whether none of the FATAL checks failed.
     *
     * @param array<string,mixed> $report Report.
     * @return bool
     */
    public static function passes_fatal(array $report): bool {
        foreach (self::FATAL as $id) {
            if (LaunchChecks::result($report, $id) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Loads a stored launch that passed the fatal checks and is still fresh.
     *
     * @param App $app Application.
     * @param string $launchid Launch id.
     * @param string $kind Expected kind.
     * @return array{claims:array<string,mixed>, report:array<string,mixed>, created_at:int}|null
     */
    public static function load_launch(App $app, string $launchid, string $kind): ?array {
        if ($launchid === '') {
            return null;
        }
        $row = $app->store->one('SELECT * FROM launches WHERE id = ? AND kind = ? AND created_at >= ?',
            [$launchid, $kind, $app->now() - self::LAUNCH_TTL]);
        if ($row === null) {
            return null;
        }
        $report = json_decode((string) $row['report'], true);
        if (!is_array($report) || !self::passes_fatal($report)) {
            return null;
        }
        return ['claims' => json_decode((string) $row['claims'], true) ?: [], 'report' => $report,
            'created_at' => (int) $row['created_at']];
    }

    /**
     * The `delivery` query parameter of the target_link_uri.
     *
     * @param array<string,mixed> $claims Claims.
     * @return string
     */
    public static function delivery_of(array $claims): string {
        $query = (string) parse_url((string) ($claims[LaunchChecks::LTI . 'target_link_uri'] ?? ''), PHP_URL_QUERY);
        parse_str($query, $params);
        return is_string($params['delivery'] ?? null) ? $params['delivery'] : '';
    }

    /**
     * Renders the fake test.
     *
     * @param string $launchid Launch id.
     * @param array<string,mixed> $claims Claims.
     * @param array<string,mixed> $report Report.
     * @return Response
     */
    private function show_test(string $launchid, array $claims, array $report): Response {
        $delivery = self::delivery_of($claims);
        $test = $this->app->config->find_test($delivery);
        if ($test === null) {
            return $this->app->error_page('テストが見つかりません（delivery = ' . $delivery . '）。', 404, $report);
        }
        $previous = (int) $this->app->store->one('SELECT COUNT(*) AS n FROM attempts WHERE sub = ? AND delivery_id = ?',
            [(string) ($claims['sub'] ?? ''), $delivery])['n'];
        return $this->app->page('test', [
            'launchid' => $launchid,
            'test' => $test,
            'items' => FakeTest::items($test),
            'previous' => $previous,
            'report' => $report,
            'resourcelink' => $claims[LaunchChecks::LTI . 'resource_link'] ?? [],
        ], (string) $test['title']);
    }

    /**
     * Renders the review of the examinee named in custom.for_user_id.
     *
     * @param array<string,mixed> $claims Claims.
     * @param array<string,mixed> $report Report.
     * @return Response
     */
    private function show_review(array $claims, array $report): Response {
        $delivery = self::delivery_of($claims);
        $test = $this->app->config->find_test($delivery);
        if ($test === null) {
            return $this->app->error_page('テストが見つかりません（delivery = ' . $delivery . '）。', 404, $report);
        }
        $custom = $claims[LaunchChecks::LTI . 'custom'] ?? [];
        $custom = is_array($custom) ? $custom : [];
        $foruser = is_string($custom['for_user_id'] ?? null) ? $custom['for_user_id'] : '';
        $attempts = $this->app->store->all('SELECT * FROM attempts WHERE sub = ? AND delivery_id = ? ORDER BY id DESC',
            [$foruser, $delivery]);
        $truthy = static fn(mixed $v): bool => $v === true || $v === 'true' || $v === '1' || $v === 1;
        return $this->app->page('review', [
            'test' => $test,
            'items' => FakeTest::items($test),
            'foruser' => $foruser,
            'attempts' => $attempts,
            'showscore' => $truthy($custom['custom_show_score'] ?? false),
            'showcorrect' => $truthy($custom['custom_show_correct'] ?? false),
            'customtypes' => array_map('get_debug_type', $custom),
            'report' => $report,
        ], 'テスト結果レビュー');
    }

    /**
     * Scores a submitted fake test, returns the score by AGS and queues xAPI statements.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function submit(Request $request): Response {
        $launchid = $request->str('launch_id');
        $launch = self::load_launch($this->app, $launchid, 'test');
        if ($launch === null) {
            return $this->app->error_page('受検セッションが無効か期限切れです。学習eポータルからもう一度起動してください。', 400);
        }
        $store = $this->app->store;
        if ($store->one('SELECT id FROM attempts WHERE launch_id = ?', [$launchid]) !== null) {
            return $this->app->error_page('この受検はすでに提出されています。', 409);
        }
        $claims = $launch['claims'];
        $sub = (string) ($claims['sub'] ?? '');
        $delivery = self::delivery_of($claims);
        $test = $this->app->config->find_test($delivery);
        if ($test === null) {
            return $this->app->error_page('テストが見つかりません。', 404);
        }
        $max = $test['max_attempts'] ?? null;
        $previous = (int) $store->one('SELECT COUNT(*) AS n FROM attempts WHERE sub = ? AND delivery_id = ?',
            [$sub, $delivery])['n'];
        if (is_int($max) && $max > 0 && $previous >= $max) {
            return $this->app->error_page('受検回数の上限（' . $max . '回）に達しています。', 409);
        }
        $answers = $request->param('answer', []);
        $scored = FakeTest::score($test, is_array($answers) ? $answers : []);
        $nowms = $this->app->now_ms();
        $startms = $launch['created_at'] * 1000;
        $store->run('INSERT INTO attempts (launch_id, sub, delivery_id, score, score_max, answers, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$launchid, $sub, $delivery, $scored['score'], $scored['max'], Util::json($scored['results']), $this->app->now()]);
        $attemptid = $store->last_id();

        $ags = $claims[LaunchChecks::AGS] ?? [];
        $lineitem = is_array($ags) && is_string($ags['lineitem'] ?? null) ? $ags['lineitem'] : '';
        $deployment = $claims[LaunchChecks::LTI . 'deployment_id'] ?? null;
        if ($lineitem === '') {
            $agsresult = ['ok' => false, 'detail' => 'no AGS lineitem in the launch'];
        } else {
            $agsresult = (new AgsClient($this->app))->post_score($lineitem, $sub, (float) $scored['score'],
                (float) $scored['max'], $startms, $nowms, is_string($deployment) ? $deployment : null);
        }
        $store->run('UPDATE attempts SET ags_status = ?, ags_detail = ? WHERE id = ?',
            [$agsresult['ok'] ? 'ok' : 'error', $agsresult['detail'], $attemptid]);

        $delay = (int) $this->app->config->get('studylog_delay_seconds', 0) * 1000;
        $statements = StatementFactory::for_attempt((string) ($claims['iss'] ?? ''), $sub, $test, $scored,
            $startms, $nowms);
        foreach ($statements as $i => $statement) {
            // Keep the API order deterministic: stored times strictly follow generation order.
            $store->add_statement($statement, $nowms + $delay + $i);
        }
        return $this->app->page('result', [
            'test' => $test,
            'scored' => $scored,
            'items' => FakeTest::items($test),
            'ags' => $agsresult,
            'statements' => count($statements),
            'delay' => intdiv($delay, 1000),
        ], '提出しました');
    }
}
