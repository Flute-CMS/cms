'use strict';
const { run, check, outline, painted, paintMark, change } = require('./harness.cjs');

const PAGE = () => 'page:' + FluteStudio.boot.page.id;

/** Swaps in a palette stand-in that records what the tree asked for. */
function stubPalette(page) {
    return page.evaluate(() => {
        window.__palette = FluteStudio.palette;
        window.__opened = null;
        FluteStudio.palette = { open: (at) => { window.__opened = at; }, close() {}, isOpen: () => false };
    });
}

function restorePalette(page) {
    return page.evaluate(() => { FluteStudio.palette = window.__palette; delete window.__palette; });
}

/** What the palette would do with a pick: add at the asked place, select the new block. */
function pick(page, type) {
    return page.evaluate((t) => {
        const at = window.__opened;
        return FluteStudio.ops.apply(at.doc, 'add', Object.assign({ type: t }, FluteStudio.ops.place(at.doc, at))).then((r) => {
            if (r.ok) FluteStudio.app.select(at.doc, r.added, true);
            return r.added;
        });
    }, type);
}

async function showStructure(page, tab = 'structure') {
    await page.evaluate(() => FluteStudio.app.select(null));
    await page.click('[data-studio-tab="' + tab + '"]');
    await page.locator('[data-studio-structure]').waitFor({ state: 'visible' });
}

const rows = (page, key) => page.evaluate((k) => [...document.querySelectorAll('[role="treeitem"]')]
    .filter((r) => r.dataset.doc === k).map((r) => r.dataset.id), key);

