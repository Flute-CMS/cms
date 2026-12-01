// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const { chromium } = require('./playwright.cjs');

// The real XMLHttpRequest callers — module/theme archive upload, media library upload, the admin's and the theme's
// confirmed wire action — send the same body again while a restarting worker refuses it, give one error at the cap,
// and never send an action again whose redirect target was refused (the page goes to that target instead).
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const elevation = script('app/Core/Modules/Admin/UI/Resources/assets/admin-elevation.js');
  const htmx = script('public/assets/js/htmx/core.js');
  const errors = '<script>window.errors = 0; document.addEventListener("htmx:responseError", function () { window.errors++; });</script>';
  const yoyo = '<script>window.Yoyo = { url: "/yoyo", processEmitEvents: function () {}, processBrowserEvents: function () {} };'
    + 'window.YoyoEngine = { trigger: function () {} }; window.Flute = { csrf: function () { return "t"; } };'
    + 'window.FluteTheme = { csrfToken: function () { return "t"; } };'
    + 'window.__fluteUiState = { showElement: function () {}, hideElement: function () {}, bindClick: function () {} };</script>';

  /** @type {Record<string, string>} */
  const pages = {
    '/archive': '<div id="flute-admin-overlay" class="is-open"><form data-flute-archive-upload data-state="idle" data-endpoint="/archive-upload" data-max-bytes="99999999" data-i18n="{}">'
      + '<input type="file" data-archive-input><button type="submit" data-archive-submit>Install</button><p data-archive-error></p><b data-archive-done-title></b></form></div>'
      + script('app/Core/Modules/Admin/UI/Resources/assets/admin-archive-upload.js'),
    '/archive-redirect': '<div id="flute-admin-overlay" class="is-open"><form data-flute-archive-upload data-state="idle" data-endpoint="/act" data-max-bytes="99999999" data-i18n="{}">'
      + '<input type="file" data-archive-input><button type="submit" data-archive-submit>Install</button></form></div>'
      + script('app/Core/Modules/Admin/UI/Resources/assets/admin-archive-upload.js'),
    '/media': '<script id="flute-media-config" type="application/json">{"urls":{"upload":"/media-upload"},"text":{}}</script>'
      + script('app/Core/UI/Resources/assets/media-library/media-library-core.js'),
    '/admin-confirm': yoyo + '<div id="screen-container" yoyo:name="screen">before</div>'
      + script('app/Core/Modules/Admin/Resources/assets/js/confirm.js'),
    '/theme-confirm': yoyo + '<div id="box" yoyo:name="box">before</div>'
      + script('app/Themes/standard/assets/scripts/runtime/ui-state-confirm.js'),
  };

  /** @type {Array<'restart' | 'ok'>} */
  let plan = [];
  /** @type {Array<{ path: string, method: string, data: string }>} */
  let seen = [];
  const answers = {
    '/archive-upload': '{"success":true,"message":"Installed","kind":"module","status":"active"}',
    '/media-upload': '{"success":true,"item":{"name":"a.png"}}',
    '/yoyo': '<div id="screen-container">Done</div>',
  };

  // Chromium does not follow a redirect a route fulfils: the redirecting action is served for real.
  const server = http.createServer((req, res) => {
    const path = new URL(req.url || '/', 'http://x').pathname;
    seen.push({ path, method: req.method || '', data: '' });
    if (path === '/act') {
      res.writeHead(303, { Location: '/after' });
      return void res.end();
    }
    if ((plan.shift() || 'ok') === 'restart') {
      res.writeHead(503, { 'Retry-After': '1', 'X-Flute-Restarting': '1' });
      return void res.end('restarting');
    }
    res.writeHead(200, { 'Content-Type': 'text/html' });
    res.end('<h1 id="after">After</h1>');
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(null)));
  const origin = 'http://127.0.0.1:' + /** @type {import('node:net').AddressInfo} */ (server.address()).port;

  await page.route('**/*', (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    if (pages[path]) {
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head><meta name="csrf-token" content="t">' + elevation + htmx + errors + '</head><body>' + pages[path] + '</body></html>' });
    }
    if (path === '/act' || path === '/after') {
      return route.continue();
    }
    const body = request.postDataBuffer();
    seen.push({ path, method: request.method(), data: body ? body.toString('latin1') : '' });
    if ((plan.shift() || 'ok') === 'restart') {
      return route.fulfill({ status: 503, contentType: 'text/plain', headers: { 'Retry-After': '1', 'X-Flute-Restarting': '1' }, body: 'restarting' });
    }
    const json = path !== '/yoyo';
    return route.fulfill({ status: 200, contentType: json ? 'application/json' : 'text/html', body: answers[/** @type {keyof typeof answers} */ (path)] || '{}' });
  });

  const TRIES = 40;
  const open = async (/** @type {string} */ path, /** @type {typeof plan} */ next) => {
    await page.goto(origin + path);
    plan = next;
    seen = [];
  };
  const archive = { name: 'module.zip', mimeType: 'application/zip', buffer: Buffer.from('PK-archive-bytes') };
  const pick = async () => {
    await page.setInputFiles('[data-archive-input]', archive);
    await page.click('[data-archive-submit]');
  };
  const state = () => page.getAttribute('[data-flute-archive-upload]', 'data-state');

  // Archive upload: two refusals, then installed; the archive goes three times.
  await open('/archive', ['restart', 'restart', 'ok']);
  await pick();
  await page.waitForFunction(() => document.querySelector('[data-flute-archive-upload]')?.getAttribute('data-state') === 'done', null, { timeout: 5000 });
  assert.equal(seen.length, 3, 'archive: repeated while refused');
  assert.ok(seen.every((s) => s.data.includes('PK-archive-bytes')), 'archive: the file goes again');

  // Archive upload: refused every time — one error state after the cap.
  await open('/archive', Array(TRIES + 1).fill('restart'));
  await pick();
  await page.waitForFunction(() => document.querySelector('[data-flute-archive-upload]')?.getAttribute('data-state') === 'error', null, { timeout: 15000 });
  await page.waitForTimeout(400);
  assert.equal(seen.length, TRIES + 1, 'archive: stops at the cap');
  assert.equal(await state(), 'error');

  // Archive upload redirected, the follow-up GET refused: the upload is not sent again, the page goes there.
  await open('/archive-redirect', ['restart', 'ok']);
  await pick();
  await page.waitForSelector('#after', { timeout: 4000 });
  assert.deepEqual(seen.map((s) => s.method + ' ' + s.path), ['POST /act', 'GET /after', 'GET /after'], 'archive redirect: one upload');

  // Media library: the exported api, through the real send().
  await open('/media', ['restart', 'ok']);
  let result = await page.evaluate(() => /** @type {any} */ (window).__fluteMedia.api
    .upload(new File(['img-bytes'], 'a.png', { type: 'image/png' }), ['png'], null)
    .then((/** @type {any} */ item) => item.name, (/** @type {any} */ e) => 'error ' + e.status));
  assert.equal(result, 'a.png', 'media: repeated while refused');
  assert.equal(seen.length, 2);
  assert.ok(seen[1].data.includes('img-bytes'), 'media: the file goes again');
  assert.equal(seen[1].data.split('name="_csrf_token"').length - 1, 1, 'media: one token, not one per try');

  await open('/media', Array(TRIES + 1).fill('restart'));
  result = await page.evaluate(() => /** @type {any} */ (window).__fluteMedia.api
    .upload(new File(['img'], 'a.png', { type: 'image/png' }), ['png'], null)
    .then(() => 'ok', (/** @type {any} */ e) => 'error ' + e.status));
  assert.equal(result, 'error 503', 'media: one error at the cap');
  assert.equal(seen.length, TRIES + 1);

  // Admin confirmed wire action.
  await open('/admin-confirm', ['restart', 'restart', 'ok']);
  await page.evaluate(() => new ConfirmationManager().handleYoyoConfirmation(document.getElementById('screen-container'), 'delete', 'k', { id: '7' }));
  await page.waitForFunction(() => document.getElementById('screen-container')?.textContent === 'Done', null, { timeout: 5000 });
  assert.equal(seen.length, 3, 'admin confirm: repeated while refused');
  assert.ok(seen.every((s) => s.data.includes('confirmed_action=k') && s.data.includes('id=7')), 'admin confirm: the same body');

  await open('/admin-confirm', Array(TRIES + 1).fill('restart'));
  await page.evaluate(() => new ConfirmationManager().handleYoyoConfirmation(document.getElementById('screen-container'), 'delete', 'k', {}));
  await page.waitForFunction(() => /** @type {any} */ (window).errors === 1, null, { timeout: 15000 });
  await page.waitForTimeout(400);
  assert.equal(seen.length, TRIES + 1, 'admin confirm: one error at the cap, no request past it');

  // Theme confirmed wire action.
  await open('/theme-confirm', ['restart', 'ok']);
  await page.evaluate(() => new /** @type {any} */ (window).ConfirmationManager().handleYoyoConfirmation(document.getElementById('box'), 'like', 'k', {}));
  await page.waitForTimeout(800);
  assert.equal(seen.length, 2, 'theme confirm: repeated while refused');
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).errors), 0);

  await open('/theme-confirm', Array(TRIES + 1).fill('restart'));
  await page.evaluate(() => new /** @type {any} */ (window).ConfirmationManager().handleYoyoConfirmation(document.getElementById('box'), 'like', 'k', {}));
  await page.waitForFunction(() => /** @type {any} */ (window).errors === 1, null, { timeout: 15000 });
  assert.equal(seen.length, TRIES + 1, 'theme confirm: one error at the cap');

  await browser.close();
  server.close();
  console.log('worker restart xhr: archive, media, admin and theme confirm repeat while refused, one error at the cap, a redirected upload is not sent twice');
})().catch((e) => { console.error(e); process.exit(1); });
