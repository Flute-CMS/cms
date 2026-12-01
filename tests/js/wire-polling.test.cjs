// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// A polled fragment is swapped only when it changed (ETag / 304), the wire endpoint is the one the
// page names, a pressed button gets its new label after a soft refresh, and head tags do not pile up.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = (/** @type {string} */ extra) => '<head hx-head="append"><meta name="csrf-token" content="t"><meta name="wire_url" content="/w">'
    + extra + script('public/assets/js/htmx/core.js') + script('public/assets/js/htmx/head.js')
    + script('public/assets/js/htmx/idiomorph.js') + require('./flute-ui-scripts.cjs').map(script).join('') + '</head>';

  let online = 3;
  let subscribed = false;
  /** @type {Array<string | undefined>} */
  const asked = [];
  /** @type {string[]} */
  const posted = [];
  await page.route('**/*', (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (request.method() === 'POST') {
      posted.push(url.pathname);
      subscribed = true;
      return route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'flute:redirect': { soft: true } }) }, body: '' });
    }
    if (url.pathname === '/w') {
      const tag = '"v' + online + '"';
      asked.push(request.headers()['if-none-match']);
      return request.headers()['if-none-match'] === tag
        ? route.fulfill({ status: 304, headers: { ETag: tag }, body: '' })
        : route.fulfill({ status: 200, headers: { ETag: tag }, contentType: 'text/html', body: '<b>' + online + ' online</b>' });
    }
    if (url.pathname === '/next') {
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html>' + head('<title>Next</title><meta name="description" content="next page"><meta property="og:title" content="Next"><link rel="canonical" href="/next"><link rel="alternate" hreflang="en" href="/next?lang=en">') + '<body><main id="main"><h1 id="next">Next</h1></main></body></html>' });
    }
    return route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html>' + head('<title>Home</title><meta name="description" content="home page"><meta property="og:title" content="Home"><link rel="canonical" href="/"><link rel="alternate" hreflang="en" href="/?lang=en">')
        + '<body hx-ext="head-support"><main id="main"><div id="poll" hx-get="/w?_surface=s&_fragment=f" hx-trigger="every 200ms" hx-swap="innerHTML"><b>3 online</b></div>'
        + '<button type="button" id="sub" data-wire-surface="news" data-wire-action="subscribe">' + (subscribed ? 'Unsubscribe' : 'Subscribe') + '</button>'
        + '<a id="go" href="/next" hx-boost="true" hx-target="#main" hx-swap="outerHTML">Next</a></main></body></html>',
    });
  });

  await page.goto('http://flute.test/');
  await page.evaluate(() => {
    /** @type {any} */ (window).swaps = 0;
    document.body.addEventListener('htmx:afterSwap', (e) => { if (/** @type {any} */ (e).detail.target.id === 'poll') /** @type {any} */ (window).swaps++; });
  });
  await page.waitForFunction(() => /** @type {any} */ (window).swaps === 1);
  await page.waitForTimeout(700);
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).swaps), 1, 'an unchanged fragment is not swapped again');
  assert.equal(asked[0], undefined);
  assert.equal(asked[1], '"v3"', 'the next poll names the version on the page');
  assert.equal(await page.locator('#poll').textContent(), '3 online');

  online = 4;
  await page.waitForFunction(() => /** @type {any} */ (window).swaps === 2);
  assert.equal(await page.locator('#poll').textContent(), '4 online', 'a changed fragment is swapped');

  await page.click('#sub');
  await page.waitForFunction(() => { const b = document.getElementById('sub'); return !!b && b.textContent === 'Unsubscribe'; });
  assert.deepEqual(posted, ['/w'], 'the action goes to the endpoint the page names');
  assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.id), 'sub', 'the pressed button keeps the focus');

  await page.click('#go');
  await page.waitForSelector('#next');
  const tags = await page.evaluate(() => ({
    description: Array.from(document.head.querySelectorAll('meta[name="description"]'), (m) => m.getAttribute('content')),
    og: Array.from(document.head.querySelectorAll('meta[property="og:title"]'), (m) => m.getAttribute('content')),
    canonical: Array.from(document.head.querySelectorAll('link[rel="canonical"]'), (l) => l.getAttribute('href')),
    titles: document.head.querySelectorAll('title').length,
    hreflang: Array.from(document.head.querySelectorAll('link[hreflang]'), (l) => l.getAttribute('href')),
  }));
  assert.deepEqual(tags, { description: ['next page'], og: ['Next'], canonical: ['/next'], titles: 1, hreflang: ['/next?lang=en'] }, 'one head tag per name after a boosted navigation');

  await browser.close();
  console.log('wire polling: 304 keeps the fragment, the endpoint is named by the page, labels and head tags follow');
})().catch((error) => { console.error(error); process.exit(1); });
