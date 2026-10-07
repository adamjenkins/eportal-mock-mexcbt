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
 * PHPUnit bootstrap.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
}
require_once $root . '/src/bootstrap.php';
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'MockMexcbt\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/tests/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
