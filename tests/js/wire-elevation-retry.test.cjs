// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent('<meta name="csrf-token" content="t0"><form data-wire-surface="s" data-wire-action="a"><button type="submit">Go</button></form>');
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.calls = [];
    w.refusal = {};
    w.fetch = (/** @type {string} */ url) => {
      w.calls.push(String(url));
      return Promise.resolve(new Response('', { status: 403, headers: { 'X-CSRF-Token': 't' + w.calls.length, ...w.refusal } }));
    };
  });
  for (const path of require('./flute-ui-scripts.cjs')) await page.addScriptTag({ path });

  const submit = async () => {
    await page.evaluate(() => { /** @type {any} */ (window).calls = []; });
    await page.click('button');
    await page.waitForTimeout(200);
    return page.evaluate(() => /** @type {any} */ (window).calls.length);
  };

  assert.equal(await submit(), 2, 'an expired token is replayed once with the fresh one');

  await page.evaluate(() => { /** @type {any} */ (window).refusal = { 'X-Elevation-Required': 'password' }; });
  assert.equal(await submit(), 1, 'a refusal that asks to confirm the login is not replayed');

  await browser.close();
  console.log('wire dispatch: a login confirmation refusal is not replayed');
})().catch((error) => { console.error(error); process.exit(1); });
