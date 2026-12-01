// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// The site's htmx feel: a page read ahead on hover is shown on click without a second request (the prefetch is
// never sent again), a list redrawn in place is morphed, a newer search drops the stale one, a wire toggle flips at once
// and comes back on a refusal.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = '<meta name="csrf-token" content="t">'
    + ['public/assets/js/htmx/core.js', 'public/assets/js/htmx/idiomorph.js', 'public/assets/js/htmx/yoyo.js',
      ...require('./flute-ui-scripts.cjs'), 'app/Core/UI/Resources/assets/kit/controls-core.js',
      'app/Core/UI/Resources/assets/kit/optimistic.js', 'app/Core/Template/Resources/js/prefetch.js'].map(script).join('');
  const page1 = '<header id="shell">Site</header><main id="main"><h1>Home</h1>'
    + '<a id="news" href="/news" hx-boost="true">News</a>'
    + '<a id="skip" href="/other" hx-boost="true" data-no-prefetch>Other</a>'
    + '<button id="act" hx-post="/act" hx-swap="none">Act</button>'
    + '<form id="filters" hx-get="/" hx-trigger="input changed delay:10ms from:find input" hx-target="#list" hx-select="#list" hx-swap="outerHTML">'
    + '<input id="q" name="q"></form>'
    + '<div id="area"><section id="list"><input id="note" value=""><details id="more"><summary>More</summary>x</details><p id="rows">initial</p></section></div>'
    + '<a id="reset" href="/?reset=1" hx-get="/?reset=1" hx-target="#area" hx-select="#area" hx-swap="outerHTML" data-no-prefetch>Reset</a>'
    + '<button id="like" type="button" data-optimistic aria-pressed="false" data-wire-surface="s" data-wire-action="like">'
    + 'Like <span data-optimistic-count hidden>0</span></button>'
    + '</main>';

  /** @type {string[]} */
  const seen = [];
  let refuse = false;
  await page.route('**/*', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const prefetch = request.headers()['x-flute-prefetch'] === 'true';
    seen.push(request.method() + ' ' + url.pathname + url.search + (prefetch ? ' prefetch' : ''));
    const partial = (/** @type {string} */ inner) => ({ status: 200, contentType: 'text/html', body: '<main id="main">' + inner + '</main>' });
    if (url.pathname === '/news') return route.fulfill(partial('<h1 id="news-page">News</h1>'));
    if (url.pathname === '/act') return route.fulfill({ status: 200, body: '' });
    if (url.pathname === '/' && url.searchParams.has('q')) {
      if (url.searchParams.get('q') === 'a') await new Promise((r) => setTimeout(r, 400));
      return route.fulfill(partial('<section id="list"><input id="note" value=""><details id="more"><summary>More</summary>x</details><p id="rows">rows for ' + url.searchParams.get('q') + '</p></section>'));
    }
    if (url.pathname === '/near') return route.fulfill({ status: 200, contentType: 'text/html', body: '<p id="near-done">loaded</p>' });
    if (url.pathname === '/' && url.searchParams.has('poll')) {
      return route.fulfill(partial('<div id="area"><section id="list"><p id="rows">polled</p></section></div>'));
    }
    if (url.pathname === '/' && url.searchParams.has('reset')) {
      return route.fulfill(partial('<div id="area"><section id="list"><input id="note" value=""><p id="rows">reset</p></section></div>'));
    }
    if (url.pathname === '/wire') {
      return route.fulfill({ status: 200, headers: refuse ? { 'HX-Trigger': JSON.stringify({ 'flute:toast': { type: 'error', message: 'no' } }) } : {}, body: '' });
    }
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head>' + head + '</head><body hx-ext="morph">' + page1 + '</body></html>' });
  });

  await page.goto('http://flute.test/');
  seen.length = 0;
  await page.hover('#news');
  await page.waitForTimeout(300);
  assert.deepEqual(seen, ['GET /news prefetch'], 'a resting pointer reads the page ahead, marked as a prefetch');
  seen.length = 0;
  await page.click('#news');
  await page.waitForSelector('#news-page');
  assert.equal(new URL(page.url()).pathname, '/news', 'the address follows the kept page');
  assert.equal(await page.locator('#shell').count(), 1, 'the header stays');
  await page.waitForTimeout(200);
  assert.deepEqual(seen, [], 'the click sends nothing: no second render, before or after the swap');

  await page.goto('http://flute.test/');
  seen.length = 0;
  await page.hover('#skip');
  await page.waitForTimeout(300);
  assert.deepEqual(seen, [], 'data-no-prefetch is never read ahead');
  await page.hover('#news');
  await page.waitForTimeout(300);
  await page.click('#act');
  await page.waitForTimeout(200);
  seen.length = 0;
  await page.click('#news');
  await page.waitForSelector('#news-page');
  await page.waitForTimeout(200);
  // The press reads it again (pointerdown), the click takes that fresh copy.
  assert.deepEqual(seen, ['GET /news prefetch'], 'after a POST the kept page is dropped and asked again');

  await page.goto('http://flute.test/');
  await page.fill('#note', 'typed');
  await page.click('#more summary');
  const note = await page.$('#note');
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.__drawn = [];
    new MutationObserver(() => { const rows = document.getElementById('rows'); if (rows) w.__drawn.push(rows.textContent); })
      .observe(document.getElementById('main') || document.body, { childList: true, subtree: true, characterData: true });
  });
  await page.fill('#q', 'a');
  await page.waitForTimeout(80);
  await page.fill('#q', 'ab');
  await page.waitForFunction(() => /** @type {HTMLElement} */ (document.getElementById('rows')).textContent === 'rows for ab');
  await page.waitForTimeout(500);
  assert.equal(await page.textContent('#rows'), 'rows for ab');
  assert.ok(!(await page.evaluate(() => /** @type {any} */ (window).__drawn)).includes('rows for a'), 'the stale answer is never drawn');
  assert.ok(await page.evaluate((el) => el === document.getElementById('note'), note), 'the list is morphed: its nodes stay');
  assert.equal(await page.inputValue('#note'), 'typed', 'a field changed by the visitor keeps its value');
  assert.ok(await page.evaluate(() => /** @type {HTMLDetailsElement} */ (document.getElementById('more')).open), 'what the visitor opened stays open');
  assert.equal(await page.getAttribute('#more', 'data-morph-ignore'), null, 'the hold is let go after the swap');

