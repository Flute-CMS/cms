// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

// A second click of a double click must not answer the confirmation the first one opened.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const script = (/** @type {string} */ name) => '<script>' + fs.readFileSync('app/Core/Modules/Admin/UI/Resources/assets/' + name, 'utf8') + '</script>';
  await page.route('**/*', (route) => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><body><div class="flute-tabs" data-flute-tabs data-flute-component="player-detail-tabs"><div class="flute-tabs__list" role="tablist">'
      + '<button type="button" class="flute-tabs__tab is-active" data-flute-tab="0" role="tab" aria-selected="true">Money</button>'
      + '<button type="button" class="flute-tabs__tab" data-flute-tab="1" role="tab" aria-selected="false">Access</button></div>'
      + '<div data-flute-tab-panel="0">money</div><div class="is-hidden" data-flute-tab-panel="1">access</div></div>'
      + '<script>window.__fluteAdminTables = { l10n: function (key, fallback) { return fallback; } };</script>'
      + script('admin-tables-confirm.js') + script('admin-tables-tabs.js') + script('admin-tables-deeplink.js')
      + '<script>window.__fluteAdminTables.initTabs();</script></body></html>',
  }));

  await page.goto('http://flute.test/admin/players/5');
  await page.click('[data-flute-tab="1"]');
  assert.equal(new URL(page.url()).hash, '#tab-1', 'the open tab is in the address');
  assert.equal(await page.evaluate(() => history.length), 2, 'and switching tabs is not a step of history');

  await page.evaluate(() => localStorage.clear());
  await page.reload();
  assert.equal(await page.locator('[data-flute-tab="1"]').getAttribute('aria-selected'), 'true', 'the address opens the same tab');
  assert.equal(await page.locator('[data-flute-tab-panel="1"]').evaluate((panel) => panel.classList.contains('is-hidden')), false);

  await page.evaluate(() => {
    /** @type {any} */ (window).answer = 'none';
    /** @type {any} */ (window).__fluteAdminTables.fluteConfirm('Delete?').then((/** @type {boolean} */ yes) => { /** @type {any} */ (window).answer = yes; });
  });
  await page.locator('.flute-confirm__backdrop').dispatchEvent('click', { detail: 2 });
  await page.locator('[data-confirm-ok]').dispatchEvent('click', { detail: 2 });
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).answer), 'none', 'the rest of a double click answers nothing');
  assert.equal(await page.locator('#flute-admin-confirm').evaluate((dialog) => dialog.classList.contains('is-open')), true);
  await page.locator('[data-confirm-ok]').dispatchEvent('click', { detail: 1 });
  assert.equal(await page.evaluate(() => /** @type {any} */ (window).answer), true);

  await browser.close();
  console.log('admin shell: tabs live in the address, a double click does not answer a confirmation');
})().catch((error) => { console.error(error); process.exit(1); });
