import { expect, test } from '@playwright/test';
import { BASE, rid, openSurface, submitForm, confirmDialog, passSudo, waitDrawerClosed, loadAdminPage } from '../../helpers/index.mjs';

test('api key CRUD', async ({ page }) => {
  const name = 'e2e-key-' + rid();

  const drawer = await openSurface(page, 'openCreateApiKey', '/admin/api-keys');
  await drawer.locator('input[name="name"]').last().fill(name);
  await submitForm(page, drawer);
  await passSudo(page);
  await waitDrawerClosed(page);

  await page.goto(BASE + '/admin/api-keys', { waitUntil: 'domcontentloaded', timeout: 60000 });
  const card = page.locator(`.flute-card:has-text("${name}")`).first();
  await card.waitFor({ state: 'visible', timeout: 40000 });
  await card.locator('[data-flute-action="deleteApiKey"]').first().click();
  await confirmDialog(page);
  await passSudo(page);

  await loadAdminPage(page, '/admin/api-keys');
  expect(await page.locator(`.flute-card:has-text("${name}")`).count()).toBe(0);
});
