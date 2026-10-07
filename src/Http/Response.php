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
 * HTTP response value object.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Http;

use MockMexcbt\Util;

/**
 * A response the front controller emits, or a test inspects.
 */
final class Response {
    /**
     * Constructor.
     *
     * @param int $status HTTP status.
     * @param array<string,string> $headers Headers.
     * @param string $body Body.
     */
    public function __construct(
        public int $status = 200,
        public array $headers = [],
        public string $body = '',
    ) {
    }

    /**
     * JSON response.
     *
     * @param mixed $data Data.
     * @param int $status Status.
     * @param array<string,string> $headers Extra headers.
     * @return self
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): self {
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8'] + $headers,
            Util::json($data, true));
    }

    /**
     * HTML response.
     *
     * @param string $html Markup.
     * @param int $status Status.
     * @return self
     */
    public static function html(string $html, int $status = 200): self {
        return new self($status, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }

    /**
     * Redirect.
     *
     * @param string $url Target.
     * @return self
     */
    public static function redirect(string $url): self {
        return new self(302, ['Location' => $url], '');
    }

    /**
     * Decoded JSON body (tests).
     *
     * @return mixed
     */
    public function decoded(): mixed {
        return json_decode($this->body, true);
    }

    /**
     * Sends the response to the client.
     *
     * @param bool $headonly Omit the body (HEAD).
     */
    public function send(bool $headonly = false): void {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        header('X-Content-Type-Options: nosniff');
        if (!$headonly) {
            echo $this->body;
        }
    }
}
