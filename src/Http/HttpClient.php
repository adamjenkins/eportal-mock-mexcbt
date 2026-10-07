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
 * Outgoing HTTP client contract (JWKS fetch, AGS calls).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Http;

/**
 * Minimal client so tests can swap the network out.
 */
interface HttpClient {
    /**
     * Performs a request.
     *
     * @param string $method HTTP method.
     * @param string $url Absolute URL.
     * @param array<string,string> $headers Request headers.
     * @param string $body Request body.
     * @return array{status:int, headers:array<string,string>, body:string} Status 0 = transport error.
     */
    public function request(string $method, string $url, array $headers = [], string $body = ''): array;
}
