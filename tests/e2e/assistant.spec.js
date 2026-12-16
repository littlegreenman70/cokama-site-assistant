const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');

const SITE = '/opt/homebrew/var/www/www.cokama.new';
const PAGE = '/wp-admin/admin.php?page=cokama-site-assistant';
const USER = process.env.COKAMA_SA_USER || 'cokama_e2e';

function wp(args) {
	return execFileSync('wp', ['--path=' + SITE].concat(args), { encoding: 'utf8', maxBuffer: 10 * 1024 * 1024 }).trim();
}

test.describe.configure({ mode: 'serial' });

test.describe('Cokama Site Assistant', () => {
	test('disclaimer, malware run, all tabs, print view and dismissible upsell', async ({ page }) => {
		test.setTimeout(360 * 1000);

		await page.goto(PAGE + '&tab=security');
		await expect(page.locator('.cokama-sai-disclaimer')).toBeVisible();
		await expect(page.locator('.cokama-sai-disclaimer')).toContainText('Use at your own peril');

		// First-use acceptance gate.
		const gate = page.locator('#cokama-sai-gate');
		const alreadyAccepted = await page.locator('.cokama-sai-inline-disclaimer').first().isVisible().catch(() => false);
		if (await gate.isVisible().catch(() => false)) {
			await gate.locator('input[name="accept"]').check();
			await Promise.all([
				page.waitForURL(/page=cokama-site-assistant/),
				gate.locator('button[type="submit"]').click(),
			]);
		}

		// Disclaimer sits directly above every Run button.
		const cards = page.locator('.cokama-sai-card');
		await expect(cards).toHaveCount(3);
		const runButtons = page.locator('.cokama-sai-run');
		await expect(runButtons).toHaveCount(3);
		for (let i = 0; i < 3; i++) {
			const card = cards.nth(i);
			await expect(card.locator('.cokama-sai-inline-disclaimer')).toBeVisible();
			await expect(card.locator('.cokama-sai-inline-disclaimer')).toContainText('Use at your own peril');
			const disclaimerBox = await card.locator('.cokama-sai-inline-disclaimer').boundingBox();
			const runBox = await card.locator('.cokama-sai-run').boundingBox();
			expect(disclaimerBox.y).toBeLessThan(runBox.y);
		}

		// Run the malware check and watch progress reach a report.
		const malware = page.locator('.cokama-sai-card[data-prompt="malware"]');
		await malware.locator('.cokama-sai-run').click();
		await expect(malware.locator('.cokama-sai-progress')).toBeVisible();
		await expect(page.locator('#cokama-sai-report')).toBeVisible({ timeout: 350 * 1000 });
		await expect(page.locator('#cokama-sai-report .cokama-sai-report__disclaimer').first()).toContainText('Use at your own peril');
		await expect(page.locator('#cokama-sai-report .cokama-sai-report__disclaimer').last()).toContainText('at your own risk');
		const reportUrl = page.url();

		// Every tab keeps the fixed disclaimer banner.
		for (const tab of ['security', 'reports', 'log', 'settings']) {
			await page.goto(PAGE + '&tab=' + tab);
			await expect(page.locator('.cokama-sai-disclaimer')).toBeVisible();
			await expect(page.locator('.cokama-sai-disclaimer')).toContainText('Use at your own peril');
		}

		// Print view: disclaimer at the top and at the foot.
		await page.goto(reportUrl);
		await expect(page.locator('#cokama-sai-report')).toBeVisible();
		await Promise.all([
			page.waitForNavigation(),
			page.locator('#cokama-sai-report a', { hasText: 'Print' }).click(),
		]);
		const printDisclaimers = page.locator('.cokama-sai-report__disclaimer');
		await expect(printDisclaimers).toHaveCount(2);
		await expect(printDisclaimers.first()).toContainText('Use at your own peril');
		await expect(printDisclaimers.last()).toContainText('at your own risk');

		// Dismiss the single Pro line: hidden now and after reload.
		try {
			wp(['user', 'meta', 'delete', USER, 'cokama_sai_pro_dismissed', '--quiet']);
		} catch (error) {
			// Nothing to remove on a user who has not dismissed the line yet.
		}
		await page.goto(reportUrl);
		const upsell = page.locator('#cokama-sai-upsell');
		await expect(upsell).toBeVisible();
		await page.locator('.cokama-sai-dismiss-pro').click();
		await expect(upsell).toBeHidden();
		await page.reload();
		await expect(page.locator('#cokama-sai-upsell')).toHaveCount(0);
	});
});
