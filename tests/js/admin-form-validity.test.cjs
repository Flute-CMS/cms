// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  await page.setContent(`
    <form data-flute-form="f" action="/admin/x?_action=save" novalidate data-msg-required="Заполните поле" data-msg-invalid="Неверно" data-msg-min="Не меньше :min.">
      <div class="flute-field" data-field="name"><input name="name[ru]" required><p data-field-error="name" hidden></p></div>
      <details class="flute-disclosure"><summary>More</summary>
        <div class="flute-field" data-field="limit"><input name="limit" type="number" min="1" value="0"><p data-field-error="limit" hidden></p></div>
        <div class="flute-field" data-field="off"><input name="off" required disabled><p data-field-error="off" hidden></p></div>
      </details>
      <input name="wear[all]" type="number" min="0" value="-1"><p data-field-error="wear[all]" hidden></p>
      <button type="submit">Save</button>
    </form>`);
  await page.evaluate(() => {
    // @ts-ignore - test probe: no request may leave
    window.__posted = 0; window.fetch = () => { /** @type {any} */ (window).__posted++; return new Promise(() => {}); };
  });
  for (const path of require('./flute-ui-scripts.cjs')) await page.addScriptTag({ path });
  await page.addScriptTag({ path: 'app/Core/Modules/Admin/UI/Resources/assets/admin-tables-actions.js' });
  await page.evaluate(() => /** @type {any} */ (window).__fluteAdminTables.initFormSubmit());

  await page.click('button[type=submit]');
  assert.equal(await page.locator('[data-field-error="name"]').textContent(), 'Заполните поле');
  const nameInput = page.locator('input[name="name[ru]"]');
  assert.equal(await nameInput.getAttribute('aria-invalid'), 'true', 'the control itself is marked invalid');
  const slotId = await page.locator('[data-field-error="name"]').getAttribute('id');
  assert.ok(slotId && (await nameInput.getAttribute('aria-describedby') || '').split(' ').includes(slotId), 'the control points at its error');
  assert.equal(await page.locator('[data-field-error="limit"]').textContent(), 'Не меньше 1.');
  assert.equal(await page.locator('[data-field-error="off"]').textContent(), '', 'a disabled control is not checked');
  assert.equal(await page.locator('[data-field-error="wear[all]"]').textContent(), 'Не меньше 0.', 'a grid cell with its own slot reports there');
  assert.equal(await page.locator('details').evaluate((d) => /** @type {HTMLDetailsElement} */ (d).open), true);
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).__posted), 0);

  await browser.close();
  console.log('admin form validity: ok');
})().catch((e) => { console.error(e); process.exit(1); });
