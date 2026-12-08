# Mock MEXCBT (eportal-mock-mexcbt)

A standalone **mock** of the MEXCBT LTI 1.3 tool and of the MEXCBT study-log and question-metadata
APIs, for developing and testing a 学習eポータル (learning e-portal) such as the Moodle plugins
`mod_mexcbt` and `tool_eportal_xapi`.

It is part of the **学習eポータル suite for Moodle**, a set of Moodle plugins and test helpers
that let a Moodle site act as a learning e-portal under the ICT CONNECT 21
「初等中等教育におけるシステム間連携のための相互運用標準モデル」 Ver. 6.00 (March 2026), called "V6"
below:

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal): identity and LTI 1.3 launch layer (learner UUID, school code, roles)
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster): class-list import (OneRoster 1.2 Japan Profile)
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt): MEXCBT activity (LTI 1.3 launch, Deep Linking, grades)
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi): study-log link (MEXCBT study logs, xAPI to an LRS)
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal): results view
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home): home page block
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures): test fixtures and generators
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt): this repository
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs): mock xAPI LRS for local testing

> **Local development and CI only. Not for production.**
> - Bind it to `127.0.0.1` (never `0.0.0.0`).
> - `/_mock/*` (reset, seed statements, status, last launch claims) is unauthenticated unless
>   `admin_token` is set. Without `admin_token` the mock refuses `/_mock/*` to every client that is
>   not on the loopback interface.
> - Use fictional test data only, never real learners.
>
> **ローカル開発と CI 専用です。本番環境では使わないでください。**
> - 必ず `127.0.0.1` で待ち受けてください（`0.0.0.0` は不可）。
> - `/_mock/*`（リセット、ステートメントの投入、状態、直前の起動のクレーム）は、`admin_token` を設定しない限り
>   認証なしです。`admin_token` がない場合、ループバック以外からの `/_mock/*` は拒否します。
> - 架空の試験用データだけを使い、実在の児童生徒のデータは使わないでください。

