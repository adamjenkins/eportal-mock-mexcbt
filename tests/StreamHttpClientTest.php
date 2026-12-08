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
 * Tests for the outgoing HTTP client's URL scheme allow-list (no network needed).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Http\StreamHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class StreamHttpClientTest extends TestCase {
    /** @var string Temporary file. */
    private string $file = '';

    protected function tearDown(): void {
        if ($this->file !== '') {
            @unlink($this->file);
        }
    }

    /**
     * URLs that are not http or https (for example an AGS lineitem claim of `file:///…`) are never
     * opened: the client returns status 0 without reading them.
     */
    public function test_non_http_schemes_are_refused(): void {
        $marker = 'SECRET-' . bin2hex(random_bytes(6));
        $this->file = sys_get_temp_dir() . '/mockmexcbt-scheme-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($this->file, $marker);
        $client = new StreamHttpClient();
        $urls = [
            'file://' . $this->file,
            $this->file,
            'data:text/plain,' . $marker,
            'php://filter/resource=' . $this->file,
        ];
        foreach ($urls as $url) {
            $res = $client->request('GET', $url);
            $this->assertSame(0, $res['status'], $url);
            $this->assertStringNotContainsString($marker, $res['body'], $url);
        }
    }
}
