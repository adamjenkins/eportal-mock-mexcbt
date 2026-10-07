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
 * Partial: the launch check report. Variables: $report (array|null), $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (empty($report) || !is_array($report)) {
    return;
}
?>
<details class="card" <?= empty($report['ok']) ? 'open' : '' ?>>
  <summary>起動チェック結果（launch checks）:
    <span class="<?= !empty($report['ok']) ? 'ok' : 'ng' ?>"><?= !empty($report['ok']) ? 'すべて合格' : '不合格あり' ?></span>
    <span class="muted">— <?= $h($report['kind'] ?? '') ?>, <code>/_mock/checks/last</code></span></summary>
  <table>
    <thead><tr><th>id</th><th>結果</th><th>詳細</th></tr></thead>
    <tbody>
    <?php foreach ($report['checks'] ?? [] as $check) : ?>
      <tr>
        <td><code><?= $h($check['id']) ?></code></td>
        <td class="<?= $check['ok'] ? 'ok' : 'ng' ?>"><?= $check['ok'] ? 'OK' : 'NG' ?></td>
        <td><?= $h($check['detail']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</details>