**This is a mock, not MEXCBT.** Every behaviour comes from the public V6 and the international
LTI 1.3 / OAuth / xAPI specifications. Where V6 is silent or ambiguous the mock makes a
documented guess (see [Inferred shapes](#inferred-shapes-and-mock-choices)). A platform that passes
against this mock is **unverified against real MEXCBT**.

## Status

**ALPHA (0.1.0, unreleased).** Built and tested only against the other parts of this suite (the
Moodle plugins, generated rosters and the mock LRS). Not verified against the real MEXCBT, and not
conformance-certified.

## Requirements

- PHP 8.3 or 8.4 with `openssl` and `pdo_sqlite`. No Composer packages at run time (RS256 JWT
  signing and verification are implemented with `openssl_*`).
- No Moodle needed to run it. The suite plugins it is built for need Moodle 5.3:
  `mod_mexcbt` (which needs `ltisource_eportal`) for launches, and `tool_eportal_xapi` for the
  study-log and metadata APIs.
- Composer and PHPUnit 11 or 12 only to run the PHPUnit tests.

## Installation

```sh
git clone https://github.com/adamjenkins/eportal-mock-mexcbt.git
cd eportal-mock-mexcbt
```

Any directory works; nothing is installed into Moodle.

## Configuration and running

1. Copy the sample configuration:

   ```sh
   cp config/config.dist.json config/config.json
   ```

2. Set `platform.issuer` to the Moodle site's wwwroot, and `platform.auth_url`, `jwks_url` and
   `token_url` to that wwwroot followed by `/mod/mexcbt/auth.php`, `/mod/mexcbt/certs.php` and
   `/mod/mexcbt/token.php`. The sample uses the placeholder `http://moodle.example`. To read the
   wwwroot from the site's `config.php`:

   ```sh
   grep -oP '^\$CFG->wwwroot\s*=\s*[\x27"]\K[^\x27"]+' /path/to/moodle/config.php
   ```

3. Start the mock on the loopback interface:

   ```sh
   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8301 -t public public/index.php
   ```

   Open <http://127.0.0.1:8301/> for the registration values and the configured tests.

4. Register the mock in Moodle (below) and allow Moodle to reach it.

**Why `PHP_CLI_SERVER_WORKERS`:** when a learner submits a test, the mock asks the platform for an
AGS token, and the platform verifies that request by fetching the mock's JWKS. A single-process
built-in server would be busy and the platform's fetch would time out. Four workers avoid that.

The tool key is generated on first use as `var/tool.key` (or run `php bin/keygen.php`). State lives
in `var/mock.sqlite`. `var/` and `config/config.json` are git-ignored. The `MOCK_CONFIG` environment
variable names another config file; `MOCK_VAR` names another state directory. Without
`config/config.json` the mock falls back to `config.dist.json` and logs a warning.

### Register the mock in Moodle

`mod_mexcbt` settings (Site administration › Plugins › Activity modules › MEXCBT,
`/admin/settings.php?section=modsettingmexcbt`):

| Setting | Value |
|---|---|
| `clientid` | `MDAwMDAx` (= config `client_id`) |
| `portalid` | `portal-0001` (= config `portal_id`) |
| `loginurl` | `http://127.0.0.1:8301/lti/login` |
| `redirecturis` | `http://127.0.0.1:8301/lti/launch` |
| `tooljwksurl` | `http://127.0.0.1:8301/.well-known/jwks.json` |
| `deeplinkurl` | `http://127.0.0.1:8301/deep-linking-launch` |
| `issuer` | the site's wwwroot (= config `platform.issuer`) |

`tool_eportal_xapi` settings (Site administration › Plugins › Admin tools › Learning e-portal
study-log sync (MEXCBT xAPI) › Study-log sync settings, `/admin/settings.php?section=tool_eportal_xapi`):

| Setting | Value |
|---|---|
| `mexcbt_tokenurl` | `http://127.0.0.1:8301/api/Lti/AccessToken/{portalid}` |
| `portalid` | `portal-0001` |
| `mexcbt_studylogurl` | `http://127.0.0.1:8301/v2/xAPI/statements` |
| `mexcbt_metainfourl` | `http://127.0.0.1:8301/mjk/apis/getMetaInfo` |

**Moodle blocks these calls by default.** Moodle's "cURL blocked hosts list"
(`curlsecurityblockedhosts`) lists `127.0.0.0/8` and `localhost`, and "cURL allowed ports list"
(`curlsecurityallowedport`) allows only 80 and 443. On a test site, in Site administration ›
Security › HTTP security (`/admin/settings.php?section=httpsecurity`), remove the loopback entries
(or reach the mock through a hostname) and allow port 8301. The browser running the launch must
also reach `127.0.0.1:8301`, so run it on the same machine.

## Endpoints

| Method | Path | What it does |
|---|---|---|
| GET/POST | `/lti/login` | OIDC login initiation. Records `lti_deployment_id` and redirects to `platform.auth_url` (`scope=openid`, `response_type=id_token`, `response_mode=form_post`, `prompt=none`, `state`, `nonce`) |
| POST | `/lti/launch` | redirect URI. Verifies the id_token against `platform.jwks_url`, writes the check report, then shows the fake test (`/ltiDeliveryProvider/DeliveryTool/launch1p3`), the review (`/ltiTestReview/ReviewTool/launch1p3`) or the test picker (`LtiDeepLinkingRequest`) |
| POST | `/lti/submit` | scores the fake test, posts the score to `{lineitem}/scores` by AGS, queues xAPI statements |
| POST | `/lti/deeplink/select` | signs an `LtiDeepLinkingResponse` and auto-posts it (`JWT`) to `deep_link_return_url` |
| GET | `/.well-known/jwks.json` | the tool's public JWKS |
| POST | `/api/Lti/AccessToken/{portal_id}` | study-log token endpoint (client assertion iss = sub = `platform.issuer`, aud = this URL) |
| GET/HEAD | `/v2/xAPI/statements` | study logs: `since` required and inclusive, `until` inclusive, `limit` (0 or >1000 → 1000), `cursor`; `more` is an absolute URL |
| GET | `/mjk/apis/getMetaInfo` | question metadata in the 資料9 shape; `delivery_id`, `need_interaction`; 406 when `metadata_public` is false |
| GET | `/_mock/checks/last` | the last launch's check report |
| GET | `/_mock/status` | config summary, counts, recent attempts |
| POST | `/_mock/reset` | clears state (keeps the tool key unless `keys=1`) |
| POST | `/_mock/statements` | appends raw statements (one or an array); a statement's `stored` sets when it becomes visible |

When config `admin_token` is set, `/_mock/*` needs the header `X-Mock-Token` from every client. When it is
not set, `/_mock/*` answers only clients on the loopback interface (`127.0.0.0/8`, `::1`) and refuses
all others with 403.

### Check report

`GET /_mock/checks/last` returns `{ok, launch_id, kind, message_type, at, checks: [{id, ok, detail}]}`.
Check ids: `sig`, `iss`, `aud`, `nonce`, `exp`, `state`, `message_type`, `version`,
`target_link_uri`, `sub_uuid`, `roles_full_uri`, `roles_classified`, `context_present`,
`deployment_format`, `deployment_matches_login`; for test and review launches
`resource_link_present`, `ags_scope_score`, `ags_lineitem_present`; for review launches
`review_for_user_id`, `review_for_roles`, `review_no_for_user_claim`; for Deep Linking
`dl_accept_types`, `dl_targets_window`, `dl_data_present`, `dl_return_url`.

A failure of `sig`, `iss`, `aud`, `nonce`, `exp` or `state` refuses the launch (HTTP 401). Other
failures are reported but the page is still shown, so a developer can see the rest of the flow.

## Configuration keys

`config/config.dist.json` holds the documented keys: `base_url`, `client_id`, `portal_id`,
`allow_insecure_http`, `platform.{issuer, auth_url, jwks_url, token_url}`, `studylog_delay_seconds`,
`dl_metadata_encoding` (`object` | `json-string`), and `tests[]` (`delivery_id`, `test_id`, `title`,
`score_maximum`, `items`, `academic_standard_codes`, `max_attempts`, `reviewable`, `metadata_public`,
optional `metainfo` overrides of `q_*` fields).

Optional keys: `platform.studylog_jwks_url` (verifies study-log assertions; default `jwks_url`),
`swap_scopes` (true = the scope pairing printed in the V6 p.61 table), `admin_token` (required
header `X-Mock-Token` for `/_mock/*`), `debug` (true = include exception messages in HTTP 500
responses; default false, the message goes to the PHP error log only), `token_ttl` (3600),
`jwks_cache_seconds` (300), `clock_skew_seconds` (60), `verify_tls` (true), `var_dir`.

The `academic_standard_codes` value in the sample config is a 16-character placeholder, not a real
学習指導要領コード.

## Inferred shapes and mock choices

- **Deep Linking metadata nesting (inferred).** V6 p.53-54 gives only a table and no JSON sample.
  The mock puts `{testReview, maxAttempts, academicStandardCodes}` under
  `custom["https://mexcbt.mext.go.jp/lti/metadata"]`, as an object, or as a JSON string when
  `dl_metadata_encoding` is `json-string`. `testReview` is `null` for a test without review;
  `maxAttempts` is `null` for unlimited.
- **Custom booleans.** 資料6 sends `custom_show_score: true` (JSON booleans); LTI Core says custom
  values are strings. The mock emits booleans in Deep Linking items and accepts either form at review.
- **Scope pairing (unconfirmed).** The V6 p.61 table pairs スタディ・ログの取得 with
  `testmeta.readonly` and 問題メタ情報の取得 with `studylog.readonly`, while p.70 pairs the
  metadata API with `testmeta.readonly`; the names suggest p.61 is swapped. By default
  `studylog.readonly` opens the study-log API and `testmeta.readonly` the metadata API.
  `swap_scopes: true` follows the p.61 table instead.
- **`client_assertion` parameter.** The V6 p.62 table omits it; the mock requires it, as
  RFC 7523 §2.2 does.
- Token errors: 400 `{"error":"invalid_request"}` for an unknown portal id, issuer, aud, scope, a bad
  signature or a replayed `jti`; 401 for an expired assertion (V6 p.63). `token_type` is `Bearer`;
  `scope` is not echoed because it never differs from the request.
- `since`/`until` filter the time a statement became available (`stored`), which the mock also adds
  to each statement.
- A submitted test produces `attempted`, one `answered` per item (資料8 "type 1") and `completed`.
  `completed.result.success` is the mock's own rule (scaled score ≥ 0.6).
- The fake test pages mark the correct radio button with `data-correct="1"` so Behat can answer.

## Known limitations

- Only `http` and `https` URLs are fetched. The AGS line item URL is taken from the signed
  id_token and is not checked against the platform's host; `allow_insecure_http` applies only to
  `platform.auth_url`.
- One fake test format (multiple choice, one correct answer per item). No real item bank.
- No TLS of its own: run it on loopback only.
- Behind a reverse proxy on the same host every client looks like loopback, which opens
  `/_mock/*`: do not put it behind one, or set `admin_token`.

## Tests

```sh
php bin/selftest.php            # no dependencies; in-process checks
php bin/selftest.php --http     # also starts the mock and a fake platform on 8391/8392
composer install                # dev only: PHPUnit
vendor/bin/phpunit
```

`tests/fixtures/` holds verbatim copies of the V6 資料5-9 samples (see its README).

## Privacy

The mock stores what a platform sends it: learner UUIDs (`sub`), role and context claims, answers
and scores. It stores no names (V6 sends none). Use test data only. `POST /_mock/reset` clears it all.

## Support

Report bugs and ask questions at <https://github.com/adamjenkins/eportal-mock-mexcbt/issues>.
Report security problems privately as described in [SECURITY.md](SECURITY.md). See
[CONTRIBUTING.md](CONTRIBUTING.md) for pull requests.

## Licence

Copyright 2026 Adam Jenkins <adam@wisecat.net>. GNU GPL v3 or later (see `LICENSE`). The files in
`tests/fixtures/` are excerpts of 相互運用標準モデル Ver. 6.00, © ICT CONNECT 21, and are not covered
by the GPL.

---

# 日本語: 模擬 MEXCBT（eportal-mock-mexcbt）

学習eポータル（Moodle の `mod_mexcbt`、`tool_eportal_xapi` など）の開発・試験のための、MEXCBT の
LTI 1.3 ツールとスタディ・ログ API・問題メタ情報 API の**模擬環境（モック）**です。

本リポジトリは、Moodle を ICT CONNECT 21「初等中等教育におけるシステム間連携のための相互運用標準モデル」
Ver. 6.00（2026年3月、以下「V6」）に沿った学習eポータルとして動かすためのプラグインと試験用ツールの集まり
「**学習eポータル スイート（Moodle 用）**」の一部です。

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal): 利用者識別と LTI 1.3 起動（利用者識別子（UUID）、学校コード、ロール）
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster): 名簿の取込（OneRoster 1.2 Japan Profile）
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt): MEXCBT 活動（LTI 1.3 起動、ディープリンク、成績）
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi): スタディ・ログ連携（MEXCBT のスタディ・ログ、LRS への xAPI 送信）
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal): 学習結果の表示
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home): ホーム画面ブロック
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures): テスト用データと生成ツール
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt): 本リポジトリ
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs): ローカル試験用の模擬 LRS

