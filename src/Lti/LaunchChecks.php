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
 * The launch check report (RELATIONS §7.3).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Lti;

use MockMexcbt\Util;

/**
 * Pure checks over a decoded id_token plus what the mock knows about the login.
 *
 * The ids in RELATIONS §7.3 are all produced. Additional ids (also counted in `ok`):
 * `exp`, `state`, `message_type`, `version`, `target_link_uri`, `resource_link_present`,
 * `review_no_for_user_claim`, `dl_return_url`.
 */
final class LaunchChecks {
    /** LTI claim prefix. */
    public const LTI = 'https://purl.imsglobal.org/spec/lti/claim/';
    /** AGS endpoint claim. */
    public const AGS = 'https://purl.imsglobal.org/spec/lti-ags/claim/endpoint';
    /** DL settings claim. */
    public const DL = 'https://purl.imsglobal.org/spec/lti-dl/claim/deep_linking_settings';
    /** AGS score scope. */
    public const SCOPE_SCORE = 'https://purl.imsglobal.org/spec/lti-ags/scope/score';
    /** Test-delivery target path (資料5). */
    public const PATH_TEST = '/ltiDeliveryProvider/DeliveryTool/launch1p3';
    /** Review target path (資料6). */
    public const PATH_REVIEW = '/ltiTestReview/ReviewTool/launch1p3';

    /** Learner-side role URIs [SPEC LTI-3]. */
    private const LEARNER_ROLES = [
        'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Student',
        'http://purl.imsglobal.org/vocab/lis/v2/membership#Learner',
    ];
    /** Staff-side role URIs [SPEC LTI-3]. */
    private const STAFF_ROLES = [
        'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Faculty',
        'http://purl.imsglobal.org/vocab/lis/v2/membership#Instructor',
    ];

    /** @var array<int,array{id:string,ok:bool,detail:string}> Collected checks. */
    private array $checks = [];

    /**
     * Classifies a launch: test, review, deeplink or unknown.
     *
     * @param array<string,mixed> $claims Payload.
     * @return string
     */
    public static function kind(array $claims): string {
        $type = $claims[self::LTI . 'message_type'] ?? null;
        if ($type === 'LtiDeepLinkingRequest') {
            return 'deeplink';
        }
        if ($type !== 'LtiResourceLinkRequest') {
            return 'unknown';
        }
        $path = (string) parse_url((string) ($claims[self::LTI . 'target_link_uri'] ?? ''), PHP_URL_PATH);
        if (str_ends_with($path, self::PATH_REVIEW)) {
            return 'review';
        }
        if (str_ends_with($path, self::PATH_TEST)) {
            return 'test';
        }
        return 'unknown';
    }

    /**
     * MEXCBT's learner/staff reading of a role list [SPEC LTI-3; V6 p.49].
     *
     * @param mixed $roles Role list.
     * @return string `learner` or `staff`.
     */
    public static function classify(mixed $roles): string {
        $roles = is_array($roles) ? $roles : [];
        $learner = (bool) array_intersect($roles, self::LEARNER_ROLES);
        $staff = (bool) array_intersect($roles, self::STAFF_ROLES);
        return ($learner && !$staff) ? 'learner' : 'staff';
    }

    /**
     * Whether every role is a full URI and the list is non-empty.
     *
     * @param mixed $roles Role list.
     * @return bool
     */
    public static function all_full_uris(mixed $roles): bool {
        if (!is_array($roles) || $roles === [] || !array_is_list($roles)) {
            return false;
        }
        foreach ($roles as $role) {
            if (!is_string($role) || preg_match('#^https?://[^\s/]+/\S+$#', $role) !== 1) {
                return false;
            }
        }
        return true;
    }

