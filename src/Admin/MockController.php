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
 * `/_mock/*` inspection and seeding endpoints.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Admin;

use MockMexcbt\App;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Util;

/**
 * Test-harness endpoints. When config `admin_token` is non-empty, every call needs the header
 * `X-Mock-Token: <admin_token>`. Without it they are open to loopback clients only (local runs)
 * and refused (403) to every other client.
 */
final class MockController {
    /**
     * Constructor.
     *
     * @param App $app Application.
     */
    public function __construct(private App $app) {
    }

    /**
     * Returns a 403 response when the admin token does not match, or when no admin token is
     * configured and the client is not on the loopback interface; else null.
     *
     * @param Request $request Request.
     * @return Response|null
     */
    private function guard(Request $request): ?Response {
        $token = (string) $this->app->config->get('admin_token', '');
        if ($token === '') {
            if (!$request->is_loopback()) {
                return Response::json(['error' => 'forbidden',
                    'detail' => '/_mock/* is open to 127.0.0.1 / ::1 only unless admin_token is set'], 403);
            }
            return null;
        }
        if (!hash_equals($token, $request->header('x-mock-token'))) {
            return Response::json(['error' => 'forbidden'], 403);
        }
        return null;
    }

    /**
     * `GET /_mock/checks/last`: the check report of the most recent launch.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function last_checks(Request $request): Response {
        if ($denied = $this->guard($request)) {
            return $denied;
        }
        $row = $this->app->store->one('SELECT report FROM launches ORDER BY created_at DESC, rowid DESC LIMIT 1');
        if ($row === null) {
            return Response::json(['error' => 'no launch recorded yet'], 404);
        }
        return Response::json(json_decode((string) $row['report'], true), 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * `GET /_mock/status`: config summary, counts, last attempts.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function status(Request $request): Response {
        if ($denied = $this->guard($request)) {
            return $denied;
        }
        $attempts = $this->app->store->all('SELECT id, sub, delivery_id, score, score_max, ags_status, ags_detail,
                created_at FROM attempts ORDER BY id DESC LIMIT 10');
        return Response::json([
            'mock' => 'eportal-mock-mexcbt (a mock, not MEXCBT)',
            'config' => $this->app->config->summary(),
            'tool_kid' => $this->app->jwks->tool_key()['kid'],
            'counts' => $this->app->store->counts(),
            'recent_attempts' => $attempts,
            'now' => Util::iso_ms($this->app->now_ms()),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * `POST /_mock/reset`: clears all state. The tool key is kept unless `keys=1`.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function reset(Request $request): Response {
        if ($denied = $this->guard($request)) {
            return $denied;
        }
        $this->app->store->reset();
        $keys = $request->str('keys') === '1';
        if ($keys) {
            @unlink($this->app->config->var_dir() . '/tool.key');
        }
        return Response::json(['reset' => true, 'keys_removed' => $keys]);
    }

    /**
     * `POST /_mock/statements`: appends raw statements (one object or an array) for seeding.
     *
     * A statement's `stored` (ISO 8601) is used as its availability time when given; otherwise now.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function add_statements(Request $request): Response {
        if ($denied = $this->guard($request)) {
            return $denied;
        }
        $data = json_decode($request->body, true);
        if (!is_array($data)) {
            return Response::json(['error' => 'body must be a JSON statement or array of statements'], 400);
        }
        $list = array_is_list($data) ? $data : [$data];
        foreach ($list as $i => $statement) {
            if (!is_array($statement) || !isset($statement['actor'], $statement['verb'], $statement['object'])) {
                return Response::json(['error' => 'statement ' . $i . ' needs actor, verb and object'], 400);
            }
        }
        $ids = [];
        $inserted = 0;
        $now = $this->app->now_ms();
        foreach ($list as $i => $statement) {
            $statement['id'] ??= Util::uuid4();
            $stored = is_string($statement['stored'] ?? null) ? Util::parse_iso_ms($statement['stored']) : null;
            if ($this->app->store->add_statement($statement, $stored ?? ($now + $i))) {
                $inserted++;
            }
            $ids[] = $statement['id'];
        }
        return Response::json(['ids' => $ids, 'inserted' => $inserted]);
    }
}