> **ローカル開発と CI 専用です。本番環境では使わないでください。** 必ず `127.0.0.1` で待ち受けてください。
> `/_mock/*` は `admin_token` を設定しない限り認証なしで、その場合ループバック以外からは拒否します。
> 架空の試験用データだけを使ってください。

**本物の MEXCBT ではありません。** 動作はすべて公開されている V6 と LTI 1.3／OAuth／xAPI の国際仕様に
基づいています。仕様に記載がない点は推定で実装しており、下の「推定している点」に一覧があります。
このモックで動作しても、**実際の MEXCBT での動作は未検証**です。

## 状況

**アルファ版（0.1.0、未リリース）。** 本スイートの他の部品（Moodle プラグイン、生成した名簿、模擬 LRS）
とだけ組み合わせて開発・試験しています。実際の MEXCBT での動作は未検証で、適合性の認証も受けていません。

## 動作要件

- PHP 8.3 または 8.4（`openssl`、`pdo_sqlite`）。実行時の Composer パッケージは不要です。
- モック自体に Moodle は不要です。対象のプラグインは Moodle 5.3 が必要です（起動は `mod_mexcbt`
  （`ltisource_eportal` が必要）、スタディ・ログと問題メタ情報は `tool_eportal_xapi`）。
- PHPUnit のテストを実行する場合のみ Composer と PHPUnit 11 または 12 が必要です。

