import { expect, test } from '@playwright/test';
import { BASE, rid, dismissPopups, clickLogin, fixture, sql, isSignedIn, wireAccepted } from '../../helpers/index.mjs';

test.describe('sign-up', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('the register modal creates the account and signs it in (or awaits e-mail confirmation)', async ({ page }) => {
    const login = `e2e_u_${rid(8)}`;
    const email = `${login}@example.com`;
    const confirmEmail = Boolean(fixture('config', 'auth.registration.confirm_email').value);

    await page.goto(BASE + '/', { waitUntil: 'load', timeout: 40000 });
    expect(await isSignedIn(page)).toBe(false);

    await dismissPopups(page);
    await clickLogin(page);
    await page.locator('[data-auth-switch="register"]').first().click();
    const form = page.locator('form[data-wire-surface="auth.register"]');
    await form.waitFor({ state: 'visible', timeout: 10000 });
    await form.locator('input[name="name"]').fill('E2E Flow');
    await form.locator('input[name="login"]').fill(login);
    await form.locator('input[name="email"]').fill(email);
    await form.locator('input[name="password"]').fill('E2eFlow!2026x');
    await form.locator('input[name="password_confirmation"]').fill('E2eFlow!2026x');
    const consent = form.locator('input[name="legal_consent"]');
    if (await consent.count()) await consent.check({ force: true });

    const accepted = wireAccepted(page, 'auth.register', 'register');
    await form.locator('button[type="submit"]').first().click();
    await accepted;

    const rows = sql('SELECT email, name, verified FROM flute_users WHERE login = ? AND deleted_at IS NULL', login);
    expect(rows, 'exactly one account with that login').toHaveLength(1);
    expect(rows[0].email).toBe(email);
    expect(rows[0].name).toBe('E2E Flow');
    expect(Boolean(rows[0].verified)).toBe(!confirmEmail);
    // With e-mail confirmation on, nobody is signed in until the link is opened.
    expect(await isSignedIn(page)).toBe(!confirmEmail);
  });
});
