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
 * Deep Linking test picker. Variables: $launchid, $tests, $report, $context, $base, $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

?>
<h1>テストの選択</h1>
<p class="muted">コース: <?= $h(is_array($context) ? ($context['title'] ?? $context['id'] ?? '') : '') ?></p>
<form method="post" action="<?= $h($base) ?>/lti/deeplink/select" id="mock-picker-form">
  <input type="hidden" name="launch_id" value="<?= $h($launchid) ?>">
  <table>
    <thead><tr><th>選択</th><th>タイトル</th><th>配点</th><th>レビュー</th><th>受検回数上限</th></tr></thead>
    <tbody>
    <?php foreach ($tests as $i => $test) : ?>
      <tr>
        <td><input type="checkbox" name="delivery[]" id="mock-test-<?= (int) $i ?>" value="<?= $h($test['delivery_id']) ?>"></td>
        <td><label for="mock-test-<?= (int) $i ?>"><?= $h($test['title'] ?? '') ?></label></td>
        <td><?= $h($test['score_maximum'] ?? '') ?></td>
        <td><?= !empty($test['reviewable']) ? '可' : '不可' ?></td>
        <td><?= isset($test['max_attempts']) ? $h($test['max_attempts']) : '無制限' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p>
    <button type="submit" id="mock-select">選択したテストを追加</button>
    <button type="submit" name="cancel" value="1" class="secondary">キャンセル</button>
  </p>
</form>
<?php require __DIR__ . '/report_table.php'; ?>
