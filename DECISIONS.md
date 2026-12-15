# Decisions

- Security checks ported from `cokama-security-audit` (`/opt/homebrew/var/www/iworksie-security-audit`) into `src/Core/Checks/Security/` instead of depending on that plugin, so the free plugin is standalone and core stays reusable for SA-02.
- Core engine placed under `src/Core/` with no plugin constants or admin references; plugin-level values enter through `Core\Config` and `Core\I18n`.
- AI access sits behind `AiGateway`; `WpAiClientGateway` uses only `wp_ai_client_prompt()`, `is_supported_for_text_generation()`, `using_system_instruction()`, `as_json_response()`, `generate_result()`, `toText()` and `getTokenUsage()`, verified against WordPress 7.2 core AI Client on www.cokama.new.
- AI replies are treated as untrusted text: validated against the JSON schema, sanitised to plain text and escaped with `esc_html`; no AI HTML is rendered.
- Free plugin has no Pro hooks, no Freemius and no Stripe code; its only Pro mention is the single per-user dismissible line on the Security tab.
- Smoked AI mode (`COKAMA_SA_FAKE_AI`) activates only when `WP_DEBUG` is true and the `COKAMA_SA_SMOKE` environment variable is set, so a live site cannot silently use the fake gateway.
- Read-only GET query parameters (`cokama_sai_print`, `report`, `prompt`, `paged`) use `filter_input()` rather than `$_GET` with a nonce-suppression comment.
- `strip_tags()` and `json_encode()` replaced with WordPress equivalents (`wp_strip_all_tags()`, `wp_json_encode()`) to satisfy WPCS without adding suppressions.
- Local test site is www.cokama.new (WordPress 7.2), plugin symlinked into `wp-content/plugins/cokama-site-assistant`; no live sites touched.
- `cokama-site-assistant` added to the nightly review repo list in `/opt/homebrew/var/www/cokama-import-tools/NIGHTLY-REVIEW.md`.
- Runtime prefix changed from the prompt's `cokama_sa_` to `cokama_sai_` (and constants `COKAMA_SAI_*`, CSS `cokama-sai-*`) because the existing active `cokama-security-audit` plugin on www.cokama.new already defines `COKAMA_SA_VERSION`, `COKAMA_SA_FILE`, `COKAMA_SA_URL` and `cokama_sa_settings`, which caused duplicate-constant warnings and pointed this plugin's asset URL at the other plugin. Prompt-named user constants `COKAMA_SA_DISABLED` and `COKAMA_SA_FAKE_AI` are kept because they do not collide.
