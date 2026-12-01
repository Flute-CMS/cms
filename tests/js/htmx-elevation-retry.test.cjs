// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// An htmx request refused with X-Elevation-Required asks for the password, then goes again and is swapped; a refused one
// never counts as a success (no modal close, no reload), and a cancelled prompt sends nothing more.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = '<meta name="csrf-token" content="t">'
    + script('app/Core/Modules/Admin/UI/Resources/assets/admin-elevation.js')
    + script('public/assets/js/htmx/core.js')
    + script('app/Themes/standard/assets/scripts/runtime/htmx-errors.js')
    + script('app/Core/Template/Resources/js/flute-actions.js')
    + '<script>window.shut = []; window.closeModal = function (id) { window.shut.push(id); };'
    + 'document.addEventListener("did", function () { window.did = (window.did || 0) + 1; });</script>';
  const body = '<div hidden data-flute-elevation-i18n data-endpoint="/reauth" data-title="Confirm" data-submit="Go" data-cancel="Cancel"></div>'
    + '<form id="form" hx-post="/api/profile/1/add-balance" hx-target="#out" data-success-close="m">'
    + '<input name="amount" value="5"><input name="nonce" value="abc"><button id="send" type="submit">Send</button></form>'
    + '<div id="out"></div>'
    + '<button id="act" hx-post="/api/profile/1/clear-sessions" hx-trigger="confirmed" hx-swap="none" data-success-event="did" data-success-close="m">Act</button>';

  /** @type {{ elevated: boolean, posts: Record<string, string[]>, pages: number, reauth: string[] }} */
  const server = { elevated: false, posts: {}, pages: 0, reauth: [] };
  await page.route('**/*', (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    if (path === '/reauth') {
      server.reauth.push(request.postData() || '');
      server.elevated = true;
      return route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}' });
    }
    if (request.method() === 'POST') {
      (server.posts[path] = server.posts[path] || []).push(request.postData() || '');
      if (!server.elevated) {
        return route.fulfill({
          status: 403,
          contentType: 'application/json',
          headers: { 'X-Elevation-Required': 'password' },
          body: '{"error":"Confirm","key":"elevation_required"}',
        });
      }
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<b id="done">Done</b>' });
    }
    server.pages++;
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head>' + head + '</head><body>' + body + '</body></html>' });
  });

  await page.goto('http://flute.test/profile');
  const form = '/api/profile/1/add-balance';
  const button = '/api/profile/1/clear-sessions';

  await page.click('#send');
  await page.waitForSelector('dialog.flute-confirm[open]');
  await page.waitForTimeout(100);
  assert.equal(server.posts[form].length, 1, 'the refused request went once');
  assert.deepEqual(await page.evaluate(() => /** @type {any} */ (window).shut), [], 'a refusal does not close the modal');
  assert.equal(await page.locator('#done').count(), 0, 'nothing swapped on the refusal');

  await page.fill('dialog.flute-confirm input', 'secret');
  await page.click('dialog.flute-confirm button[type="submit"]');
  await page.waitForSelector('#out #done');
  assert.match(server.reauth[0], /password=secret/);
  assert.equal(server.posts[form].length, 2, 'confirmed, the request goes once more');
  const replay = new URLSearchParams(server.posts[form][1]);
  assert.deepEqual(replay.getAll('amount'), ['5'], 'the replay carries each field once');
  assert.deepEqual(replay.getAll('nonce'), ['abc']);
  assert.deepEqual(await page.evaluate(() => /** @type {any} */ (window).shut), ['m'], 'the replay succeeds as the request would have');
  assert.equal(await page.locator('dialog.flute-confirm').count(), 0, 'the prompt is gone');

  server.elevated = false;
  await page.evaluate(() => /** @type {any} */ (window).htmx.trigger('#act', 'confirmed'));
  await page.waitForSelector('dialog.flute-confirm[open]');
  await page.click('dialog.flute-confirm .flute-confirm__btn--cancel');
  await page.waitForTimeout(200);
  assert.equal(server.posts[button].length, 1, 'cancelled, nothing is sent again');
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).did || 0), 0, 'a cancelled request is no success');

  await page.evaluate(() => /** @type {any} */ (window).htmx.trigger('#act', 'confirmed'));
  await page.waitForSelector('dialog.flute-confirm[open]');
  await page.fill('dialog.flute-confirm input', 'secret');
  await page.click('dialog.flute-confirm button[type="submit"]');
  await page.waitForFunction(() => /** @type {any} */ (window).did === 1);
  assert.equal(server.posts[button].length, 3, 'a swap-none button is sent again once after the confirmation');
  assert.equal(server.pages, 1, 'no reload on any refusal');

  // A programmatic call keeps its own swap, select and headers on the replay, not the element's defaults.
  server.elevated = false;
  await page.evaluate(() => /** @type {any} */ (window).htmx.ajax('POST', '/api/profile/1/ban', {
    source: document.getElementById('form'),
    target: '#out',
    swap: 'none',
    headers: { 'X-Probe': 'kept' },
    values: { reason: 'x' },
  }));
  await page.waitForSelector('dialog.flute-confirm[open]');
  await page.evaluate(() => { document.getElementById('out').textContent = 'before'; });
  await page.fill('dialog.flute-confirm input', 'secret');
  const replayed = page.waitForRequest((r) => r.method() === 'POST' && r.url().endsWith('/api/profile/1/ban') && server.elevated);
  await page.click('dialog.flute-confirm button[type="submit"]');
  const ban = await replayed;
  await page.waitForTimeout(200);
  assert.equal(ban.headers()['x-probe'], 'kept', 'the replay keeps the headers of the call');
  assert.equal(await page.locator('#out').textContent(), 'before', 'swap none stays none on the replay');

  // A target replaced while the prompt was open: the stale action is not sent again.
  server.elevated = false;
  const sent = (server.posts['/api/profile/1/ban'] || []).length;
  await page.evaluate(() => /** @type {any} */ (window).htmx.ajax('POST', '/api/profile/1/ban', {
    source: document.body,
    target: '#out',
    values: { reason: 'y' },
  }));
  await page.waitForSelector('dialog.flute-confirm[open]');
  await page.evaluate(() => {
    const fresh = document.createElement('div');
    fresh.id = 'out';
    document.getElementById('out').replaceWith(fresh);
  });
  await page.fill('dialog.flute-confirm input', 'secret');
  await page.click('dialog.flute-confirm button[type="submit"]');
  await page.waitForTimeout(300);
  assert.equal(server.posts['/api/profile/1/ban'].length, sent + 1, 'a detached target gets no replay');
  assert.equal(await page.locator('#out #done').count(), 0);

  await browser.close();
  console.log('htmx elevation: a refused request asks, is sent again once confirmed, and stays refused when cancelled');
})().catch((error) => { console.error(error); process.exit(1); });