## 導入

```sh
git clone https://github.com/adamjenkins/eportal-mock-mexcbt.git
cd eportal-mock-mexcbt
```

置き場所は任意です。Moodle には何もインストールしません。

## 設定と起動

1. 設定ファイルの見本をコピーします。

   ```sh
   cp config/config.dist.json config/config.json
   ```

2. `platform.issuer` に Moodle サイトの wwwroot を、`platform.auth_url`・`jwks_url`・`token_url` に
   wwwroot の後ろに `/mod/mexcbt/auth.php`・`/mod/mexcbt/certs.php`・`/mod/mexcbt/token.php` を付けたものを
   設定します。見本では仮の値 `http://moodle.example` を使っています。サイトの `config.php` から wwwroot を
   読み取るには次のようにします。

   ```sh
   grep -oP '^\$CFG->wwwroot\s*=\s*[\x27"]\K[^\x27"]+' /path/to/moodle/config.php
   ```

3. ループバックで起動します。

   ```sh
   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8301 -t public public/index.php
   ```

   <http://127.0.0.1:8301/> に登録値と登録テストの一覧が表示されます。

4. 下の表のとおり Moodle に登録し、Moodle からモックへの通信を許可します。

`PHP_CLI_SERVER_WORKERS=4` は必須です。テスト提出時にモックが学習eポータルへ成績を送る際、
学習eポータル側がモックの JWKS を取得しに来るため、1 プロセスでは応答できません。

