// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// Once a read-ahead answer is handed over, an abort must do nothing: htmx:sendAbort would reject the click's promise.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = '<meta name="csrf-token" content="t">'
    + ['public/assets/js/htmx/core.js', ...require('./flute-ui-scripts.cjs'), 'app/Core/UI/Resources/assets/kit/controls-core.js',
      'app/Core/Template/Resources/js/prefetch.js'].map(script).join('');
  const body = '<nav><a id="tab" hx-get="/tab" hx-target="#content" hx-swap="outerHTML">Finance</a></nav><div id="content">empty</div>'
    + '<script>document.addEventListener("click", function (e) { var a = e.target.closest("#tab"); if (!a) return; e.preventDefault(); e.stopImmediatePropagation();'
    + ' window.__click = htmx.ajax("GET", "/tab", { target: "#content", swap: "outerHTML" }).then(function () { window.__done = true; }, function (r) { window.__rejected = String(r); }); }, true);'
    + ' document.addEventListener("htmx:afterSwap", function (e) { if (document.getElementById("inner") && !window.__inner) { window.__inner = true; htmx.ajax("GET", "/inner", { target: "#inner", swap: "innerHTML" }); } });'
    + ' document.addEventListener("htmx:sendAbort", function () { window.__aborted = (window.__aborted || 0) + 1; });</script>';

  /** @type {string[]} */
  const seen = [];
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    const prefetch = route.request().headers()['x-flute-prefetch'] === 'true';
    seen.push(url.pathname + (prefetch ? ' prefetch' : ''));
    if (url.pathname === '/tab') return route.fulfill({ status: 200, contentType: 'text/html', body: '<div id="content"><div id="inner">loading</div></div>' });
    if (url.pathname === '/inner') return route.fulfill({ status: 200, contentType: 'text/html', body: 'balance 10' });
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head>' + head + '</head><body>' + body + '</body></html>' });
  });

  await page.goto('http://flute.test/');
  seen.length = 0;
  await page.hover('#tab');
  await page.waitForTimeout(250);
  await page.click('#tab');
  await page.waitForFunction(() => document.getElementById('inner')?.textContent === 'balance 10');
  await page.waitForTimeout(300);

  assert.deepEqual(seen, ['/tab prefetch', '/inner'], 'one read-ahead, no second one after the click, then the inner part');
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).__aborted || 0), 0, 'the delivered answer is never reported aborted');
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).__rejected || ''), '', "the click's promise does not reject");
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).__done === true), true);

  await page.goto('http://flute.test/');
  seen.length = 0;
  await page.click('#tab');
  await page.waitForFunction(() => document.getElementById('inner')?.textContent === 'balance 10');
  await page.waitForTimeout(300);
  assert.deepEqual(seen, ['/tab prefetch', '/inner'], 'a press reads ahead once');

  await browser.close();
  console.log('prefetch-served-abort: ok');
})().catch((e) => { console.error(e); process.exit(1); });
