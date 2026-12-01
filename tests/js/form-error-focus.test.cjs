// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

const FORM = `
<div style="height:2000px"></div>
<form data-wire-surface="profile.edit">
  <div data-field-root><div data-field-group>
    <input name="email" data-field="email">
    <span id="field-error-email" data-field-error="email" hidden></span>
  </div></div>
  <div data-field-root><div data-field-group>
    <input name="name" data-field="name">
    <span id="field-error-name" data-field-error="name" hidden></span>
  </div></div>
</form>`;

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(FORM);
  for (const path of require('./flute-ui-scripts.cjs')) await page.addScriptTag({ path });

  // Record the scroll request instead of guessing at the resulting offset.
  await page.evaluate(() => {
    // @ts-ignore - test-only probe
    window.__scrolls = [];
    Element.prototype.scrollIntoView = function (options) {
      // @ts-ignore - test-only probe
      window.__scrolls.push({ field: this.getAttribute('data-field'), behavior: options && options.behavior });
    };
  });

  // Payload order is name-then-email; focus must follow DOM order, not payload order.
  const dispatch = () => page.evaluate(() =>
    document.body.dispatchEvent(new CustomEvent('flute:form.errors', {
      detail: { errors: { name: 'Required', email: 'Invalid email' } },
    })));

  await dispatch();
  assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-field')), 'email');
  // @ts-ignore - test-only probe
  assert.deepEqual(await page.evaluate(() => window.__scrolls), [{ field: 'email', behavior: 'smooth' }]);

  // prefers-reduced-motion is mirrored onto <html> by flute-ui.js itself.
  // @ts-ignore - test-only probe
  await page.evaluate(() => { window.__scrolls = []; document.documentElement.setAttribute('data-reduce-motion', 'true'); });
  await dispatch();
  // @ts-ignore - test-only probe
  assert.deepEqual(await page.evaluate(() => window.__scrolls), [{ field: 'email', behavior: 'auto' }]);

  await page.evaluate(() => {
    // @ts-ignore - test-only probe
    window.__scrolls = [];
    /** @type {HTMLElement|null} */ (document.activeElement).blur();
    document.body.dispatchEvent(new CustomEvent('flute:form.errors', { detail: { errors: {} } }));
  });
  // @ts-ignore - test-only probe
  assert.deepEqual(await page.evaluate(() => window.__scrolls), []);
  assert.equal(await page.evaluate(() => document.activeElement === document.body), true);

  await browser.close();
  console.log('form error focus: first invalid field focused, scrolled, motion-aware');
})().catch((error) => { console.error(error); process.exit(1); });
