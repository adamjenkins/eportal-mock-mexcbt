# Test fixtures — provenance

Byte-identical copies, under the same file names, of the 相互運用標準モデル Ver. 6.00 samples
(ICT CONNECT 21, 2026-03-27, 付録 資料 5–9, pp.143–160, © ICT CONNECT 21), as kept in the
eportal-fixtures repo. The file name carries the appendix and PDF page(s). These files are not
covered by this repository's GPL licence.

| Source repo | Path | Commit |
|---|---|---|
| [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures) | `spec/v6/v6-appx{5,6,7,8,9}_*.json` | b4214b1 |

The source PDF is public:
<https://ictconnect21.jp/ict/wp-content/uploads/2026/03/PSE_interoperability_standard_V6p00.pdf>.

| File | Source |
|---|---|
| `v6-appx5_…json` | 資料5 MEXCBT テスト受検 LTI Resource Link Request (payload), pp.143–144 |
| `v6-appx6_…json` | 資料6 MEXCBT テスト結果レビュー LTI Resource Link Request, pp.144–145 |
| `v6-appx7_…json` | 資料7 MEXCBT Deep Linking Request, p.146 |
| `v6-appx8_…json` | 資料8 MEXCBT xAPI statements (attempted, completed, answered ×3, viewed), pp.147–155 |
| `v6-appx9_…json` | 資料9 MEXCBT 問題メタ情報 API response, pp.156–160 |

Quirks kept on purpose (they are in the PDF; tests handle them explicitly):

- 資料6 has the claim key `…/claim/resource link` (space). `LaunchChecksTest` shows the raw sample
  failing only `resource_link_present`, then applies the obvious correction (`resource_link`).
- 資料5 sends `custom: []`.
- 資料8 `completed` has a trailing space in `actor.account.homePage`; statements say `version` `1.0.0`.
- The deployment id `S_C113210000010` fails the MEXT check digit; the mock does not check it.

## Source and licence

The `v6-*` files are copied from 初等中等教育におけるシステム間連携のための相互運用標準モデル Ver. 6.00
(一般社団法人 ICT CONNECT 21, 2026-03-27), prepared under contract to 文部科学省 and published on its
教育データ標準 page: <https://www.mext.go.jp/a_menu/other/data_00001.htm>. PDF:
<https://ictconnect21.jp/ict/wp-content/uploads/2026/03/PSE_interoperability_standard_V6p00.pdf>.
They are used here as conformance-test data and are not covered by this repository's GPL licence.
