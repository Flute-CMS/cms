// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 320, height: 480 } });
  const css = fs.readFileSync('app/Core/UI/Resources/assets/kit/css/components/breadcrumbs.css', 'utf8');
  const item = (/** @type {string} */ text) =>
    `<li class="breadcrumbs__item"><a class="breadcrumbs__link" href="#">${text}</a><svg class="breadcrumbs__separator"></svg></li>`;
  await page.setContent(`<style>:root{--spacing:4px;--text-sm:14px}body{margin:16px}ol{margin:0;padding:0;list-style:none}${css}</style>
    <nav><ol class="breadcrumbs">${item('Главная')}${item('Магазин привилегий сервера')}${item('ОченьДлинноеНазваниеТовараБезЕдиногоПробелаКотороеНеПомещается')}</ol></nav>`);

  const box = await page.evaluate(() => ({
    page: document.documentElement.scrollWidth,
    window: document.documentElement.clientWidth,
    rows: new Set([...document.querySelectorAll('.breadcrumbs__item')].map((n) => Math.round(n.getBoundingClientRect().top))).size,
  }));
  assert.ok(box.page <= box.window, `the page is ${box.page}px wide in a ${box.window}px window`);
  assert.ok(box.rows > 1, 'the trail wraps onto further lines');

  await browser.close();
  console.log('breadcrumbs: a long trail wraps inside a narrow screen');
})().catch((error) => { console.error(error); process.exit(1); });
