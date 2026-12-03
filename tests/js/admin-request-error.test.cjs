// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  const script = (/** @type {string} */ file) => '<script>' + fs.readFileSync(file, 'utf8') + '</script>';
  const shell = '<a id="go" href="/b" hx-get="/b" hx-target="#screen-container" hx-swap="outerHTML" hx-push-url="true">B</a>'
    + '<button id="act" hx-post="/act" hx-target="#out">Act</button><div id="out"></div>'
    + '<div id="screen-container"><h1 id="a">A</h1></div>'
    + '<template id="shell-request-error" data-network="No connection." data-server="Error :status." data-timeout="Too slow." data-action="Action failed.">'
    + '<div role="alert"><p><span data-cause></span> Page unchanged.</p><button type="button" data-retry>Retry</button></div></template>';
  let mode = 'abort';
  await page.route('**/*', (route) => {
    const path = new URL(route.request().url()).pathname;
    if (path === '/b') {
      if (mode === 'abort') return route.abort();
      if (mode === '500') return route.fulfill({ status: 500, body: 'boom' });
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<div id="screen-container"><h1 id="b">B</h1></div>' });
    }
    if (path === '/act') return route.fulfill({ status: 500, body: 'boom' });
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><head>'
      + script('public/assets/js/htmx/core.js') + script('app/Core/Modules/Admin/UI/Resources/assets/shell-request-error.js')
      + '</head><body>' + shell + '</body></html>' });
  });

  await page.goto('http://flute.test/a');
  await page.click('#go');
  await page.waitForSelector('[role=alert]');
  assert.match(await page.locator('[role=alert]').innerText(), /No connection\. Page unchanged\./);
  assert.equal(new URL(page.url()).pathname, '/a', 'the address stays where the user is');
  assert.equal(await page.locator('#a').count(), 1, 'the current screen stays');

  mode = '500';
  await page.click('[data-retry]');
  await page.waitForFunction(() => /Error 500\./.test(document.querySelector('[role=alert]')?.textContent || ''));
  assert.equal(await page.locator('[role=alert]').count(), 1, 'one message, not a pile');

  mode = 'ok';
  await page.click('[data-retry]');
  await page.waitForSelector('#b');
  assert.equal(new URL(page.url()).pathname, '/b', 'retry is the same navigation, history included');
  assert.equal(await page.locator('[role=alert]').count(), 0);

  await page.evaluate(() => { /** @type {any} */ (window).__fluteToasts = []; });
  await page.click('#act');
  await page.waitForFunction(() => /** @type {any} */ (window).__fluteToasts.length > 0);
  assert.deepEqual(await page.evaluate(() => /** @type {any} */ (window).__fluteToasts), [{ type: 'error', message: 'Action failed.' }]);
  assert.equal(await page.locator('[role=alert]').count(), 0, 'a failed action is not offered a blind retry');

  await browser.close();
  console.log('admin request errors: navigation shows the cause in place with Retry, an action toasts');
})().catch((error) => { console.error(error); process.exit(1); });
