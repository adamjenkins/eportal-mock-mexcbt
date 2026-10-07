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
 * JWT failure.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Jwt;

/**
 * Thrown when a JWT is malformed, uses a forbidden algorithm, names an unknown key or fails
 * its signature. `$reason` is a short machine code: malformed, alg, kid, key, signature, jwks.
 */
final class JwtException extends \RuntimeException {
    /**
     * Constructor.
     *
     * @param string $reason Machine code.
     * @param string $message Human detail.
     */
    public function __construct(public readonly string $reason, string $message) {
        parent::__construct($message);
    }
}