    /**
     * Runs all checks.
     *
     * @param array<string,mixed> $claims Decoded id_token payload.
     * @param array<string,mixed> $env Facts outside the token:
     *     sig_ok (bool), sig_detail (string), issuer (string), client_id (string), now (int), skew (int),
     *     state_ok (bool), login (?array with nonce, deployment_id, target_link_uri), nonce_fresh (bool).
     * @return array{ok:bool, kind:string, message_type:mixed, checks:array<int,array{id:string,ok:bool,detail:string}>}
     */
    public function run(array $claims, array $env): array {
        $this->checks = [];
        $login = is_array($env['login'] ?? null) ? $env['login'] : null;
        $kind = self::kind($claims);

        $this->add('sig', (bool) ($env['sig_ok'] ?? false), (string) ($env['sig_detail'] ?? ''));
        $iss = $claims['iss'] ?? null;
        $this->add('iss', $iss === ($env['issuer'] ?? null) && $iss !== '',
            'got ' . Util::json($iss) . ', expected ' . Util::json($env['issuer'] ?? null));
        $aud = $claims['aud'] ?? null;
        $auds = is_array($aud) ? $aud : [$aud];
        $clientid = (string) ($env['client_id'] ?? '');
        $audok = $clientid !== '' && in_array($clientid, $auds, true);
        if ($audok && count($auds) > 1 && isset($claims['azp'])) {
            $audok = $claims['azp'] === $clientid;
        }
        $this->add('aud', $audok, 'aud ' . Util::json($aud) . ', client_id ' . $clientid);
        $nonce = $claims['nonce'] ?? null;
        $nonceok = is_string($nonce) && $nonce !== '' && $login !== null && hash_equals((string) $login['nonce'], $nonce)
            && (bool) ($env['nonce_fresh'] ?? false);
        $this->add('nonce', $nonceok, $login === null ? 'no login recorded for state'
            : (($env['nonce_fresh'] ?? false) ? 'compared with the nonce sent in the auth request' : 'nonce replayed'));
        $now = (int) ($env['now'] ?? time());
        $skew = (int) ($env['skew'] ?? 60);
        $expok = is_numeric($claims['exp'] ?? null) && is_numeric($claims['iat'] ?? null)
            && $claims['exp'] + $skew >= $now && $claims['iat'] - $skew <= $now;
        $this->add('exp', $expok, 'iat ' . Util::json($claims['iat'] ?? null) . ', exp ' . Util::json($claims['exp'] ?? null)
            . ', now ' . $now);
        $this->add('state', (bool) ($env['state_ok'] ?? false), 'state from the form post matched a pending login');
        $type = $claims[self::LTI . 'message_type'] ?? null;
        $this->add('message_type', in_array($type, ['LtiResourceLinkRequest', 'LtiDeepLinkingRequest'], true),
            Util::json($type));
        $this->add('version', ($claims[self::LTI . 'version'] ?? null) === '1.3.0',
            Util::json($claims[self::LTI . 'version'] ?? null));
        $tlu = $claims[self::LTI . 'target_link_uri'] ?? null;
        $this->add('target_link_uri', is_string($tlu) && $login !== null && $tlu === ($login['target_link_uri'] ?? null),
            'claim ' . Util::json($tlu) . ', login ' . Util::json($login['target_link_uri'] ?? null));

        $sub = $claims['sub'] ?? null;
        $this->add('sub_uuid', Util::is_uuid($sub), Util::json($sub));
        $roles = $claims[self::LTI . 'roles'] ?? null;
        $this->add('roles_full_uri', self::all_full_uris($roles), Util::json($roles));
        $class = self::classify($roles);
        $needstaff = in_array($kind, ['review', 'deeplink'], true);
        $this->add('roles_classified', !$needstaff || $class === 'staff',
            $class . ($needstaff ? ' (staff required for ' . $kind . ')' : ''));
        $context = $claims[self::LTI . 'context'] ?? null;
        $this->add('context_present', is_array($context) && is_string($context['id'] ?? null) && $context['id'] !== '',
            Util::json($context));
        $deployment = $claims[self::LTI . 'deployment_id'] ?? null;
        $this->add('deployment_format', is_string($deployment) && preg_match('/^[SBP]_[0-9A-Z]+$/', $deployment) === 1,
            Util::json($deployment));
        $logindep = $login['deployment_id'] ?? null;
        $this->add('deployment_matches_login',
            is_string($deployment) && is_string($logindep) && $logindep !== '' && $deployment === $logindep,
            'claim ' . Util::json($deployment) . ', login lti_deployment_id ' . Util::json($logindep));

        if ($kind === 'test' || $kind === 'review' || $kind === 'unknown' && $type === 'LtiResourceLinkRequest') {
            $link = $claims[self::LTI . 'resource_link'] ?? null;
            $this->add('resource_link_present', is_array($link) && is_string($link['id'] ?? null) && $link['id'] !== '',
                Util::json($link));
            $ags = $claims[self::AGS] ?? null;
            $scopes = is_array($ags) && is_array($ags['scope'] ?? null) ? $ags['scope'] : [];
            $this->add('ags_scope_score', in_array(self::SCOPE_SCORE, $scopes, true), Util::json($scopes));
            $lineitem = is_array($ags) ? ($ags['lineitem'] ?? null) : null;
            $this->add('ags_lineitem_present', is_string($lineitem) && filter_var($lineitem, FILTER_VALIDATE_URL) !== false,
                Util::json($lineitem));
        }
        if ($kind === 'review') {
            $custom = $claims[self::LTI . 'custom'] ?? null;
            $custom = is_array($custom) ? $custom : [];
            $this->add('review_for_user_id', Util::is_uuid($custom['for_user_id'] ?? null),
                Util::json($custom['for_user_id'] ?? null));
            $this->add('review_for_roles', self::all_full_uris($custom['for_roles'] ?? null),
                Util::json($custom['for_roles'] ?? null) . ' → ' . self::classify($custom['for_roles'] ?? null));
            $this->add('review_no_for_user_claim', !array_key_exists(self::LTI . 'for_user', $claims),
                'MEXCBT review uses custom for_user_id/for_roles, not the for_user claim (V6 p.55)');
        }
        if ($kind === 'deeplink') {
            $settings = $claims[self::DL] ?? null;
            $settings = is_array($settings) ? $settings : [];
            $this->add('dl_accept_types', in_array('ltiResourceLink', (array) ($settings['accept_types'] ?? []), true),
                Util::json($settings['accept_types'] ?? null));
            $this->add('dl_targets_window',
                in_array('window', (array) ($settings['accept_presentation_document_targets'] ?? []), true),
                Util::json($settings['accept_presentation_document_targets'] ?? null));
            $this->add('dl_data_present', is_string($settings['data'] ?? null) && $settings['data'] !== '',
                Util::json($settings['data'] ?? null));
            $this->add('dl_return_url', is_string($settings['deep_link_return_url'] ?? null)
                && filter_var($settings['deep_link_return_url'], FILTER_VALIDATE_URL) !== false,
                Util::json($settings['deep_link_return_url'] ?? null));
        }

        $ok = true;
        foreach ($this->checks as $check) {
            $ok = $ok && $check['ok'];
        }
        return ['ok' => $ok, 'kind' => $kind, 'message_type' => $type, 'checks' => $this->checks];
    }

    /**
     * Adds one check.
     *
     * @param string $id Check id.
     * @param bool $ok Outcome.
     * @param string $detail Explanation.
     */
    private function add(string $id, bool $ok, string $detail): void {
        $this->checks[] = ['id' => $id, 'ok' => $ok, 'detail' => $detail];
    }

    /**
     * Whether a check id failed in a report.
     *
     * @param array<string,mixed> $report Report from run().
     * @param string $id Check id.
     * @return bool|null Null when the check is absent.
     */
    public static function result(array $report, string $id): ?bool {
        foreach ($report['checks'] ?? [] as $check) {
            if ($check['id'] === $id) {
                return $check['ok'];
            }
        }
        return null;
    }
}
