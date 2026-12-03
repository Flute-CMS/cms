// Installer guard: wizard routes exist only while uninstalled. The full wizard is destructive: skipped unless E2E_INSTALLER_FULL=1.
import { expect, test } from '@playwright/test';
import { BASE } from '../../helpers/index.mjs';

test.describe('installer', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('installer wizard is not served on an installed stack', async ({ page }) => {
    const response = await page.goto(BASE + '/install', { waitUntil: 'domcontentloaded', timeout: 60000 });
    // routes exist only while uninstalled → 404 (or a redirect guard)
    expect([404, 302, 301]).toContain(response.status());
    const content = await page.content();
    expect(content.includes('installer-app') || content.includes('installer-welcome')).toBe(false);
    await page.waitForTimeout(500);
    expect(content.includes('ViewException') || content.includes('ParseError')).toBe(false);
  });

  test('full wizard installs the site on an uninstalled stack (opt-in)', async ({ page }) => {
    test.skip(
      process.env.E2E_INSTALLER_FULL !== '1',
      'destructive: set E2E_INSTALLER_FULL=1 on an uninstalled stack with an empty DB_DATABASE (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD)',
    );
    test.setTimeout(300000);
    const env = process.env;

    await page.goto(BASE + '/install', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.locator('.installer-app [data-step="lang"].is-on #lang-next').click({ timeout: 30000 });
    await page.click('[data-step="host"].is-on [data-panel="own"]');
    // Recommendations alone open the check step; they never hold the install.
    await page.waitForSelector('[data-step="db"].is-on, [data-step="check"].is-on');
    if (await page.locator('[data-step="check"].is-on').count()) {
      await expect(page.locator('[data-step="check"] .problem--advice').first()).toBeVisible();
      await page.click('#check-next');
    }
    await page.waitForSelector('[data-step="db"].is-on');

    await page.fill('#db-name', env.DB_DATABASE || 'flute');
    await page.fill('#db-user', env.DB_USERNAME || 'flute');
    await page.click('[data-reveal="db-more"]');
    await page.fill('#db-host', env.DB_HOST || 'localhost');
    await page.fill('#db-port', env.DB_PORT || '3306');
    await page.fill('#db-pass', env.DB_PASSWORD || '');
    await page.waitForSelector('#db-state.is-ok', { timeout: 30000 });
    await page.click('#db-next');
    await page.locator('[data-step="cron"].is-on [data-next]').click();

    await page.waitForSelector('[data-step="you"].is-on');
    await page.fill('#you-email', 'owner@example.com');
    await page.click('#you-generate');
    await page.fill('#you-site', 'E2E Community');
    await page.click('#you-next');

    await page.waitForSelector('[data-step="game"].is-on');
    await page.click('[data-step="game"] [data-next]');
    for (const step of ['key', 'server', 'steam']) {
        await page.locator(`[data-step="${step}"].is-on [data-next]`).click();
    }

    await page.waitForSelector('[data-step="done"].is-on', { timeout: 240000 });
    expect(await page.locator('#stages li.is-done').count()).toBe(await page.locator('#stages li').count());
    await expect(page.locator('#done-site')).toBeVisible();
    await page.click('#done-admin');
    await page.waitForURL(/\/admin/, { timeout: 60000 });
  });
});
