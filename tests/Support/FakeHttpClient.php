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
 * In-memory HTTP client for tests.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests\Support;

use MockMexcbt\Http\HttpClient;

/**
 * Routes requests to closures keyed by "METHOD URL-without-query"; records every call.
 */
final class FakeHttpClient implements HttpClient {
    /** @var array<string,\Closure> Handlers. */
    public array $routes = [];

    /** @var array<int,array{method:string,url:string,headers:array<string,string>,body:string}> Calls made. */
    public array $calls = [];

    /**
     * Registers a handler.
     *
     * @param string $method Method.
     * @param string $url URL without query.
     * @param \Closure $handler fn(string $url, array $headers, string $body): array{status:int,headers:array,body:string}
     */
    public function on(string $method, string $url, \Closure $handler): void {
        $this->routes[$method . ' ' . $url] = $handler;
    }

    /**
     * {@inheritDoc}
     */
    public function request(string $method, string $url, array $headers = [], string $body = ''): array {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $key = $method . ' ' . explode('?', $url, 2)[0];
        if (!isset($this->routes[$key])) {
            return ['status' => 404, 'headers' => [], 'body' => 'no fake route for ' . $key];
        }
        return ($this->routes[$key])($url, $headers, $body);
    }
}