鍵は初回起動時に `var/tool.key` として作成されます（`php bin/keygen.php` でも作成できます）。データは
`var/mock.sqlite` に保存されます。環境変数 `MOCK_CONFIG` で別の設定ファイルを、`MOCK_VAR` で別の保存先を
指定できます。`config/config.json` がない場合は `config.dist.json` を使い、警告をログに出します。

### Moodle への登録

`mod_mexcbt` の設定（サイト管理 › プラグイン › 活動モジュール › MEXCBT、
`/admin/settings.php?section=modsettingmexcbt`）:

| 設定 | 値 |
|---|---|
| `clientid` | `MDAwMDAx`（設定の `client_id`） |
| `portalid` | `portal-0001`（学習eポータル識別子、設定の `portal_id`） |
| `loginurl` | `http://127.0.0.1:8301/lti/login` |
| `redirecturis` | `http://127.0.0.1:8301/lti/launch` |
| `tooljwksurl` | `http://127.0.0.1:8301/.well-known/jwks.json` |
| `deeplinkurl` | `http://127.0.0.1:8301/deep-linking-launch` |
| `issuer` | サイトの wwwroot（設定の `platform.issuer`） |

`tool_eportal_xapi` の設定（`/admin/settings.php?section=tool_eportal_xapi`）:
`mexcbt_tokenurl` は `http://127.0.0.1:8301/api/Lti/AccessToken/{portalid}`、`portalid` は `portal-0001`、
`mexcbt_studylogurl` は `http://127.0.0.1:8301/v2/xAPI/statements`、
`mexcbt_metainfourl` は `http://127.0.0.1:8301/mjk/apis/getMetaInfo`。