run('structure', async ({ page, canvas, seed }) => {
    await seed(['hero', 'faq', 'cta-banner']);
    const key = await page.evaluate(PAGE);
    // Top navigation: the theme still renders the sidebar zone, but Structure leaves it out.
    const top = await page.evaluate(() => (FluteStudio.store.get().frame || FluteStudio.boot.frame.values)['header.layout'] === 'top');
    const order = [...new Set(await page.evaluate(() => FluteStudio.store.get().order))].filter((k) => !(top && k === 'zone:shell.sidebar'));
    const t = (k) => page.evaluate((x) => FluteStudio.t(x), k);
    const pageHeadings = await page.locator('.studio-tree__heading').allTextContents();
    check(pageHeadings.length === order.filter((k) => k.startsWith('page:')).length && pageHeadings.includes(await t('groups.page')), 'Page tab: only the page group');
    await page.click('[data-studio-tab="site"]');
    const headings = await page.locator('[data-open] .studio-tree__title').allTextContents();
    console.log('  order', order.join(), '→', pageHeadings.concat(headings).join(' / '));
    check(headings.length === order.filter((k) => !k.startsWith('page:')).length, 'Site tab: one row per zone');
    await page.click('[data-studio-tab="structure"]');
    for (const [zone, label] of [['zone:shell.header', 'groups.header'], ['zone:shell.sidebar', 'groups.sidebar'], ['zone:shell.footer', 'groups.footer']]) {
        if (order.includes(zone)) check(headings.includes(await t(label)), label + ' group present on the Site tab');
    }
    check((await rows(page, key)).join() === (await outline(page)).map((b) => b.id).join(), 'page rows follow the outline');
    const icons = await page.locator('[role="treeitem"][data-doc="' + key + '"] > .studio-tree__row .studio-tree__icon').evaluateAll((n) => n.map((x) => x.tagName.toLowerCase()));
    check(icons.join() === 'svg,svg,svg', 'rows carry the type icon');

    const hero = (await outline(page))[0].id;
    const eye = page.locator('.studio-tree__row[data-id="' + hero + '"] [data-action="toggle"]');
    await change(page, () => eye.click());
    check((await outline(page))[0].hidden === true, 'eye hides the block');
    check(await page.locator('.studio-tree__row[data-id="' + hero + '"] .studio-tree__muted').textContent() === await t('groups.hidden'), 'hidden row says Скрыт');
    await change(page, () => eye.click());
    check((await outline(page))[0].hidden === false, 'eye shows it again');

    const item = page.locator('[role="treeitem"][data-id="' + hero + '"]');
    check(await item.getAttribute('tabindex') === '0' && await item.getAttribute('aria-keyshortcuts') === 'H', 'first row is the tab stop and announces H');
    await item.focus();
    await change(page, () => page.keyboard.press('h'));
    check((await outline(page))[0].hidden === true, 'H on the focused row hides the block');
    await page.locator('[role="treeitem"][data-id="' + hero + '"]').focus();
    await change(page, () => page.keyboard.press('h'));
    check((await outline(page))[0].hidden === false, 'H again shows it');
    await page.locator('[role="treeitem"][data-id="' + hero + '"]').focus();
    await page.keyboard.press('ArrowDown');
    const second = (await outline(page))[1].id;
    check(await page.evaluate(() => document.activeElement.dataset.id) === second, 'ArrowDown moves focus to the next row');
    check((await outline(page))[0].id === hero, 'ArrowDown in the tree does not move the block');

    const bad = await page.evaluate(() => [...document.querySelectorAll('.studio-tree [role="tree"], .studio-tree [role="group"]')].flatMap((list) => [...list.children]
        .filter((c) => !['treeitem', 'none'].includes(c.getAttribute('role')))).length
        + [...document.querySelectorAll('.studio-tree [role="group"]')].filter((g) => g.parentElement.getAttribute('role') !== 'treeitem').length
        + document.querySelectorAll('.studio-tree [role="tree"] [tabindex="0"]:not([role="treeitem"])').length);
    check(bad === 0, 'tree/group children are treeitems only');

    await stubPalette(page);
    try {
        await page.locator('[data-add="' + key + '"]').click();
        const at = await page.evaluate(() => window.__opened);
        check(at && at.doc === key && at.parent === '', '"+ Добавить блок" opens the palette for the page end');
        const before = (await outline(page)).length;
        const mark = await paintMark(page);
        const added = await pick(page, 'faq');
        await painted(page, mark);
        const ids = (await outline(page)).map((b) => b.id);
        check(ids.length === before + 1 && ids[ids.length - 1] === added, 'the new block is last');
        check(await page.locator('[role="treeitem"][data-id="' + added + '"]').getAttribute('aria-selected') === 'true', 'its row is selected');
    } finally {
        await restorePalette(page);
    }

    await showStructure(page);
    const start = (await outline(page)).map((b) => b.id);
    const last = start[start.length - 1];
    await change(page, () => page.dragAndDrop('.studio-tree__row[data-id="' + last + '"]', '.studio-tree__row[data-id="' + start[0] + '"]', { targetPosition: { x: 40, y: 2 } }));
    const moved = (await outline(page)).map((b) => b.id);
    check(moved.join() === [last].concat(start.slice(0, -1)).join(), 'drag puts the last block first in the store: ' + start.join() + ' → ' + moved.join());
    const drawn = await canvas.locator('[data-fs-page] [data-fs-id]').evaluateAll((n) => n.map((x) => x.getAttribute('data-fs-id')));
    check(drawn.filter((id) => moved.includes(id)).join() === moved.join(), 'canvas order follows');
    check((await rows(page, key)).join() === moved.join(), 'tree order follows');

    await change(page, () => page.keyboard.press('Meta+z'));
    check((await outline(page)).map((b) => b.id).join() === start.join(), 'Meta+Z restores the order');

    const zone = order.find((k) => k === 'zone:shell.footer') || order.find((k) => k.startsWith('zone:') && k.includes('footer')) || order.find((k) => k.startsWith('zone:'));
    if (!zone) return console.log('  skip zone check: the canvas reported no zone');
    const was = await page.evaluate((k) => ({ dirty: FluteStudio.store.doc(k).dirty, revision: FluteStudio.store.doc(k).revision }), zone);
    await showStructure(page, 'site');
    await page.click('[data-open="' + zone + '"]');
    await stubPalette(page);
    let added = null;
    try {
        await page.locator('[data-add="' + zone + '"]').click();
        check((await page.evaluate(() => window.__opened)).doc === zone, '"+ Добавить блок" under ' + zone + ' targets the zone');
        added = await pick(page, 'faq');
        check(!!added, 'block added to ' + zone);
        await canvas.locator('[data-fs-zone="' + zone.slice(5) + '"] [data-fs-id="' + added + '"]').first().waitFor({ timeout: 10000 });
        check(true, 'it renders inside the zone on the canvas');
        check((await rows(page, zone)).includes(added), 'and shows in the zone group');
    } finally {
        await restorePalette(page);
        if (added) {
            await page.evaluate(() => FluteStudio.history.undo());
            await page.evaluate(() => FluteStudio.ops.idle());
            const now = await page.evaluate((k) => FluteStudio.store.doc(k), zone);
            check(!now.blocks.some((b) => b.id === added) && now.dirty === was.dirty, 'zone undo: block gone, dirty back to ' + was.dirty + ' (rev ' + was.revision + ' → ' + now.revision + ')');
        }
    }

    // A header block deleted comes back with the island's «Отменить» and with ⌘Z alike, in the layers and on the canvas.
    const header = 'zone:shell.header';
    if (!order.includes(header)) return console.log('  skip header undo: the canvas reported no header zone');
    await showStructure(page, 'site');
    if (await page.locator('[data-studio-structure] [data-back]').count()) await page.click('[data-studio-structure] [data-back]');
    await page.click('[data-open="' + header + '"]');
    const target = await page.evaluate(([k, ids]) => ids.find((id) => {
        const block = FluteStudio.store.block(k, id);
        return block && block.type !== 'shell.widgets';
    }) || null, [header, await rows(page, header)]);
    if (!target) return console.log('  skip header undo: no header block in the layers');
    const inLayers = (on) => page.waitForFunction(([k, id, want]) => [...document.querySelectorAll('[role="treeitem"]')]
        .some((r) => r.dataset.doc === k && r.dataset.id === id) === want, [header, target, on], { timeout: 15000 }).then(() => true, () => false);
    const onCanvas = (on) => canvas.locator('[data-fs-zone="shell.header"] [data-fs-id="' + target + '"]').first()
        .waitFor({ state: on ? 'attached' : 'detached', timeout: 15000 }).then(() => true, () => false);
    const kept = await page.evaluate((k) => FluteStudio.store.doc(k).revision, header);
    try {
        for (const how of ['island', 'Meta+z']) {
            await page.evaluate(([k, id]) => FluteStudio.app.select(k, id, true), [header, target]);
            await page.evaluate(() => document.activeElement && document.activeElement.blur());
            await page.keyboard.press('Delete');
            await page.waitForFunction(([k, id]) => !FluteStudio.store.block(k, id), [header, target]);
            check((await inLayers(false)) && (await onCanvas(false)), 'header block ' + target + ' deleted (' + how + ' run)');
            if (how === 'island') {
                const action = page.locator('[data-studio-island-action]:visible');
                check(/Отменить|Undo/.test(await action.innerText()), 'the island offers «' + (await action.innerText()) + '»');
                await action.click();
            } else await page.keyboard.press(how);
            await page.waitForFunction(([k, id]) => !!FluteStudio.store.block(k, id), [header, target], { timeout: 15000 });
            check(await inLayers(true), 'undo by ' + how + ': the block is back in the layers');
            check(await onCanvas(true), 'undo by ' + how + ': the block is back on the canvas');
        }
    } finally {
        // A failed undo must not leave the site's header without the block: put the zone draft back by its journal.
        const back = await page.evaluate(([k, id, to]) => FluteStudio.ops.idle().then(() => FluteStudio.store.block(k, id)
            ? { ok: true }
            : FluteStudio.ops.rewind(k, to, FluteStudio.store.doc(k).revision)), [header, target, kept]).catch((e) => ({ ok: false, status: String(e) }));
        if (!back.ok) console.warn('  header draft not put back to', kept, back.status);
    }
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
