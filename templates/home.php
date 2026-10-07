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
 * Home page. Variables: $config (MockMexcbt\Config), $tests (array), $base (string), $h.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

?>
<h1>モック MEXCBT（eportal-mock-mexcbt）</h1>
<p>学習eポータル（Moodle の mod_mexcbt）の開発・試験用に、MEXCBT の LTI 1.3 ツールとスタディ・ログ API を模擬します。
本物の MEXCBT ではありません。</p>
<div class="card">
  <h2>学習eポータル側の登録値</h2>
  <table>
    <tr><th>ログイン開始 URL</th><td><code><?= $h($base) ?>/lti/login</code></td></tr>
    <tr><th>リダイレクト URI</th><td><code><?= $h($base) ?>/lti/launch</code></td></tr>
    <tr><th>ツール JWKS URL</th><td><code><?= $h($base) ?>/.well-known/jwks.json</code></td></tr>
    <tr><th>Deep Linking URL</th><td><code><?= $h($base) ?>/deep-linking-launch</code></td></tr>
    <tr><th>client_id</th><td><code><?= $h($config->client_id()) ?></code></td></tr>
    <tr><th>学習eポータル識別子</th><td><code><?= $h($config->get('portal_id')) ?></code></td></tr>
    <tr><th>トークン URL（スタディ・ログ）</th>
      <td><code><?= $h($base) ?>/api/Lti/AccessToken/<?= $h(rawurlencode((string) $config->get('portal_id'))) ?></code></td></tr>
    <tr><th>スタディ・ログ API</th><td><code><?= $h($base) ?>/v2/xAPI/statements</code></td></tr>
    <tr><th>問題メタ情報 API</th><td><code><?= $h($base) ?>/mjk/apis/getMetaInfo</code></td></tr>
  </table>
</div>
<div class="card">
  <h2>登録されているテスト（<?= count($tests) ?> 件）</h2>
  <table>
    <thead><tr><th>タイトル</th><th>delivery_id</th><th>配点</th><th>問題数</th></tr></thead>
    <tbody>
    <?php foreach ($tests as $test) : ?>
      <tr><td><?= $h($test['title'] ?? '') ?></td><td><code><?= $h($test['delivery_id'] ?? '') ?></code></td>
        <td><?= $h($test['score_maximum'] ?? '') ?></td><td><?= $h($test['items'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="muted">点検用: <code>/_mock/status</code>, <code>/_mock/checks/last</code></p>