Moodle は初期設定で `127.0.0.0/8`・`localhost` への通信と 80・443 以外のポートを遮断します。
試験用サイトの「サイト管理 › セキュリティ › HTTP セキュリティ」（`/admin/settings.php?section=httpsecurity`）で、
「cURL ブロックホストリスト」からループバックを外し、「cURL 許可ポートリスト」に 8301 を追加してください。
起動するブラウザも同じマシン上で動かす必要があります。

### エンドポイントと起動チェック

エンドポイントの一覧は英語の「Endpoints」の表のとおりです。`admin_token` を設定した場合、`/_mock/*` には
すべての接続元で `X-Mock-Token` ヘッダーが必要です。設定しない場合、`/_mock/*` はループバック
（`127.0.0.0/8`、`::1`）からの接続だけに応答し、それ以外は 403 で拒否します。

`GET /_mock/checks/last` で直前の起動の検査結果（JSON）を確認できます。署名・iss・aud・nonce・
有効期限・state のいずれかが不合格の場合は起動を拒否します（HTTP 401）。それ以外の項目（利用者識別子が
UUID か、ロールが完全な URI か、deployment_id の形式とログイン時の値の一致、AGS の scope と lineitem、
レビュー時の for_user_id／for_roles、Deep Linking の accept_types／window／data など）は、
不合格でも画面を表示し、結果を記録します。

### 設定項目

英語の「Configuration keys」のとおりです。`debug` を true にすると、HTTP 500 の応答に例外のメッセージを
含めます（既定は false で、メッセージは PHP のエラーログにのみ出力します）。

### 推定している点

- Deep Linking の `custom` 内のメタ情報（`https://mexcbt.mext.go.jp/lti/metadata`）の入れ子構造は、
  V6 p.53-54 の表から推定しています（JSON の見本はありません）。`dl_metadata_encoding` でオブジェクト／
  JSON 文字列を切り替えられます。
- テスト結果レビューの `custom_show_score` などは真偽値で送り、受信時は真偽値・文字列の両方を受け付けます。
- スコープの対応（V6 p.61 の表は p.70 と逆になっていると思われる点）は `swap_scopes` で切り替えられます。
- トークン要求の `client_assertion` は V6 p.62 の表にありませんが、RFC 7523 §2.2 に従い必須としています。
- `completed` の `result.success`（正答率 60% 以上）はモック独自の規則です。

### 既知の制限

- 外部への通信は `http` と `https` の URL のみです。AGS の lineitem の URL は署名済みの id_token から取り、
  学習eポータルのホストとの一致は確認しません。`allow_insecure_http` は `platform.auth_url` にのみ適用されます。
- 試験の形式は1種類（各問1つの正答を選ぶ選択式）だけです。
- TLS には対応していません。ループバックでのみ動かしてください。
- 同じホスト上のリバースプロキシの後ろでは、すべての接続元がループバックに見え、`/_mock/*` が開いてしまいます。
  リバースプロキシの後ろには置かないか、`admin_token` を設定してください。

### テスト

`php bin/selftest.php`（依存なし）、`php bin/selftest.php --http`（実際にサーバーを起動）、
`composer install` 後に `vendor/bin/phpunit`。

### 個人情報

学習eポータルから送られた利用者識別子（UUID）、ロール、解答、得点を保存します。氏名は保存しません。
試験用のデータだけを使い、`POST /_mock/reset` で消去してください。

### サポート

不具合の報告や質問は <https://github.com/adamjenkins/eportal-mock-mexcbt/issues> へ。
セキュリティ上の問題は [SECURITY.md](SECURITY.md) のとおり非公開で報告してください。
プルリクエストについては [CONTRIBUTING.md](CONTRIBUTING.md) を参照してください。

### ライセンス

Copyright 2026 Adam Jenkins <adam@wisecat.net>。GNU GPL v3 以降（`LICENSE` を参照）。
`tests/fixtures/` のファイルは相互運用標準モデル Ver. 6.00（© ICT CONNECT 21）からの抜粋で、GPL の対象外です。
