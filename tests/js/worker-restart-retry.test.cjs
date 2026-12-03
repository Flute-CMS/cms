// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const { chromium } = require('./playwright.cjs');

// A 503 marked X-Flute-Restarting (a server worker that missed a saved setting, answered before any application code)
// goes again while it comes back, up to a cap, for htmx of any verb, fetch and an XMLHttpRequest caller; at the cap it
// stands as one error with nothing swapped. An unmarked 503 is not retried, a retried request can still ask to confirm
// the login, and an element replaced while the retry waits does not lose the action.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = '<meta name="csrf-token" content="t">'
    + script('app/Core/Modules/Admin/UI/Resources/assets/admin-elevation.js')
    + script('public/assets/js/htmx/core.js')
    + script('app/Themes/standard/assets/scripts/runtime/htmx-errors.js')
    + script('app/Core/Modules/Admin/UI/Resources/assets/shell-request-error.js')
    + '<script>window.errors = 0; document.addEventListener("htmx:responseError", function () { window.errors++; });'
    + 'window.reported = 0; window.app = { reportSendError: function () { window.reported++; } };</script>';
  const body = '<div hidden data-flute-elevation-i18n data-endpoint="/reauth" data-title="Confirm" data-submit="Go" data-cancel="Cancel"></div>'
    + '<nav hx-boost="true" hx-target="#main" hx-swap="outerHTML"><a id="nav" href="/next">Next</a></nav>'
    + '<form id="form" hx-post="/save" hx-target="#out"><input name="title" value="hello"><button id="send" type="submit">Save</button></form>'
    + '<form id="react" hx-post="/act" hx-target="#out"><input name="emoji" value="1"><button id="toggle" type="submit">Like</button></form>'
    + '<div id="out">before</div><main id="main"><h1 id="here">Here</h1></main>'
    + '<template id="shell-request-error" data-network="No connection." data-server="Error :status." data-timeout="Too slow." data-action="Action failed.">'
    + '<div role="alert"><span data-cause></span><button type="button" data-retry>Retry</button></div></template>';

  /** @type {Array<'restart' | 'plain503' | 'elevate' | 'ok'>} */
  let plan = [];
  // An action that ran and redirects: the marker can only come back on the GET it leads to. Chromium does not
  // follow a redirect a route fulfils, so this pair is served for real, on the page's origin.
  const server = http.createServer((req, res) => {
    const path = new URL(req.url || '/', 'http://x').pathname;
    let data = '';
    req.on('data', (chunk) => { data += chunk; });
    req.on('end', () => {
      seen.push({ path, method: req.method || '', at: Date.now(), data, retry: String(req.headers['x-flute-restart-retry'] || '') });
      if (path === '/act') {
        res.writeHead(303, { Location: '/after' });
        return void res.end();
      }
      const next = plan.shift() || 'ok';
      if (next === 'restart') {
        res.writeHead(503, { 'Retry-After': '1', 'X-Flute-Restarting': '1', 'Content-Type': 'text/plain' });
        return void res.end('restarting');
      }
      if (next === 'elevate') {
        res.writeHead(403, { 'X-Elevation-Required': 'password', 'Content-Type': 'application/json' });
        return void res.end('{"error":"Confirm"}');
      }
      res.writeHead(200, { 'Content-Type': 'text/html' });
      res.end('<b id="done">Saved</b>');
    });
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(null)));
  const origin = 'http://127.0.0.1:' + /** @type {import('node:net').AddressInfo} */ (server.address()).port;
  /** @type {Array<{ path: string, method: string, at: number, data: string, retry: string }>} */
  let seen = [];
  await page.route('**/*', (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    if (path === '/' || path === '/page') {
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head>' + head + '</head><body>' + body + '</body></html>' });
    }
    if (path === '/reauth') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}' });
    }
    if (path === '/act') {
      return route.continue();
    }
    seen.push({ path, method: request.method(), at: Date.now(), data: request.postData() || '', retry: request.headers()['x-flute-restart-retry'] || '' });
    const next = plan.shift() || 'ok';
    if (next === 'restart') {
      return route.fulfill({ status: 503, contentType: 'text/plain', headers: { 'Retry-After': '1', 'X-Flute-Restarting': '1' }, body: 'The site is restarting to apply changes. Repeat the action in a second.' });
    }
    if (next === 'plain503') {
      return route.fulfill({ status: 503, headers: { 'Retry-After': '1' }, body: 'down' });
    }
    if (next === 'elevate') {
      return route.fulfill({ status: 403, contentType: 'application/json', headers: { 'X-Elevation-Required': 'password' }, body: '{"error":"Confirm"}' });
    }
    if (path === '/next') {
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head><title>Next</title></head><body><main id="main"><h1 id="there">There</h1></main></body></html>' });
    }
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<b id="done">Saved</b>' });
  });

  const fresh = async (/** @type {typeof plan} */ next) => {
    await page.goto(origin + '/page');
    plan = next;
    seen = [];
  };
  const gap = () => seen[1].at - seen[0].at;
  const state = () => page.evaluate(() => {
    const w = /** @type {any} */ (window);
    return { errors: w.errors, reported: w.reported, alerts: document.querySelectorAll('[role=alert]').length, toasts: (w.__fluteToasts || []).length };
  });

  const TRIES = 40;
  const quiet = { errors: 0, reported: 0, alerts: 0, toasts: 0 };

  // htmx POST: sent again after a short wait, the form data goes again, nothing shown meanwhile.
  await fresh(['restart', 'ok']);
  await page.click('#send');
  await page.waitForTimeout(100);
  assert.deepEqual(await state(), quiet, 'htmx: no error shown while the retry waits');
  await page.click('#send');
  await page.waitForSelector('#done', { timeout: 4000 });
  await page.waitForTimeout(300);
  assert.equal(seen.length, 2, 'htmx: one retry, a press while it waits sends nothing more');
  assert.ok(gap() >= 200, 'htmx: the retry waits, waited ' + gap());
  assert.match(seen[1].data, /title=hello/, 'htmx: the form data goes again');
  assert.equal(seen[1].method, 'POST');
  assert.deepEqual(await state(), quiet, 'htmx: the retried request is no error');

  // htmx: several stale workers in a row, then a fresh one.
  await fresh(['restart', 'restart', 'restart', 'restart', 'restart', 'ok']);
  await page.click('#send');
  await page.waitForSelector('#done', { timeout: 8000 });
  assert.equal(seen.length, 6, 'htmx: repeated while refused');
  assert.deepEqual(seen.map((s) => s.retry), ['', '1', '2', '3', '4', '5']);
  assert.deepEqual(await state(), quiet, 'htmx: refusals then success show nothing');

  // htmx boosted link: the retry lands in #main.
  await fresh(['restart', 'restart', 'ok']);
  await page.click('#nav');
  await page.waitForSelector('#there', { timeout: 4000 });
  assert.equal(seen.length, 3, 'boost: repeated');
  assert.equal(new URL(page.url()).pathname, '/next', 'boost: the retried navigation is pushed to history');

  // htmx: the form was replaced while the retry waited — the action still goes, into the new #out.
  await fresh(['restart', 'ok']);
  await page.click('#send');
  await page.waitForTimeout(100);
  await page.evaluate(() => {
    const form = /** @type {HTMLElement} */ (document.getElementById('form'));
    form.outerHTML = form.outerHTML;
    const out = /** @type {HTMLElement} */ (document.getElementById('out'));
    out.outerHTML = '<div id="out">replaced</div>';
  });
  await page.waitForSelector('#out #done', { timeout: 4000 });
  assert.equal(seen.length, 2, 'replaced: the action is sent');
  assert.match(seen[1].data, /title=hello/);

  // htmx: the target is gone for good — the action is still sent, nothing swapped, no error.
  await fresh(['restart', 'ok']);
  await page.click('#send');
  await page.waitForTimeout(100);
  await page.evaluate(() => /** @type {HTMLElement} */ (document.getElementById('out')).remove());
  await page.waitForTimeout(800);
  assert.equal(seen.length, 2, 'gone: the action is sent');
  assert.equal(await page.locator('#done').count(), 0, 'gone: nothing swapped');
  assert.deepEqual(await state(), quiet, 'gone: no error');

  // htmx: refused every time — one error after the cap, nothing swapped, no further request.
  await fresh(Array(TRIES + 1).fill('restart').concat(['ok']));
  await page.click('#send');
  await page.waitForFunction(() => /** @type {any} */ (window).errors === 1, null, { timeout: 15000 });
  await page.waitForTimeout(800);
  assert.equal(seen.length, TRIES + 1, 'htmx: stops at the cap');
  assert.equal(await page.locator('#out').innerText(), 'before', 'htmx: nothing swapped from a refusal');
  assert.deepEqual(await state(), { errors: 1, reported: 1, alerts: 0, toasts: 1 }, 'htmx: one error, site and admin');

  // htmx: an unmarked 503 is not retried.
  await fresh(['plain503', 'ok']);
  await page.click('#send');
  await page.waitForTimeout(800);
  assert.equal(seen.length, 1, 'htmx: an unmarked 503 goes once');

  // htmx: worker retry, then the login confirmation, then the replay.
  await fresh(['restart', 'elevate', 'ok']);
  await page.click('#send');
  await page.waitForSelector('dialog.flute-confirm[open]', { timeout: 4000 });
  await page.fill('dialog.flute-confirm input', 'secret');
  await page.click('dialog.flute-confirm button[type=submit]');
  await page.waitForSelector('#done', { timeout: 4000 });
  assert.equal(seen.length, 3, 'htmx: restart, refusal, replay');
  assert.match(seen[2].data, /title=hello/);

  // fetch: repeated while refused, the body goes again, a Request body too.
  /** @param {string} kind */
  const call = (kind) => page.evaluate(async (k) => {
    const init = { method: 'POST', body: 'a=1', headers: { 'Content-Type': 'application/x-www-form-urlencoded' } };
    const r = k === 'request' ? await fetch(new Request('/admin/ui/action', init)) : await fetch('/admin/ui/action', init);
    return { status: r.status, text: await r.text() };
  }, kind);

  await fresh(['restart', 'restart', 'restart', 'ok']);
  let res = await call('plain');
  assert.equal(res.status, 200, 'fetch: the answer after the refusals comes back');
  assert.match(res.text, /Saved/);
  assert.equal(seen.length, 4, 'fetch: repeated while refused');
  assert.ok(gap() >= 200, 'fetch: the retry waits, waited ' + gap());
  assert.deepEqual(seen.map((s) => s.data), ['a=1', 'a=1', 'a=1', 'a=1'], 'fetch: the body goes again');

  await fresh(['restart', 'restart', 'ok']);
  res = await call('request');
  assert.equal(res.status, 200);
  assert.equal(seen[2].data, 'a=1', 'fetch: a Request body goes again');

  // fetch: refused every time — the caller gets the refusal after the cap.
  await fresh(Array(TRIES + 1).fill('restart').concat(['ok']));
  res = await call('plain');
  assert.equal(res.status, 503, 'fetch: the refusal stands after the cap');
  assert.match(res.text, /restarting/);
  assert.equal(seen.length, TRIES + 1, 'fetch: no request past the cap');

  // fetch: an unmarked 503 is not retried.
  await fresh(['plain503', 'ok']);
  res = await call('plain');
  await page.waitForTimeout(800);
  assert.equal(res.status, 503);
  assert.equal(seen.length, 1, 'fetch: an unmarked 503 goes once');

  // fetch: worker retry, then the login confirmation, then the replay.
  await fresh(['restart', 'elevate', 'ok']);
  const pending = call('plain');
  await page.waitForSelector('dialog.flute-confirm[open]', { timeout: 4000 });
  await page.fill('dialog.flute-confirm input', 'secret');
  await page.click('dialog.flute-confirm button[type=submit]');
  res = await pending;
  assert.equal(res.status, 200, 'fetch: restart, refusal, replay');
  assert.equal(seen.length, 3);

  // POST ran → 303 → the GET answers the restart marker: the GET goes again, the POST never twice.
  await fresh(['restart', 'ok']);
  res = await page.evaluate(async () => {
    const r = await fetch('/act', { method: 'POST', body: 'emoji=1', headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
    return { status: r.status, text: await r.text() };
  });
  assert.equal(res.status, 200, 'fetch redirect: the follow-up GET is retried');
  assert.deepEqual(seen.map((s) => s.method + ' ' + s.path), ['POST /act', 'GET /after', 'GET /after'], 'fetch redirect: the POST is not sent twice');

  await fresh(['restart', 'ok']);
  await page.click('#toggle');
  await page.waitForSelector('#out #done', { timeout: 4000 });
  await page.waitForTimeout(300);
  assert.deepEqual(seen.map((s) => s.method + ' ' + s.path), ['POST /act', 'GET /after', 'GET /after'], 'htmx redirect: the POST is not sent twice');

  // The login confirmation asked by the follow-up GET replays that GET, not the action.
  await fresh(['elevate', 'ok']);
  const asking = page.evaluate(async () => (await fetch('/act', { method: 'POST', body: 'emoji=1' })).status);
  await page.waitForSelector('dialog.flute-confirm[open]', { timeout: 4000 });
  await page.fill('dialog.flute-confirm input', 'secret');
  await page.click('dialog.flute-confirm button[type=submit]');
  assert.equal(await asking, 200);
  assert.deepEqual(seen.map((s) => s.method + ' ' + s.path), ['POST /act', 'GET /after', 'GET /after'], 'elevation redirect: the POST is not replayed');

  // XMLHttpRequest (uploads, confirmed actions): through FluteElevation.restartRetry.
  /** @param {number} limit */
  const upload = (limit) => page.evaluate((cap) => new Promise((resolve) => {
    let tries = 0;
    const send = () => {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', '/upload');
      xhr.onload = () => {
        if (tries < cap && /** @type {any} */ (window).FluteElevation.restartRetry(xhr, tries++, 'POST', '/upload', send)) return;
        resolve({ status: xhr.status, tries: tries });
      };
      xhr.send('file');
    };
    send();
  }), limit);

  await fresh(['restart', 'restart', 'ok']);
  let sent = await upload(99);
  assert.deepEqual(sent, { status: 200, tries: 3 }, 'xhr: repeated while refused');
  assert.deepEqual(seen.map((s) => s.data), ['file', 'file', 'file']);

  await fresh(Array(TRIES + 1).fill('restart').concat(['ok']));
  sent = await upload(99);
  assert.equal(sent.status, 503, 'xhr: the refusal stands after the cap');
  assert.equal(seen.length, TRIES + 1);

  await browser.close();
  server.close();
  console.log('worker restart: htmx, fetch and xhr repeat while refused, one error at the cap, an unmarked 503 goes once');
})().catch((e) => { console.error(e); process.exit(1); });
