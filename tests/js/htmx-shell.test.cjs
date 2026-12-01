// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// The site answers htmx with its <main> alone; a request without a target is drawn over <body>, so header and footer must survive.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const head = '<meta name="csrf-token" content="t">'
    + script('public/assets/js/htmx/core.js') + require('./flute-ui-scripts.cjs').map(script).join('');
  const page1 = '<header id="shell">Site</header><main id="main"><h1 id="list">List</h1>'
    + '<a id="boost" href="/b" hx-boost="true">Back</a>'
    + '<button id="act" hx-post="/act">Act</button>'
    + '<div data-box><a id="box" href="/c" hx-boost="true" hx-target="[data-box]" hx-select="[data-box]" hx-swap="outerHTML">In place</a></div>'
    + '</main><footer id="foot">Footer</footer>';

  await page.route('**/*', (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const partial = (/** @type {string} */ inner) => ({ status: 200, contentType: 'text/html', body: '<html><head><title>x</title></head><body><main id="main">' + inner + '</main></body></html>' });
    if (request.method() === 'POST') return route.fulfill({ status: 200, headers: { 'HX-Location': '/done' }, body: '' });
    if (path === '/b') return route.fulfill(partial('<h1 id="b">B</h1>'));
    if (path === '/done') return route.fulfill(partial('<h1 id="done">Done</h1>'));
    if (path === '/c') return route.fulfill(partial('<div data-box><b id="c">C</b></div>'));
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head>' + head + '</head><body>' + page1 + '</body></html>' });
  });

  const shell = async (/** @type {string} */ why) => {
    assert.equal(await page.locator('#shell').count(), 1, why + ': header stays');
    assert.equal(await page.locator('#foot').count(), 1, why + ': footer stays');
    assert.equal(await page.locator('main').count(), 1, why + ': one <main>');
  };

  await page.goto('http://flute.test/list');
  await page.click('#boost');
  await page.waitForSelector('#b');
  await shell('a boost without hx-target');
  assert.equal(new URL(page.url()).pathname, '/b');

  await page.goto('http://flute.test/list');
  await page.click('#act');
  await page.waitForSelector('#done');
  await shell('an HX-Location answer');

  await page.goto('http://flute.test/list');
  await page.click('#box');
  await page.waitForSelector('#c');
  await shell('a target without an id');
  assert.equal(await page.locator('#list').count(), 1, 'a target without an id is swapped in place, not over #main');

  await browser.close();
  console.log('htmx shell: a target-less answer replaces #main, the header and footer stay');
})().catch((error) => { console.error(error); process.exit(1); });
