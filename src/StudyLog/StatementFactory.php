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
 * xAPI statements in the 資料8 shapes (V6 pp.147-155).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\StudyLog;

use MockMexcbt\FakeTest;
use MockMexcbt\Util;

/**
 * Builds `attempted`, `answered` (type 1: one interaction per item) and `completed` statements.
 *
 * Shape choices copied from 資料8: `version` "1.0.0", `context.platform` "MEXCBT",
 * `context.language` "en", the deliveryId extension, `grouping` = the test id, timestamps
 * with milliseconds and `+00:00`. `completed.result.success` is the mock's own rule
 * (scaled ≥ 0.6); real MEXCBT's rule is not published.
 */
final class StatementFactory {
    /** deliveryId context extension (資料8). */
    public const EXT_DELIVERY = 'https://mexcbt.mext.go.jp/deliveryId';
    /** scoringType result extension (資料8). */
    public const EXT_SCORING = 'https://mexcbt.mext.go.jp/scoringType';

    /**
     * All statements for one submitted attempt.
     *
     * @param string $homepage actor.account.homePage (the platform `iss`).
     * @param string $sub actor.account.name (the learner UUID).
     * @param array<string,mixed> $test Test config.
     * @param array<string,mixed> $scored Output of FakeTest::score().
     * @param int $startms Launch time (ms).
     * @param int $endms Submit time (ms).
     * @return array<int,array<string,mixed>>
     */
    public static function for_attempt(string $homepage, string $sub, array $test, array $scored, int $startms,
            int $endms): array {
        $items = FakeTest::items($test);
        $out = [self::base($homepage, $sub, $test, 'attempted', self::root_object($test), $startms)];
        $count = count($items);
        $span = max(1, $endms - $startms);
        foreach ($items as $i => $item) {
            $res = $scored['results'][$i];
            $at = $startms + intdiv($span * ($i + 1), $count + 1);
            $statement = self::base($homepage, $sub, $test, 'answered', [
                'objectType' => 'Activity',
                'id' => $item['id'],
                'definition' => [
                    'name' => ['ja-jp' => $item['title']],
                    'description' => ['en' => 'item-' . $item['n'] . ', RESPONSE'],
                    'type' => 'http://adlnet.gov/expapi/activities/cmi.interaction',
                    'interactionType' => 'choice',
                ],
            ], $at);
            $statement['result'] = [
                'success' => $res['correct'],
                'duration' => 'PT' . number_format(max(0.01, $span / ($count + 1) / 1000), 2, '.', '') . 'S',
                'completion' => $res['response'] !== '',
                'extensions' => [self::EXT_SCORING => 'auto'],
                'response' => $res['response'],
                'score' => [
                    'scaled' => $res['max'] > 0 ? round($res['points'] / $res['max'], 7) : 0,
                    'max' => $res['max'],
                    'raw' => $res['points'],
                ],
            ];
            $out[] = $statement;
        }
        $completed = self::base($homepage, $sub, $test, 'completed', self::root_object($test), $endms);
        $scaled = $scored['max'] > 0 ? round($scored['score'] / $scored['max'], 7) : 0;
        $completed['result'] = [
            'success' => $scaled >= 0.6,
            'completion' => true,
            'score' => ['scaled' => $scaled, 'max' => $scored['max'], 'raw' => $scored['score']],
        ];
        $out[] = $completed;
        return $out;
    }

    /**
     * Root activity object (the delivery) used by attempted/completed.
     *
     * @param array<string,mixed> $test Test config.
     * @return array<string,mixed>
     */
    private static function root_object(array $test): array {
        return [
            'objectType' => 'Activity',
            'id' => (string) $test['delivery_id'],
            'definition' => [
                'name' => ['ja-jp' => (string) ($test['title'] ?? '')],
                'type' => 'http://adlnet.gov/expapi/activities/assessment',
            ],
        ];
    }

    /**
     * Common statement skeleton.
     *
     * @param string $homepage Account home page.
     * @param string $sub Account name.
     * @param array<string,mixed> $test Test config.
     * @param string $verb attempted|answered|completed.
     * @param array<string,mixed> $object Object.
     * @param int $ms Timestamp (ms).
     * @return array<string,mixed>
     */
    private static function base(string $homepage, string $sub, array $test, string $verb, array $object,
            int $ms): array {
        return [
            'version' => '1.0.0',
            'id' => Util::uuid4(),
            'actor' => [
                'objectType' => 'Agent',
                'account' => ['homePage' => $homepage, 'name' => $sub],
            ],
            'verb' => [
                'id' => 'http://adlnet.gov/expapi/verbs/' . $verb,
                'display' => ['en' => $verb],
            ],
            'object' => $object,
            'context' => [
                'platform' => 'MEXCBT',
                'language' => 'en',
                'extensions' => [self::EXT_DELIVERY => (string) $test['delivery_id']],
                'contextActivities' => [
                    'grouping' => [['id' => (string) ($test['test_id'] ?? $test['delivery_id'])]],
                ],
            ],
            'timestamp' => substr(Util::iso_ms($ms), 0, -1) . '+00:00',
        ];
    }
}
