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
 * Small helpers: random tokens, UUIDs, timestamps.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt;

/**
 * Static helpers shared by the controllers.
 */
final class Util {
    /** RFC 4122 textual UUID (versions 1-8, variant 10xx), case-insensitive. */
    public const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    /**
     * Returns a URL-safe random token.
     *
     * @param int $bytes Number of random bytes.
     * @return string
     */
    public static function token(int $bytes = 24): string {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /**
     * Returns a random (version 4) UUID.
     *
     * @return string
     */
    public static function uuid4(): string {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-'
            . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }

    /**
     * Whether the value is an RFC 4122 UUID string.
     *
     * @param mixed $value Candidate.
     * @return bool
     */
    public static function is_uuid(mixed $value): bool {
        return is_string($value) && preg_match(self::UUID_REGEX, $value) === 1;
    }

    /**
     * Formats milliseconds since the epoch as ISO 8601 UTC with millisecond precision.
     *
     * @param int $ms Milliseconds since the epoch.
     * @param bool $withzone Append "Z" (true) or nothing (the study-log API example style).
     * @return string
     */
    public static function iso_ms(int $ms, bool $withzone = true): string {
        $seconds = intdiv($ms, 1000);
        $millis = $ms % 1000;
        return gmdate('Y-m-d\TH:i:s', $seconds) . sprintf('.%03d', $millis) . ($withzone ? 'Z' : '');
    }

    /**
     * Parses an ISO 8601 timestamp to milliseconds since the epoch.
     *
     * A value without a zone designator is read as UTC, as in the V6 study-log API example
     * (`2022-01-05T08:15:00.000`, V6 p.66).
     *
     * @param string $value Timestamp.
     * @return int|null Null when the value cannot be parsed.
     */
    public static function parse_iso_ms(string $value): ?int {
        $value = trim($value);
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?)?(Z|[+-]\d{2}:?\d{2})?$/i', $value)) {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            return null;
        }
        return (int) $dt->format('U') * 1000 + intdiv((int) $dt->format('u'), 1000);
    }

    /**
     * Current time in milliseconds.
     *
     * @return int
     */
    public static function now_ms(): int {
        return (int) floor(microtime(true) * 1000);
    }

    /**
     * Escapes a value for HTML output.
     *
     * @param mixed $value Value.
     * @return string
     */
    public static function h(mixed $value): string {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * JSON-encodes with the flags used everywhere in the mock.
     *
     * @param mixed $value Value.
     * @param bool $pretty Pretty-print.
     * @return string
     */
    public static function json(mixed $value, bool $pretty = false): string {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }
        return json_encode($value, $flags);
    }
}
