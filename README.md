# eportal-mock-mexcbt

A standalone **mock** of the MEXCBT LTI 1.3 tool and of the MEXCBT study-log and question-metadata
APIs, for developing and testing a 学習eポータル (learning e-portal) such as the Moodle plugin
`mod_mexcbt` and `tool_eportal_xapi`.

> **This is a mock, not MEXCBT.** Every behaviour comes from the public 相互運用標準モデル
> Ver. 6.00 (ICT CONNECT 21, March 2026) and the international LTI 1.3 / OAuth / xAPI specs. Where
> V6 is silent or ambiguous the mock makes a documented guess (see
> [Inferred shapes](#inferred-shapes-and-mock-choices)). A platform that passes against this mock is
> **unverified against real MEXCBT**.

- PHP 8.3 or later, extensions `openssl` and `pdo_sqlite`. No Composer packages at run time (RS256
  JWT signing and verification are implemented with `openssl_*`).
- GPL v3 or later (see `LICENSE`).

## Run

```sh
cp config/config.dist.json config/config.json
# Fill platform.* with the Moodle site's wwwroot (never hard-code a host):
grep -oP "wwwroot\s*=\s*'\K[^']+" /path/to/moodle/config.php
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8301 -t public public/index.php
```

Open <http://127.0.0.1:8301/> for the registration values and the configured tests.

**Why `PHP_CLI_SERVER_WORKERS`:** when a learner submits a test, the mock asks the platform for an
AGS token, and the platform verifies that request by fetching the mock's JWKS. A single-process
built-in server would be busy and the platform's fetch would time out. Four workers avoid that.

The tool key is generated on first use as `var/tool.key` (or run `php bin/keygen.php`). State lives
in `var/mock.sqlite`. `var/` and `config/config.json` are git-ignored. The `MOCK_CONFIG` environment
variable names another config file; `MOCK_VAR` names another state directory.

### Register the mock in Moodle

`mod_mexcbt` settings (Site administration › Plugins › Activity modules › MEXCBT):

| Setting | Value |
|---|---|
| `clientid` | `MDAwMDAx` (= config `client_id`) |
| `portalid` | `portal-0001` (= config `portal_id`) |
| `loginurl` | `http://127.0.0.1:8301/lti/login` |
| `redirecturis` | `http://127.0.0.1:8301/lti/launch` |
| `tooljwksurl` | `http://127.0.0.1:8301/.well-known/jwks.json` |
| `deeplinkurl` | `http://127.0.0.1:8301/deep-linking-launch` |
| `issuer` | the site's wwwroot (= config `platform.issuer`) |

The mock's config `platform.auth_url`, `jwks_url` and `token_url` are the site's
`/mod/mexcbt/auth.php`, `/mod/mexcbt/certs.php` and `/mod/mexcbt/token.php`.

`tool_eportal_xapi` settings:

| Setting | Value |
|---|---|
| `mexcbt_tokenurl` | `http://127.0.0.1:8301/api/Lti/AccessToken/{portalid}` |
| `mexcbt_studylogurl` | `http://127.0.0.1:8301/v2/xAPI/statements` |
| `mexcbt_metainfourl` | `http://127.0.0.1:8301/mjk/apis/getMetaInfo` |

**Moodle blocks these calls by default.** Moodle's `curlsecurityblockedhosts` lists `127.0.0.0/8` and
`localhost`, and `curlsecurityallowedport` allows only 80 and 443. On a test site, remove the
loopback entries (or reach the mock through a hostname) and allow port 8301. The browser running the
launch must also reach `127.0.0.1:8301`, so run it on the same machine.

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

When config `admin_token` is set, `/_mock/*` needs the header `X-Mock-Token`.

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

## Configuration

`config/config.dist.json` holds the documented keys: `base_url`, `client_id`, `portal_id`,
`allow_insecure_http`, `platform.{issuer, auth_url, jwks_url, token_url}`, `studylog_delay_seconds`,
`dl_metadata_encoding` (`object` | `json-string`), and `tests[]` (`delivery_id`, `test_id`, `title`,
`score_maximum`, `items`, `academic_standard_codes`, `max_attempts`, `reviewable`, `metadata_public`,
optional `metainfo` overrides of `q_*` fields).

Optional keys: `platform.studylog_jwks_url` (verifies study-log assertions; default `jwks_url`),
`swap_scopes` (true = the scope pairing printed in the V6 p.61 table), `admin_token`, `token_ttl`
(3600), `jwks_cache_seconds` (300), `clock_skew_seconds` (60), `verify_tls` (true), `var_dir`.

The `academic_standard_codes` value in the sample config is a 16-character placeholder, not a real
学習指導要領コード.

## Inferred shapes and mock choices

- **Deep Linking metadata nesting (SPEC V-3, OPEN).** V6 p.53-54 gives only a table. The mock puts
  `{testReview, maxAttempts, academicStandardCodes}` under
  `custom["https://mexcbt.mext.go.jp/lti/metadata"]`, as an object, or as a JSON string when
  `dl_metadata_encoding` is `json-string`. `testReview` is `null` for a test without review;
  `maxAttempts` is `null` for unlimited.
- **Custom booleans.** 資料6 sends `custom_show_score: true` (JSON booleans); LTI Core says custom
  values are strings. The mock emits booleans in Deep Linking items and accepts either form at review.
- **Scope pairing (erratum E-1, OPEN).** By default `studylog.readonly` opens the study-log API and
  `testmeta.readonly` the metadata API. `swap_scopes: true` follows the p.61 table instead.
- **`client_assertion` parameter (erratum E-2).** The V6 p.62 table omits it; the mock requires it, as
  RFC 7523 §2.2 does.
- Token errors: 400 `{"error":"invalid_request"}` for an unknown portal id, issuer, aud, scope, a bad
  signature or a replayed `jti`; 401 for an expired assertion (V6 p.63). `token_type` is `Bearer`;
  `scope` is not echoed because it never differs from the request.
- `since`/`until` filter the time a statement became available (`stored`), which the mock also adds
  to each statement.
- A submitted test produces `attempted`, one `answered` per item (資料8 "type 1") and `completed`.
  `completed.result.success` is the mock's own rule (scaled score ≥ 0.6).
- The fake test pages mark the correct radio button with `data-correct="1"` so Behat can answer.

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

---

## 日本語

学習eポータル（Moodle の `mod_mexcbt`、`tool_eportal_xapi` など）の開発・試験のための、MEXCBT の
LTI 1.3 ツールとスタディ・ログ API・問題メタ情報 API の**模擬環境（モック）**です。

> **本物の MEXCBT ではありません。** 動作はすべて公開されている「相互運用標準モデル Ver. 6.00」と
> LTI 1.3／OAuth／xAPI の国際仕様に基づいています。仕様に記載がない点は推定で実装しており、
> 下の「推定している点」に一覧があります。このモックで動作しても、**実際の MEXCBT での動作は未検証**です。

### 起動方法

```sh
cp config/config.dist.json config/config.json
# platform.* には Moodle サイトの wwwroot を設定します（ホスト名を直接書き込まないでください）
grep -oP "wwwroot\s*=\s*'\K[^']+" /path/to/moodle/config.php
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8301 -t public public/index.php
```

`PHP_CLI_SERVER_WORKERS=4` は必須です。テスト提出時にモックが学習eポータルへ成績を送る際、
学習eポータル側がモックの JWKS を取得しに来るため、1 プロセスでは応答できません。

<http://127.0.0.1:8301/> に登録値と登録テストの一覧が表示されます。鍵は初回起動時に
`var/tool.key` として作成されます（`php bin/keygen.php` でも作成できます）。

### Moodle への登録

`mod_mexcbt` の設定:

| 設定 | 値 |
|---|---|
| `clientid` | `MDAwMDAx` |
| `portalid` | `portal-0001`（学習eポータル識別子） |
| `loginurl` | `http://127.0.0.1:8301/lti/login` |
| `redirecturis` | `http://127.0.0.1:8301/lti/launch` |
| `tooljwksurl` | `http://127.0.0.1:8301/.well-known/jwks.json` |
| `deeplinkurl` | `http://127.0.0.1:8301/deep-linking-launch` |
| `issuer` | サイトの wwwroot |

`tool_eportal_xapi` の設定: トークン URL `http://127.0.0.1:8301/api/Lti/AccessToken/{portalid}`、
スタディ・ログ API `http://127.0.0.1:8301/v2/xAPI/statements`、
問題メタ情報 API `http://127.0.0.1:8301/mjk/apis/getMetaInfo`。

Moodle は初期設定で `127.0.0.0/8`・`localhost` への通信と 80・443 以外のポートを遮断します。
試験用サイトでは「cURL ブロックホスト」からループバックを外し、「cURL 許可ポート」に 8301 を追加してください。
起動するブラウザも同じマシン上で動かす必要があります。

### 起動チェック

`GET /_mock/checks/last` で直前の起動の検査結果（JSON）を確認できます。署名・iss・aud・nonce・
有効期限・state のいずれかが不合格の場合は起動を拒否します（HTTP 401）。それ以外の項目（利用者識別子が
UUID か、ロールが完全な URI か、deployment_id の形式とログイン時の値の一致、AGS の scope と lineitem、
レビュー時の for_user_id／for_roles、Deep Linking の accept_types／window／data など）は、
不合格でも画面を表示し、結果を記録します。

### 推定している点

- Deep Linking の `custom` 内のメタ情報（`https://mexcbt.mext.go.jp/lti/metadata`）の入れ子構造は、
  V6 の表から推定しています。`dl_metadata_encoding` でオブジェクト／JSON 文字列を切り替えられます。
- テスト結果レビューの `custom_show_score` などは真偽値で送り、受信時は真偽値・文字列の両方を受け付けます。
- スコープの対応（V6 p.61 の表は逆になっていると思われる点）は `swap_scopes` で切り替えられます。
- トークン要求の `client_assertion` は V6 の表にありませんが、RFC 7523 に従い必須としています。
- `completed` の `result.success`（正答率 60% 以上）はモック独自の規則です。

### テスト

`php bin/selftest.php`（依存なし）、`php bin/selftest.php --http`（実際にサーバーを起動）、
`composer install` 後に `vendor/bin/phpunit`。

### 個人情報

学習eポータルから送られた利用者識別子（UUID）、ロール、解答、得点を保存します。氏名は保存しません。
試験用のデータだけを使い、`POST /_mock/reset` で消去してください。

## License

Copyright 2026 Adam Jenkins <adam@wisecat.net>. GNU GPL v3 or later.
