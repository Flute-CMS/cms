import { expect, test } from '@playwright/test';
import { gotoPage, openModal, closeModal, modalIsOpen, shot, dismissPopups } from '../../helpers/index.mjs';

test.describe('modal system', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('login modal opens with the auth form surface', async ({ page }) => {
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    const dialog = await openModal(page, 'auth-modal');
    await dialog.locator('form[data-wire-surface="auth.login"]')
      .waitFor({ state: 'visible', timeout: 10000 });
    await shot(page, 'modal_auth_open.png');
  });

  test('modal closes via its close button', async ({ page }) => {
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    await openModal(page, 'auth-modal');
    expect(await modalIsOpen(page, 'auth-modal')).toBe(true);
    await closeModal(page, 'auth-modal');
    expect(await modalIsOpen(page, 'auth-modal')).toBe(false);
  });

  test('modal closes with Escape', async ({ page }) => {
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    await openModal(page, 'auth-modal');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(600);
    expect(await modalIsOpen(page, 'auth-modal')).toBe(false);
  });

  test('modal closes on overlay (backdrop) click', async ({ page }) => {
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    await openModal(page, 'auth-modal');
    await page.mouse.click(8, 8); // top-left corner, outside the dialog
    await page.waitForTimeout(800);
    expect(await modalIsOpen(page, 'auth-modal')).toBe(false);
  });
});
