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
 * Question-metadata API `GET /mjk/apis/getMetaInfo` (V6 Ⅱ-1.3.2.2 ⅲ, pp.70-77; 資料9 pp.156-160).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\StudyLog;

use MockMexcbt\App;
use MockMexcbt\FakeTest;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;

/**
 * Returns a configured test's metadata in the 資料9 shape. Field values are mock defaults;
 * a test's optional `metainfo` object in config overrides top-level `q_*` fields.
 */
final class MetaInfoController {
    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * Builds the 資料9-shaped document.
     *
     * @param array<string,mixed> $test Test config.
     * @param bool $interactions Fill interaction_meta_list.
     * @return array<string,mixed>
     */
    public static function document(array $test, bool $interactions): array {
        $items = FakeTest::items($test);
        $codes = array_values(array_map('strval', (array) ($test['academic_standard_codes'] ?? [])));
        $date = '2026/04/01 09:00:00';
        $doc = [
            'delivery_id' => (string) $test['delivery_id'],
            'test_id' => (string) ($test['test_id'] ?? ''),
            'q_content_id' => 'mock-' . substr(sha1((string) $test['delivery_id']), 0, 16),
            'q_work_manage_id' => 'mock',
            'q_publisher_cd' => '999999',
            'q_publisher_name' => 'モック MEXCBT',
            'q_test_type_id' => '99999999999',
            'q_test_type_name' => 'モック_練習問題',
            'q_issue_year' => '2026',
            'q_subject_id' => '99',
            'q_subject_name' => '各教科（共通）',
            'q_subject_child_id' => '',
            'q_subject_child_name' => '',
            'q_school_stage_id' => '99',
            'q_school_stage_name' => '共通',
            'q_grade_id' => '99',
            'q_grade_name' => '共通',
            'q_exec_count' => '1',
            'q_content_title' => (string) ($test['title'] ?? ''),
            'q_scoring_type' => '0',
            'q_difficulty' => '中',
            'q_test_time_min' => 10 * count($items),
            'q_average_score' => 50.0,
            'q_goal_score' => 60.0,
            'q_type_kbn_cd' => count($items) > 1 ? '1' : '0',
            'q_type_kbn_name' => count($items) > 1 ? '複数問題形式' : '単一問題形式',
            'q_level_id' => '',
            'q_level_name' => '',
            'q_perfect_score' => (string) ($test['score_maximum'] ?? ''),
            'q_item_count' => (string) count($items),
            'q_reserve_meta_1' => '',
            'q_reserve_meta_2' => '',
            'q_reserve_meta_3' => '',
            'q_reserve_meta_4' => '',
            'q_reserve_meta_5' => '',
            'q_reserve_meta_6' => '',
            'q_movie_voice_check' => '0',
            'q_speaking_check' => '0',
            'q_create_user_display' => 'mock',
            'q_open_date_display' => $date,
            'q_update_date_display' => $date,
        ];
        if (is_array($test['metainfo'] ?? null)) {
            foreach ($test['metainfo'] as $key => $value) {
                if (is_string($key) && str_starts_with($key, 'q_')) {
                    $doc[$key] = $value;
                }
            }
        }
        $list = [];
        foreach ($items as $item) {
            $entry = [
                'item_id' => $item['id'],
                'i_content_id' => 'mock-item-' . $item['n'],
                'i_work_manage_id' => 'mock_' . sprintf('%02d', $item['n']),
                'i_publisher_cd' => $doc['q_publisher_cd'],
                'i_publisher_name' => $doc['q_publisher_name'],
                'i_test_type_id' => $doc['q_test_type_id'],
                'i_test_type_name' => $doc['q_test_type_name'],
                'i_issue_year' => $doc['q_issue_year'],
                'i_subject_id' => $doc['q_subject_id'],
                'i_subject_name' => $doc['q_subject_name'],
                'i_subject_child_id' => '',
                'i_subject_child_name' => '',
                'i_school_stage_id' => $doc['q_school_stage_id'],
                'i_school_stage_name' => $doc['q_school_stage_name'],
                'i_grade_id' => $doc['q_grade_id'],
                'i_grade_name' => $doc['q_grade_name'],
                'i_exec_count' => '1',
                'i_content_title' => $item['title'],
            ];
            for ($i = 1; $i <= 9; $i++) {
                $entry['i_translation_cd_' . $i] = $codes[$i - 1] ?? '';
            }
            $entry += [
                'i_scoring_type' => '0',
                'i_difficulty' => '中',
                'i_test_time_min' => 10,
                'i_average_score' => 50.0,
                'i_goal_score' => 60.0,
                'i_level_id' => '',
                'i_level_name' => '',
                'i_perfect_score' => (string) $item['points'],
                'i_reserve_meta_1' => '',
                'i_reserve_meta_2' => '',
                'i_reserve_meta_3' => '',
                'i_reserve_meta_4' => '',
                'i_reserve_meta_5' => '',
                'i_reserve_meta_6' => '',
                'i_movie_voice_check' => '0',
                'i_speaking_check' => '0',
                'i_create_user_display' => 'mock',
                'i_open_date_display' => $date,
                'i_update_date_display' => $date,
                'interaction_meta_list' => $interactions ? [[
                    'interaction_id' => 'RESPONSE_' . sprintf('%02d', $item['n']),
                    'interaction_type' => 'choiceInteraction',
                ]] : [],
            ];
            $list[] = $entry;
        }
        $doc['item_meta_list'] = $list;
        $doc['delivery_range_cd'] = '0';
        $doc['school_list'] = [];
        return $doc;
    }

    /**
     * Handles the request.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function get(Request $request): Response {
        $denied = TokenController::authorise($this->app, $request, $this->app->config->testmeta_scope());
        if ($denied !== null) {
            return $denied;
        }
        $delivery = $request->str('delivery_id');
        if ($delivery === '') {
            return Response::json(['error' => 'invalid_request', 'error_description' => 'delivery_id is required'], 400);
        }
        $test = $this->app->config->find_test($delivery);
        if ($test === null) {
            return Response::json(['error' => 'invalid_request', 'error_description' => 'unknown delivery_id'], 400);
        }
        if (array_key_exists('metadata_public', $test) && $test['metadata_public'] === false) {
            return Response::json(['error' => 'not_acceptable', 'error_description' => 'metadata is not public'], 406);
        }
        $interactions = strtolower($request->str('need_interaction')) === 'true';
        return Response::json(self::document($test, $interactions));
    }
}
