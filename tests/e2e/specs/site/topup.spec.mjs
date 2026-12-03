import { expect, test } from '@playwright/test';
import { BASE, rid, fixture, sql, modalLogin } from '../../helpers/index.mjs';

// No gateway in core has a browser-reachable sandbox, so the flow is followed up to the hand-off:
// the real top-up window -> invoice -> /payment/{tx} -> redirect to the provider (not followed).
// FreeKassa (RUB) signs its pay URL locally, without calling out — the dev stand has it enabled.
const GATEWAY = 'FreeKassa';
const CURRENCY = 'RUB';
const AMOUNT = '123';

test.describe('balance top-up', () => {
  // A service worker would answer the navigation itself, out of page.route()'s reach.
  test.use({ storageState: { cookies: [], origins: [] }, serviceWorkers: 'block' });

  test('the top-up window opens an invoice for the entered sum and hands off to the gateway', async ({ page }) => {
    const login = `e2e_u_${rid(8)}`;
    const userId = fixture('user', login, 'E2eFlow!2026x').id;
    await modalLogin(page, login, 'E2eFlow!2026x');
    // A fresh load: the sign-in re-renders the page in place, which would swap the window away.
    await page.goto(BASE + '/', { waitUntil: 'load', timeout: 40000 });

    await page.evaluate(() => document.querySelector('[data-modal-open="lk-modal"]')?.click());
    const form = page.locator('#lk-modal #lk-form');
    await form.waitFor({ state: 'visible', timeout: 20000 });
    const method = form.locator(`[data-lk-gateways="${CURRENCY}"] label.lk-method:has(input[value="${GATEWAY}"])`);
    expect(await method.count(), `${GATEWAY} is offered for ${CURRENCY} on this stand`).toBe(1);

    await form.locator(`.lk-cur__item:has(input[value="${CURRENCY}"])`).click();
    await form.locator('#lk-amount').fill(AMOUNT);
    await method.click();
    await form.locator('.lk-agree label').click({ position: { x: 8, y: 8 } });
    // The button names the sum once the window's script has taken the input — before that a click does nothing.
    await expect(form.locator('#lk-submit')).toContainText(AMOUNT);

    // The browser is stopped at our own /payment/{tx}; its redirect to the provider is read below, not followed.
    let opened = null;
    await page.route('**/payment/**', async (route) => {
      opened = route.request().url();
      await route.abort();
    });
    const purchase = page.waitForResponse((r) => r.url().includes('_surface=payments.topup')
      && r.url().includes('_action=purchase') && r.status() === 200, { timeout: 30000 });
    await form.locator('#lk-submit').click();
    const redirect = (await purchase).headers()['hx-redirect'] || '';
    const tx = redirect.match(/\/payment\/([^/?#]+)/)?.[1];
    expect(tx, 'purchase answers with the invoice page').toBeTruthy();
    await expect.poll(() => opened, { message: 'the window sends the payer to the invoice page', timeout: 20000 })
      .toBe(new URL(redirect, BASE).href);

    const rows = sql(
      `SELECT i.gateway, i.amount, i.original_amount, i.is_paid, i.user_id, c.code, c.exchange_rate
         FROM flute_payment_invoices i LEFT JOIN flute_currencies c ON c.id = i.currency_id
        WHERE i.transaction_id = ?`, tx,
    );
    expect(rows, 'one invoice row for the transaction').toHaveLength(1);
    const inv = rows[0];
    expect(inv.gateway).toBe(GATEWAY);
    expect(inv.code).toBe(CURRENCY);
    expect(Number(inv.user_id)).toBe(userId);
    expect(Boolean(inv.is_paid), 'nothing is credited before the gateway confirms').toBe(false);
    expect(Number(inv.original_amount)).toBe(Number(AMOUNT));
    expect(Number(inv.amount)).toBeCloseTo(Number(AMOUNT) * Number(inv.exchange_rate), 2);

    const handOff = await page.request.get(`/payment/${tx}`, { maxRedirects: 0 });
    expect(handOff.status(), 'the invoice page redirects to the provider').toBe(302);
    const target = new URL(handOff.headers().location);
    expect(target.origin).not.toBe(new URL(BASE).origin);
    expect(target.searchParams.get('o')).toBe(tx);
    expect(target.searchParams.get('oa')).toBe(`${AMOUNT}.00`);
    expect(target.searchParams.get('currency')).toBe(CURRENCY);
  });
});
