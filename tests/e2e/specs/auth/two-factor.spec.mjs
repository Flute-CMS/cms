import { expect, test } from '@playwright/test';
import {
  BASE, rid, fixture, sql, isSignedIn, modalLogin, wireAccepted, totp, freshTotp,
} from '../../helpers/index.mjs';

const PASSWORD = 'E2eFlow!2026x';

async function typeOtp(form, code) {
  const slots = form.locator('.otp-input__field');
  for (let i = 0; i < code.length; i += 1) await slots.nth(i).fill(code[i]);
  await expect(form.locator('input[type="hidden"]:is([name="twoFactorCode"], [name="verificationCode"])'), 'the slots fill the posted field').toHaveValue(code);
}

// A six-digit code that is valid in none of the windows the server could accept right now.
function wrongCode(secret) {
  const near = new Set([-30_000, 0, 30_000].map((d) => totp(secret, Date.now() + d)));
  let n = Number(totp(secret));
  let code;
  do {
    n = (n + 1) % 1_000_000;
    code = String(n).padStart(6, '0');
  } while (near.has(code));
  return code;
}

test.describe('two-factor sign-in', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('enable in settings, then sign-in asks for the code: a wrong one is refused, the right one lets in', async ({ page }) => {
    const login = `e2e_u_${rid(8)}`;
    fixture('user', login, PASSWORD);

    await modalLogin(page, login, PASSWORD);
    expect(await isSignedIn(page)).toBe(true);

    await page.goto(BASE + '/profile/settings?tab=account', { waitUntil: 'load', timeout: 40000 });
    const panel = page.locator('#two-factor-settings');
    await panel.waitFor({ state: 'visible', timeout: 20000 });
    const started = wireAccepted(page, 'profile.two-factor', 'startSetup');
    await panel.locator('[data-wire-action="startSetup"]').click();
    await started;
    const secret = (await panel.locator('.tfa__secret').textContent({ timeout: 15000 })).trim();
    expect(secret).toMatch(/^[A-Z2-7]{32}$/);

    const confirm = panel.locator('form[data-wire-surface="profile.two-factor"]');
    await typeOtp(confirm, await freshTotp(secret));
    const confirmed = wireAccepted(page, 'profile.two-factor', 'confirmSetup');
    await confirm.locator('button[type="submit"]').click();
    await confirmed;
    const [row] = sql('SELECT two_factor_secret, two_factor_confirmed_at FROM flute_users WHERE login = ?', login);
    expect(row.two_factor_confirmed_at, '2FA is stored as confirmed').not.toBeNull();
    expect(row.two_factor_secret, 'the secret is not stored in the clear').not.toBe(secret);

    const loggedOut = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().endsWith('/logout'));
    await page.locator('form[action$="/logout"]').first().evaluate((f) => f.submit());
    await loggedOut;
    expect(await isSignedIn(page), 'logged out').toBe(false);

    await modalLogin(page, login, PASSWORD);
    const step = page.locator('form[data-auth-step="two-factor"]');
    await expect(step, 'the password alone leads to the code step').toBeVisible({ timeout: 15000 });
    expect(await isSignedIn(page), 'no session before the second factor').toBe(false);

    await typeOtp(step, wrongCode(secret));
    let verified = wireAccepted(page, 'auth.login', 'verifyTwoFactor');
    await step.locator('button[type="submit"]').click();
    await verified;
    expect(await isSignedIn(page), 'a wrong code is refused').toBe(false);
    await expect(step).toBeVisible();

    await typeOtp(step, await freshTotp(secret));
    verified = wireAccepted(page, 'auth.login', 'verifyTwoFactor');
    await step.locator('button[type="submit"]').click();
    await verified;
    expect(await isSignedIn(page), 'the current code signs in').toBe(true);
  });
});
