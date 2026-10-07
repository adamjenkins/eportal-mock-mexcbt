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
 * Generates the mock tool's RSA key (var/tool.key). The server also does this on first use.
 *
 *     php bin/keygen.php [--force]
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use MockMexcbt\Config;
use MockMexcbt\Jwt\Jwks;
use MockMexcbt\Jwt\Jwt;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$force = in_array('--force', $argv, true);
$config = Config::load(dirname(__DIR__));
$path = $config->var_dir() . '/tool.key';
if (is_file($path) && !$force) {
    $jwk = Jwt::pem_to_jwk((string) file_get_contents($path));
    fwrite(STDOUT, "Key exists: {$path}\nkid: {$jwk['kid']}\n(use --force to replace it; platforms caching the old JWKS will need a refetch)\n");
    exit(0);
}
$pem = Jwks::generate($path);
$jwk = Jwt::pem_to_jwk($pem);
fwrite(STDOUT, "Wrote {$path}\nkid: {$jwk['kid']}\n");
