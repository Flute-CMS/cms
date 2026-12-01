// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

// Two surfaces on one page each own a fragment called `list`: a reload answered
// by one of them must never repaint the other's.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`<meta name="csrf-token" content="t">
    <div id="a" data-wire-surface="rewards" data-wire-fragment="list">rewards</div>
    <div id="b" data-wire-surface="quests" data-wire-fragment="list">quests
      <button type="button" id="go" data-wire-action="claim">Claim</button>
      <span id="htmx-origin"></span>
    </div>
    <div id="c" data-wire-surface="solo" data-wire-fragment="only">solo</div>`);
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.gets = [];
    w.trigger = { 'flute:component.reload': { id: 'list' } };
    w.fetch = (/** @type {string} */ url, /** @type {any} */ init) => {
      if (init && init.method === 'POST') {
        return Promise.resolve(new Response('', { status: 200, headers: { 'HX-Trigger': JSON.stringify(w.trigger) } }));
      }
      w.gets.push(String(url));
      return Promise.resolve(new Response('fresh ' + new URL(String(url), 'http://x').searchParams.get('_surface'), { status: 200 }));
    };
  });
  for (const path of require('./flute-ui-scripts.cjs')) await page.addScriptTag({ path });

  const state = () => page.evaluate(() => ({
    a: /** @type {HTMLElement} */ (document.getElementById('a')).textContent,
    b: /** @type {HTMLElement} */ (document.getElementById('b')).textContent,
    c: /** @type {HTMLElement} */ (document.getElementById('c')).textContent,
    gets: /** @type {any} */ (window).gets.splice(0),
  }));

  await page.click('#go');
  await page.waitForTimeout(200);
  let now = await state();
  assert.equal(now.gets.length, 1);
  assert.match(now.gets[0], /_surface=quests&_fragment=list/, 'the fragment is asked from the surface that answered');
  assert.equal(now.b, 'fresh quests');
  assert.equal(now.a, 'rewards', 'the same-named fragment of another surface is left alone');

  // The htmx transport fires the event on the element that made the request.
  await page.evaluate(() => {
    const b = /** @type {HTMLElement} */ (document.getElementById('b'));
    b.innerHTML = '<span id="htmx-origin"></span>';
    /** @type {HTMLElement} */ (document.getElementById('htmx-origin')).dispatchEvent(
      new CustomEvent('flute:component.reload', { detail: { id: 'list' }, bubbles: true }),
    );
  });
  await page.waitForTimeout(200);
  now = await state();
  assert.match(now.gets[0], /_surface=quests&/, 'the surface around the event origin owns the fragment');
  assert.equal(now.a, 'rewards');

  await page.evaluate(() => {
    document.body.dispatchEvent(new CustomEvent('flute:component.reload', { detail: { id: 'only', surface: 'quests' }, bubbles: true }));
  });
  await page.waitForTimeout(200);
  now = await state();
  assert.equal(now.c, 'fresh solo', 'a fragment of another surface is reachable by an id nobody else uses');

  // Two reloads of one fragment in flight: the older answer landing last must not repaint over the newer one.
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    let n = 0;
    w.fetch = () => {
      const body = ++n === 1 ? 'older' : 'newer';
      return new Promise((done) => setTimeout(() => done(new Response(body, { status: 200 })), body === 'older' ? 150 : 0));
    };
    const fire = () => document.body.dispatchEvent(new CustomEvent('flute:component.reload', { detail: { id: 'only' }, bubbles: true }));
    fire();
    fire();
  });
  await page.waitForTimeout(300);
  now = await state();
  assert.equal(now.c, 'newer', 'a stale reload answer is dropped');

  await browser.close();
  console.log('wire fragments: a reload stays within the surface that answered');
})().catch((error) => { console.error(error); process.exit(1); });
