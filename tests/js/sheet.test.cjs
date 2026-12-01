// @ts-check
// Runs the kit's bottom sheet in a phone-sized browser with touch; no server: the kit files load as-is.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

const KIT = 'app/Core/UI/Resources/assets/kit/';
const css = ['css/components/base.css', 'css/components/modal.css', 'css/components/alert-dialog.css', 'css/overlay.css'].map((f) => fs.readFileSync(KIT + f, 'utf8')).join('\n');
const dialog = (id, body, attrs = '') => `<dialog id="${id}" class="modal" data-overlay="dialog" data-close-on-overlay="true" data-keyboard-dismiss="true" ${attrs}>
  <div class="modal__backdrop modal__backdrop--opaque" data-overlay-backdrop><div class="modal__container" data-placement="auto">
    <section class="modal__dialog modal__dialog--md modal__dialog--scroll-inside" role="document">
      <button type="button" class="modal__close-trigger" aria-label="Close" data-modal-close="${id}">x</button>
      <header class="modal__header"><h2 class="modal__heading">Title</h2></header>
      <div class="modal__body modal__body--scroll-inside">${body}</div>
    </section></div></div></dialog>`;
const html = `<meta name="viewport" content="width=device-width, initial-scale=1"><style>:root{--spacing:4px;--radius:8px;--radius-3xl:24px;--overlay:#222;--backdrop:rgba(0,0,0,.6);--foreground:#fff;--overlay-shadow:0 0 0 1px #333}
  *{box-sizing:border-box}body{margin:0;height:3000px}${css}</style>
  <button id="open-short" data-modal-open="short">Open</button>
  <button id="open-long" data-modal-open="long">Open long</button>
  <button id="menu-trigger" aria-label="Language">Language</button>
  <div id="menu-home"><div id="menu" style="position:fixed;top:300px;left:5px;width:200px"><button id="menu-item">English</button></div></div>
  ${dialog('short', '<p style="height:200px">Short</p>')}
  ${dialog('long', '<div id="tall" style="height:2400px">Long</div>')}
  ${dialog('locked', '<p style="height:160px">Answer me</p>', 'data-keyboard-dismiss="false"').replace('data-keyboard-dismiss="true" ', '')}
  ${dialog('flute-sheet', '<div data-sheet-slot></div>')}`;

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await page.setContent(html);
  for (const file of ['state.js', 'overlay-motion.js', 'overlay-dialog.js', 'overlay-tooltip.js', 'overlay-popover.js', 'overlay.js', 'sheet.js']) await page.addScriptTag({ path: KIT + file });
  const cdp = await context.newCDPSession(page);
  const settle = () => page.waitForTimeout(550);
  const isOpen = (id) => page.evaluate((i) => document.getElementById(i).open, id);
  const box = (id) => page.evaluate((i) => { const r = document.querySelector('#' + i + ' .modal__dialog').getBoundingClientRect(); return { y: r.y, h: r.height, bottom: r.bottom, w: r.width }; }, id);
  /** A finger: 16ms steps; `hold` pauses before lifting (kills the velocity). */
  const drag = async (x, y, dy, { steps = 12, hold = 0, release = true } = {}) => {
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y, id: 1 }] });
    for (let i = 1; i <= steps; i++) {
      await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x, y: y + (dy * i) / steps, id: 1 }] });
      await page.waitForTimeout(16);
    }
    if (hold) await page.waitForTimeout(hold);
    if (release) await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  };

  await page.locator('#open-short').tap();
  await settle();
  let b = await box('short');
  assert.equal(await page.evaluate(() => document.getElementById('short').classList.contains('bottom-sheet')), true, 'a phone gets the sheet');
  assert.equal(Math.round(b.bottom), 844, 'docked to the bottom edge');
  assert.equal(b.w, 390, 'full width');
  assert.equal(await page.getAttribute('#short', 'aria-modal'), 'true');
  assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).overflow), 'hidden', 'the page behind does not scroll');
  assert.equal(await page.evaluate(() => getComputedStyle(document.querySelector('#short .modal__dialog')).transitionProperty), 'translate', 'the slide is a transition on translate only');

  await drag(195, b.y + 12, b.h * 0.3, { steps: 16, release: false });
  const held = await box('short');
  assert.ok(Math.abs(held.y - b.y - b.h * 0.3) < 14, 'the sheet follows the finger 1:1');
  assert.equal(await page.evaluate(() => getComputedStyle(document.querySelector('#short .modal__dialog')).willChange), 'translate', 'will-change only while dragging');
  assert.notEqual(await page.evaluate(() => document.querySelector('#short [data-overlay-backdrop]').style.backgroundColor), '', 'the scrim follows the drag');
  await page.waitForTimeout(250);
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  await settle();
  assert.equal(await isOpen('short'), true, 'a short slow drag does not dismiss');
  assert.ok(Math.abs((await box('short')).y - b.y) < 1, 'it snaps back to rest');
  assert.equal(await page.evaluate(() => getComputedStyle(document.querySelector('#short .modal__dialog')).willChange), 'auto');

  await drag(195, b.y + 12, -300, { steps: 10, release: false });
  const up = b.y - (await box('short')).y;
  assert.ok(up > 10 && up < 64, 'pulling up is damped, got ' + up);
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  await settle();

  await drag(195, b.y + 12, 110, { steps: 4 });
  await settle();
  assert.equal(await isOpen('short'), false, 'a fling dismisses');
  assert.equal(await page.evaluate(() => document.activeElement.id), 'open-short', 'focus returns to the opener');
  assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).overflow), 'visible', 'the page scrolls again');

  await page.locator('#open-short').tap();
  await settle();
  b = await box('short');
  await drag(195, b.y + 12, b.h * 0.6, { steps: 16, hold: 250 });
  await settle();
  assert.equal(await isOpen('short'), false, 'past 40% it dismisses without a fling');

  await page.locator('#open-short').tap();
  await settle();
  await page.touchscreen.tap(195, 80);
  await settle();
  assert.equal(await isOpen('short'), false, 'a tap on the backdrop closes');
  await page.locator('#open-short').tap();
  await settle();
  await page.keyboard.press('Escape');
  await settle();
  assert.equal(await isOpen('short'), false, 'Escape closes');
  assert.equal(await page.evaluate(() => document.activeElement.id), 'open-short');

  await page.locator('#open-long').tap();
  await settle();
  b = await box('long');
  assert.ok(b.h <= 844 * 0.9 + 1 && b.h > 844 * 0.8, 'capped at about 90% of the viewport');
  await drag(195, 500, -220, { steps: 10 });
  await page.waitForTimeout(400);
  const scrolled = await page.evaluate(() => document.querySelector('#long .modal__body').scrollTop);
  assert.ok(scrolled > 50, 'content scrolls inside the sheet');
  await drag(195, 400, 120, { steps: 4 });
  await settle();
  assert.equal(await isOpen('long'), true, 'a downward flick on scrolled content scrolls, it does not dismiss');
  // moved fast, then rested: the speed that counts is the one at release
  await drag(195, b.y + 12, b.h * 0.3, { steps: 6, hold: 250 });
  await settle();
  assert.equal(await isOpen('long'), true, 'a finger that stopped before lifting does not fling');
  await drag(195, b.y + 12, 120, { steps: 4 });
  await settle();
  assert.equal(await isOpen('long'), false, 'the grabber always drags');

  await page.evaluate(() => window.OverlayKit.open('locked'));
  await settle();
  b = await box('locked');
  await drag(195, b.y + 12, 200, { steps: 4 });
  await settle();
  assert.equal(await isOpen('locked'), true, 'no swipe-dismiss when keyboard dismiss is off');
  await page.evaluate(() => window.OverlayKit.close(document.getElementById('locked'), true));

  const lent = await page.evaluate(() => {
    const menu = document.getElementById('menu');
    window.__closed = 0;
    return window.FluteSheet.present(menu, { trigger: document.getElementById('menu-trigger'), title: 'Language', onClose: () => { window.__closed++; } });
  });
  await settle();
  assert.equal(lent, true, 'present() takes the popover on a phone');
  assert.equal(await page.evaluate(() => !!document.getElementById('menu').closest('#flute-sheet [data-sheet-slot]')), true);
  assert.equal(await page.evaluate(() => getComputedStyle(document.getElementById('menu')).position), 'static', 'its floating placement is switched off');
  assert.equal(await page.textContent('#flute-sheet .modal__heading'), 'Language');
  b = await box('flute-sheet');
  await drag(195, b.y + 12, 120, { steps: 4 });
  await settle();
  assert.equal(await page.evaluate(() => document.getElementById('menu').parentElement.id), 'menu-home', 'the popover goes home when the sheet closes');
  assert.equal(await page.evaluate(() => window.__closed), 1, 'the owner is told once');

  await page.evaluate(() => document.documentElement.setAttribute('data-reduce-motion', 'true'));
  await page.locator('#open-short').tap();
  await page.waitForTimeout(40);
  assert.equal(await page.getAttribute('#short', 'data-sheet-motion'), 'reduced');
  assert.equal(Math.round((await box('short')).bottom), 844, 'reduced motion: the sheet is in place at once, it only fades');
  await page.keyboard.press('Escape');
  await settle();
  assert.equal(await isOpen('short'), false);

  await page.evaluate(() => document.documentElement.removeAttribute('data-reduce-motion'));
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.evaluate(() => window.OverlayKit.open('short'));
  await settle();
  assert.equal(await page.evaluate(() => document.getElementById('short').classList.contains('bottom-sheet')), false, 'no sheet on a desktop');
  assert.equal(await page.evaluate(() => window.FluteSheet.present(document.getElementById('menu'), {})), false, 'present() declines on a desktop');

  assert.deepEqual(errors, []);
  await browser.close();
  console.log('sheet: ok');
})().catch((e) => { console.error(e); process.exit(1); });
