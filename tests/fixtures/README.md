# Test fixtures — provenance

Copied verbatim from the suite's spec extraction (`dev-docs/gakushu-e-portal/spec-samples/`, not part
of this repo). Source of every file: 相互運用標準モデル Ver. 6.00 (ICT CONNECT 21, 2026-03-27),
付録 資料 5–9, pp.143–160. The file name carries the appendix and PDF page(s).

| File | Source |
|---|---|
| `v6-appx5_…json` | 資料5 MEXCBT テスト受検 LTI Resource Link Request (payload), pp.143–144 |
| `v6-appx6_…json` | 資料6 MEXCBT テスト結果レビュー LTI Resource Link Request, pp.144–145 |
| `v6-appx7_…json` | 資料7 MEXCBT Deep Linking Request, p.146 |
| `v6-appx8_…json` | 資料8 MEXCBT xAPI statements (attempted, completed, answered ×3, viewed), pp.147–155 |
| `v6-appx9_…json` | 資料9 MEXCBT 問題メタ情報 API response, pp.156–160 |

Quirks kept on purpose (they are in the PDF; tests handle them explicitly):

- 資料6 has the claim key `…/claim/resource link` (space). `LaunchChecksTest` shows the raw sample
  failing only `resource_link_present`, then applies the obvious correction (erratum E-3).
- 資料5 sends `custom: []`.
- 資料8 `completed` has a trailing space in `actor.account.homePage`; statements say `version` `1.0.0`.
- The deployment id `S_C113210000010` fails the MEXT check digit; the mock does not check it.
