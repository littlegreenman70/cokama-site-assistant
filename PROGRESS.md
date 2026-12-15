# Progress

## Done (SA-01)
- Plugin bootstrap, Cokama Tools menu integration and settings.
- Decoupled `src/Core/` engine: config, i18n, redactor, disclaimer, settings, usage meter, runner, report builder, log and report storage.
- Three read-only prompts: Malware check, Security check and Updates report, with batched steps and PHP-side findings.
- WordPress 7.0+ AI Client gateway plus deterministic `FakeAiGateway`.
- Schema validation, retry once, code-written fallback, spending cap, 20k per-run trimming, 90-day log cleanup and 20-report retention.
- Admin tabs: Security (cards + report), Reports, Log, Settings; fixed disclaimer banner, first-use gate, inline disclaimers, print view and dismissible Pro line.
- `.pot` generated (`languages/cokama-site-assistant.pot`, 92 strings), readme.txt, docs/spec.md, AGENTS.md overrides.
- Unit tests (47 tests) and integration tests (9 tests) passing.
- Playwright spec, Playwright config, screenshot capture script and `bin/smoke-test.sh`.
- House scripts (`check-suppressions.sh`, `build-zip.sh`, `check-i18n.sh`, `build-i18n.sh`) and GitHub Actions CI.

## Next (nightly review / later prompts)
- Nightly review runs Playwright e2e, screenshots, zip build, Docker smoke (PHP 7.4 + 8.4), Plugin Check, full lint/compat/stan/PHPUnit and reads the Done gate.
- Real DeepSeek run only if a provider key is connected on www.cokama.new; otherwise documented as skipped.
- SA-02 extracts `src/Core/` into a shared library.
- Pro plugin is a separate standalone repo in a later prompt.
