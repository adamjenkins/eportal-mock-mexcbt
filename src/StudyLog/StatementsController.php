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
 * Study-log API `GET|HEAD /v2/xAPI/statements` (V6 Ⅱ-1.3.2.2 ⅱ, pp.65-69).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\StudyLog;

use MockMexcbt\App;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Util;

/**
 * MEXCBT deviations from the xAPI LRS rules, implemented on purpose:
 * `since` is required and inclusive, `until` inclusive, `limit` 0 or >1000 means 1000,
 * `more` is an absolute URL carrying `cursor`.
 * The time filtered on is the statement's `stored` time (when it became available).
 */
final class StatementsController {
    /** Server maximum page size (V6 p.66). */
    public const MAX_LIMIT = 1000;

    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * Error response with the xAPI version header.
     *
     * @param string $why Description.
     * @param int $status Status.
     * @return Response
     */
    private function fail(string $why, int $status = 400): Response {
        return Response::json(['error' => 'invalid_request', 'error_description' => $why], $status,
            ['X-Experience-API-Version' => '1.0.3']);
    }

    /**
     * Encodes a paging cursor.
     *
     * @param int $storedms Last stored time returned.
     * @param int $seq Last sequence returned.
     * @return string
     */
    public static function encode_cursor(int $storedms, int $seq): string {
        return rtrim(strtr(base64_encode(Util::json(['s' => $storedms, 'q' => $seq])), '+/', '-_'), '=');
    }

    /**
     * Decodes a paging cursor.
     *
     * @param string $cursor Cursor.
     * @return array{s:int,q:int}|null
     */
    public static function decode_cursor(string $cursor): ?array {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $cursor) !== 1) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);
        if (!is_array($data) || !is_int($data['s'] ?? null) || !is_int($data['q'] ?? null)) {
            return null;
        }
        return ['s' => $data['s'], 'q' => $data['q']];
    }

    /**
     * Lists statements.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function get(Request $request): Response {
        $denied = TokenController::authorise($this->app, $request, $this->app->config->studylog_scope());
        if ($denied !== null) {
            return $denied;
        }
        $version = $request->header('x-experience-api-version');
        if ($version !== '' && !str_starts_with($version, '1.0')) {
            return $this->fail('unsupported X-Experience-API-Version ' . $version);
        }
        $sincestr = $request->str('since');
        if ($sincestr === '') {
            return $this->fail('since is required (V6 p.66)');
        }
        $since = Util::parse_iso_ms($sincestr);
        if ($since === null) {
            return $this->fail('since is not an ISO 8601 timestamp');
        }
        $untilstr = $request->str('until');
        $until = $untilstr === '' ? null : Util::parse_iso_ms($untilstr);
        if ($untilstr !== '' && $until === null) {
            return $this->fail('until is not an ISO 8601 timestamp');
        }
        $limitstr = $request->str('limit', '0');
        if (preg_match('/^\d+$/', $limitstr) !== 1) {
            return $this->fail('limit must be a non-negative integer');
        }
        $limit = (int) $limitstr;
        if ($limit === 0 || $limit > self::MAX_LIMIT) {
            $limit = self::MAX_LIMIT;
        }
        $cursorstr = $request->str('cursor');
        $cursor = $cursorstr === '' ? null : self::decode_cursor($cursorstr);
        if ($cursorstr !== '' && $cursor === null) {
            return $this->fail('cursor is not valid (copy the more URL unchanged)');
        }

        $nowms = $this->app->now_ms();
        $sql = 'SELECT seq, stored_ms, body FROM statements WHERE stored_ms >= ? AND stored_ms <= ?';
        $params = [$since, $nowms];
        if ($until !== null) {
            $sql .= ' AND stored_ms <= ?';
            $params[] = $until;
        }
        if ($cursor !== null) {
            $sql .= ' AND (stored_ms > ? OR (stored_ms = ? AND seq > ?))';
            array_push($params, $cursor['s'], $cursor['s'], $cursor['q']);
        }
        $sql .= ' ORDER BY stored_ms ASC, seq ASC LIMIT ' . ($limit + 1);
        $rows = $this->app->store->all($sql, $params);
        $hasmore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $statements = [];
        foreach ($rows as $row) {
            $statement = json_decode((string) $row['body'], true);
            if (is_array($statement)) {
                $statement['stored'] ??= Util::iso_ms((int) $row['stored_ms']);
                $statements[] = $statement;
            }
        }
        $body = ['statements' => $statements];
        if ($hasmore && $rows !== []) {
            $last = end($rows);
            $query = ['since' => $sincestr];
            if ($untilstr !== '') {
                $query['until'] = $untilstr;
            }
            if ($request->str('limit') !== '') {
                $query['limit'] = $request->str('limit');
            }
            $query['cursor'] = self::encode_cursor((int) $last['stored_ms'], (int) $last['seq']);
            $body['more'] = $this->app->config->base_url() . '/v2/xAPI/statements?'
                . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        return Response::json($body, 200, [
            'X-Experience-API-Version' => '1.0.3',
            'X-Experience-API-Consistent-Through' => Util::iso_ms($nowms),
        ]);
    }
}
