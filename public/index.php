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
 * Front controller and router script for the PHP built-in server:
 *
 *     PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8301 -t public public/index.php
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use MockMexcbt\App;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;

try {
    $app = App::from_environment(dirname(__DIR__));
    $request = Request::from_globals();
    $response = $app->handle($request);
    $response->send($request->method === 'HEAD');
} catch (\Throwable $e) {
    error_log('eportal-mock-mexcbt: ' . $e->getMessage());
    // Startup failed (config or state directory): the detail is in the PHP error log only.
    Response::json(['error' => 'server_error', 'detail' => 'internal error; see the PHP error log'], 500)->send();
}
