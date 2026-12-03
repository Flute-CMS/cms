'use strict';
// A page Studio does not own (the signed-in user's profile): the Page tab explains it, the content area is
// selectable, site wording is edited in place and undone, and an own block is added through a place, edited and undone.
const { run, check, BASE } = require('./harness.cjs');

run('foreign', async ({ page, canvas }) => {
    const made = [];
    try {
        await body(page, canvas, made);
    } finally {
        // A run that failed midway leaves no own block behind on the profile.
        await page.evaluate((ids) => Promise.all(ids.filter((id) => FluteStudio.store.block('insert:page', id))
            .map((id) => FluteStudio.ops.apply('insert:page', 'remove', { section: id }))), made).catch(() => undefined);
    }
}, { ownPage: true });

/** @param {import('playwright').Page} page @param {import('playwright').FrameLocator} canvas @param {string[]} made */
async function body(page, canvas, made) {
    const profile = await page.evaluate(() => {
        const link = [...document.querySelector('[data-studio-frame]').contentDocument.querySelectorAll('a[href*="/profile/"]')]
            .map((a) => a.getAttribute('href') || '').find((href) => /\/profile\/[^/?#]+$/.test(href) && !/\/profile\/settings$/.test(href));
        return link ? new URL(link, location.href).pathname : '';
    });
    check(profile !== '', 'the header links the signed-in profile (' + profile + ')');

    await page.goto(BASE + profile + '?studio=1');
    await page.waitForFunction(() => window.FluteStudio && FluteStudio.foreign && FluteStudio.foreign.active && FluteStudio.foreignInserts.points().length > 0, null, { timeout: 15000 });
    const boot = await page.evaluate(() => ({ page: FluteStudio.boot.page, foreign: FluteStudio.boot.foreign, panel: FluteStudio.store.get().panel }));
    check(boot.page === null && boot.foreign && boot.foreign.path === profile, 'boot has no Studio page and names the foreign path');
    await page.waitForFunction(() => FluteStudio.store.get().panel === 'structure');
    check(await page.locator('[data-studio-tab="structure"][aria-selected="true"]').count() === 1, 'the Page tab is open');
    check(await page.locator('[data-studio-foreign]').isVisible(), 'the Page tab explains what this page is');
    check(await page.locator('[data-studio-foreign] .studio-tree__site').count() >= 4, 'it lists what can be done here');
    check(await page.locator('[data-studio-foreign-chip]').count() === 1, 'the topbar marks the page as a built-in section');

    // Content area: a plain text of it (no link, no block, no zone) picks the area. The canvas reloads after
    // every layer write, so the text is found again each time. The text is one already on screen: places are drawn
    // in the viewport only, and a click that scrolls a long profile far down leaves them all above it.
    const pick = async () => {
        await canvas.locator('main').evaluate((main) => {
            const area = [...main.children].sort((a, b) => b.offsetHeight - a.offsetHeight)[0] || main;
            const el = [...area.querySelectorAll('p, span, h1, h2, h3, div')].find((n) => n.offsetHeight > 8 && !n.children.length && n.textContent.trim()
                && n.getBoundingClientRect().top >= 0 && n.getBoundingClientRect().bottom <= innerHeight
                && !n.closest('a, button, [data-fs-id], [data-fs-zone], [data-fs-insert], [data-studio-ui]'));
            if (el) el.setAttribute('data-e2e-pick', '');
        });
        await canvas.locator('[data-e2e-pick]').first().click();
        await canvas.locator('.studio-ov__area.is-picked').waitFor({ timeout: 5000 });
    };
    await pick();
    check(await canvas.locator('.studio-ov__add--sel:visible').count() >= 1, 'a picked area offers places for a block');

    // Site wording: double-click, type, Enter → one `texts` step; undo puts it back.
    const word = await canvas.locator('main').evaluate((main) => {
        const C = window.FluteStudioCanvas;
        const el = [...main.querySelectorAll('*')].find((n) => !n.children.length && n.offsetHeight > 6 && !n.closest('a, button, [data-fs-id], [data-fs-zone]')
            && C.foreignTexts.keyOf(n) && /^[^\d:|]+$/.test(n.textContent.trim()));
        if (!el) return null;
        el.setAttribute('data-e2e-word', '');
        return { text: el.textContent.trim(), key: C.foreignTexts.keyOf(el) };
    });
    check(!!word, 'the page shows a recorded site text (' + (word && word.key) + ')');
    const texts = await page.evaluate(() => FluteStudio.store.get().layers.texts);
    await canvas.locator('[data-e2e-word]').dblclick();
    await page.waitForFunction(() => document.querySelector('[data-studio-frame]').contentWindow.FluteStudioCanvas.inline.editing());
    await page.keyboard.type('E2E wording');
    await page.keyboard.press('Enter');
    await page.waitForFunction((r) => FluteStudio.store.get().layers.texts !== r, texts, { timeout: 8000 });
    const top = await page.evaluate(() => FluteStudio.history.top());
    check(top && top.kind === 'layer' && top.layer === 'texts', 'the wording is one `texts` undo step');
    await page.evaluate(() => FluteStudio.history.undo());
    await page.waitForFunction((t) => {
        const el = document.querySelector('[data-studio-frame]').contentDocument.querySelector('main');
        return el && el.textContent.includes(t) && !el.textContent.includes('E2E wording');
    }, word.text, { timeout: 15000 });
    check(true, 'undo puts the wording back on the canvas');

    // Own block: a place opens the picker, the block lands there, is edited, then undone away.
    await page.waitForFunction(() => FluteStudio.foreignInserts.points().length > 0);
    const before = await page.evaluate(() => (FluteStudio.store.doc('insert:page') || { blocks: [] }).blocks.length);
    await pick();
    // The places sit between the parts of the content: the first ones are at its top.
    await canvas.locator('main').evaluate(() => window.scrollTo(0, 0));
    await canvas.locator('.studio-ov__add--sel:visible').first().click();
    await page.waitForFunction(() => FluteStudio.palette.isOpen());
    const heading = await page.evaluate(() => FluteStudio.boot.palette.findIndex((r) => r.type === 'ui.heading' && !r.variant));
    await page.locator('#studio-palette-rows .studio-palette__row[id$="-' + heading + '"]').click({ modifiers: ['Shift'] });
    await page.waitForFunction((n) => (FluteStudio.store.doc('insert:page') || { blocks: [] }).blocks.length === n + 1, before, { timeout: 15000 });
    const added = await page.evaluate(() => FluteStudio.store.get().selection);
    check(added && added.doc === 'insert:page', 'the new block is selected as an own block');
    made.push(added.id);
    await page.waitForFunction((id) => !!document.querySelector('[data-studio-frame]').contentDocument.querySelector('[data-fs-insert] [data-fs-id="' + id + '"]'), added.id, { timeout: 15000 });
    check(true, 'the canvas shows it inside an insert');
    check(await page.locator('.studio-tree [data-doc="insert:page"]').count() + await page.locator('[data-studio-panel] [data-studio-screen="inspector"]:not([hidden])').count() >= 1, 'the block opens in the inspector');

    const rev = await page.evaluate(() => FluteStudio.store.doc('insert:page').revision);
    await page.evaluate((id) => FluteStudio.ops.apply('insert:page', 'settings', { section: id, settings: { text: 'E2E own block' } }), added.id);
    await page.waitForFunction((r) => FluteStudio.store.doc('insert:page').revision !== r, rev);
    await page.waitForFunction(() => (document.querySelector('[data-studio-frame]').contentDocument.body || { textContent: '' }).textContent.includes('E2E own block'), null, { timeout: 15000 });
    check(true, 'a settings edit repaints the own block');

    await page.evaluate(() => FluteStudio.history.undo());
    await page.waitForFunction(() => !(document.querySelector('[data-studio-frame]').contentDocument.body || { textContent: '' }).textContent.includes('E2E own block'), null, { timeout: 15000 });
    await page.evaluate(() => FluteStudio.history.undo());
    await page.waitForFunction((n) => (FluteStudio.store.doc('insert:page') || { blocks: [] }).blocks.length === n, before, { timeout: 15000 });
    check(true, 'undo takes the edit, then the block, away');
}
