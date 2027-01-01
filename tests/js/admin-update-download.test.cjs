// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  const update = fs.readFileSync('app/Core/Modules/Admin/Packages/Update/Resources/assets/js/update.js', 'utf8');
  const hero = (/** @type {string} */ state, /** @type {string} */ text) => '<section data-update-hero data-state="' + state
    + '" data-update-package-status="" data-update-poll="1000"><div class="up-hero__body"><b>' + text
    + '</b><p data-update-lost hidden>Lost.</p></div></section>';
  let state = 'download';
  let status = 200;
  let polls = 0;
  await page.route('**/*', (route) => {
    if (new URL(route.request().url()).searchParams.has('_fragment')) {
      polls++;
      return route.fulfill({ status, contentType: 'text/html', body: hero(state, 'part ' + polls) });
    }
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><body>' + hero(state, 'part 0')
      + '<script>Object.defineProperty(document, "hidden", { get: () => true });' + update + '</script></body>' });
  });
  const note = page.locator('[data-update-lost]');

  await page.goto('http://flute.test/admin/update');
  await page.waitForFunction(() => document.querySelector('b')?.textContent === 'part 2');
  assert.equal(await note.isVisible(), false);

  status = 502;
  await note.waitFor({ state: 'visible' });
  assert.equal(await note.innerText(), 'Lost. (502)');

  status = 200;
  await note.waitFor({ state: 'hidden' });

  state = 'components';
  await page.goto('http://flute.test/admin/update');
  polls = 0;
  await page.waitForTimeout(2500);
  assert.equal(polls, 0, 'nothing but a download polls from a background tab');

  // A real server: intercepted requests bypass the browser's cache.
  polls = 0;
  const server = http.createServer((request, response) => {
    const part = (request.url || '').includes('_fragment') ? ++polls : 0;
    response.writeHead(200, { 'Content-Type': 'text/html', 'Cache-Control': 'max-age=315360000' });
    response.end(hero('download', 'part ' + part) + (part ? '' : '<script>' + update + '</script>'));
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(null)));
  const cached = await browser.newPage();
  await cached.goto('http://127.0.0.1:' + /** @type {import('node:net').AddressInfo} */ (server.address()).port + '/admin/update');
  await cached.waitForFunction(() => document.querySelector('b')?.textContent === 'part 3', null, { timeout: 10000 });

  await browser.close();
  server.close();
  console.log('engine download: goes on in a background tab, names a site that does not answer');
})().catch((error) => { console.error(error); process.exit(1); });
