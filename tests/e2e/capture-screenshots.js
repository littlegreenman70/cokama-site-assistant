/**
 * Capture the four wordpress.org screenshots for Cokama Site Assistant.
 *
 * Usage: node tests/e2e/capture-screenshots.js
 *
 * Seeds a demo report with fixed example findings (never a real admin name or
 * email), then captures:
 *   1. Security tab with the three cards and the disclaimer.
 *   2. A finished Malware check report.
 *   3. Settings tab with provider status and the usage bar.
 *   4. Print view with the disclaimer at the top and foot.
 *
 * Uses the Playwright login state written by tests/e2e/auth.setup.js.
 */
const { chromium } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE = process.env.COKAMA_SA_BASE_URL || 'https://www.cokama.new';
const WP = process.env.COKAMA_SA_SITE || '/opt/homebrew/var/www/www.cokama.new';
const OUT = path.join(__dirname, '..', '..', 'docs', 'screenshots');
const AUTH = path.join(__dirname, '.auth', 'state.json');
const USER = process.env.COKAMA_SA_USER || 'cokama_e2e';

fs.mkdirSync(OUT, { recursive: true });

function wp(args) {
	return execFileSync('wp', ['--path=' + WP].concat(args), { encoding: 'utf8', maxBuffer: 10 * 1024 * 1024 }).trim();
}

function phpString(value) {
	return "'" + String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
}

function seedDemoData() {
	const userId = Number(wp(['user', 'get', USER, '--field=ID']));
	if (!userId) {
		throw new Error('The e2e WordPress user does not exist: ' + USER);
	}

	const report = {
		prompt: 'malware',
		prompt_title: 'Malware check',
		overall: 'needs attention',
		summary: 'The check found two things to look at. No modified WordPress core files were found. Please review the uploads folder note with your developer.',
		counts: { critical: 0, high: 1, medium: 1, low: 0, info: 0 },
		ai: { status: 'ok', message: '', provider: 'Demo provider', model: 'demo-model' },
		findings: [
			{
				id: 'demo_uploads_php',
				prompt: 'malware',
				severity: 'high',
				title: 'PHP file found in the uploads folder',
				detail: 'A PHP file was found where uploaded media normally lives.',
				evidence: 'wp-content/uploads/2026/12/example-file.php',
				fix_steps: 'Ask your developer to check the file and remove it if it was not expected.',
				plain_explanation: 'Your uploads folder is meant for pictures and documents. A PHP file there can run code on your site, so ask your developer to take a look.',
				what_to_do: 'Download a copy for your developer, then remove or quarantine the file. If you did not add it, ask your developer to check the site.',
				ai: true
			},
			{
				id: 'demo_uploads_pattern',
				prompt: 'malware',
				severity: 'medium',
				title: 'Suspicious code pattern in a theme file',
				detail: 'A line in a theme file matched a known suspicious pattern.',
				evidence: 'wp-content/themes/example-theme/functions.php:42 (pattern: eval_base64_decode)',
				fix_steps: 'Ask your theme author or developer to confirm the line is expected.',
				plain_explanation: 'One line in your theme matches a pattern often used to hide code. It may be harmless, so ask your theme author to confirm it.',
				what_to_do: 'Send the file path to your theme author or developer and ask them to confirm the line is expected.',
				ai: true
			}
		]
	};

	const code = [
		'wp_set_current_user(' + userId + ');',
		'$config = \\Cokama\\SiteAssistant\\Support\\Config::core();',
		'\\Cokama\\SiteAssistant\\Vendor\\Cokama\\SiteAssistant\\Core\\Disclaimer::accept(' + userId + ', $config);',
		'$reports = new \\Cokama\\SiteAssistant\\Vendor\\Cokama\\SiteAssistant\\Core\\Storage\\Reports($config);',
		'$report = json_decode(' + phpString(JSON.stringify(report)) + ', true);',
		'$report["counts"] = \\Cokama\\SiteAssistant\\Vendor\\Cokama\\SiteAssistant\\Core\\Reports\\ReportBuilder::counts($report["findings"]);',
		'$id = $reports->save($report, ' + userId + ');',
		'$meter = new \\Cokama\\SiteAssistant\\Vendor\\Cokama\\SiteAssistant\\Core\\Ai\\UsageMeter($config);',
		'$totals = $meter->monthly_totals();',
		'if ($totals["calls"] === 0) { $meter->record(18000, 4200, false); }',
		'update_user_meta(' + userId + ', "cokama_sai_pro_dismissed", "");',
		'echo $id;'
	].join(' ');

	return Number(wp(['eval', code]));
}

async function shot(page, name) {
	await page.waitForTimeout(250);
	await page.screenshot({ path: path.join(OUT, name), fullPage: false });
	console.log('shot', name);
}

(async () => {
	if (!fs.existsSync(AUTH)) {
		throw new Error('Missing Playwright login state. Run tests/e2e/auth.setup.js first.');
	}
	const reportId = seedDemoData();
	const browser = await chromium.launch();
	const context = await browser.newContext({
		viewport: { width: 1440, height: 1000 },
		ignoreHTTPSErrors: true,
		storageState: AUTH
	});
	const page = await context.newPage();

	// 1. Security tab with the three cards.
	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-site-assistant&tab=security');
	await page.locator('.cokama-sai-card').first().waitFor();
	await shot(page, '01-security-tab.png');

	// 2. Seeded Malware report, reached through Reports so nonces are live.
	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-site-assistant&tab=reports');
	await page.locator('.cokama-sai-table').first().waitFor();
	const row = page.locator('.cokama-sai-table tbody tr', { hasText: 'Malware check' }).first();
	await row.locator('a', { hasText: 'View' }).click();
	await page.locator('#cokama-sai-report').waitFor();
	const printHref = await page.locator('#cokama-sai-report a', { hasText: 'Print' }).first().getAttribute('href');
	await shot(page, '02-malware-report.png');

	// 3. Settings tab with the usage bar.
	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-site-assistant&tab=settings');
	await page.locator('.iwt-progress__bar').first().waitFor();
	await shot(page, '03-settings-usage.png');

	// 4. Print view with the disclaimer top and bottom.
	await page.goto(BASE + '/wp-admin/' + printHref);
	await page.locator('.cokama-sai-report__disclaimer').first().waitFor();
	const disclaimers = await page.locator('.cokama-sai-report__disclaimer').count();
	if (disclaimers < 2) {
		throw new Error('Print view does not show the disclaimer at both ends');
	}
	await shot(page, '04-print-view.png');

	await browser.close();
	console.log('Seeded report id:', reportId);
})().catch((error) => {
	console.error(error);
	process.exit(1);
});
