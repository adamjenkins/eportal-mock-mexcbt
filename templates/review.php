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
 * Test review page. Variables: $test, $items, $foruser, $attempts, $showscore, $showcorrect, $customtypes,
 * $report, $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

?>
<h1>テスト結果レビュー</h1>
<p><?= $h($test['title'] ?? '') ?></p>
<p class="muted">対象の児童生徒（利用者識別子）: <code id="mock-review-user"><?= $h($foruser) ?></code></p>
<?php if (!$attempts) : ?>
  <p id="mock-review-empty">この児童生徒の受検記録はありません。</p>
<?php else : ?>
  <?php $latest = $attempts[0]; $results = json_decode((string) $latest['answers'], true) ?: []; ?>
  <div class="card">
    <p>受検回数: <?= count($attempts) ?> 回（最新の結果を表示）</p>
    <?php if ($showscore) : ?>
      <p id="mock-review-score">得点: <strong><?= $h($latest['score']) ?></strong> ／ <?= $h($latest['score_max']) ?> 点</p>
    <?php endif; ?>
    <table>
      <thead><tr><th>問題</th><th>解答</th><th>正誤</th><?php if ($showcorrect) : ?><th>正答</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($items as $i => $item) : ?>
        <?php $r = $results[$i] ?? ['response' => '', 'correct' => false]; ?>
        <tr>
          <td><?= $h($item['title']) ?></td>
          <td><?= $h($item['choices'][$r['response']] ?? '（無解答）') ?></td>
          <td class="<?= $r['correct'] ? 'ok' : 'ng' ?>"><?= $r['correct'] ? '正' : '誤' ?></td>
          <?php if ($showcorrect) : ?><td><?= $h($item['choices'][$item['correct']]) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<p class="muted">custom の値の型: <code><?= $h(json_encode($customtypes, JSON_UNESCAPED_UNICODE)) ?></code>
  （資料6 は真偽値、LTI Core は文字列。どちらも受け付けます）</p>
<?php require __DIR__ . '/report_table.php'; ?>
