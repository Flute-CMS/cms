// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent('<form data-wire-surface="profile.edit"><div class="textfield" data-field-root><div class="text-field__group" data-field-group><input name="email" data-field="email" aria-describedby="email-help"><span id="email-help">Help</span><span class="field-error" id="field-error-email" role="alert" aria-live="polite" data-slot="field-error" data-field-error="email"></span></div></div><div data-field-root><div data-field-group><input name="name" data-field="name" aria-invalid="true" data-invalid="true" aria-errormessage="field-error-name"><span id="field-error-name" data-field-error="name">Old</span></div></div></form>');
  for (const path of require('./flute-ui-scripts.cjs')) await page.addScriptTag({ path });
  await page.evaluate(() => document.body.dispatchEvent(new CustomEvent('flute:form.errors', { detail: { errors: { email: 'Invalid email' } } })));

  const root = page.locator('[data-field-root]').first();
  const group = page.locator('.text-field__group');
  const input = page.locator('[data-field="email"]');
  const error = page.locator('[data-field-error="email"]');
  assert.equal(await page.locator('[data-field="name"]').getAttribute('aria-invalid'), null);
  assert.equal(await page.locator('[data-field="name"]').getAttribute('data-invalid'), null);
  assert.equal(await page.locator('[data-field-error="name"]').textContent(), '');
  assert.equal(await error.textContent(), 'Invalid email');
  assert.equal(await error.getAttribute('data-visible'), '');
  assert.equal(await root.getAttribute('data-invalid'), 'true');
  assert.equal(await group.getAttribute('data-invalid'), 'true');
  assert.equal(await input.getAttribute('data-invalid'), 'true');
  assert.equal(await input.getAttribute('aria-invalid'), 'true');
  assert.equal(await input.getAttribute('aria-errormessage'), 'field-error-email');
  assert.equal(await input.getAttribute('aria-describedby'), 'email-help field-error-email');
  assert.equal(await error.getAttribute('role'), 'alert');
  assert.equal(await error.getAttribute('aria-live'), 'polite');

  await input.fill('a@b.c');
  assert.equal(await error.textContent(), '');
  assert.equal(await error.getAttribute('data-visible'), null);
  for (const target of [root, group, input]) assert.equal(await target.getAttribute('data-invalid'), null);
  assert.equal(await input.getAttribute('aria-invalid'), null);
  assert.equal(await input.getAttribute('aria-errormessage'), null);
  assert.equal(await input.getAttribute('aria-describedby'), 'email-help');

  await page.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', '<form data-flute-form="product"><div class="flute-field" data-field="servers"><input type="checkbox" name="servers[]" value="1"><p class="flute-field__error" data-field-error="servers" hidden></p></div><div class="flute-field" data-field="amount"><input type="number" name="amount"><p class="flute-field__error" data-field-error="amount" hidden></p></div></form>');
    document.body.dispatchEvent(new CustomEvent('flute:form.errors', { detail: { errors: { servers: 'Pick one', amount: 'Too few' } } }));
  });
  const adminSlot = page.locator('[data-field-error="servers"]');
  assert.equal(await adminSlot.isVisible(), true);
  await page.locator('input[name="servers[]"]').check();
  assert.equal(await adminSlot.isVisible(), false, 'an admin form clears the error of a control posted as name[]');
  assert.equal(await page.locator('input[name="servers[]"]').getAttribute('aria-invalid'), null);
  assert.equal(await page.locator('[data-field-error="amount"]').textContent(), 'Too few', 'another field keeps its error');

  await browser.close();
  console.log('field error dispatch: dynamic state and accessibility passed');
})().catch((error) => { console.error(error); process.exit(1); });
