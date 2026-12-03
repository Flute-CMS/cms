import { expect, test } from '@playwright/test';
import { BASE, rid, confirmDialog, passSudo, loadAdminPage } from '../../helpers/index.mjs';

test('role CRUD', async ({ page }) => {
  const roleName = 'e2e-role-' + rid();

  await page.goto(BASE + '/admin/roles', { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.locator('.flute-roles-rail [data-flute-surface-open="roles.create"]').first().click();
  await page.locator('[data-flute-form="roles-create-form"] input[name="name"]').fill(roleName);
  await page.locator('.flute-admin-overlay.is-open button[type="submit"]').click();
  await passSudo(page);
  await page.waitForURL(/\/admin\/roles\?role=\d+&tab=permissions/, { timeout: 40000 });
  const item = page.locator(`li.flute-roles-rail__item:has-text("${roleName}")`).first();
  await item.waitFor({ state: 'visible', timeout: 40000 });

  // Delete lives in the pane's "…" menu (a popover): fire the item itself.
  await page.locator('#roles-editor-pane [data-flute-action="deleteRole"]').first().dispatchEvent('click');
  await confirmDialog(page);
  await passSudo(page);

  await loadAdminPage(page, '/admin/roles');
  expect(await page.locator(`li.flute-roles-rail__item:has-text("${roleName}")`).count()).toBe(0);
});
