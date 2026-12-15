# REPORT-SA-01: Cokama Site Assistant (free plugin), v1.2.21

## Built
- New free WordPress plugin `cokama-site-assistant`, version 1.2.21, on branch `feature/sa-01-free-plugin`. PR opened: https://github.com/littlegreenman70/cokama-site-assistant/pull/1
- Decoupled engine in `src/Core/` (checks, AI gateway, report builder, usage meter, log and report storage), with config/i18n passed in so SA-02 can move it to a shared library.
- Three read-only checks only: Malware check, Security check, Updates report. No chat, no custom jobs, no site writes, no Pro hooks, no Freemius, no Stripe.
- WordPress 7.0+ core AI Client gateway (`wp_ai_client_prompt()`) with fixed system instruction, JSON schema reply validation, one retry, redaction, 20k per-run trimming, default 300,000-token monthly cap, 90-day log and last 20 reports per prompt.
- Admin screens under Cokama Tools > Site Assistant: Security, Reports, Log, Settings. Permanent disclaimer banner on every tab, inline disclaimer above every Run button, disclaimer top and foot of reports and print view, first-use acceptance per administrator (versioned user meta), pause button and `COKAMA_SA_DISABLED` kill switch, one dismissible Pro text line.
- Bundled `cokama-tools-core` via Composer + Strauss. `.pot` generated at `languages/cokama-site-assistant.pot` (92 strings). Readme, spec, AGENTS overrides, DECISIONS.md, PROGRESS.md.
- Local www.cokama.new (WordPress 7.2): symlinked plugin activated; `ai-provider-for-deepseek` is active but no provider key is connected, so no real DeepSeek run was made. No API key was asked for, read, printed, logged or committed.

## Tests written
- Unit tests: Redactor, ResponseValidator, PromptPayload, UsageMeter, Settings, Disclaimer, MalwarePatterns, MalwareScanner, SecurityChecks, UpdatesScanner, ReadOnlyGrep, AdminGuards (47 tests).
- Integration tests on the WordPress test library with `FakeAiGateway`: full runs of all three prompts, redaction, no-provider fallback, cap block, invalid reply retry/fallback, failed call fallback, gates, report retention, log cleanup (9 tests).
- Playwright spec `tests/e2e/assistant.spec.js` (written, not run): accept disclaimer, run Malware check, progress, report, disclaimer on all four tabs and above Run buttons, print view disclaimers top/bottom, Pro line dismisses and stays dismissed.
- Screenshot capture script `tests/e2e/capture-screenshots.js` with safe demo findings (written, not run).
- `bin/smoke-test.sh` for Docker PHP 7.4/8.4 and `--local` (written, not run).
- `bin/check-suppressions.sh`, `bin/check-i18n.sh`, `bin/build-zip.sh`, CI workflow `.github/workflows/ci.yml`.

## Quick checks run in this prompt
- `composer lint` on the plugin: PASS (0 errors, 0 warnings).
- `composer test:unit`: PASS (47 tests, 505 assertions).
- Integration tests with sibling WordPress test library: PASS (9 tests, 73 assertions).
- `bin/check-suppressions.sh src`: 0.
- `bin/check-i18n.sh`: 0.

## Nightly review must run
- Full PHPUnit, `composer compat`, `composer stan`, `bin/check-i18n.sh`, `bin/check-suppressions.sh .`.
- Playwright e2e, screenshots and contact sheet.
- Local smoke `bin/smoke-test.sh --local`, Docker smoke PHP 7.4 and 8.4 (cloud).
- Zip build + unzip checks + freshness + Plugin Check 0/0.
- `gh pr checks 1`.

## Judgement calls (also in DECISIONS.md)
- Runtime prefix changed from the prompt's `cokama_sa_` to `cokama_sai_` (constants `COKAMA_SAI_*`, CSS `cokama-sai-*`) because the active `cokama-security-audit` plugin already uses `COKAMA_SA_VERSION/FILE/URL` and `cokama_sa_settings` on www.cokama.new, causing constant warnings and wrong asset URLs. The prompt-named user constants `COKAMA_SA_DISABLED` and `COKAMA_SA_FAKE_AI` are kept because they do not collide.
- Security checks ported into `src/Core/Checks/Security/` instead of depending on `cokama-security-audit`.
- Plain-text output uses `wp_strip_all_tags()` and JSON uses `wp_json_encode()` rather than adding suppressions.
- No real DeepSeek run: `ProviderStatus` reports no connected AI provider on www.cokama.new.

## Outside the repo
- `/opt/homebrew/var/www/cokama-import-tools/NIGHTLY-REVIEW.md` updated to include `cokama-site-assistant` in the nightly repos (no commit; not in a repo).
- Removed two empty tables left by the first local activation under the old prefix (`wpdl_cokama_sa_log`, `wpdl_cokama_sa_reports`); activated plugin created `wpdl_cokama_sai_log` and `wpdl_cokama_sai_reports`.
