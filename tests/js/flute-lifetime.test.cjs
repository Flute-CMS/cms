// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
  const page = await browser.newPage();
  await page.setContent('<div id="screen"><p id="gone">old</p><p id="kept">kept</p><picture id="pic"><source srcset="a.avif" type="image/avif"><img src="a.webp" alt=""></picture></div>');
  await page.addScriptTag({ path: 'app/Core/Template/Resources/js/flute-bridge.js' });

  const result = await page.evaluate(() => {
    const flute = /** @type {any} */ (window).Flute;
    const gone = /** @type {Element} */ (document.getElementById('gone'));
    const kept = /** @type {Element} */ (document.getElementById('kept'));
    let calls = 0;
    document.addEventListener('ping', () => calls++, { signal: flute.lifetime(gone) });
    const keptSignal = flute.lifetime(kept);
    const goneSignal = flute.lifetime(gone);

    document.dispatchEvent(new Event('ping'));
    gone.remove();
    const beforeSettle = goneSignal.aborted;
    document.body.dispatchEvent(new CustomEvent('htmx:afterSettle', { bubbles: true }));
    document.dispatchEvent(new Event('ping'));

    const leaving = /** @type {Element} */ (document.getElementById('kept')).appendChild(document.createElement('i'));
    const leavingSignal = flute.lifetime(leaving);
    leaving.dispatchEvent(new CustomEvent('htmx:beforeCleanupElement', { bubbles: true }));
    const abortedWhileInPage = leavingSignal.aborted && leaving.isConnected;

    const screen = /** @type {Element} */ (document.getElementById('screen'));
    document.body.dispatchEvent(new CustomEvent('htmx:beforeSwap', { bubbles: true, detail: { target: screen, shouldSwap: false } }));
    const sourcesKeptWithoutSwap = screen.querySelectorAll('picture source').length;
    document.body.dispatchEvent(new CustomEvent('htmx:beforeSwap', { bubbles: true, detail: { target: screen, shouldSwap: true } }));

    return {
      sameSignal: flute.lifetime(kept) === keptSignal,
      beforeSettle,
      goneAborted: goneSignal.aborted,
      keptAborted: keptSignal.aborted,
      calls,
      sourcesKeptWithoutSwap,
      abortedWhileInPage,
      sourcesLeft: screen.querySelectorAll('picture source').length,
      imgLeft: screen.querySelectorAll('picture img').length,
    };
  });

  assert.equal(result.sameSignal, true, 'one signal per element');
  assert.equal(result.beforeSettle, false, 'nothing is aborted before a swap settles');
  assert.equal(result.goneAborted, true, 'a removed element ends its lifetime after the swap');
  assert.equal(result.keptAborted, false, 'an element still in the page keeps its lifetime');
  assert.equal(result.calls, 1, 'a listener bound to the lifetime stops with it');
  assert.equal(result.abortedWhileInPage, true, 'htmx cleanup ends the lifetime while the element is still in the page');
  assert.equal(result.sourcesKeptWithoutSwap, 1, 'a swap that does not happen leaves pictures alone');
  assert.equal(result.sourcesLeft, 0, 'picture sources go before the swap');
  assert.equal(result.imgLeft, 1, 'the image itself stays');

  await browser.close();
  console.log('Flute.lifetime: ends with the element after an htmx swap; swapped-out pictures drop their sources');
})().catch((error) => { console.error(error); process.exit(1); });
