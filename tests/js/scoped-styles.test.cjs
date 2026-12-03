// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// A stylesheet named by an htmx answer loads before its markup, so a cold sheet never paints the page unstyled.
(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = '<meta name="csrf-token" content="t"><script>window.htmx = window.htmx || undefined;</script>'
    + ['public/assets/js/htmx/core.js', 'app/Core/Template/Resources/js/scoped-styles.js',
      'app/Core/Template/Resources/js/prefetch.js'].map(script).join('')
    + '<link rel="stylesheet" href="/s/base.css" data-scoped-style="base1">';
  const nav = '<a id="to-rules" href="/rules" hx-get="/rules" hx-target="#main" hx-select="#main" hx-swap="outerHTML" hx-push-url="true">Rules</a>'
    + '<a id="to-home" href="/" hx-get="/" hx-target="#main" hx-select="#main" hx-swap="outerHTML" hx-push-url="true">Home</a>';
  const shell = (/** @type {string} */ main) => '<!doctype html><html><head>' + head + '</head><body>' + nav + main + '</body></html>';

  /** @type {Record<string, number>} */
  const fetched = {};
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    fetched[url.pathname] = (fetched[url.pathname] || 0) + 1;
    if (url.pathname === '/s/rules.css') {
      await new Promise((r) => setTimeout(r, 500));
      return route.fulfill({ status: 200, contentType: 'text/css', body: '.rules-body { color: rgb(1, 2, 3); }' });
    }
    if (url.pathname === '/s/base.css') return route.fulfill({ status: 200, contentType: 'text/css', body: '.home-body { color: rgb(4, 5, 6); }' });
    const htmx = route.request().headers()['hx-request'] === 'true';
    if (url.pathname === '/rules') {
      const main = '<main id="main"><p class="rules-body">Rules</p></main>';
      return route.fulfill({
        status: 200,
        contentType: 'text/html',
        headers: { 'X-Flute-Styles': 'rules1=/s/rules.css base1=/s/base.css' },
        body: htmx ? main : shell(main),
      });
    }
    return route.fulfill({ status: 200, contentType: 'text/html', body: shell('<main id="main"><p class="home-body">Home</p></main>') });
  });

  const watch = () => page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.__painted = [];
    new MutationObserver(() => {
      const el = document.querySelector('.rules-body');
      if (el && !w.__painted.length) w.__painted.push(getComputedStyle(el).color);
    }).observe(document.body, { childList: true, subtree: true });
  });

  await page.goto('http://flute.test/');
  await watch();
  await page.click('#to-rules');
  await page.waitForSelector('.rules-body');
  assert.deepEqual(await page.evaluate(() => /** @type {any} */ (window).__painted), ['rgb(1, 2, 3)'], 'styled on the first frame it exists');
  assert.equal(fetched['/s/base.css'], 1, 'a sheet the page already has is not loaded again');

  await page.click('#to-home');
  await page.waitForSelector('.home-body');
  await watch();
  await page.click('#to-rules');
  await page.waitForSelector('.rules-body');
  assert.deepEqual(await page.evaluate(() => /** @type {any} */ (window).__painted), ['rgb(1, 2, 3)']);
  assert.equal(fetched['/s/rules.css'], 1, 'the module sheet is loaded once per page life');

  await page.goto('http://flute.test/');
  delete fetched['/s/rules.css'];
  await page.hover('#to-rules');
  await page.waitForTimeout(150);
  await watch();
  await page.click('#to-rules');
  await page.waitForSelector('.rules-body');
  assert.deepEqual(await page.evaluate(() => /** @type {any} */ (window).__painted), ['rgb(1, 2, 3)'], 'a prefetched answer is not shown before its sheet');

  await browser.close();
  console.log('scoped-styles: ok');
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
