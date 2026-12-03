'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { chromium } = require('./playwright.cjs');

const script = fs.readFileSync(path.join(__dirname, '../../app/Themes/standard/assets/scripts/runtime/nav-active.js'), 'utf8');
const html = `<!doctype html><body>
<div class="navbar-dropdown__items">
  <a id="t-home" data-nav-link="top" href="/">Home</a>
  <a id="t-shop" data-nav-link="top" href="/shop">Shop</a>
  <a id="t-shopping" data-nav-link="top" href="/shopping">Shopping</a>
  <a id="t-ext" data-nav-link="top" href="https://example.org/shop/item">Ext</a>
</div>
<nav class="sidebar-nav__nav">
  <a id="s-shop" data-nav-link="side" href="/shop">Shop</a>
  <a id="s-item" data-nav-link="side" href="/shop/item">Item</a>
</nav>
</body>`;
// Old markup without hooks still works through its classes (checked on its own: it would share the `top` group).
const legacyHtml = `<!doctype html><body><div class="navbar-dropdown__items"><a id="legacy" class="navbar-dropdown__item" href="/shop">Legacy</a><a id="legacy-home" class="navbar-dropdown__item" href="/">Home</a></div></body>`;

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext();
    try {
        const page = await context.newPage();
        await page.route('http://flute.test/**', (route) => route.fulfill({ contentType: 'text/html', body: html }));
        await page.goto('http://flute.test/shop/item/');
        await page.addScriptTag({ content: script });
        await page.evaluate(() => window.FluteNavActive.mark());

        const active = await page.$$eval('.active', (els) => els.map((e) => e.id));
        assert.deepStrictEqual(active.sort(), ['s-item', 't-shop']);
        assert.strictEqual(await page.getAttribute('#s-item', 'aria-current'), 'page');
        assert.strictEqual(await page.getAttribute('#t-home', 'aria-current'), null);

        await page.evaluate(() => window.FluteNavActive.mark('/shop?page=2'));
        assert.deepStrictEqual((await page.$$eval('.active', (els) => els.map((e) => e.id))).sort(), ['s-shop', 't-shop']);

        await page.evaluate(() => window.FluteNavActive.mark('/'));
        assert.deepStrictEqual(await page.$$eval('.active', (els) => els.map((e) => e.id)), ['t-home']);

        await page.setContent(legacyHtml);
        await page.addScriptTag({ content: script });
        await page.evaluate(() => window.FluteNavActive.mark('/shop/item'));
        assert.deepStrictEqual(await page.$$eval('.active', (els) => els.map((e) => e.id)), ['legacy']);
        console.log('nav-active: 6 assertions passed');
    } finally {
        await context.close();
        await browser.close();
    }
})().catch((e) => { console.error(e); process.exit(1); });
