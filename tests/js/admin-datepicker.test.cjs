// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage({ locale: 'ru-RU' });
  await page.setContent(`<html lang="ru"><body>
    <form id="f">
      <div data-datepicker data-datepicker-config='{"dateFormat":"Y-m-d","maxDate":"2026-10-14"}'>
        <input class="datepicker-field__input" type="text" name="from" value="2026-09-26">
      </div>
    </form></body></html>`);
  for (const chunk of ['datepicker/util', 'datepicker/core', 'datepicker/panel', 'datepicker/view', 'datepicker']) {
    await page.addScriptTag({ path: `app/Core/Modules/Admin/Resources/assets/js/${chunk}.js` });
  }
  // Stands for a modal/popover that closes on a bubbling Esc.
  await page.evaluate(() => document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.body.dataset.esc = '1'; }));

  const display = page.locator('.flute-date__display');
  // Month in its grammatical form, no trailing " г.".
  assert.equal(await display.inputValue(), '26 сентября 2026');

  await display.click();
  await page.evaluate(() => { /** @type {any} */ (document.querySelector('[data-datepicker]'))._fluteDp.view = new Date(2026, 9, 1); /** @type {any} */ (document.querySelector('[data-datepicker]'))._fluteDp._render(); });
  const day = (n) => page.locator('.flute-dp__day:not(.is-outside)', { hasText: new RegExp(`^${n}$`) });
  assert.equal(await day(14).isDisabled(), false);
  assert.equal(await day(15).isDisabled(), true);

  await page.keyboard.press('Escape');
  assert.equal(await page.locator('.flute-dp.is-open').count(), 0);
  assert.equal(await page.evaluate(() => document.body.dataset.esc), undefined);

  await display.click();
  await day(3).click();
  assert.equal(await page.locator('input[name=from]').inputValue(), '2026-09-03');
  await page.evaluate(() => /** @type {HTMLFormElement} */ (document.getElementById('f')).reset());
  await page.waitForTimeout(20);
  assert.equal(await page.locator('input[name=from]').inputValue(), '2026-09-26');
  assert.equal(await display.inputValue(), '26 сентября 2026');

  await browser.close();
  console.log('admin datepicker: ok');
})().catch((e) => { console.error(e); process.exit(1); });
