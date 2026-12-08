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
 * Tests for loading the configuration file.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt\Tests;

use MockMexcbt\Config;
use PHPUnit\Framework\TestCase;

/**
 * Test case.
 */
final class ConfigTest extends TestCase {
    /** @var string Temporary repository root. */
    private string $root = '';

    /** @var string|false Previous MOCK_CONFIG value. */
    private string|false $mockconfig = false;

    /** @var string|false Previous error_log ini value. */
    private string|false $errorlog = false;

    protected function setUp(): void {
        $this->root = sys_get_temp_dir() . '/mockmexcbt-root-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/config', 0700, true);
        file_put_contents($this->root . '/config/config.dist.json', json_encode(['base_url' => 'http://127.0.0.1:8301']));
        $this->mockconfig = getenv('MOCK_CONFIG');
        putenv('MOCK_CONFIG');
        $this->errorlog = ini_get('error_log');
        ini_set('error_log', $this->root . '/php-error.log');
    }

    protected function tearDown(): void {
        if ($this->errorlog !== false) {
            ini_set('error_log', $this->errorlog);
        }
        if ($this->mockconfig !== false) {
            putenv('MOCK_CONFIG=' . $this->mockconfig);
        }
        foreach (array_merge(glob($this->root . '/config/*') ?: [], glob($this->root . '/*.log') ?: []) as $file) {
            @unlink($file);
        }
        @rmdir($this->root . '/config');
        @rmdir($this->root);
    }

    /**
     * Falling back to config.dist.json (no config/config.json) writes a warning to the PHP error log.
     */
    public function test_fallback_to_dist_config_is_logged(): void {
        $config = Config::load($this->root);
        $this->assertSame('http://127.0.0.1:8301', $config->base_url());
        $log = $this->root . '/php-error.log';
        $this->assertFileExists($log);
        $this->assertStringContainsString('config.dist.json', (string) file_get_contents($log));
    }

    /**
     * With config/config.json present, nothing is logged.
     */
    public function test_own_config_is_not_logged(): void {
        file_put_contents($this->root . '/config/config.json', json_encode(['base_url' => 'http://127.0.0.1:9999']));
        $config = Config::load($this->root);
        $this->assertSame('http://127.0.0.1:9999', $config->base_url());
        $this->assertFileDoesNotExist($this->root . '/php-error.log');
    }
}
