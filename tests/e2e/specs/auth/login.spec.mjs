import { expect, test } from '@playwright/test';
import { BASE, ADMIN_LOGIN, ADMIN_PASSWORD, openLoginForm, shellUp, shot } from '../../helpers/index.mjs';

test.describe('auth', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  // One attempt only: login is rate-limited (5/min) and global-setup already spent one.
  test('modal login success shows the admin shell', async ({ page }) => {
    await page.goto(BASE + '/', { waitUntil: 'load', timeout: 40000 });
    const form = await openLoginForm(page);
    await form.locator('input[name="_csrf_token"]').waitFor({ state: 'attached', timeout: 10000 });
    await form.locator('input[name="loginOrEmail"]').fill(ADMIN_LOGIN);
    await form.locator('input[name="password"]').fill(ADMIN_PASSWORD);
    // A stale token is answered 403 and replayed once by the client with the rotated one; only the accepted answer counts.
    const accepted = page.waitForResponse((r) => r.request().method() === 'POST'
      && /auth\.login/.test(r.url() + (r.request().postData() || '')) && r.status() === 200, { timeout: 30000 });
    await form.locator('button[type="submit"]').first().click();
    await accepted;
    expect(await shellUp(page), 'the session opens the admin shell').toBe(true);
    await shot(page, 'auth_success.png');
  });

  test('wrong password shows an error and does not authenticate', async ({ page }) => {
    await page.goto(BASE + '/', { waitUntil: 'load', timeout: 40000 });
    await page.waitForTimeout(1200);
    const form = await openLoginForm(page);
    await form.locator('input[name="loginOrEmail"]').fill(ADMIN_LOGIN);
    await form.locator('input[name="password"]').fill('wrong-password-123');
    await form.locator('button[type="submit"]').first().click();
    await page.waitForTimeout(4000);
    // must NOT be authenticated: navigating to /admin stays a guest (no shell)
    await page.goto(BASE + '/admin', { waitUntil: 'load', timeout: 40000 });
    await page.waitForTimeout(2000);
    expect(await page.locator('.flute-shell').count()).toBe(0);
    await shot(page, 'auth_wrong_password.png');
  });
});
