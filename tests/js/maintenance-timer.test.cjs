// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

const view = fs.readFileSync('app/Themes/standard/views/pages/maintenance.blade.php', 'utf8');
const script = view.match(/<script @nonce>([\s\S]*?)<\/script>/)?.[1];
assert.ok(script, 'the maintenance view carries the countdown script');

const segment = (/** @type {string} */ id, hidden = false) =>
  `<div id="${id}-segment"${hidden ? ' hidden' : ''}><span id="${id}">--</span></div>`;

const read = (/** @type {import('playwright').Page} */ page) =>
  page.evaluate(() => {
    const text = (/** @type {string} */ id) => document.getElementById(id)?.textContent;
    return {
      daysShown: !/** @type {HTMLElement} */ (document.getElementById('mt-days-segment')).hidden,
      d: text('mt-days'),
      h: text('mt-hours'),
      m: text('mt-minutes'),
      s: text('mt-seconds'),
    };
  });

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();

  const render = async (/** @type {number} */ secondsLeft) => {
    await page.setContent(
      `<div id="mt-timer" data-end="${new Date(Date.now() + secondsLeft * 1000 + 500).toISOString()}">` +
        segment('mt-days', true) + segment('mt-hours') + segment('mt-minutes') + segment('mt-seconds') +
        `</div><script>${script}</script>`,
    );
    return read(page);
  };

  assert.deepEqual(await render(47 * 3600), { daysShown: true, d: '1', h: '23', m: '00', s: '00' });
  assert.deepEqual(await render(3 * 86400 + 5 * 3600 + 7 * 60 + 9), { daysShown: true, d: '3', h: '05', m: '07', s: '09' });
  assert.deepEqual(await render(23 * 3600 + 59 * 60), { daysShown: false, d: '0', h: '23', m: '59', s: '00' });

  await browser.close();
  console.log('maintenance timer: hours past a day roll into days, the days box stays hidden under a day');
})().catch((error) => { console.error(error); process.exit(1); });
