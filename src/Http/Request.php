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
 * Immutable HTTP request value object.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Http;

/**
 * A request as the controllers see it; built from PHP globals or directly in tests.
 */
final class Request {
    /**
     * Constructor.
     *
     * @param string $method Upper-case HTTP method.
     * @param string $path URL path without query string.
     * @param array<string,mixed> $query Query parameters.
     * @param array<string,mixed> $post Form parameters.
     * @param array<string,string> $headers Headers, lower-case names.
     * @param string $body Raw body.
     * @param string $remote Client IP address (REMOTE_ADDR); '' when unknown. In-process callers
     *     (tests, the self-test) default to the loopback address.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly string $remote = '127.0.0.1',
    ) {
    }

    /**
     * Builds the request from the PHP SAPI globals.
     *
     * @return self
     */
    public static function from_globals(): self {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }
        $body = (string) file_get_contents('php://input');
        return new self(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), $path ?: '/',
            $_GET, $_POST, $headers, $body, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    /**
     * Whether the client is on the loopback interface (127.0.0.0/8, ::1 or ::ffff:127.0.0.0/104).
     *
     * An unknown ('') address is not loopback. Behind a reverse proxy on the same host every client
     * looks like loopback: do not put the mock behind one.
     *
     * @return bool
     */
    public function is_loopback(): bool {
        $addr = strtolower(trim($this->remote));
        if (str_starts_with($addr, '::ffff:')) {
            $addr = substr($addr, 7);
        }
        if (filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return str_starts_with($addr, '127.');
        }
        return filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && inet_pton($addr) === inet_pton('::1');
    }

    /**
     * A parameter from POST, else GET.
     *
     * @param string $name Name.
     * @param mixed $default Default.
     * @return mixed
     */
    public function param(string $name, mixed $default = null): mixed {
        return $this->post[$name] ?? $this->query[$name] ?? $default;
    }

    /**
     * A string parameter (arrays are rejected as the default).
     *
     * @param string $name Name.
     * @param string $default Default.
     * @return string
     */
    public function str(string $name, string $default = ''): string {
        $value = $this->param($name);
        return is_string($value) ? $value : $default;
    }

    /**
     * A header value.
     *
     * @param string $name Name (any case).
     * @return string
     */
    public function header(string $name): string {
        return $this->headers[strtolower($name)] ?? '';
    }

    /**
     * The bearer token from the Authorization header, if any.
     *
     * @return string
     */
    public function bearer(): string {
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($this->header('authorization')), $m)) {
            return $m[1];
        }
        return '';
    }
}
