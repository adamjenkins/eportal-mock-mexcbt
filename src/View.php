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
 * Plain-PHP template renderer.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt;

/**
 * Renders templates/<name>.php inside templates/layout.php. Templates escape every value with
 * `$h()` (htmlspecialchars); none echoes raw input.
 */
final class View {
    /**
     * Constructor.
     *
     * @param string $dir Template directory.
     */
    public function __construct(private string $dir) {
    }

    /**
     * Renders a page.
     *
     * @param string $name Template name without extension.
     * @param array<string,mixed> $vars Variables.
     * @param string $title Page title.
     * @param bool $layout Wrap in the layout.
     * @return string HTML.
     */
    public function render(string $name, array $vars, string $title, bool $layout = true): string {
        $content = $this->include($name, $vars);
        if (!$layout) {
            return $content;
        }
        return $this->include('layout', ['title' => $title, 'content' => $content]);
    }

    /**
     * Includes one template with isolated variables.
     *
     * @param string $name Template name.
     * @param array<string,mixed> $vars Variables.
     * @return string
     */
    private function include(string $name, array $vars): string {
        if (preg_match('/^[a-z_]+$/', $name) !== 1) {
            throw new \InvalidArgumentException('Bad template name');
        }
        $file = $this->dir . '/' . $name . '.php';
        $h = [Util::class, 'h'];
        $render = static function (string $__file, array $__vars, callable $h): void {
            extract($__vars, EXTR_SKIP);
            require $__file;
        };
        ob_start();
        try {
            $render($file, $vars, $h);
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
