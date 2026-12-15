=== Cokama Site Assistant ===
Contributors: littlegreenman
Tags: security, malware, site health, updates, ai
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.22
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Three AI-explained security checks for your site: malware signs, security settings and updates, in plain English. Read-only.

== Description ==

**Use at your own peril.** Cokama Site Assistant uses AI to explain the results of automatic checks. AI can be wrong, and automatic checks can't find every problem. Nothing in a report is a guarantee that your site is safe. Check every finding yourself, keep your own backups, and ask a developer before acting on anything you're unsure about. You use this plugin and its reports at your own risk.

Cokama Site Assistant runs three read-only checks and turns the results into a plain-English report:

* **Malware check.** Compares WordPress core and wordpress.org plugin files against official checksums, looks for PHP files in uploads, checks code against a list of suspicious patterns, reviews administrator accounts and recently changed core files.
* **Security check.** Looks at settings that make a site easier to attack: the file editor, visible error messages, directory listing, wp-config.php location, admin usernames, user enumeration, XML-RPC, HTTPS, security keys, PHP version and files that can be downloaded by anyone.
* **Updates report.** Shows available core, plugin and theme updates, major version jumps, plugins closed or abandoned on wordpress.org, and plugins that do not come from wordpress.org.

Each finding has a plain explanation and suggested next steps. When an AI provider is connected, the assistant explains the results using your provider. The checks are done in PHP by this plugin; the AI only explains what the checks found and never changes anything.

**It never changes your site.** It does not edit posts, users, plugins, themes or files. It only stores its own settings, token usage, log rows and reports.

**AI provider.** Cokama Site Assistant uses the WordPress AI Client and needs an AI provider connected in Settings > Connectors (WordPress 7.0 and newer). It works with any provider WordPress supports, for example OpenAI, Anthropic and Google. Other providers such as DeepSeek can be connected through their connector plugins. You pay your AI provider directly for usage. A monthly token cap is included, and you can set prices to see an estimated cost.

**It works without AI too.** If no provider is connected, or the AI call fails, or the monthly cap is reached, every finding still appears with the built-in text and a note explaining why the AI explanation is missing.

Every screen, every Run button and every report shows the disclaimer: **Use at your own peril. AI can be wrong. Check every finding yourself. Keep your own backups.**

Chat, SEO, content and more ready-made prompts are in [Cokama Site Assistant Pro](https://cokama.com/plugins/cokama-site-assistant/).

== External services ==

This plugin connects to the following external services only when an administrator clicks Run on a check.

= Your AI provider =

When you connected a provider in Settings > Connectors and click Run, the plugin sends the check findings to that provider so it can write a plain-English explanation. The data sent contains finding titles, descriptions, fix steps and redacted evidence: relative file paths, plugin slugs, severity levels and check results. Usernames, email addresses, IP addresses, security keys, database details, passwords and raw file contents are redacted before sending. No data is sent to your provider when AI is not available or the monthly cap is reached. Your provider handles the data under its own terms of service and privacy policy.

= WordPress.org =

During a Malware check or Updates report, the plugin requests:

* `api.wordpress.org` for official WordPress core file checksums, plugin information and plugin update status.
* `downloads.wordpress.org` for plugin file checksums.

The requests include the WordPress version, site locale, and plugin slugs and versions. No site content, user details or findings are sent. Responses are cached for 24 hours. See the [WordPress.org privacy policy](https://wordpress.org/about/privacy/).

== Screenshots ==

1. Security tab with the three check cards and the disclaimer.
2. A finished Malware check report with grouped findings and technical details.
3. Settings tab with provider status and the monthly usage bar.
4. Print view with the disclaimer at the top and foot of the report.

== Frequently Asked Questions ==

= Does it delete or fix anything? =

No. It checks and explains. It never changes your site.

= What if I also install Cokama Site Assistant Pro? =

Pro includes the same three checks. While Pro is active, this plugin hides its menu entry and its page points you to Pro. Your reports and settings stay in place, and Pro can import them.

= Does it change my site? =

No. It only writes its own plugin options, log rows and saved reports.

= What does it cost? =

The plugin is free. Your AI provider charges you directly for usage. You can set a monthly token cap and pause the assistant at any time.

= Which AI providers can I use? =

Any provider supported by WordPress Settings > Connectors, for example OpenAI, Anthropic or Google. Providers such as DeepSeek work through their connector plugins.

= Does it work without AI? =

Yes. The checks still run and show built-in explanations, without the plain-English AI summary.

= Does it keep my data? =

Run log rows are kept for 90 days. The last 20 reports per check are kept. No data is sent to iWorks Ireland or Cokama. There is no tracking.

== Privacy ==

Cokama Site Assistant does not send any data to iWorks Ireland or Cokama. There is no tracking, no account and no remote call except the AI provider you connected and wordpress.org checksum and plugin information requests described under External services. Log rows stay in your own database for 90 days and the last 20 reports per check are stored there until you clear them or uninstall with data removal ticked.

== Changelog ==

= 1.2.22 =
* Maintenance release.

= 1.2.21 =

* First release: three read-only checks with optional AI explanations through the WordPress AI Client.
