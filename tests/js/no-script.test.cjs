// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  /** @type {string[]} */
  const posted = [];
  await page.route('**/*', (route) => {
    const request = route.request();
    if (request.method() === 'POST') {
      posted.push(new URL(request.url()).search + ' ' + request.postData());
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<p id="done">done</p>' });
    }
    return route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><head><style>' + fs.readFileSync('app/Core/UI/Resources/assets/kit/css/menu.css', 'utf8') + '</style></head><body>'
        + '<button type="button" class="button dropdown__trigger" data-dropdown-open="m" aria-controls="m">Actions</button>'
        + '<div id="m" class="dropdown__popover" data-dropdown="m" role="menu" hidden><div class="dropdown__menu">'
        + '<form class="quick-action-form" method="post" action="/wire?_surface=probe&_action=grant" data-wire-surface="probe" data-wire-action="grant">'
        + '<input type="hidden" name="_csrf_token" value="t"><input type="hidden" name="player" value="7">'
        + '<button type="submit" class="menu-item" role="menuitem"><span>Grant</span></button></form></div></div></body></html>',
    });
  });

  await page.goto('http://flute.test/');
  const shown = () => page.locator('#m').evaluate((menu) => getComputedStyle(menu).opacity === '1' && getComputedStyle(menu).pointerEvents !== 'none');
  assert.equal(await shown(), false, 'closed until asked');
  await page.locator('.dropdown__trigger').focus();
  assert.equal(await shown(), true, 'the focused trigger shows its menu');
  await page.keyboard.press('Tab');
  assert.equal(await shown(), true, 'and it stays while an item holds the focus');
  await page.keyboard.press('Enter');
  await page.waitForSelector('#done');
  assert.deepEqual(posted, ['?_surface=probe&_action=grant _csrf_token=t&player=7']);

  await browser.close();
  console.log('no script: the dropdown opens on focus and the action is a plain form post');
})().catch((error) => { console.error(error); process.exit(1); });
