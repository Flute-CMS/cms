'use strict';
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { run, check, outline, change } = require('./harness.cjs');

const types = async (page) => (await outline(page)).map((b) => b.type).join();
const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';

run('keys', async ({ page, canvas, seed }) => {
    await seed(['hero', 'faq', 'cta-banner']);

    for (const where of ['shell', 'canvas']) {
        const faq = (await outline(page)).find((b) => b.type === 'faq').id;
        const block = canvas.locator('[data-fs-id="' + faq + '"]');
        await block.click({ position: { x: 30, y: 20 } });
        await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, faq);
        await canvas.locator('.studio-ov__sel').waitFor({ state: 'visible' });
        if (where === 'shell') await page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });
        if (where === 'canvas') check(await page.evaluate(() => document.activeElement.tagName) === 'IFRAME', 'focus is in the canvas');
        const press = (key) => page.keyboard.press(key);
        const tag = ' (' + where + ')';

        await change(page, () => press('ArrowUp'));
        check((await types(page)) === 'faq,hero,cta-banner', 'ArrowUp moves faq up' + tag + ': ' + (await types(page)));

        await change(page, () => press(MOD + '+d'));
        check((await outline(page)).length === 4, MOD + '+D duplicates' + tag);

        if (where === 'canvas') await canvas.locator('.studio-ov__sel').waitFor({ state: 'visible' });
        await change(page, () => press('Delete'));
        check((await outline(page)).length === 3, 'Delete removes' + tag);

        await change(page, () => press(MOD + '+z'));
        check((await outline(page)).length === 4, MOD + '+Z undoes the delete' + tag);

        await change(page, () => press(MOD + '+Shift+z'));
        check((await outline(page)).length === 3, MOD + '+Shift+Z redoes' + tag);

        await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
        await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
        await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
        check((await types(page)) === 'hero,faq,cta-banner', 'history walks back to the seed' + tag);

        await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, false), faq);
        if (where === 'shell') {
            // An open popover menu owns the keyboard: block keys do nothing, Esc closes only the menu.
            await page.evaluate(() => {
                const menu = Object.assign(document.createElement('div'), { popover: 'auto', textContent: 'menu' });
                menu.id = 'e2e-menu';
                document.body.append(menu);
                menu.showPopover();
            });
            await press('ArrowDown');
            await press('Backspace');
            await page.waitForTimeout(400);
            check((await types(page)) === 'hero,faq,cta-banner', 'keys ignored while a popover menu is open');
            await press('Escape');
            check(!(await page.evaluate(() => document.getElementById('e2e-menu').matches(':popover-open'))) && (await page.evaluate(() => FluteStudio.store.get().selection)) !== null, 'Esc closes the menu, the selection stays');
            await page.evaluate(() => document.getElementById('e2e-menu').remove());
        }
        if (where === 'canvas') await block.click({ position: { x: 30, y: 20 } });
        await press('Escape');
        await page.waitForFunction(() => FluteStudio.store.get().selection === null);
        check((await page.evaluate(() => FluteStudio.store.get().panel)) === 'structure', 'Escape deselects, panel back to structure' + tag);
    }

    const faq = (await outline(page)).find((b) => b.type === 'faq').id;
    await canvas.locator('[data-fs-id="' + faq + '"]').click({ position: { x: 30, y: 20 } });
    await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, faq);
    await change(page, () => page.keyboard.press('h'));
    check((await outline(page)).find((b) => b.id === faq).hidden === true, 'H hides the block (canvas)');
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    await canvas.locator('[data-fs-id="' + faq + '"]').click({ position: { x: 30, y: 20 } });
    await page.keyboard.press('Tab');
    await page.waitForFunction(() => document.activeElement.tagName !== 'IFRAME' && document.activeElement !== document.body, null, { timeout: 3000 }).catch(() => null);
    check(await page.evaluate(() => document.activeElement.tagName !== 'IFRAME' && document.activeElement !== document.body), 'Tab leaves the canvas for the shell: ' + (await page.evaluate(() => document.activeElement.outerHTML.slice(0, 80))));
    await page.evaluate(() => FluteStudio.app.select(null));

    // Undo history is in the database: a cache:clear (deploy, another agent) between an edit and its undo changes nothing.
    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, false), faq);
    await page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });
    await change(page, () => page.keyboard.press('Delete'));
    check((await types(page)) === 'hero,cta-banner', 'Delete before the cache clear');
    execFileSync('php', ['flute', 'cache:clear'], { cwd: path.resolve(__dirname, '../..'), stdio: 'ignore' });
    await change(page, () => page.evaluate(() => FluteStudio.history.undo()));
    check((await types(page)) === 'hero,faq,cta-banner', 'undo works after php flute cache:clear');
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