// The blur of a search field fires `change` just before the click: a reset that redraws the list must drop that search.
  await page.goto('http://flute.test/');
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.__drawn = [];
    new MutationObserver(() => { const rows = document.getElementById('rows'); if (rows) w.__drawn.push(rows.textContent); })
      .observe(document.body, { childList: true, subtree: true, characterData: true });
  });
  await page.fill('#q', 'a');
  await page.waitForTimeout(80);
  await page.click('#reset');
  await page.waitForTimeout(700);
  assert.equal(await page.textContent('#rows'), 'reset');
  assert.ok(!(await page.evaluate(() => /** @type {any} */ (window).__drawn)).includes('rows for a'), 'the older search never draws over the reset');

  await page.goto('http://flute.test/');
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.__drawn = [];
    new MutationObserver(() => { const rows = document.getElementById('rows'); if (rows) w.__drawn.push(rows.textContent); })
      .observe(document.body, { childList: true, subtree: true, characterData: true });
  });
  await page.fill('#q', 'a');
  await page.waitForTimeout(60);
  await page.evaluate(() => {
    const poll = document.createElement('span');
    poll.setAttribute('hx-get', '/?poll=1');
    poll.setAttribute('hx-trigger', 'every 80ms');
    poll.setAttribute('hx-target', '#area');
    poll.setAttribute('hx-select', '#area');
    poll.setAttribute('hx-swap', 'outerHTML');
    poll.id = 'poller';
    document.getElementById('main')?.appendChild(poll);
    /** @type {any} */ (window).htmx.process(poll);
  });
  await page.waitForTimeout(700);
  await page.evaluate(() => document.getElementById('poller')?.remove());
  assert.ok((await page.evaluate(() => /** @type {any} */ (window).__drawn)).includes('rows for a'), 'the search the visitor typed still lands under a poll');

  await page.goto('http://flute.test/');
  await page.evaluate(() => {
    const far = document.createElement('div');
    far.style.marginTop = '4000px';
    far.innerHTML = '<div id="near" data-near hx-get="/near" hx-trigger="near once" hx-swap="outerHTML">…</div>';
    document.getElementById('main')?.appendChild(far);
    /** @type {any} */ (window).htmx.process(far);
    document.dispatchEvent(new CustomEvent('htmx:load', { detail: { elt: far } }));
  });
  seen.length = 0;
  await page.waitForTimeout(300);
  assert.ok(!seen.some((r) => r.includes('/near')), 'nothing is asked while the part is far away');
  await page.evaluate(() => window.scrollTo(0, 3000));
  await page.waitForSelector('#near-done');

  // A box that selects itself must not empty the answer of a link inside it that names another target.
  await page.goto('http://flute.test/');
  await page.evaluate(() => {
    const box = document.createElement('div');
    box.setAttribute('hx-boost', 'true');
    box.setAttribute('hx-target', '#box');
    box.setAttribute('hx-select', '#box');
    box.id = 'box';
    box.innerHTML = '<a id="out" href="/news" hx-target="#main" hx-swap="outerHTML" data-no-prefetch>Out</a>';
    document.getElementById('main')?.appendChild(box);
    /** @type {any} */ (window).htmx.process(box);
  });
  await page.click('#out');
  await page.waitForSelector('#news-page', { timeout: 3000 });

  await page.goto('http://flute.test/');
  await page.click('#like');
  assert.equal(await page.getAttribute('#like', 'aria-pressed'), 'true', 'pressed at once');
  assert.equal(await page.textContent('#like [data-optimistic-count]'), '1');
  await page.waitForTimeout(200);
  assert.equal(await page.getAttribute('#like', 'aria-pressed'), 'true', 'kept when the server agrees');
  refuse = true;
  await page.click('#like');
  assert.equal(await page.getAttribute('#like', 'aria-pressed'), 'false', 'unpressed at once');
  await page.waitForTimeout(200);
  assert.equal(await page.getAttribute('#like', 'aria-pressed'), 'true', 'a refusal puts the old state back');
  assert.equal(await page.textContent('#like [data-optimistic-count]'), '1');

  await browser.close();
  console.log('htmx feel: prefetch reused on click, morph keeps the list, stale search and a search older than a reset dropped, optimistic toggle rolls back');
})().catch((error) => { console.error(error); process.exit(1); });
