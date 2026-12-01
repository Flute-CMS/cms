'use strict';
const { run, check, outline, change } = require('./harness.cjs');

const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';
const NEW = 'E2E inspector title';

run('inspector', async ({ page, canvas, seed }) => {
    await seed(['hero', 'faq', 'rich-text']);
    const rows = await outline(page);
    const hero = rows.find((b) => b.type === 'hero').id;
    const faq = rows.find((b) => b.type === 'faq').id;
    const rich = rows.find((b) => b.type === 'rich-text').id;
    const field = (key) => page.locator('[data-studio-inspector] .studio-inspector__fields > [data-studio-field="' + key + '"]');
    const title = field('title').locator('input');
    const blur = () => page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });
    const rev = () => page.evaluate(() => FluteStudio.ops.idle().then(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).revision));
    const undos = () => page.evaluate(() => FluteStudio.store.get().history.undo);
    const select = (id) => page.evaluate((i) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, i, true), id);

    await canvas.locator('[data-fs-id="' + hero + '"]').click({ position: { x: 30, y: 20 } });
    await title.waitFor({ state: 'visible' });
    const old = await title.inputValue();
    check(old !== '' && old !== NEW, 'title field holds the current title: ' + old);

    const before = await undos();
    await change(page, () => title.fill(NEW));
    await canvas.locator('[data-fs-id="' + hero + '"]', { hasText: NEW }).waitFor();
    check(true, 'typed title shows in the canvas after the debounce + paint');
    check(await title.evaluate((n) => document.activeElement === n), 'typing keeps focus in the field');
    check((await undos()) === before + 1, 'the edit is exactly one history entry');

    await blur();
    await change(page, () => page.keyboard.press(MOD + '+z'));
    await canvas.locator('[data-fs-id="' + hero + '"]', { hasText: old }).waitFor();
    await page.waitForFunction((v) => document.querySelector('[data-studio-inspector] [data-studio-field="title"] input').value === v, old);
    check(true, MOD + '+Z: old title in the canvas and the field');
    await change(page, () => page.keyboard.press(MOD + '+Shift+z'));
    await canvas.locator('[data-fs-id="' + hero + '"]', { hasText: NEW }).waitFor();
    await page.waitForFunction((v) => document.querySelector('[data-studio-inspector] [data-studio-field="title"] input').value === v, NEW);
    check(true, MOD + '+Shift+Z: new title in the canvas and the field');

    let at = await rev();
    await title.fill('');
    await page.waitForTimeout(700);
    check((await rev()) === at, 'emptied required title is not sent');
    check((await title.getAttribute('aria-invalid')) === 'true' && (await field('title').locator('[data-studio-field-error]').isVisible()), 'it is marked invalid with a message');
    await change(page, () => title.fill(NEW + '!'));
    check((await title.getAttribute('aria-invalid')) === null, 'a valid value clears the mark');

    const link = field('cta_url').locator('input');
    at = await rev();
    await link.fill('javascript:alert(1)');
    await page.waitForFunction(() => {
        const box = document.querySelector('[data-studio-inspector] [data-studio-field="cta_url"] [data-studio-field-error]');
        return box && !box.hidden && box.textContent.trim() !== '';
    }, null, { timeout: 10000 });
    check((await link.getAttribute('aria-invalid')) === 'true' && (await link.inputValue()) === 'javascript:alert(1)', 'a link that will not open is refused at the field, value kept: ' + (await field('cta_url').locator('[data-studio-field-error]').textContent()));
    check((await rev()) === at, 'the refused value changed nothing');
    await link.fill('');
    await page.waitForTimeout(700);
    await page.keyboard.press('Escape');
    check(await page.locator('.studio-link__list').evaluate((n) => !n.matches(':popover-open')).catch(() => true), 'Esc closes the link list');

    await field('image').locator('button').first().click();
    const library = page.locator('dialog.flute-mlib[open]');
    await library.waitFor({ state: 'visible' });
    check(true, 'image field opens the media library');
    await page.keyboard.press('Escape');
    await library.waitFor({ state: 'detached' }).catch(() => library.waitFor({ state: 'hidden' }));

    await page.locator('[data-studio-inspector-tab="look"]').click();
    await page.locator('[data-studio-inspector] [data-studio-field="variant"] [data-choice-trigger]').click();
    const listbox = page.locator('[data-studio-inspector] [data-studio-field="variant"] [data-ui-choice][data-open="true"]');
    await listbox.waitFor({ state: 'attached' });
    await page.keyboard.press('Escape');
    await listbox.waitFor({ state: 'detached' });
    check(await page.evaluate(() => !!FluteStudio.store.get().selection), 'Esc closes the open listbox and keeps the block selected');
    await page.locator('[data-studio-inspector-tab="settings"]').click();
    await title.waitFor({ state: 'visible' });

    // The real Вид tab may not be loaded: a stand-in keeps the keyboard and refresh() checks running.
    await page.evaluate(() => {
        window.__renders = 0;
        FluteStudio.inspector.register('look', (host) => { window.__renders++; host.textContent = 'look'; });
    });
    const tab = (name) => page.locator('[data-studio-inspector-tab="' + name + '"]');
    await tab('settings').focus();
    await page.keyboard.press('ArrowRight');
    await page.locator('[data-studio-inspector-tab="look"][aria-selected="true"]').waitFor();
    check(await tab('look').evaluate((n) => document.activeElement === n && n.tabIndex === 0), 'ArrowRight opens Вид and keeps focus on its tab');
    const renders = await page.evaluate(() => window.__renders);
    await page.evaluate(() => FluteStudio.inspector.refresh());
    await page.waitForFunction((n) => window.__renders > n, renders);
    check(await tab('look').evaluate((n) => document.activeElement === n), 'refresh() re-renders the tab with focus inside the inspector');
    await page.keyboard.press('Home');
    await page.locator('[data-studio-inspector-tab="settings"][aria-selected="true"]').waitFor();
    check(await tab('settings').evaluate((n) => document.activeElement === n), 'Home goes back to Настройки');

    await select(faq);
    const toggle = field('open_first');
    await toggle.waitFor({ state: 'visible' });
    const on = await toggle.locator('input').isChecked();
    await change(page, () => toggle.click());
    let saved = await page.evaluate((id) => FluteStudio.ops.inspect('page:' + FluteStudio.boot.page.id, id), faq);
    check(saved.settings.open_first === (on ? '' : '1'), 'toggle saves open_first');

    const items = field('items');
    const add = items.locator('.studio-repeater__foot > .button');
    // The block arrives with its starter questions: the new rows come after them.
    const had = await items.locator('.studio-repeater__row').count();
    const row = (n) => items.locator('.studio-repeater__row').nth(had + n);
    await add.click();
    check(await row(0).locator('[data-studio-field="question"] input').evaluate((n) => document.activeElement === n), '«Добавить» opens the new row and focuses its first field');
    at = await rev();
    await row(0).locator('[data-studio-field="question"] input').fill('Q1');
    await page.waitForTimeout(700);
    check((await rev()) === at, 'a half-filled row is not sent');
    await change(page, () => row(0).locator('[data-studio-field="answer"] textarea').fill('A1'));
    await add.click();
    await row(1).locator('[data-studio-field="question"] input').fill('Q2');
    await page.waitForTimeout(700);
    check((await row(1).locator('[data-studio-field="answer"] textarea').getAttribute('aria-invalid')) === 'true', 'the incomplete row marks its missing answer');
    await row(0).locator('summary').click();
    await change(page, () => row(0).locator('[data-studio-field="question"] input').fill('Q1 edited'));
    saved = await page.evaluate((id) => FluteStudio.ops.inspect('page:' + FluteStudio.boot.page.id, id), faq);
    check(saved.settings.items.length === had + 1 && saved.settings.items[had].question === 'Q1 edited', 'an edit of a complete row saves while another row is incomplete');
    await blur();
    await page.waitForTimeout(300);
    check((await items.locator('.studio-repeater__row').count()) === had + 2, 'the incomplete row survives focus leaving');

    await add.click();
    await blur();
    await page.waitForFunction((n) => document.querySelectorAll('[data-studio-field="items"] .studio-repeater__row').length === n, had + 2);
    check(true, 'an empty new row is removed when focus leaves it');

    const titles = () => items.locator('.studio-sec__title').allTextContents();
    const order = await titles();
    await items.locator('.studio-repeater__item').nth(1).locator('[data-menu-trigger]').focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await page.waitForFunction((first) => document.querySelector('[data-studio-field="items"] .studio-sec__title').textContent === first, order[1]);
    check(JSON.stringify(await titles()) === JSON.stringify([order[1], order[0]].concat(order.slice(2))), 'Enter on «Выше» in the row menu moves the row: ' + (await titles()).join(' | '));
    check(await items.locator('.studio-repeater__item').nth(0).locator('[data-menu-trigger]').evaluate((n) => document.activeElement === n), 'focus lands on the moved row\'s «more» button');
    await page.screenshot({ path: 'tmp/e2e-studio/inspector-faq.png' });

    const asked = [];
    page.on('request', (r) => { if (r.url().includes('_fragment=block')) asked.push(r.url()); });
    await change(page, () => page.evaluate((id) => FluteStudio.app.act('page:' + FluteStudio.boot.page.id, id, 'duplicate'), faq));
    const copy = await page.evaluate(() => FluteStudio.store.get().selection.id);
    await page.waitForTimeout(300);
    asked.length = 0;
    await blur();
    await change(page, () => page.keyboard.press(MOD + '+z'));
    await page.waitForTimeout(500);
    check(!asked.some((body) => body.includes(copy)), 'no block read for the undone copy');

    await select(rich);
    const surface = field('content').locator('.studio-rich__surface');
    await surface.waitFor({ state: 'visible' });
    await surface.click();
    await page.keyboard.press(MOD + '+a');
    await change(page, async () => {
        await page.keyboard.press(MOD + '+i');
        await blur();
    });
    saved = await page.evaluate((id) => FluteStudio.ops.inspect('page:' + FluteStudio.boot.page.id, id), rich);
    check(/<em>/.test(saved.settings.content), '⌘I in rich text stores <em>: ' + saved.settings.content.slice(0, 80));

    await select(faq);
    await page.locator('[data-studio-inspector-back]').click();
    await page.waitForFunction(() => FluteStudio.store.get().selection === null);
    check(await page.locator('[data-studio-structure]').isVisible(), 'Назад deselects and shows the structure');
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
