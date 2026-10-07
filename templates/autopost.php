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
 * Auto-submitting form back to the platform. Variables: $action, $fields, $message, $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

?>
<p><?= $h($message) ?></p>
<form method="post" action="<?= $h($action) ?>" id="mock-autopost">
  <?php foreach ($fields as $name => $value) : ?>
    <input type="hidden" name="<?= $h($name) ?>" value="<?= $h($value) ?>">
  <?php endforeach; ?>
  <button type="submit">学習eポータルへ戻る</button>
</form>
<script>document.getElementById('mock-autopost').submit();</script>
