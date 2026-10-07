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
 * Deterministic fake test content: N arithmetic multiple-choice items per configured test.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt;

/**
 * Item generator and scorer. Nothing here imitates real MEXCBT content.
 */
final class FakeTest {
    /**
     * Items of a configured test.
     *
     * Item k (1-based) asks `a + b` with a = k + 2, b = 2k + 1; the correct choice is `choice_<a+b>`.
     * Points are `score_maximum` split as evenly as possible in whole numbers.
     *
     * @param array<string,mixed> $test Test config.
     * @return array<int,array{n:int,id:string,title:string,question:string,choices:array<string,string>,correct:string,points:int}>
     */
    public static function items(array $test): array {
        $count = max(1, (int) ($test['items'] ?? 4));
        $max = max(1, (int) ($test['score_maximum'] ?? $count));
        $base = intdiv($max, $count);
        $extra = $max % $count;
        $testid = (string) ($test['test_id'] ?? $test['delivery_id'] ?? 'urn:mock:test');
        $items = [];
        for ($k = 1; $k <= $count; $k++) {
            $a = $k + 2;
            $b = 2 * $k + 1;
            $sum = $a + $b;
            $choices = [];
            foreach ([$sum - 2, $sum - 1, $sum, $sum + 1] as $value) {
                $choices['choice_' . $value] = (string) $value;
            }
            $items[] = [
                'n' => $k,
                'id' => $testid . '-item' . $k,
                'title' => '大問' . $k,
                'question' => "問{$k}　{$a} ＋ {$b} は いくつですか。",
                'choices' => $choices,
                'correct' => 'choice_' . $sum,
                'points' => $base + ($k <= $extra ? 1 : 0),
            ];
        }
        return $items;
    }

    /**
     * Scores submitted answers.
     *
     * @param array<string,mixed> $test Test config.
     * @param array<int|string,mixed> $answers Map item number → chosen key.
     * @return array{score:int, max:int, results:array<int,array{n:int,response:string,correct:bool,points:int,max:int}>}
     */
    public static function score(array $test, array $answers): array {
        $score = 0;
        $max = 0;
        $results = [];
        foreach (self::items($test) as $item) {
            $response = $answers[$item['n']] ?? '';
            $response = is_string($response) && isset($item['choices'][$response]) ? $response : '';
            $correct = $response === $item['correct'];
            $points = $correct ? $item['points'] : 0;
            $score += $points;
            $max += $item['points'];
            $results[] = ['n' => $item['n'], 'response' => $response, 'correct' => $correct,
                'points' => $points, 'max' => $item['points']];
        }
        return ['score' => $score, 'max' => $max, 'results' => $results];
    }
}
