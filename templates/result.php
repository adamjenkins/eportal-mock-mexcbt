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
 * Submission result. Variables: $test, $scored, $items, $ags, $statements, $delay, $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

?>
<h1>提出しました</h1>
<div class="card">
  <p>テスト: <?= $h($test['title'] ?? '') ?></p>
  <p id="mock-score">得点: <strong><?= (int) $scored['score'] ?></strong> ／ <?= (int) $scored['max'] ?> 点</p>
  <p>学習eポータルへの成績送信（AGS）:
    <span id="mock-ags" class="<?= $ags['ok'] ? 'ok' : 'ng' ?>"><?= $ags['ok'] ? '成功' : '失敗' ?></span></p>
  <p class="muted"><?= $h($ags['detail']) ?></p>
  <p>スタディ・ログ: <?= (int) $statements ?> 件のステートメントを
    <?= (int) $delay > 0 ? (int) $delay . ' 秒後に' : 'すぐに' ?>取得できるようにしました。</p>
</div>
<p>このウィンドウを閉じて、学習eポータルに戻ってください。</p>
