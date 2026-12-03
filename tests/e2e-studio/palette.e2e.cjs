'use strict';
const { run, check, outline, change, painted } = require('./harness.cjs');

const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';
const OPEN = '[data-studio-screen="palette"]:not([hidden])';
const ROW = 'E2E row';

run('palette', async ({ page, canvas, seed }) => {
    await seed(['hero']);
    const key = await page.evaluate(() => 'page:' + FluteStudio.boot.page.id);
    const isOpen = () => page.evaluate(() => FluteStudio.palette.isOpen());
    const shown = () => page.evaluate(() => document.querySelectorAll('#studio-palette-rows .studio-palette__row').length);
    const rowTypes = () => page.evaluate(() => [...document.querySelectorAll('#studio-palette-rows .studio-palette__row')].map((r) => FluteStudio.boot.palette[Number(r.id.split('-').pop())]));
    const types = async () => (await outline(page)).map((b) => b.type).join();
    const requested = () => page.evaluate(() => /studio=palette/.test((document.querySelector('.studio-palette-card__frame') || { src: '' }).src));
    const where = () => page.locator('.studio-palette__where').textContent();
    const mark = () => canvas.locator('.studio-ov__mark-label').evaluate((n) => (n.hidden ? '' : n.textContent)).catch(() => '');
    const add = page.locator('[data-add="' + key + '"]');
    const openPage = async () => {
        if (await add.count()) await add.click();
        else await page.evaluate((doc) => FluteStudio.palette.open({ doc }), key);
        await page.locator(OPEN).waitFor();
    };

    const hiddenTypes = await page.evaluate(() => FluteStudio.boot.palette.map((r) => r.type)
        .filter((t) => FluteStudio.boot.types[t] && FluteStudio.boot.types[t].listed === false));
    check(hiddenTypes.length === 0, 'no unlisted generic block in boot.palette (' + (hiddenTypes.join() || 'none') + ')');
    check(await page.evaluate(() => ['ui.text', 'layout.stack'].every((t) => !FluteStudio.boot.types[t] || FluteStudio.boot.types[t].listed === false)), 'superseded ui.text and layout.stack are flagged unlisted');
    check(await page.evaluate(() => ['hero', 'cta-banner', 'ui.heading', 'ui.image'].every((t) => FluteStudio.boot.palette.some((r) => r.type === t && r.category === 'basics'))), 'basic blocks are listed under «Основное»');
    check(await page.evaluate(() => ['faq', 'rich-text'].every((t) => FluteStudio.boot.palette.some((r) => r.type === t))), 'faq and rich-text are listed');
    check(await page.evaluate(() => FluteStudio.boot.types['layout.row'].max > 0), 'boot.types carries the per-block max (layout.row: ' + await page.evaluate(() => FluteStudio.boot.types['layout.row'].max) + ')');
    check(!(await page.locator('[data-studio-palette-card]').evaluate((n) => n.hasAttribute('data-open'))), 'no preview card before a row is hovered');
    const listed = await page.evaluate(() => FluteStudio.boot.palette.find((r) => r.category !== 'shell' && !r.variant) || null);

    // Blocks the site made carry a menu (rename / delete); nothing else does. Writes are pinned by ComponentRenameTest.
    await openPage();
    const owned = await page.evaluate(() => [...document.querySelectorAll('#studio-palette-rows .studio-palette__row')].map((r) => {
        const item = FluteStudio.boot.palette[Number(r.id.split('-').pop())];
        return { component: item.type === 'studio.component' && !!item.preset, menu: !!r.querySelector('[data-studio-palette-own]') };
    }));
    check(owned.every((r) => r.component === r.menu), 'only the site\'s own blocks have a «…» menu (' + owned.filter((r) => r.menu).length + ' rows)');
    if (owned.some((r) => r.menu)) {
        const more = page.locator('#studio-palette-rows [data-studio-palette-own]').first();
        await more.evaluate((n) => n.closest('.studio-palette__row').scrollIntoView({ block: 'center' }));
        await more.click();
        const acts = await page.locator('.studio-palette__own-menu:popover-open [data-studio-palette-own-act]').evaluateAll((n) => n.map((x) => x.dataset.studioPaletteOwnAct));
        check(acts.join() === 'rename,remove' && await isOpen(), 'the menu offers rename and delete and leaves the picker open');
        await page.keyboard.press('Escape');
    }
    await page.evaluate(() => FluteStudio.palette.close());

    // No block in the catalog: the panel offers the modules page instead of a list.
    await page.evaluate(() => { window.__e2ePalette = FluteStudio.boot.palette; FluteStudio.boot.palette = window.__e2ePalette.filter((r) => r.category === 'shell'); });
    await openPage();
    const bare = await page.evaluate(() => {
        const root = document.querySelector('[data-studio-palette]');
        const link = root.querySelector('[data-studio-palette-modules]');
        return {
            flag: root.dataset.empty, shown: !root.querySelector('.studio-palette__empty').hidden, list: root.querySelector('.studio-palette__rows').hidden,
            href: link.getAttribute('href'), target: link.getAttribute('target'), focus: document.activeElement === link,
        };
    });
    check(bare.flag === 'true' && bare.shown && bare.list, 'empty state replaces search and list');
    check(/\/admin\/modules$/.test(bare.href || '') && bare.target === '_blank', '«Открыть модули» opens ' + bare.href + ' in a new tab');
    check(bare.focus, 'focus on «Открыть модули»');
    await page.keyboard.press('Escape');
    check(!(await isOpen()), 'Esc leaves the empty state');
    if (await add.count()) check(await page.evaluate((k) => document.activeElement && document.activeElement.getAttribute('data-add') === k, key), 'Esc returns focus to "+ Добавить блок"');

    await page.evaluate((label) => {
        FluteStudio.boot.palette = window.__e2ePalette.concat([{ type: 'faq', preset: '', variant: '', label, hint: '', icon: '', category: 'content' }]);
    }, ROW);
    await page.evaluate(() => {
        if (FluteStudio.boot.palette.some((r) => r.variant)) return;
        const type = Object.keys(FluteStudio.boot.types).find((t) => FluteStudio.boot.types[t].category !== 'shell' && Object.keys(FluteStudio.boot.types[t].variants || {}).length > 1
            && FluteStudio.boot.palette.some((r) => r.type === t && !r.preset));
        if (type) FluteStudio.boot.palette.push({ type, preset: '', variant: Object.keys(FluteStudio.boot.types[type].variants).find((v) => v !== 'default'), label: 'E2E fork', hint: '', icon: '', category: 'saved' });
    });
    await openPage();
    check(await page.evaluate(() => FluteStudio.store.get().panel === 'palette' && !document.querySelector('[data-studio-palette-card]').closest('[data-studio-panel]')), 'picker is a mode of the left panel, the preview card floats outside it');
    check(await page.evaluate(() => document.activeElement.id === 'studio-palette-input'), 'search has focus');
    check(!!(await where()).trim(), 'header says where the block lands («' + (await where()).trim() + '»)');
    await page.waitForFunction(() => {
        const d = document.querySelector('[data-studio-frame]').contentDocument;
        const label = d && d.querySelector('.studio-ov__mark-label');
        return label && !label.hidden && label.textContent === FluteStudio.t('palette.lands_here');
    }, null, { timeout: 5000 });
    check(true, 'canvas shows the insertion line «' + (await mark()) + '»');
    check(await page.locator('.studio-palette__chips').isVisible() && (await page.locator('.studio-palette__chip').count()) >= 3, 'group chips above the list');

    // Hover → the card fills with the block's starter content.
    const first = page.locator('#studio-palette-rows .studio-palette__row').first();
    const box = await first.boundingBox();
    await page.mouse.move(box.x + 60, box.y + box.height / 2);
    await page.mouse.move(box.x + 64, box.y + box.height / 2);
    await page.locator('[data-studio-palette-card][data-open]').waitFor({ timeout: 3000 });
    check(await requested(), 'preview page loads on intent');
    await page.locator('[data-studio-palette-card][data-ready]').waitFor({ timeout: 20000 });
    const card = await page.evaluate(() => {
        const c = document.querySelector('[data-studio-palette-card]');
        const d = c.querySelector('iframe').contentDocument;
        const on = [...d.querySelectorAll('[data-spp-type]')].filter((n) => !n.hidden);
        return { label: c.querySelector('.studio-palette-card__label').textContent, row: document.querySelector('.studio-palette__row[aria-selected="true"] .studio-palette__label').textContent, on: on.length, box: on[0] && on[0].dataset.sppBox };
    });
    check(card.label === card.row && card.on === 1 && /^[1-9]\d*x[1-9]\d*$/.test(card.box || ''), 'hover shows one card for «' + card.row + '» (' + card.box + ')');

    const all = await shown();
    await page.locator('#studio-palette-input').fill(listed ? listed.label : ROW);
    const few = await shown();
    check(few > 0 && (few < all || all === 1), 'typing narrows ' + all + ' → ' + few);
    check(await page.locator('.studio-palette__chips').isHidden(), 'chips hide while searching');
    await page.locator('#studio-palette-input').fill('zzzz-no-such-block');
    check(await page.locator('.studio-palette__miss').isVisible() && (await page.locator('.studio-palette__miss-title').textContent()).includes('zzzz'), 'no match: line + «Сбросить поиск»');
    await page.locator('[data-studio-palette-clear]').click();
    check(await page.locator('#studio-palette-input').inputValue() === '' && await shown() === all, 'clear search restores the list');
    await page.locator('#studio-palette-input').fill('фото');
    const synonym = (await rowTypes()).map((r) => r.type);
    check(synonym.includes('ui.image'), 'search finds by synonym (' + synonym.join() + ')');
    await page.locator('#studio-palette-input').fill('');
    await page.keyboard.press('Escape');
    for (let i = 0; i < 20 && (await mark()); i++) await page.waitForTimeout(50);
    check(!(await isOpen()) && !(await mark()), 'Esc leaves the picker and clears the line');

    const limit = await page.evaluate((doc) => {
        const was = FluteStudio.boot.limits.page;
        FluteStudio.boot.limits.page = 1;
        const text = FluteStudio.paletteFind.full({ doc });
        FluteStudio.palette.open({ doc });
        const out = { text, shown: !document.querySelector('.studio-palette__full').hidden, off: document.querySelector('#studio-palette-rows .studio-palette__row').getAttribute('aria-disabled') };
        FluteStudio.palette.close();
        FluteStudio.boot.limits.page = was;
        return out;
    }, key);
    check(/1/.test(limit.text) && limit.shown && limit.off === 'true', 'a full page says so up front and disables rows (' + limit.text + ')');

    await openPage();
    await page.locator('#studio-palette-input').fill(ROW);
    check(await page.evaluate((label) => (document.querySelector('.studio-palette__row[aria-selected="true"]') || { textContent: '' }).textContent.includes(label), ROW), 'first match is active');
    await change(page, () => page.keyboard.press('Enter'));
    check((await types()) === 'hero,faq', 'Enter appends the row at the page end (' + (await types()) + ')');
    check(await isOpen() && await page.locator('#studio-palette-input').inputValue() === ROW, 'the picker and its query stay for the next block');
    check(await page.locator('[data-studio-palette-card][data-open]').count() === 0, 'the preview card leaves the block that just landed in sight');
    const rowed = (await outline(page))[1].id;
    check(await page.evaluate((id) => (FluteStudio.store.get().selection || {}).id !== id, rowed), 'the block added in a row is not opened for editing');

    // Shift+Enter is the other way out: the block lands under the one added before and opens in the inspector.
    await change(page, () => page.keyboard.press('Shift+Enter'));
    check((await types()) === 'hero,faq,faq' && !(await isOpen()), 'Shift+Enter inserts and leaves the picker');
    const inserted = (await outline(page))[2].id;
    await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, inserted, { timeout: 5000 });
    check(true, 'the block added with Shift is selected');

    const hero = (await outline(page))[0].id;
    const selectHero = async () => {
        await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, false), hero);
        await page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });
    };
    await selectHero();
    await page.keyboard.press(MOD + '+k');
    await page.locator(OPEN).waitFor();
    await page.locator('#studio-palette-input').fill(ROW);
    await change(page, () => page.keyboard.press('Enter'));
    const chained = (await outline(page))[1].id;
    check((await types()) === 'hero,faq,faq,faq' && await isOpen(), MOD + '+K inserts after the selection and keeps the picker: ' + (await types()));
    // Two presses in one go (a double click does the same): the second waits out the insert on its way.
    await change(page, () => page.evaluate(() => {
        for (let n = 0; n < 2; n++) document.querySelector('#studio-palette-input').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    }));
    await page.evaluate(() => FluteStudio.ops.idle());
    const rows = await outline(page);
    check(rows.length === 5 && rows[1].id === chained && rows[2].type === 'faq', 'the next Enter lands under the block added before, once for a double press');
    // The island's line about the block that landed opens its settings; that ends the row of inserts.
    await page.locator('[data-studio-island-action]:visible').click();
    await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, rows[2].id, { timeout: 5000 });
    check(!(await isOpen()), '«Настроить» on the island opens the last added block and leaves the picker');
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));

    // `/` opens after the selection too.
    await selectHero();
    await page.keyboard.press('/');
    await page.locator(OPEN).waitFor();
    await page.locator('#studio-palette-input').fill(ROW);
    await change(page, () => page.keyboard.press('Shift+Enter'));
    check((await types()) === 'hero,faq,faq,faq' && !(await isOpen()), '/ then Shift+Enter inserts after the selection');
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));

    // The card's own button inserts the highlighted block.
    if (listed) {
        await selectHero();
        await page.keyboard.press(MOD + '+k');
        await page.locator(OPEN).waitFor();
        await page.locator('#studio-palette-input').fill(listed.label);
        const row = page.locator('#studio-palette-rows .studio-palette__row').first();
        const b = await row.boundingBox();
        await page.mouse.move(b.x + 60, b.y + b.height / 2);
        await page.mouse.move(b.x + 64, b.y + b.height / 2);
        await page.locator('[data-studio-palette-card][data-open]').waitFor({ timeout: 3000 });
        await change(page, () => page.locator('[data-studio-palette-add]').click());
        check((await outline(page))[1].type === listed.type, '«Добавить» on the card inserts ' + listed.type + ' after the selection');
        await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    }

    // A canvas "+" opens the picker on its place; another "+" moves the place, the picker stays.
    const plus = async (id) => {
        const r = await canvas.locator('[data-fs-id="' + id + '"]').boundingBox();
        await canvas.locator('[data-fs-id="' + id + '"]').hover({ position: { x: 30, y: Math.max(1, r.height - 4) } });
        await canvas.locator('.studio-ov__add:visible').last().click();
    };
    await plus(hero);
    await page.locator(OPEN).waitFor();
    const one = await where();
    const tail = (await outline(page)).slice(-1)[0].id;
    await plus(tail);
    await page.waitForFunction((w) => document.querySelector('.studio-palette__where').textContent !== w, one, { timeout: 5000 }).catch(() => {});
    check(await isOpen() && (await where()) !== one, 'another canvas "+" moves the target (' + one + ' → ' + (await where()) + ')');
    await plus(hero);
    await page.locator('#studio-palette-input').fill(ROW);
    await change(page, () => page.keyboard.press('Enter'));
    check((await types()) === 'hero,faq,faq,faq' && (await outline(page))[0].id === hero && (await outline(page))[1].id !== rowed, 'canvas "+" inserts after hero (' + (await types()) + ')');
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));

    // A row dragged onto the canvas lands where the guide line is.
    // The row of inserts was opened over the hero's settings: Esc goes back to them, the list is one more step.
    await page.keyboard.press('Escape');
    await page.evaluate(() => FluteStudio.app.select(null));
    await openPage();
    // The canvas went down to the line at the page end: back up, so the hero's lower edge is in sight.
    await page.locator('#studio-palette-input').hover();
    await canvas.locator('body').evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    const dropped = await page.evaluate(async (label) => {
        const input = document.querySelector('#studio-palette-input');
        input.value = label;
        input.dispatchEvent(new Event('input'));
        const row = document.querySelector('#studio-palette-rows .studio-palette__row');
        const dt = new DataTransfer();
        row.dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: dt }));
        const f = document.querySelector('[data-studio-frame]');
        const w = f.contentWindow, d = f.contentDocument;
        const r = d.querySelector('[data-fs-block="hero"]').getBoundingClientRect();
        const x = r.left + r.width / 2, y = r.bottom - 10;
        const at = d.elementFromPoint(x, y);
        const carry = new w.DataTransfer();
        carry.setData('application/x-flute-studio-block', row.id.split('-').pop());
        const over = new w.DragEvent('dragover', { bubbles: true, cancelable: true, clientX: x, clientY: y, dataTransfer: carry });
        at.dispatchEvent(over);
        const guide = !d.querySelector('.studio-ov__guide').hidden;
        at.dispatchEvent(new w.DragEvent('drop', { bubbles: true, cancelable: true, clientX: x, clientY: y, dataTransfer: carry }));
        row.dispatchEvent(new DragEvent('dragend', { bubbles: true, dataTransfer: dt }));
        return { prevented: over.defaultPrevented, guide };
    }, ROW);
    await page.waitForFunction(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).blocks.filter((b) => !b.parent).length === 4, null, { timeout: 10000 });
    await painted(page);
    check(dropped.prevented && dropped.guide && (await outline(page))[1].type === 'faq', 'a dragged row shows the guide and drops after hero (' + (await types()) + ')');
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));

    // Shell zones: the site-wide draft is shared, so nothing is inserted here.
    const zone = await page.evaluate(() => FluteStudio.store.get().order.find((k) => k.indexOf('zone:shell.header') === 0) || 'zone:shell.header');
    const cats = async (doc) => {
        await page.evaluate((d) => { FluteStudio.palette.close(); FluteStudio.palette.open({ doc: d }); }, doc);
        await page.locator(OPEN).waitFor();
        const list = await rowTypes();
        await page.evaluate(() => FluteStudio.palette.close());
        return [...new Set(list.map((r) => r.category))];
    };
    const shell = await page.evaluate(() => FluteStudio.boot.palette.some((r) => r.category === 'shell'));
    const inZone = await cats(zone);
    const inPage = await cats(key);
    if (shell) check(inZone.includes('shell'), 'shell zone lists shell blocks');
    check(inZone.includes('content'), 'shell zone also offers content blocks (' + inZone.join() + ')');
    check(!inPage.includes('shell'), 'page hides the shell blocks');

    // Previews are cropped to what the block paints; the frame draft is site-wide and is restored in finally.
    const frameState = () => page.evaluate(() => FluteStudio.wire.call('studio.frame', 'state', {}).then((a) => a.events['studio:frame.state']));
    const setLayout = async (value) => {
        const state = await frameState();
        if (state.values['header.layout'] !== value) await page.evaluate((a) => FluteStudio.wire.call('studio.frame', 'update', a), { key: 'header.layout', value, revision: state.revision });
    };
    const shellPreviews = async (layout) => {
        // The preview page renders once per load: reload it so it is drawn under this layout.
        await page.evaluate(() => { const w = document.querySelector('.studio-palette-card__frame').contentWindow; w.document.documentElement.setAttribute('data-e2e-old', ''); w.location.reload(); });
        await page.waitForFunction(() => { const d = document.querySelector('.studio-palette-card__frame').contentDocument; return d && d.readyState === 'complete' && !d.documentElement.hasAttribute('data-e2e-old') && !!d.querySelector('[data-spp-type]'); }, null, { timeout: 20000 });
        // Each shell card shown on its own, as a hover would, and measured.
        const shellCards = await page.evaluate(async () => {
            const frame = document.querySelector('.studio-palette-card__frame');
            const d = frame.contentDocument;
            const out = [];
            for (const c of [...d.querySelectorAll('[data-spp-category="shell"]')]) {
                c.removeAttribute('data-spp-box');
                frame.contentWindow.postMessage({ flute: 'studio', v: 2, type: 'palette-show', data: { key: { type: c.dataset.sppType, preset: c.dataset.sppPreset } } }, location.origin);
                for (let i = 0; i < 60 && !c.hasAttribute('data-spp-box'); i++) await new Promise((r) => setTimeout(r, 50));
                const empty = c.querySelector('.spp__empty');
                out.push({ type: c.dataset.sppType, box: c.dataset.sppBox || '', placeholder: c.hasAttribute('data-spp-empty') && !!empty && empty.getBoundingClientRect().height > 0 && !!empty.textContent.trim() });
            }
            return out;
        });
        const blank = shellCards.filter((c) => !c.placeholder && !/^[1-9]\d*x[1-9]\d*$/.test(c.box)).map((c) => c.type);
        check(shellCards.length > 0 && blank.length === 0, layout + ': no blank shell preview (' + shellCards.length + ' cards, blank: ' + (blank.join() || 'none') + ')');
        const real = shellCards.filter((c) => /^shell\.(logo|nav-menu)$/.test(c.type) && !c.placeholder).map((c) => c.type);
        check(real.length === 2, layout + ': logo and top menu previews render their content (' + (real.join() || 'none') + ')');
    };
    if (shell) {
        const was = (await frameState()).values['header.layout'];
        try {
            for (const layout of ['top', 'side']) {
                await setLayout(layout);
                await shellPreviews('header.layout=' + layout);
            }
        } finally {
            await setLayout(was);
            check((await frameState()).values['header.layout'] === was, 'frame draft back to header.layout=' + was);
            // A frame change reloads the canvas: let that land before the next paint mark.
            await page.waitForFunction(() => { const d = document.querySelector('[data-studio-frame]').contentDocument; return d && d.readyState === 'complete' && !!d.querySelector('[data-fs-page]'); }, null, { timeout: 15000 });
            await painted(page);
        }
    }

    // Zone draft is site-wide: rewound to its revision whatever happens.
    const shellRow = await page.evaluate(() => FluteStudio.boot.palette.find((r) => r.category === 'shell' && !r.variant) || null);
    const zoneDoc = await page.evaluate((z) => { const d = FluteStudio.store.doc(z); return d ? { rev: d.revision, ids: (d.blocks || []).map((b) => b.id).join(), last: (d.blocks || []).filter((b) => !b.parent).slice(-1)[0] } : null; }, zone);
    if (shellRow && zoneDoc && zoneDoc.last) {
        try {
            const near = await page.evaluate((a) => FluteStudio.ops.inspect(a.zone, a.id).then((b) => String((b && b.settings && b.settings.region) || '')), { zone, id: zoneDoc.last.id });
            await page.evaluate((a) => FluteStudio.palette.open({ doc: a.zone, after: a.id }), { zone, id: zoneDoc.last.id });
            await page.locator(OPEN).waitFor();
            // By type: a label can also match a content block listed before it («Логотип» in «Логотипы партнёров»).
            await page.locator('#studio-palette-input').fill(shellRow.type);
            await page.waitForFunction(() => !!document.querySelector('.studio-palette__row[aria-selected="true"]'));
            await page.keyboard.press('Shift+Enter');
            await page.waitForFunction((a) => { const s = FluteStudio.store.get().selection; return s && s.doc === a.zone && s.id !== a.id; }, { zone, id: zoneDoc.last.id }, { timeout: 10000 });
            await page.evaluate(() => FluteStudio.ops.idle());
            const got = await page.evaluate((z) => FluteStudio.ops.inspect(z, FluteStudio.store.get().selection.id).then((b) => ({ type: b && b.type, region: String((b && b.settings && b.settings.region) || '') })), zone);
            check(got.type === shellRow.type && (!near || got.region === near), 'shell block in ' + zone + ' takes its neighbour\'s region (' + (near || 'none') + ' → ' + got.region + ')');
        } finally {
            // The editor's own undo is the cleanup (it also keeps the history stack in step); a direct rewind if that fails.
            const ids = () => page.evaluate((z) => (FluteStudio.store.doc(z).blocks || []).map((b) => b.id).join(), zone);
            if (await page.evaluate((a) => FluteStudio.store.doc(a.zone).revision !== a.rev, { zone, rev: zoneDoc.rev })) {
                await page.evaluate(() => FluteStudio.history.undo().then(() => FluteStudio.ops.idle()));
            }
            if (await ids() !== zoneDoc.ids) await page.evaluate((a) => FluteStudio.ops.rewind(a.zone, a.rev), { zone, rev: zoneDoc.rev });
            check(await ids() === zoneDoc.ids, 'zone draft back to r' + zoneDoc.rev);
            // A shell.* zone repaints by reloading the canvas: let that land before the next paint mark.
            await page.waitForFunction(() => { const d = document.querySelector('[data-studio-frame]').contentDocument; return d && d.readyState === 'complete' && !!d.querySelector('[data-fs-page]'); }, null, { timeout: 15000 });
            await painted(page);
        }
    } else {
        console.log('  skip shell-zone insert (no shell row or empty zone)');
    }

    // A container that takes only its own kind of child (tabs take tabs) says why the list is short or empty.
    // An empty tabs container paints nothing on the canvas, so this add is not waited for as a paint.
    await page.evaluate(() => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'add', { type: 'layout.tabs' }).then(() => FluteStudio.ops.idle()));
    const tabs = (await outline(page)).find((b) => b.type === 'layout.tabs').id;
    const offered = await page.evaluate(async (parent) => {
        await FluteStudio.ops.idle();
        FluteStudio.palette.open({ doc: 'page:' + FluteStudio.boot.page.id, parent });
        for (let i = 0; i < 100 && document.querySelector('.studio-palette__ghost'); i++) await new Promise((r) => setTimeout(r, 50));
        const out = {
            types: [...document.querySelectorAll('#studio-palette-rows .studio-palette__row')].map((r) => FluteStudio.boot.palette[Number(r.id.split('-').pop())].type),
            line: document.querySelector('.studio-palette__only').hidden ? '' : document.querySelector('.studio-palette__only-text').textContent,
        };
        FluteStudio.palette.close();
        return out;
    }, tabs);
    // No core container narrows to a non-empty list: a stand-in answer covers that state.
    const some = await page.evaluate(async () => {
        const S = FluteStudio;
        const key = 'page:' + S.boot.page.id;
        const hero = S.store.doc(key).blocks[0].id;
        const real = S.ops.inspect;
        S.ops.inspect = (d, id) => (id === hero ? Promise.resolve({ type: 'hero', accepts: ['ui.*'] }) : real(d, id));
        S.palette.open({ doc: key, parent: hero });
        for (let i = 0; i < 100 && document.querySelector('.studio-palette__ghost'); i++) await new Promise((r) => setTimeout(r, 50));
        S.ops.inspect = real;
        const out = {
            types: [...document.querySelectorAll('#studio-palette-rows .studio-palette__row')].map((r) => S.boot.palette[Number(r.id.split('-').pop())].type),
            line: document.querySelector('.studio-palette__only').hidden ? '' : document.querySelector('.studio-palette__only-text').textContent,
        };
        S.palette.close();
        return out;
    });
    check(some.types.length > 0 && some.types.every((t) => t.startsWith('ui.')) && !!some.line, 'a narrowed place lists only what fits and says so (' + some.types.length + ' rows: ' + some.line + ')');
    check(offered.types.every((t) => t === 'layout.tab') && !!offered.line,'tabs container offers only tab and says why (' + ([...new Set(offered.types)].join() || 'none') + ': ' + offered.line + ')');

    const fork = await page.evaluate(() => FluteStudio.boot.palette.find((r) => r.variant) || null);
    if (fork) {
        const undo = await page.evaluate(() => FluteStudio.store.get().history.undo);
        await page.evaluate(() => FluteStudio.palette.open({ doc: 'page:' + FluteStudio.boot.page.id }));
        await page.locator('#studio-palette-input').fill(fork.label);
        // By its index: another block may carry the same word in its name («Discord-сервер» for a fork named discord).
        const at = await page.evaluate(() => FluteStudio.boot.palette.findIndex((r) => r.variant));
        await change(page, () => page.locator('#studio-palette-row-' + at).click());
        // The variant step is queued only once the add answers: wait for the history entry, not just the first revision.
        await page.waitForFunction((n) => FluteStudio.store.get().history.undo === n + 1, undo, { timeout: 10000 });
        await page.evaluate(() => FluteStudio.ops.idle());
        const last = (await outline(page)).slice(-1)[0];
        const row = await page.evaluate((id) => FluteStudio.store.block('page:' + FluteStudio.boot.page.id, id), last.id);
        check(last.type === fork.type && row.variant === fork.variant, 'forked variant inserted with its variant');
        check(await page.evaluate(() => FluteStudio.store.get().history.undo) === undo + 1, 'forked insert is one undo step');
        await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    } else {
        console.log('  skip forked variant (none in boot.palette)');
    }

    // The tabs container is a recorded step: undo compares against the entry's own revision, so a write
    // left out of the history would make every older entry stale.
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    check((await types()) === 'hero,faq', 'undo removes the inserted block (' + (await types()) + ')');
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
