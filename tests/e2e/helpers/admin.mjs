import { expect } from '@playwright/test';
import { ADMIN_PASSWORD, BASE, gotoPage } from './base.mjs';

// Click a page action button that opens a drawer surface; returns the overlay.
export async function openSurface(page, actionName, pagePath) {
  await gotoPage(page, pagePath, { timeout: 60000 });
  const btn = page.locator(`[data-flute-action="${actionName}"], [data-flute-surface-open="${actionName}"]`).first();
  await btn.waitFor({ state: 'visible', timeout: 90000 });
  await btn.click();
  // Admin requests re-initialize packages and can take ~10-20s on dev.
  const overlay = page.locator('#flute-admin-overlay').first();
  await overlay.waitFor({ state: 'visible', timeout: 40000 });
  await overlay.locator('form').first().waitFor({ state: 'visible', timeout: 90000 });
  return overlay;
}

export async function submitForm(page, drawer = null) {
  const root = drawer || page;
  const btn = root.locator('button[type="submit"]').first();
  await btn.waitFor({ state: 'visible', timeout: 90000 });
  await btn.click();
  await page.waitForTimeout(3000);
}

export async function waitDrawerClosed(page, timeout = 90000) {
  await page.waitForFunction(
    () => !document.querySelector('#flute-admin-overlay')?.classList.contains('is-open'),
    null,
    { timeout },
  );
  await page.waitForTimeout(500);
}

export async function confirmDialog(page) {
  const ok = page.locator('[data-confirm-ok]').first();
  await ok.waitFor({ state: 'visible', timeout: 8000 });
  await ok.click();
  await page.waitForTimeout(1200);
}

// Navigate to an admin page and assert the shell rendered (no error layout).
export async function openAdminPage(page, path) {
  await page.goto(BASE + path, { waitUntil: 'domcontentloaded', timeout: 120000 });
  await page.waitForTimeout(1200);
  const content = await page.content();
  const bad = content.includes('flute-admin-error') ||
    (await page.locator('#screen-container').count()) === 0;
  return { bad, content };
}

// Load (or reload) an admin page and fail unless it rendered for real: an absent row means nothing on an error page.
export async function loadAdminPage(page, path = null) {
  const response = path
    ? await page.goto(path.includes('://') ? path : BASE + path, { waitUntil: 'domcontentloaded', timeout: 90000 })
    : await page.reload({ waitUntil: 'domcontentloaded', timeout: 90000 });
  expect(response?.status() ?? 0, `admin page ${path || page.url()} answered`).toBeLessThan(400);
  await page.locator('.flute-shell #screen-container').first().waitFor({ state: 'attached', timeout: 30000 });
  expect(await page.locator('.flute-admin-error').count(), 'admin page shows no error state').toBe(0);
  await page.waitForTimeout(800);
}

// Sensitive actions ask for the password again (sudo mode, 15 min); answer when asked.
export async function passSudo(page) {
  const input = page.locator('dialog.flute-confirm input.flute-confirm__input[type="password"]').first();
  try {
    await input.waitFor({ state: 'visible', timeout: 4000 });
  } catch {
    return false;
  }
  await input.fill(ADMIN_PASSWORD);
  await input.press('Enter');
  await page.waitForTimeout(1500);
  return true;
}

// Row actions sit in the row's "…" menu (a popover): fire the item itself.
export async function rowAction(row, action) {
  const item = row.locator(`[data-flute-action="${action}"]`).first();
  await item.waitFor({ state: 'attached', timeout: 15000 });
  await item.dispatchEvent('click');
}
