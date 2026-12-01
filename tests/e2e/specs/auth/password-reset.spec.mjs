import { expect, test } from '@playwright/test';
import { BASE, rid, fixture, sql, isSignedIn, modalLogin, wireAccepted } from '../../helpers/index.mjs';

const OLD = 'E2eOld!2026pw';
const NEW = 'E2eNew!2026pw';

// Mail is not captured on the dev stack, so the raw link is minted by the same service the form calls
// (the table keeps only its hash). The feature switch is turned on for the spec and put back after it.
test.describe('password reset', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  const login = `e2e_u_${rid(8)}`;
  let userId;
  let wasEnabled;

  test.beforeAll(async ({ request }) => {
    userId = fixture('user', login, OLD).id;
    wasEnabled = fixture('config', 'auth.reset_password', 'true').value;
    // opcache revalidates the saved config file within a couple of seconds.
    await expect.poll(async () => (await request.get('/forgot-password')).status(), {
      message: 'reset pages are served once the switch is on', timeout: 15000,
    }).toBe(200);
  });

  test.afterAll(() => {
    fixture('config', 'auth.reset_password', JSON.stringify(wasEnabled));
  });

  const tokens = () => Number(sql('SELECT COUNT(*) AS c FROM flute_password_reset_tokens WHERE user_id = ?', userId)[0].c);

  test('request -> link -> new password works, the old one is refused', async ({ page }) => {
    await page.goto(BASE + '/forgot-password', { waitUntil: 'load', timeout: 40000 });
    const request = page.locator('form[data-wire-surface="auth.password-reset"]');
    await request.locator('input[name="loginOrEmail"]').fill(login);
    const requested = wireAccepted(page, 'auth.password-reset', 'reset');
    await request.locator('button[type="submit"]').first().click();
    await requested;
    expect(tokens(), 'the form stored a reset token for the account').toBe(1);

    const { token } = fixture('reset-token', login);
    await page.goto(BASE + '/reset/' + token, { waitUntil: 'load', timeout: 40000 });
    const reset = page.locator('form[data-wire-surface="auth.password-reset-token"]');
    await reset.locator('input[name="password"]').fill(NEW);
    await reset.locator('input[name="password_confirmation"]').fill(NEW);
    const done = wireAccepted(page, 'auth.password-reset-token', 'reset');
    await reset.locator('button[type="submit"]').first().click();
    await done;
    // Success sends the visitor home after a short pause; wait for it so the next navigation is not cut off.
    await page.waitForURL(BASE + '/', { timeout: 15000 });
    expect(tokens(), 'a used reset kills every outstanding link').toBe(0);

    await modalLogin(page, login, OLD);
    expect(await isSignedIn(page), 'the old password no longer signs in').toBe(false);

    await modalLogin(page, login, NEW);
    expect(await isSignedIn(page), 'the new password signs in').toBe(true);
  });
});
