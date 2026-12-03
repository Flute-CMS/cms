// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// ActionResult::location() draws the new page in place: the address bar must
// follow it and Back must return to the page the action was sent from.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const shell = (/** @type {string} */ body) => '<!doctype html><html><head><meta name="csrf-token" content="t">'
    + script('public/assets/js/htmx/core.js') + require('./flute-ui-scripts.cjs').map(script).join('')
    + '</head><body>' + body + '</body></html>';

  await page.route('**/*', (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    if (request.method() === 'POST') {
      return route.fulfill({ status: 200, headers: { 'HX-Location': '/receipt' }, body: '' });
    }
    if (path === '/receipt') {
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<h1 id="receipt">Receipt</h1>' });
    }
    return route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: shell('<h1 id="cart">Cart</h1><button type="button" data-wire-surface="shop" data-wire-action="pay">Pay</button>'),
    });
  });

  await page.goto('http://flute.test/cart');
  await page.click('button');
  await page.waitForSelector('#receipt');
  assert.equal(new URL(page.url()).pathname, '/receipt', 'the address follows the page drawn by location()');

  await page.goBack();
  await page.waitForSelector('#cart');
  assert.equal(new URL(page.url()).pathname, '/cart', 'Back returns to the page the action was sent from');

  // A public page keeps its shell: the site answers htmx with <main> alone.
  await page.unroute('**/*');
  await page.route('**/*', (route) => {
    const request = route.request();
    if (request.method() === 'POST') {
      return route.fulfill({ status: 200, headers: { 'HX-Location': '/order' }, body: '' });
    }
    if (new URL(request.url()).pathname === '/order') {
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<main id="main"><h1 id="order">Order</h1></main>' });
    }
    return route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: shell('<nav id="shell">Site</nav><main id="main"><button type="button" data-wire-surface="shop" data-wire-action="pay">Pay</button></main>'),
    });
  });
  await page.goto('http://flute.test/shop');
  await page.click('button');
  await page.waitForSelector('#order');
  assert.equal(await page.locator('#shell').count(), 1, 'the header of a public page survives location()');
  assert.equal(await page.locator('main').count(), 1, 'the new <main> replaces the old one');
  assert.equal(new URL(page.url()).pathname, '/order');

  await browser.close();
  console.log('wire location: the address follows the new page and Back returns');
})().catch((error) => { console.error(error); process.exit(1); });
