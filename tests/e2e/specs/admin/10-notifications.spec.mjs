import { expect, test } from '@playwright/test';
import { BASE } from '../../helpers/index.mjs';

test('notification feed renders in the bell popover', async ({ page }) => {
  await page.goto(BASE + '/admin', { waitUntil: 'domcontentloaded', timeout: 120000 });
  // wait for the shell itself — /admin re-initializes packages and can be slow
  await page.locator('.flute-shell').first().waitFor({ state: 'visible', timeout: 60000 });
  await page.waitForTimeout(1500);
  await page.locator('[data-shell-pop-toggle="notifs"]').first().click({ timeout: 30000 });
  await page.waitForTimeout(1200);
  const feed = page.locator('[data-shell-pop="notifs"]').first();
  await expect(feed).toBeVisible();
  await page.waitForSelector('[data-shell-notif-list] > *', { timeout: 10000 });
});

test('notification templates page opens', async ({ page }) => {
  await page.goto(BASE + '/admin/notification-templates', { waitUntil: 'domcontentloaded', timeout: 120000 });
  // wait for actual table content (the page can take a while on dev)
  await page.locator('#screen-container .flute-table, #screen-container [data-flute-component]')
    .first().waitFor({ state: 'visible', timeout: 60000 });
  expect((await page.content()).includes('ViewException')).toBe(false);
  expect(await page.locator(
    '#screen-container .flute-table, #screen-container [data-flute-component]').count()).toBeGreaterThan(0);
});
