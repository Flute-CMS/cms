'use strict';
const { run, check, change, shot } = require('./harness.cjs');

const tree = (page) => page.evaluate(() => {
    const blocks = FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).blocks;
    const word = (b) => (b.type === 'layout.row' ? 'row' : b.type === 'layout.stack' ? 'stack' : b.type);
    const under = (parent) => blocks.filter((b) => (b.parent || '') === parent)
        .map((b) => (b.type.indexOf('layout.') === 0 ? word(b) + '(' + under(b.id) + ')' : word(b))).join(' ');
    return under('');
});

run('columns', async ({ page, canvas, seed }) => {
    await seed(['hero', 'faq', 'cta-banner']);
    // Endless animations (spinners) never settle: only the glide is waited for.
    const box = async (type) => {
        await canvas.locator('html').evaluate(() => Promise.all(document.getAnimations()
            .filter((a) => a.playState === 'running' && a.effect && Number.isFinite(a.effect.getComputedTiming().endTime))
            .map((a) => a.finished.catch(() => null))));
        return canvas.locator('[data-fs-page] [data-fs-block="' + type + '"]').first().boundingBox();
    };

    /** Presses in the middle of `from`, releases at a point of `to` given as shares of its box. */
    async function drag(from, to, fx, fy, mid) {
        await canvas.locator('[data-fs-page] [data-fs-block="' + to + '"]').first().evaluate((el) => el.scrollIntoView({ block: 'center' }));
        const view = await page.locator('[data-studio-frame]').boundingBox();
        const a = await box(from);
        const b = await box(to);
        // A tall block is pressed where it shows in the frame.
        const y = Math.max(Math.max(a.y, view.y) + 8, Math.min(a.y + a.height / 2, view.y + view.height - 30));
        await page.mouse.move(a.x + a.width / 2, y);
        await page.mouse.down();
        await page.mouse.move(a.x + a.width / 2 + 20, y + 12, { steps: 4 });
        await page.mouse.move(b.x + b.width * fx, b.y + b.height * fy, { steps: 8 });
        if (mid) await mid();
        await page.mouse.up();
    }

    // The drag hint comes after the add one: start clean with that one learned.
    await page.evaluate(() => { FluteStudio.hints.reset(); FluteStudio.hints.done('add'); });
    await canvas.locator('[data-fs-page] [data-fs-block="faq"]').first().click({ position: { x: 20, y: 10 } });
    await canvas.locator('.studio-ov__hint').waitFor({ state: 'visible' });
    check(await canvas.locator('.studio-ov__bar [data-studio-grip]').isVisible(), 'the toolbar has a grip and the hint shows');
    await page.waitForTimeout(300);
    await shot(page, 'columns-hint');

    await change(page, () => drag('cta-banner', 'faq', 0.95, 0.5, async () => {
        await canvas.locator('.studio-ov__guide--upright').waitFor({ state: 'visible' });
        await canvas.locator('.studio-ov__card').waitFor({ state: 'visible' });
        await page.waitForTimeout(200);
        await shot(page, 'columns-guide');
    }));
    check((await tree(page)) === 'hero row(stack(faq) stack(cta-banner))', 'a side drop makes two columns: ' + (await tree(page)));
    let faq = await box('faq');
    let cta = await box('cta-banner');
    check(cta.x >= faq.x + faq.width - 1 && Math.abs(cta.y - faq.y) < 4, 'the two blocks sit side by side');
    await shot(page, 'columns-made');
    const split = canvas.locator('.studio-ov__split');
    await canvas.locator('[data-fs-page] [data-fs-block="faq"]').first().hover({ position: { x: 20, y: 10 } });
    await split.waitFor({ state: 'visible' });
    const grip = await split.boundingBox();
    const whole = await box('layout.row');
    await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2);
    await page.mouse.down();
    await page.mouse.move(whole.x + whole.width * 0.68, grip.y + grip.height / 2, { steps: 6 });
    await page.waitForTimeout(100);
    await shot(page, 'columns-split');
    await change(page, () => page.mouse.up());
    const ratio = await canvas.locator('[data-fs-page] .fs-row').first().getAttribute('data-fs-ratio');
    await page.waitForTimeout(450);
    faq = await box('faq');
    check(ratio === '70-30' && Math.abs(faq.width / whole.width - 0.7) < 0.04, 'dragging the divider makes 70 / 30: ' + ratio);
    // The same ratio set from outside the canvas (the inspector's op) glides after its repaint.
    await canvas.locator('html').evaluate(() => { window.__glides = 0; document.addEventListener('studio:zone-painted', () => setTimeout(() => { const row = document.querySelector('[data-fs-page] .fs-row'); window.__glides += row ? row.getAnimations().length : 0; }, 0)); });
    await change(page, () => page.evaluate(() => { const row = FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).blocks.find((b) => b.type === 'layout.row'); return FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'settings', { section: row.id, settings: { ratio: '30-70' } }); }));
    await page.waitForTimeout(100);
    check((await canvas.locator('html').evaluate(() => window.__glides)) > 0, 'a ratio set in the inspector glides on the canvas');
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));

    await page.evaluate(() => FluteStudio.app.select(null));
    const names = await page.evaluate(() => FluteStudio.boot.types['layout.row'].label + '|' + FluteStudio.t('groups.column') + '|');
    check((await page.locator('[data-studio-structure] .studio-tree__title').allTextContents()).join('|').includes(names), 'the tree names the row and its columns (' + names + ')');
    await shot(page, 'columns-tree');
    await page.locator('[data-studio-device]').last().click();
    await page.waitForFunction(() => document.querySelector('[data-studio-frame]').getBoundingClientRect().width < 500);
    await page.waitForTimeout(400);
    faq = await box('faq');
    cta = await box('cta-banner');
    check(cta.y > faq.y + faq.height - 1, 'on a phone the columns stack');
    await shot(page, 'columns-phone');
    await page.locator('[data-studio-device]').first().click();
    await page.waitForFunction(() => document.querySelector('[data-studio-frame]').getBoundingClientRect().width > 900);
    await page.waitForTimeout(400);

    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    check((await tree(page)) === 'hero faq cta-banner', 'one undo takes the columns apart: ' + (await tree(page)));
    await change(page, () => page.evaluate(() => FluteStudio.history.redo()));

    await change(page, () => drag('hero', 'faq', 0.5, 0.8, async () => { await page.waitForTimeout(350); await shot(page, 'columns-move'); }));
    check((await tree(page)) === 'row(stack(faq hero) stack(cta-banner))', 'a bottom drop lands in the column: ' + (await tree(page)));

    await change(page, () => drag('cta-banner', 'layout.row', 0.5, 0.004));
    check((await tree(page)) === 'cta-banner faq hero', 'leaving at the outer edge dissolves the row: ' + (await tree(page)));

    check(await page.evaluate(() => FluteStudio.boot.palette.some((row) => row.type === 'layout.row')), 'the palette lists the columns block');
    await page.evaluate(() => FluteStudio.app.select(null));
    await page.evaluate(() => FluteStudio.palette.open({ doc: 'page:' + FluteStudio.boot.page.id }));
    await page.locator('[data-studio-screen="palette"]:not([hidden])').waitFor();
    // The search also matches the block type: the same text whatever the editor's language.
    await page.keyboard.type('layout.row');
    await page.waitForTimeout(500);
    await shot(page, 'columns-palette');
    await change(page, () => page.keyboard.press('Enter'));
    check((await tree(page)) === 'cta-banner faq hero row(stack() stack())', 'picked from the palette it comes with two empty columns: ' + (await tree(page)));
    await page.evaluate(() => FluteStudio.app.select(null));
    const pills = canvas.locator('.studio-ov__add--empty:visible');
    await pills.first().waitFor();
    check((await pills.count()) === 2, 'each empty column offers «Add block»');
    await canvas.locator('[data-fs-page] [data-fs-block="layout.row"]').first().evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await page.waitForTimeout(300);
    await shot(page, 'columns-empty');
    await pills.first().click();
    await page.locator('[data-studio-screen="palette"]:not([hidden])').waitFor();
    await page.keyboard.type('Text');
    await page.waitForTimeout(500);
    await change(page, () => page.keyboard.press('Enter'));
    const filled = await tree(page);
    check(/row\(stack\([a-z.-]+\) stack\(\)\)$/.test(filled), 'the pill adds into its column: ' + filled);
    const added = filled.match(/row\(stack\(([a-z.-]+)\)/)[1];
    await page.evaluate(() => FluteStudio.app.select(null));
    const empty = await canvas.locator('[data-fs-page] [data-fs-block="layout.stack"]').nth(1).boundingBox();
    const from = await box(added);
    await page.mouse.move(from.x + from.width / 2, from.y + Math.min(from.height / 2, 20));
    await page.mouse.down();
    await page.mouse.move(from.x + from.width / 2 + 30, from.y + 30, { steps: 4 });
    await page.mouse.move(empty.x + empty.width / 2, empty.y + empty.height / 2, { steps: 8 });
    await change(page, () => page.mouse.up());
    check((await tree(page)).endsWith('row(stack() stack(' + added + '))'), 'moved to the other column, both columns stay: ' + (await tree(page)));
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
