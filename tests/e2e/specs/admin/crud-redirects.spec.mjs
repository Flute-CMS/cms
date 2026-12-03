import { expect, test } from '@playwright/test';
import { BASE, rid, openSurface, submitForm, confirmDialog, rowAction, waitDrawerClosed, loadAdminPage } from '../../helpers/index.mjs';

// The target is a page picker with free entry: type the address, Enter takes it as typed.
async function pickTarget(scope, url) {
  const field = scope.locator('[data-field="to_url"]').last();
  await field.locator('[data-picker-trigger]').click();
  await field.locator('[data-picker-search]').fill(url);
  await field.locator('[data-picker-search]').press('Enter');
}

test('redirect CRUD', async ({ page }) => {
  const fromUrl = '/e2e-' + rid();

  const drawer = await openSurface(page, 'createRedirect', '/admin/redirects');
  await drawer.locator('input[name="from_url"]').last().fill(fromUrl);
  await pickTarget(drawer, '/e2e-target');
  await submitForm(page, drawer);
  await waitDrawerClosed(page);

  await page.goto(BASE + '/admin/redirects', { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForSelector(`tr:has-text("${fromUrl}")`, { timeout: 40000 });
  const row = page.locator(`tr:has-text("${fromUrl}")`).first();
  expect(await row.count()).toBeGreaterThan(0);

  await rowAction(row, 'openEditRedirect');
  const ov = page.locator('#flute-admin-overlay').first();
  await ov.waitFor({ state: 'visible', timeout: 40000 });
  await ov.locator('form').first().waitFor({ state: 'visible', timeout: 40000 });
  await pickTarget(ov, '/e2e-target-updated');
  await submitForm(page, ov);
  await waitDrawerClosed(page);

  await page.goto(BASE + '/admin/redirects', { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForSelector(`tr:has-text("${fromUrl}")`, { timeout: 40000 });
  await rowAction(page.locator(`tr:has-text("${fromUrl}")`).first(), 'deleteRedirect');
  await confirmDialog(page);

  await loadAdminPage(page, '/admin/redirects');
  expect(await page.locator(`tr:has-text("${fromUrl}")`).count()).toBe(0);
});
