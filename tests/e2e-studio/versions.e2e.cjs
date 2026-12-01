'use strict';
// Versions menu: real history read; «Сохранить версию» and every restore are mocked (never written).
const { run, check } = require('./harness.cjs');

const VERSIONS = /_surface=studio\.versions&_action=(checkpoint|restore)/;

run('versions', async ({ page }) => {
    const sent = [];
    let restoreAnswer = { status: 'refused', reason: 'Block variant hero@dark is still used on: Home' };

    await page.route((url) => VERSIONS.test(url.href), (route) => {
        const action = VERSIONS.exec(route.request().url())[1];
        sent.push({ action, body: new URLSearchParams(route.request().postData() || '') });
        const state = action === 'checkpoint' ? { status: 'saved', id: 1 } : restoreAnswer;
        return route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:versions.state': state }) }, body: '' });
    });

    const menu = page.locator('[data-studio-versions-menu]');
    const rows = menu.locator('.studio-versions__row');

    await page.click('[data-studio-versions]');
    await menu.waitFor({ state: 'visible' });
    await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]'));
    const count = await rows.count();
    check(count > 0 || (await menu.locator('.studio-versions__empty').count()) === 1, 'history rows render (' + count + ')');
    check(count > 0, 'dev database has versions to restore');
    check((await rows.first().locator('.studio-versions__title').textContent()).trim() !== '', 'a row has a title');
    const view = rows.first().locator('[data-studio-version-view]');
    const href = await view.getAttribute('href');
    check(href.includes('studio_version=' + (await view.getAttribute('data-studio-version-view'))) && (await view.getAttribute('target')) === '_blank', '«Посмотреть» opens the frozen version in a new tab: ' + href);
    check(/\d/.test(await rows.first().locator('.studio-versions__meta').textContent()), 'a row says when, in local time');

    check(await page.evaluate(() => document.activeElement.matches('[data-studio-version-name]')), 'open focuses the name input');
    await page.keyboard.press('Escape');
    await menu.waitFor({ state: 'hidden' });
    check(await page.evaluate(() => document.activeElement.matches('[data-studio-versions]')), 'Esc closes the menu and focus returns to the versions button');

    await page.click('[data-studio-versions]');
    await menu.waitFor({ state: 'visible' });
    await page.click('[data-studio-versions]');
    await menu.waitFor({ state: 'hidden' });
    check(true, 'the button closes an open menu');
    await page.click('[data-studio-versions]');
    await menu.waitFor({ state: 'visible' });
    await page.mouse.click(700, 450);
    await menu.waitFor({ state: 'hidden' });
    check(true, 'a click outside closes the menu');

    await page.click('[data-studio-versions]');
    await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]'));
    await page.fill('[data-studio-version-name]', 'E2E checkpoint');
    await page.click('[data-studio-version-save]');
    await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]') && document.querySelector('[data-studio-version-name]').value === '');
    const saved = sent.find((s) => s.action === 'checkpoint');
    check(saved && saved.body.get('name') === 'E2E checkpoint', 'checkpoint sends the name (mocked)');

    const confirm = page.locator('[data-studio-dialog="confirm"]');
    const id = await rows.first().locator('[data-studio-version-restore]').getAttribute('data-studio-version-restore');

    await rows.first().locator('[data-studio-version-restore]').click();
    await confirm.waitFor({ state: 'visible' });
    await menu.waitFor({ state: 'hidden' }); // the popover exit transition keeps it painted for --studio-dur-press
    check(!(await menu.isVisible()), 'the menu closes behind the confirm');
    const asked = (await confirm.locator('[data-studio-dialog-body]').textContent()).trim();
    const [head, tail] = (await page.evaluate(() => FluteStudio.t('versions.restore_confirm'))).split(':when');
    check(asked.startsWith(head) && asked.endsWith(tail) && !asked.includes(':when'), 'confirm says the whole site draft goes back: ' + asked.slice(0, 80));
    check((await confirm.locator('.modal__heading').textContent()).trim() === (await page.evaluate(() => FluteStudio.t('versions.restore_title'))), 'confirm is titled versions.restore_title');
    await confirm.locator('button[value="cancel"]').click();
    await confirm.waitFor({ state: 'hidden' });
    check(!sent.some((s) => s.action === 'restore'), 'cancel sends nothing');

    await page.click('[data-studio-versions]');
    await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]'));
    await rows.first().locator('[data-studio-version-restore]').click();
    await confirm.locator('button[value="confirm"]').click();
    await page.locator('[data-studio-island] [data-studio-status]', { hasText: 'still used on: Home' }).waitFor({ state: 'visible' });
    check(sent.filter((s) => s.action === 'restore').length === 1, 'refused restore shows the reason, no reload');

    const note = 'Block looks: Block variant hero@dark is still used on: Home';
    restoreAnswer = { status: 'restored', layers: [], pages: [], changed: 0, checkpoint: 0, skipped: ['layer:blocks'], notes: [note] };
    await page.click('[data-studio-versions]');
    await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]'));
    await rows.first().locator('[data-studio-version-restore]').click();
    await confirm.locator('button[value="confirm"]').click();
    await confirm.locator('.studio-versions__notes li', { hasText: 'still used on: Home' }).waitFor({ state: 'visible' });
    check((await confirm.locator('.studio-versions__notes li').textContent()) === note, 'skipped layers and their reasons are shown before the reload');
    await Promise.all([
        page.waitForEvent('load'),
        confirm.locator('button[value="confirm"]').click(),
    ]);
    const last = sent.filter((s) => s.action === 'restore').pop();
    check(last.body.get('id') === id, 'restore sends the version id (mocked)');
    await page.waitForFunction(() => window.FluteStudio && FluteStudio.store && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
    check((await page.evaluate(() => FluteStudio.history.size().undo)) === 0, 'restored → shell reloaded, history empty');
}, { ownPage: true });
