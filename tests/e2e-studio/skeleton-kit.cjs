'use strict';

const sheet = (page) => page.evaluate(() => FluteStudio.wire.fragment('studio.skeleton', 'sheet', {}).then(JSON.parse));

/** Waits for the canvas reload a layer change asked for. */
async function settled(page) {
    await page.evaluate(() => FluteStudio.app.settled());
    await page.waitForFunction(() => {
        const d = document.querySelector('[data-studio-frame]').contentDocument;
        return !!d && d.readyState === 'complete' && !!d.querySelector('#main');
    }, null, { timeout: 20000 });
}

/** Template names of the parts and zones the canvas placed, in DOM order ([] = the theme's own layout renders). */
const slots = (page) => page.evaluate(() => {
    const d = document.querySelector('[data-studio-frame]').contentDocument;
    return [...d.querySelectorAll('[data-fs-slot]')].filter((n) => !n.closest('[data-fs-id]')).map((n) => n.getAttribute('data-fs-slot'));
});

/** Waits until the canvas shows a placed `main` (or, with `on` false, the theme's own layout). */
const placed = (page, on) => page.waitForFunction((want) => {
    const d = document.querySelector('[data-studio-frame]').contentDocument;
    return !!d && d.readyState === 'complete' && !!d.querySelector('#main') && !!d.querySelector('[data-fs-slot="main"]') === want;
}, on, { timeout: 20000 });

/**
 * The draft as a visitor sees it: a second tab on `?studio=preview`, without the canvas guard. Preview is sticky in the session: always switched off.
 * @param {import('playwright').Page} page @param {string} base @param {{width: number, height: number}} viewport
 * @param {(site: import('playwright').Page) => Promise<void>} fn
 */
async function preview(page, base, viewport, fn) {
    const site = await page.context().newPage();
    try {
        await site.setViewportSize(viewport);
        await site.goto(base + '/?studio=preview');
        await fn(site);
    } finally {
        await site.goto(base + '/?studio=off').catch(() => {});
        await site.close();
    }
}

/** True while any part of the element is painted inside the viewport. */
const onScreen = (locator) => locator.evaluate((n) => {
    const r = n.getBoundingClientRect();
    const s = getComputedStyle(n);
    return s.display !== 'none' && s.visibility !== 'hidden' && r.width > 0 && r.height > 0 && r.right > 0 && r.left < innerWidth && r.bottom > 0 && r.top < innerHeight;
});

module.exports = { sheet, settled, slots, placed, preview, onScreen };
