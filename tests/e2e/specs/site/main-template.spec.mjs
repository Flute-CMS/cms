// Guest context: no session here; authenticated flows live in specs/admin and specs/auth.
import { expect, test } from '@playwright/test';
import {
  gotoPage, openPublicPage, expectMainTemplate, switchTheme,
  currentTheme, openMobileMenu, shot, dismissPopups,
} from '../../helpers/index.mjs';

test.describe('main template', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('homepage renders the full template (navbar, content, footer)', async ({ page }) => {
    await openPublicPage(page, '/');
    await dismissPopups(page);
    await expectMainTemplate(page);
    await shot(page, 'site_home.png');
  });

  test('navbar exposes the login trigger', async ({ page }) => {
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    await expect(page.locator('.navbar__actions-login').first()).toBeVisible();
  });

  test('theme switcher toggles light/dark and restores', async ({ page }) => {
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    const before = await currentTheme(page);
    const target = before === 'dark' ? 'light' : 'dark';

    await switchTheme(page, target);
    expect(await currentTheme(page)).toBe(target);
    await shot(page, `site_theme_${target}.png`);

    await switchTheme(page, before);
    expect(await currentTheme(page)).toBe(before);
  });

  test('mobile tabbar opens the full menu dialog', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 900 });
    await gotoPage(page, '/', { timeout: 40000 });
    await page.waitForTimeout(1200);
    await dismissPopups(page);
    const dialog = await openMobileMenu(page);
    const links = await dialog.locator('a[href]').count();
    expect(links).toBeGreaterThan(0);
    await shot(page, 'site_mobile_menu.png');
  });
});
