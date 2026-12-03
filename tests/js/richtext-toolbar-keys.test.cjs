// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  const admin = 'app/Core/Modules/Admin/Resources/assets/js/richtext/';
  for (const files of [['app/Themes/standard/assets/scripts/richtext/toolbar.js'], [admin + 'toolbar-presets.js', admin + 'toolbar-menus.js', admin + 'toolbar.js']]) {
    const file = files[files.length - 1];
    await page.setContent('<input id="before"><div id="host"></div>');
    await page.evaluate(() => {
      const icon = '<svg></svg>';
      /** @type {any} */ (window).FluteRichText = { i18n: { 'kit.toolbar': 'Text formatting', bold: 'Bold', italic: 'Italic', link: 'Link' }, Icons: new Proxy({}, { get: () => icon }) };
    });
    for (const path of files) await page.addScriptTag({ path });
    await page.evaluate(() => {
      const rt = /** @type {any} */ (window).FluteRichText;
      const builder = new rt.ToolbarBuilder();
      const toolbar = builder.build([{ group: 'format', items: ['bold', 'italic'] }, '|', 'link'], false, 'ed');
      /** @type {HTMLElement} */ (document.getElementById('host')).appendChild(toolbar);
    });
    const toolbar = page.locator('[role=toolbar]');
    assert.equal(await toolbar.getAttribute('aria-label'), 'Text formatting', file);
    const buttons = toolbar.locator('button');
    assert.deepEqual(await buttons.evaluateAll((list) => list.map((b) => b.tabIndex)), [0, -1, -1], file + ': one tab stop');
    assert.deepEqual(await buttons.evaluateAll((list) => list.map((b) => !!b.getAttribute('aria-label'))), [true, true, true], file + ': named buttons');

    await page.focus('#before');
    await page.keyboard.press('Tab');
    const focused = () => page.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-action'));
    assert.equal(await focused(), 'bold', file + ': Tab lands on the toolbar');
    await page.keyboard.press('ArrowRight');
    assert.equal(await focused(), 'italic', file);
    await page.keyboard.press('End');
    assert.equal(await focused(), 'link', file);
    await page.keyboard.press('ArrowRight');
    assert.equal(await focused(), 'bold', file + ': wraps');
    await page.keyboard.press('ArrowLeft');
    assert.equal(await focused(), 'link', file);
    assert.deepEqual(await buttons.evaluateAll((list) => list.map((b) => b.tabIndex)), [-1, -1, 0], file + ': the tab stop follows focus');
  }
  await browser.close();
  console.log('richtext toolbars: role=toolbar, named buttons, roving tab stop');
})().catch((error) => { console.error(error); process.exit(1); });
