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
 * Tests for the launch check report against the V6 資料5/6/7 payloads.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Lti\LaunchChecks;
use MockMexcbt\Tests\Support\Harness;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class LaunchChecksTest extends TestCase {
    /**
     * Environment in which a sample payload is a valid launch.
     *
     * @param array<string,mixed> $claims Payload.
     * @return array<string,mixed>
     */
    private function env(array $claims): array {
        return [
            'sig_ok' => true,
            'sig_detail' => 'test',
            'issuer' => $claims['iss'],
            'client_id' => 'MDAwMDAx',
            'now' => $claims['iat'],
            'skew' => 60,
            'state_ok' => true,
            'nonce_fresh' => true,
            'login' => [
                'nonce' => $claims['nonce'],
                'deployment_id' => 'S_C113210000010',
                'target_link_uri' => $claims[LaunchChecks::LTI . 'target_link_uri'],
            ],
        ];
    }

    /**
     * Ids of failed checks.
     *
     * @param array<string,mixed> $report Report.
     * @return array<int,string>
     */
    private function failed(array $report): array {
        return array_values(array_map(fn($c) => $c['id'], array_filter($report['checks'], fn($c) => !$c['ok'])));
    }

    public function test_appx5_test_launch_passes(): void {
        $claims = Harness::fixture('v6-appx5');
        $report = (new LaunchChecks())->run($claims, $this->env($claims));
        $this->assertSame([], $this->failed($report));
        $this->assertTrue($report['ok']);
        $this->assertSame('test', $report['kind']);
        foreach (['sig', 'iss', 'aud', 'nonce', 'sub_uuid', 'roles_full_uri', 'roles_classified', 'context_present',
                'deployment_format', 'deployment_matches_login', 'ags_scope_score', 'ags_lineitem_present'] as $id) {
            $this->assertTrue(LaunchChecks::result($report, $id), $id);
        }
        $this->assertNull(LaunchChecks::result($report, 'review_for_user_id'));
        $this->assertNull(LaunchChecks::result($report, 'dl_accept_types'));
    }

    public function test_appx6_review_launch_passes_after_resource_link_fix(): void {
        $raw = Harness::fixture('v6-appx6');
        // The PDF sample's claim key "resource link" has a space instead of an underscore (V6 資料6 p.144);
        // raw, only that check fails.
        $report = (new LaunchChecks())->run($raw, $this->env($raw));
        $this->assertSame(['resource_link_present'], $this->failed($report));

        $claims = $raw;
        $claims[LaunchChecks::LTI . 'resource_link'] = $claims[LaunchChecks::LTI . 'resource link'];
        unset($claims[LaunchChecks::LTI . 'resource link']);
        $report = (new LaunchChecks())->run($claims, $this->env($claims));
        $this->assertSame([], $this->failed($report));
        $this->assertSame('review', $report['kind']);
        $this->assertTrue(LaunchChecks::result($report, 'review_for_user_id'));
        $this->assertTrue(LaunchChecks::result($report, 'review_for_roles'));
        $this->assertTrue(LaunchChecks::result($report, 'review_no_for_user_claim'));
    }

    public function test_appx7_deep_linking_passes(): void {
        $claims = Harness::fixture('v6-appx7');
        $report = (new LaunchChecks())->run($claims, $this->env($claims));
        $this->assertSame([], $this->failed($report));
        $this->assertSame('deeplink', $report['kind']);
        foreach (['dl_accept_types', 'dl_targets_window', 'dl_data_present'] as $id) {
            $this->assertTrue(LaunchChecks::result($report, $id), $id);
        }
        $this->assertNull(LaunchChecks::result($report, 'ags_scope_score'));
    }

    public function test_short_form_role_fails(): void {
        $claims = Harness::fixture('v6-appx5');
        $claims[LaunchChecks::LTI . 'roles'] = ['Learner'];
        $report = (new LaunchChecks())->run($claims, $this->env($claims));
        $this->assertFalse(LaunchChecks::result($report, 'roles_full_uri'));
        $this->assertFalse($report['ok']);
    }

    public function test_review_by_learner_fails_classification(): void {
        $claims = Harness::fixture('v6-appx6');
        $claims[LaunchChecks::LTI . 'resource_link'] = $claims[LaunchChecks::LTI . 'resource link'];
        unset($claims[LaunchChecks::LTI . 'resource link']);
        $claims[LaunchChecks::LTI . 'roles'] = ['http://purl.imsglobal.org/vocab/lis/v2/membership#Learner'];
        $report = (new LaunchChecks())->run($claims, $this->env($claims));
        $this->assertFalse(LaunchChecks::result($report, 'roles_classified'));
    }

    public function test_classify_rules(): void {
        $student = 'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Student';
        $learner = 'http://purl.imsglobal.org/vocab/lis/v2/membership#Learner';
        $faculty = 'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Faculty';
        $staff = 'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Staff';
        $this->assertSame('learner', LaunchChecks::classify([$student, $learner]));
        $this->assertSame('learner', LaunchChecks::classify([$learner]));
        $this->assertSame('staff', LaunchChecks::classify([$faculty]));
        $this->assertSame('staff', LaunchChecks::classify([$student, $faculty]));
        $this->assertSame('staff', LaunchChecks::classify([$staff]));
        $this->assertSame('staff', LaunchChecks::classify([]));
    }

    public function test_identity_and_deployment_failures(): void {
        $claims = Harness::fixture('v6-appx5');
        $claims['sub'] = '12345';
        $claims[LaunchChecks::LTI . 'deployment_id'] = '7';
        unset($claims[LaunchChecks::LTI . 'context']);
        $env = $this->env($claims);
        $env['login']['deployment_id'] = 'S_C113210000010';
        $report = (new LaunchChecks())->run($claims, $env);
        $this->assertFalse(LaunchChecks::result($report, 'sub_uuid'));
        $this->assertFalse(LaunchChecks::result($report, 'deployment_format'));
        $this->assertFalse(LaunchChecks::result($report, 'deployment_matches_login'));
        $this->assertFalse(LaunchChecks::result($report, 'context_present'));
    }

    public function test_login_without_deployment_fails_match(): void {
        $claims = Harness::fixture('v6-appx5');
        $env = $this->env($claims);
        $env['login']['deployment_id'] = null;
        $report = (new LaunchChecks())->run($claims, $env);
        $this->assertTrue(LaunchChecks::result($report, 'deployment_format'));
        $this->assertFalse(LaunchChecks::result($report, 'deployment_matches_login'));
    }

    public function test_security_failures(): void {
        $claims = Harness::fixture('v6-appx5');
        $env = $this->env($claims);
        $env['sig_ok'] = false;
        $env['issuer'] = 'https://other.test';
        $env['client_id'] = 'nope';
        $env['nonce_fresh'] = false;
        $env['now'] = $claims['exp'] + 3600;
        $report = (new LaunchChecks())->run($claims, $env);
        foreach (['sig', 'iss', 'aud', 'nonce', 'exp'] as $id) {
            $this->assertFalse(LaunchChecks::result($report, $id), $id);
        }
    }

    public function test_missing_ags_fails(): void {
        $claims = Harness::fixture('v6-appx5');
        unset($claims[LaunchChecks::AGS]);
        $report = (new LaunchChecks())->run($claims, $this->env($claims));
        $this->assertFalse(LaunchChecks::result($report, 'ags_scope_score'));
        $this->assertFalse(LaunchChecks::result($report, 'ags_lineitem_present'));
    }
}
