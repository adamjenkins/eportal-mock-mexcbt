# Changes

## 0.1.0 (unreleased, alpha)

- `/_mock/*` now refuses (403) clients that are not on the loopback interface when no
  `admin_token` is configured. Local runs on `127.0.0.1` are not affected.
- HTTP 500 responses no longer include the exception message (which could hold file paths or SQL
  errors) unless the new config key `debug` is true; the message is still written to the PHP
  error log.
- The outgoing HTTP client opens only `http` and `https` URLs; any other scheme (for example a
  `file://` AGS line item URL) returns status 0 without being read.
- Falling back to `config.dist.json` (no `config/config.json`) now logs a warning.
- `config.dist.json` uses the neutral placeholder host `http://moodle.example`.
- Source archives (`git archive`, GitHub downloads) now include `tests/` and `phpunit.xml.dist`,
  so `php bin/selftest.php` works from a downloaded archive.
- README rewritten for a public audience (English and Japanese) with a not-for-production
  warning and an anchored wwwroot command; CONTRIBUTING.md and SECURITY.md added; code comments
  and the fixtures provenance cite public sources only.
- First version: LTI 1.3 login/launch with a launch check report, fake test and review pages, Deep
  Linking test picker and response, AGS score return, study-log token endpoint, statements API with
  cursor paging, question-metadata API, `/_mock` inspection endpoints, PHPUnit tests and a
  dependency-free self-test. A mock, not MEXCBT.
