// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  await page.setContent('<main id="main" style="view-transition-name: main-content">one</main>');
  await page.addScriptTag({ path: 'public/assets/js/htmx/core.js' });
  await page.addScriptTag({ path: 'app/Themes/standard/assets/scripts/runtime/htmx-navigation.js' });
  const result = await page.evaluate(async () => {
    const rejections = [];
    window.addEventListener('unhandledrejection', (e) => { rejections.push(String(e.reason && e.reason.name)); });
    const main = /** @type {HTMLElement} */ (document.getElementById('main'));
    const first = document.startViewTransition(() => { main.textContent = 'two'; });
    const second = document.startViewTransition(() => { main.textContent = 'three'; });
    await second.finished;
    await new Promise((r) => setTimeout(r, 200));
    return { text: main.textContent, rejections, firstDone: await first.finished.then(() => true, () => false) };
  });
  assert.equal(result.text, 'three');
  assert.deepEqual(result.rejections, [], 'an aborted transition is not an unhandled rejection');
  assert.equal(result.firstDone, true, 'the earlier transition is skipped, its update still ran');
  await browser.close();
  console.log('view transitions: overlapping swaps skip the earlier transition without errors');
})().catch((error) => { console.error(error); process.exit(1); });
