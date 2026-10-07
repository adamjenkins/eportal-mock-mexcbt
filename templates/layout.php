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
 * Page layout. Variables: $title (string), $content (already-rendered, escaped HTML), $h (escaper).
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

?><!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $h($title) ?> — モック MEXCBT</title>
<style>
:root { color-scheme: light dark; --bg: #fafafa; --fg: #1d1d1f; --muted: #5f6368; --line: #d0d4d9;
  --accent: #0b5cad; --ok: #1e7b34; --ng: #b3261e; --card: #fff; }
@media (prefers-color-scheme: dark) { :root { --bg: #16181b; --fg: #e8eaed; --muted: #a0a6ad; --line: #3a3f45;
  --accent: #8ab4f8; --ok: #81c995; --ng: #f28b82; --card: #202327; } }
body { margin: 0; background: var(--bg); color: var(--fg); font: 16px/1.7 system-ui, "Hiragino Sans", "Noto Sans JP", sans-serif; }
header { padding: 12px 16px; border-bottom: 1px solid var(--line); display: flex; gap: 12px; align-items: baseline; }
header strong { font-size: 1.05rem; }
header span { color: var(--muted); font-size: .85rem; }
main { max-width: 860px; margin: 0 auto; padding: 16px; }
.card { background: var(--card); border: 1px solid var(--line); border-radius: 8px; padding: 16px; margin: 16px 0; }
fieldset { border: 1px solid var(--line); border-radius: 8px; margin: 12px 0; padding: 12px 16px; }
legend { font-weight: 600; padding: 0 4px; }
label { display: inline-block; margin: 4px 16px 4px 0; }
button { font: inherit; padding: 8px 20px; border-radius: 6px; border: 1px solid var(--accent); background: var(--accent);
  color: var(--card); cursor: pointer; }
button.secondary { background: transparent; color: var(--accent); }
table { border-collapse: collapse; width: 100%; font-size: .9rem; }
th, td { border-bottom: 1px solid var(--line); padding: 4px 8px; text-align: left; vertical-align: top; word-break: break-all; }
.ok { color: var(--ok); font-weight: 600; } .ng { color: var(--ng); font-weight: 600; }
.muted { color: var(--muted); font-size: .85rem; }
code { font-size: .85rem; }
</style>
</head>
<body>
<header><strong>モック MEXCBT</strong><span>a mock, not MEXCBT — 開発・試験用の模擬環境です</span></header>
<main>
<?= $content ?>
</main>
</body>
</html>
