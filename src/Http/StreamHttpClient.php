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
 * HTTP client on PHP streams (no curl extension needed).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Http;

/**
 * Stream-context client. TLS peers are verified (the local test site's self-signed certificate
 * fails unless `verify_tls` is false in config). Only `http` and `https` URLs are opened: the AGS
 * line item URL comes from the id_token, and PHP's stream wrappers would otherwise also read
 * `file://`, `php://`, `data:` and plain paths.
 */
final class StreamHttpClient implements HttpClient {
    /**
     * Constructor.
     *
     * @param bool $verifytls Verify TLS peers.
     * @param int $timeout Seconds.
     */
    public function __construct(private bool $verifytls = true, private int $timeout = 15) {
    }

    /**
     * {@inheritDoc}
     */
    public function request(string $method, string $url, array $headers = [], string $body = ''): array {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['status' => 0, 'headers' => [], 'body' => 'unsupported URL scheme (only http and https)'];
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $lines),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => $this->timeout,
                'follow_location' => 0,
            ],
            'ssl' => [
                'verify_peer' => $this->verifytls,
                'verify_peer_name' => $this->verifytls,
            ],
        ]);
        $result = @file_get_contents($url, false, $context);
        $raw = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        if ($result === false && $raw === []) {
            $error = error_get_last();
            return ['status' => 0, 'headers' => [], 'body' => (string) ($error['message'] ?? 'transport error')];
        }
        $status = 0;
        $out = [];
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
                $out = [];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $out[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        return ['status' => $status, 'headers' => $out, 'body' => (string) $result];
    }
}
