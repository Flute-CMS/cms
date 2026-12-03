import { expect, test } from '@playwright/test';
import { BASE, openSurface, submitForm, confirmDialog, rowAction, waitDrawerClosed, loadAdminPage } from '../../helpers/index.mjs';

test('currency CRUD', async ({ page }) => {
  const code = 'XTS'; // three Latin letters (ISO's own test code): SaveCurrencyAction refuses anything else

  const drawer = await openSurface(page, 'createCurrency', '/admin/currency');
  // The code is a picker with free entry: type it into the search box, Enter takes it.
  await drawer.locator('[data-field="code"] .flute-picker__field').click();
  await page.keyboard.type(code);
  await page.keyboard.press('Enter');
  await expect(drawer.locator('input[name="code"]')).toHaveValue(code);
  const mn = drawer.locator('input[name="minimum_value"]');
  if (await mn.count()) await mn.last().fill('0');
  const rate = drawer.locator('input[name="exchange_rate"]');
  if (await rate.count()) await rate.last().fill('2');
  await submitForm(page, drawer);

  const err = page.locator('[data-form-error][data-has-error], [data-field-error][data-has-error]').first();
  if ((await err.count()) && (await err.isVisible())) {
    throw new Error('currency create failed: ' + (await err.innerText()));
  }
  try {
    await waitDrawerClosed(page);
  } catch {
    const ovText = (await page.locator('#flute-admin-overlay').count())
      ? (await page.locator('#flute-admin-overlay').innerText()).slice(0, 400)
      : '';
    throw new Error('currency drawer stayed open; overlay: ' + ovText);
  }

  await page.goto(BASE + '/admin/currency', { waitUntil: 'domcontentloaded', timeout: 60000 });
  const row = page.locator(`tr:has-text("${code}")`).first();
  await row.waitFor({ state: 'visible', timeout: 40000 });
  await rowAction(row, 'deleteCurrency');
  await confirmDialog(page);

  await loadAdminPage(page, '/admin/currency');
  expect(await page.locator(`tr:has-text("${code}")`).count()).toBe(0);
});
