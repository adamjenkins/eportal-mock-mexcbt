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
 * Tests for the response to an unhandled exception: no internal detail unless `debug` is true.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Tests\Support\Harness;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class ErrorResponseTest extends TestCase {
    /** @var Harness|null Harness. */
    private ?Harness $h = null;

    /** @var string|false Previous error_log ini value. */
    private string|false $errorlog = false;

    /** @var string Temporary PHP error log (keeps the test output clean). */
    private string $log = '';

    protected function setUp(): void {
        $this->log = sys_get_temp_dir() . '/mockmexcbt-errlog-' . bin2hex(random_bytes(4)) . '.log';
        $this->errorlog = ini_get('error_log');
        ini_set('error_log', $this->log);
    }

    protected function tearDown(): void {
        if ($this->errorlog !== false) {
            ini_set('error_log', $this->errorlog);
        }
        @unlink($this->log);
        $this->h?->cleanup();
    }

    /**
     * Makes the next /_mock/checks/last request throw a PDOException.
     *
     * @param array<string,mixed> $overrides Config overrides.
     */
    private function broken(array $overrides = []): void {
        $this->h = new Harness($overrides);
        $this->h->app->store->run('DROP TABLE launches');
    }

    /**
     * By default the client gets a generic message; the detail goes to the PHP error log only.
     */
    public function test_exception_detail_is_not_sent_to_the_client(): void {
        $this->broken();
        $res = $this->h->call('GET', '/_mock/checks/last');
        $this->assertSame(500, $res->status);
        $this->assertSame('server_error', $res->decoded()['error']);
        $this->assertStringNotContainsString('launches', $res->body);
        $this->assertStringNotContainsString('no such table', $res->body);
        $this->assertStringContainsString('no such table', (string) @file_get_contents($this->log));
    }

    /**
     * With config `debug: true` the exception message is included as `detail`.
     */
    public function test_exception_detail_is_sent_with_debug(): void {
        $this->broken(['debug' => true]);
        $res = $this->h->call('GET', '/_mock/checks/last');
        $this->assertSame(500, $res->status);
        $this->assertStringContainsString('no such table', (string) $res->decoded()['detail']);
    }
}
