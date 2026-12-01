'use strict';
const { run, check, outline, change } = require('./harness.cjs');

run('canvas', async ({ page, canvas, seed }) => {
    // The empty page: one start group in its middle (a line, «Add block», the other ways in), no card over the footer.
    const start = canvas.locator('.studio-ov__start');
    await start.waitFor({ state: 'visible' });
    const centred = await start.evaluate((g) => {
        const a = g.getBoundingClientRect();
        const b = document.querySelector('[data-fs-page]').getBoundingClientRect();
        return Math.abs(a.left + a.width / 2 - (b.left + b.width / 2)) < 4 && a.top > b.top && a.bottom < b.bottom;
    });
    check(centred && await start.locator('p').textContent() !== '' && await start.locator('.studio-ov__add').count() === 1,
        'the empty page shows one start group, centred in it');
    check(await page.locator('[data-studio-empty]').count() === 0, 'no empty-page card floats in the shell');
    const ways = await start.locator('.studio-ov__start-way').count();
    check(ways === (await page.evaluate(() => (FluteStudio.boot.starters || []).length > 0)) + (await page.evaluate(() => !!FluteStudio.boot.ai)),
        'it offers a template and the assistant only when they can be taken (' + ways + ')');

    await seed(['hero', 'faq', 'cta-banner']);
    check(!(await start.isVisible()), 'the start group leaves once the page has blocks');
    const faq = (await outline(page)).find((b) => b.type === 'faq').id;
    const block = canvas.locator('[data-fs-id="' + faq + '"]');

    await block.hover({ position: { x: 30, y: 20 } });
    await canvas.locator('.studio-ov__hover').waitFor({ state: 'visible' });
    check(true, 'hover outline on the canvas');
    check((await page.evaluate(() => FluteStudio.store.get().hover)).id === faq, 'store hover follows the canvas');

    await block.click({ position: { x: 30, y: 20 } });
    await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, faq);
    check(true, 'click selects the block in the store');
    check(await page.locator('[data-studio-inspector]').isVisible() && !(await page.locator('[data-studio-structure]').isVisible()), 'panel shows the inspector');
    check(await page.locator('[data-studio-tab="structure"][aria-selected="true"]').isVisible(), 'the rail stays and marks the page tab');
    await canvas.locator('.studio-ov__bar').waitFor({ state: 'visible' });

    const button = (op) => canvas.locator('.studio-ov__btn').nth(['up', 'down', 'duplicate', 'toggle', 'remove'].indexOf(op));

    await change(page, () => button('down').click());
    let rows = await outline(page);
    check(rows.map((b) => b.type).join() === 'hero,cta-banner,faq', 'down moves one slot: ' + rows.map((b) => b.type).join());
    const drawn = await canvas.locator('[data-fs-page] [data-fs-id]').evaluateAll((n) => n.map((x) => x.getAttribute('data-fs-block')));
    check(drawn.join() === 'hero,cta-banner,faq', 'canvas order follows: ' + drawn.join());

    await change(page, () => button('up').click());
    check((await outline(page)).map((b) => b.type).join() === 'hero,faq,cta-banner', 'up moves it back');

    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, true), faq);
    await change(page, () => button('duplicate').click());
    rows = await outline(page);
    check(rows.length === 4, 'duplicate gives 4 blocks');
    const copy = rows.find((b) => b.type === 'faq' && b.id !== faq).id;
    check((await page.evaluate(() => FluteStudio.store.get().selection.id)) === copy, 'the copy is selected');

    await change(page, () => button('toggle').click());
    check((await outline(page)).find((b) => b.id === copy).hidden === true, 'toggle hides the block');

    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, true), faq);
    await change(page, () => button('remove').click());
    check((await outline(page)).length === 3, 'remove gives 3 blocks');
    check((await page.evaluate(() => FluteStudio.store.get().selection)) === null, 'removal deselects');
    // The island may show another line first; its Undo action is what is under test.
    const undo = page.locator('[data-studio-island-action]', { hasText: await page.evaluate(() => FluteStudio.t('block.undo')) });
    await undo.waitFor({ state: 'visible' });
    await change(page, () => undo.click());
    check((await outline(page)).some((b) => b.id === faq), 'toast undo brings the removed block back (same id)');

    const top = await canvas.locator('[data-fs-zone^="shell."] [data-fs-id]').evaluateAll((list) => {
        const box = (n) => { const r = n.getBoundingClientRect(); if (r.height || getComputedStyle(n).display !== 'contents') return r; return n.firstElementChild ? n.firstElementChild.getBoundingClientRect() : r; };
        const hit = list.find((n) => { const r = box(n); return r.height > 0 && r.height < 80 && r.top < 30; });
        return hit ? { doc: 'zone:' + hit.closest('[data-fs-zone]').getAttribute('data-fs-zone'), id: hit.getAttribute('data-fs-id') } : null;
    });
    if (top) {
        await page.evaluate((t) => FluteStudio.app.select(t.doc, t.id), top);
        await canvas.locator('.studio-ov__bar').waitFor({ state: 'visible' });
        await page.waitForTimeout(200);
        const boxes = await canvas.locator('.studio-ov').evaluate((ov) => {
            const r = (s) => { const n = ov.querySelector(s); return n && !n.hidden ? n.getBoundingClientRect().toJSON() : null; };
            return { sel: r('.studio-ov__sel'), bar: r('.studio-ov__bar'), label: r('.studio-ov__label') };
        });
        const meets = (a, b) => !!a && !!b && a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
        check(!meets(boxes.bar, boxes.sel) && !meets(boxes.label, boxes.sel), 'chrome of a short top block stays off it: ' + JSON.stringify(boxes));
        await page.evaluate(() => FluteStudio.app.select(null));
    } else console.log('skip short top block: none in this theme');

    // An in-place edit keeps every block id: only the paint stamp tells that the new render is in.
    const hero = (await outline(page)).find((b) => b.type === 'hero').id;
    const title = 'E2E title ' + Date.now();
    await canvas.locator('[data-fs-page] > [data-fs-id]').evaluateAll((nodes) => nodes.forEach((n) => { n.__e2eOld = true; }));
    await change(page, () => page.evaluate(([id, t]) => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'settings', { section: id, settings: { title: t } }), [hero, title]));
    check((await canvas.locator('[data-fs-id="' + hero + '"]').innerText()).includes(title), 'change() waits for the in-place repaint');
    // The blocks that did not change keep their nodes, so nothing around the edited one is laid out again.
    const kept = await canvas.locator('[data-fs-page] > [data-fs-id]').evaluateAll((nodes) => nodes.filter((n) => n.__e2eOld).map((n) => n.getAttribute('data-fs-id')));
    check(kept.length === (await outline(page)).filter((b) => !b.hidden).length - 1 && !kept.includes(hero), 'a repaint replaces only the edited block (' + kept.length + ' kept)');

    const faqBox = await block.boundingBox();
    await block.hover({ position: { x: 30, y: faqBox.height / 2 } });
    await canvas.locator('.studio-ov__hover').waitFor({ state: 'visible' });
    const edgeAdd = canvas.locator('.studio-ov__add:not(.studio-ov__add--empty):not(.studio-ov__add--sel)');
    check(!(await canvas.locator('.studio-ov__line').isVisible()) && !(await edgeAdd.isVisible()), 'no "+" mid-block');
    await block.hover({ position: { x: 30, y: faqBox.height - 4 } });
    await canvas.locator('.studio-ov__line').waitFor({ state: 'visible' });
    const edge = await edgeAdd.evaluate((n) => { const r = n.getBoundingClientRect(); return r.top + r.height / 2; });
    check((await edgeAdd.getAttribute('data-tip')) !== '', 'the edge "+" has a tooltip');
    check(Math.abs(edge - (await block.evaluate((n) => n.getBoundingClientRect().bottom))) < 2, '"+" line and button on faq\'s bottom edge');

    // The selected block always offers "+" on its top and bottom edges.
    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, true), faq);
    const own = canvas.locator('.studio-ov__add--sel');
    await own.first().waitFor({ state: 'visible' });
    const mids = await own.evaluateAll((list) => list.filter((n) => !n.hidden).map((n) => { const r = n.getBoundingClientRect(); return r.top + r.height / 2; }));
    const faqRect = await block.evaluate((n) => n.getBoundingClientRect().toJSON());
    check(mids.length === 2 && Math.abs(mids[0] - faqRect.top) < 2 && Math.abs(mids[1] - faqRect.bottom) < 2, '"+" above and below the selected block: ' + JSON.stringify([mids, faqRect.top, faqRect.bottom]));

    // On a narrow block the toolbar sits on the top edge: the "+" moves aside, every button stays clickable.
    await page.evaluate(() => FluteStudio.store.set({ device: 390 }));
    await page.waitForTimeout(400);
    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, true), hero);
    await page.waitForTimeout(400);
    const reachable = await canvas.locator('.studio-ov__bar').evaluate((bar) => [...bar.querySelectorAll('.studio-ov__btn')].every((b) => {
        const r = b.getBoundingClientRect();
        return b.contains(document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2));
    }));
    check(reachable, 'phone mode: no "+" over the toolbar buttons');
    await page.evaluate(() => { FluteStudio.store.set({ device: FluteStudio.boot.devices[0] }); FluteStudio.app.select(null); });
    await page.waitForTimeout(400);

    const box = await canvas.locator('[data-fs-id="' + hero + '"]').boundingBox();
    await canvas.locator('[data-fs-id="' + hero + '"]').hover({ position: { x: 30, y: box.height - 4 } });
    const adds = canvas.locator('.studio-ov__add:visible');
    await adds.first().waitFor({ state: 'visible' });
    const real = await page.evaluate(() => !!FluteStudio.palette);
    if (!real) {
        // Stand-in palette: records the target so the placement resolver is checked end to end.
        await page.evaluate(() => { FluteStudio.palette = { open: (at) => { window.__opened = at; }, close() {}, isOpen: () => false }; });
    }
    await adds.last().click();
    if (real) {
        await page.locator('[data-studio-screen="palette"]:not([hidden])').waitFor();
        check(true, '"+" opens the palette');
        return;
    }
    const at = await page.waitForFunction(() => window.__opened).then((h) => h.jsonValue());
    check(at.after === hero && at.anchor && at.anchor.y > 0, '"+" under hero asks for a block after it');
    await change(page, () => page.evaluate((target) => {
        const key = 'page:' + FluteStudio.boot.page.id;
        return FluteStudio.ops.apply(key, 'add', Object.assign({ type: 'faq' }, FluteStudio.ops.place(key, target)))
            .then((result) => { window.__added = result.added; });
    }, { parent: at.parent, after: '', before: at.before }));
    check((await outline(page))[1].id === (await page.evaluate(() => window.__added)), 'placed block lands right after hero');
    await page.evaluate(() => { delete FluteStudio.palette; });
}, { ownPage: true })
    .then(() => run('canvas inline text', async ({ page, canvas, seed }) => {
        await seed(['hero', 'faq']);
        const key = await page.evaluate(() => 'page:' + FluteStudio.boot.page.id);
        const rows = await outline(page);
        const hero = rows.find((b) => b.type === 'hero').id;
        const faq = rows.find((b) => b.type === 'faq').id;
        const settings = (id) => page.evaluate(([k, s]) => FluteStudio.ops.inspect(k, s).then((b) => b.settings), [key, id]);
        const block = canvas.locator('[data-fs-id="' + hero + '"]');
        const title = block.locator('[data-fs-slot="title"]').first();
        const was = (await settings(hero)).title;

        // A double-click on an unselected block selects it and still opens its text.
        await title.dblclick();
        await canvas.locator('[data-studio-editing]').waitFor();
        check(await canvas.locator('[data-studio-editing]').evaluate((n) => n.getAttribute('contenteditable')) === 'plaintext-only', 'double-click makes the title editable in place');
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('Inline title');
        const typed = await title.innerText();
        check(typed === 'Inline title', 'typing changes the canvas text: ' + JSON.stringify(typed));
        await page.keyboard.press('Escape');
        check((await title.innerText()) === was && (await page.evaluate(() => FluteStudio.store.get().selection.id)) === hero, 'Esc puts the text back, the block stays selected');

        check(await title.evaluate((n) => n.hasAttribute('data-studio-editable')), 'after Esc the title is still offered for editing');

        const depth = await page.evaluate(() => FluteStudio.history.size().undo);
        await title.dblclick();
        await canvas.locator('[data-studio-editing]').waitFor();
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('Inline title');
        await change(page, () => page.keyboard.press('Enter'));
        check((await settings(hero)).title === 'Inline title', 'Enter saves the title setting');
        check((await page.evaluate(() => FluteStudio.history.size().undo)) === depth + 1, 'one edit, one undo step');
        check((await page.locator('[data-studio-field="title"] input').inputValue()) === 'Inline title', 'the inspector field follows');

        // A list item's text: the whole list is patched with that one item changed.
        await canvas.locator('[data-fs-id="' + faq + '"]').click({ position: { x: 20, y: 10 } });
        await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, faq);
        const items = (await settings(faq)).items;
        const question = canvas.locator('[data-fs-id="' + faq + '"]').getByText(items[1].question, { exact: true });
        await question.dblclick();
        await canvas.locator('[data-studio-editing]').waitFor();
        await page.keyboard.press('End');
        await page.keyboard.type(' X');
        await change(page, () => page.keyboard.press('Enter'));
        const now = (await settings(faq)).items;
        check(now[1].question.endsWith(' X') && now[0].question === items[0].question && now.length === items.length, 'a list item text changes only that item');

        await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
        check((await settings(faq)).items[1].question === items[1].question, 'undo brings the item text back');

        // The first edit after a load: a block the page's own script changed since (here: an attribute) keeps its node too.
        await page.reload();
        await page.waitForFunction(() => window.FluteStudio && FluteStudio.store && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
        await canvas.locator('[data-fs-page][data-studio-primed]').waitFor({ timeout: 15000 });
        await canvas.locator('[data-fs-page] > [data-fs-id]').evaluateAll((nodes) => nodes.forEach((n) => { n.__e2eOld = true; n.setAttribute('data-e2e-touched', ''); }));
        await change(page, () => page.evaluate((id) => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'settings', { section: id, settings: { title: 'First edit' } }), hero));
        const stayed = await canvas.locator('[data-fs-page] > [data-fs-id]').evaluateAll((nodes) => nodes.filter((n) => n.__e2eOld).map((n) => n.getAttribute('data-fs-id')));
        check(stayed.join() === faq, 'the first repaint after a load replaces only the edited block (kept: ' + stayed.length + ')');
    }, { ownPage: true }))
    .catch((e) => { console.error(e); process.exit(1); });
