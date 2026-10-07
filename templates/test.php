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
 * Fake test page. Variables: $launchid, $test, $items, $previous, $report, $resourcelink, $base, $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$max = $test['max_attempts'] ?? null;
?>
<h1><?= $h($test['title'] ?? '') ?></h1>
<p class="muted">これは模擬テストです（本物の MEXCBT の問題ではありません）。
  受検回数: <?= (int) $previous ?> 回<?= is_int($max) ? '／上限 ' . (int) $max . ' 回' : '' ?></p>
<form method="post" action="<?= $h($base) ?>/lti/submit" id="mock-test-form">
  <input type="hidden" name="launch_id" value="<?= $h($launchid) ?>">
  <?php foreach ($items as $item) : ?>
    <fieldset>
      <legend><?= $h($item['title']) ?>（<?= (int) $item['points'] ?>点）</legend>
      <p><?= $h($item['question']) ?></p>
      <?php foreach ($item['choices'] as $key => $label) : ?>
        <label><input type="radio" name="answer[<?= (int) $item['n'] ?>]" value="<?= $h($key) ?>"
          data-correct="<?= $key === $item['correct'] ? '1' : '0' ?>"> <?= $h($label) ?></label>
      <?php endforeach; ?>
    </fieldset>
  <?php endforeach; ?>
  <button type="submit" id="mock-submit">提出する</button>
</form>
<?php require __DIR__ . '/report_table.php'; ?>
