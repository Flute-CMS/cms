'use strict';
// badge refresh after them are mocked.
const { run, check } = require('./harness.cjs');

const WRITES = /_surface=(studio\.site&_action=publish|studio\.content&_action=publish)/;
const STATUS = /_surface=studio\.site&_action=status/;

run('publish', async ({ page, seed, slug }) => {
    const sent = [];
    let published = false;

    await page.route((url) => WRITES.test(url.href), (route) => {
        published = true;
        sent.push({ url: route.request().url(), body: new URLSearchParams(route.request().postData() || '') });
        return route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:site.state': { status: 'published' } }) }, body: '' });
    });
    await page.route((url) => STATUS.test(url.href), (route) => published
        ? route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:site.state': { status: 'ok', count: 0, label: 'clean', revisions: {} } }) }, body: '' })
        : route.fallback());

    await seed(['faq']);
    const id = await page.evaluate(() => FluteStudio.boot.page.id);
    const zone = await page.evaluate(() => {
        const docs = FluteStudio.store.get().docs;
        const key = Object.keys(docs).find((k) => k.startsWith('zone:'));
        if (key) FluteStudio.store.set({ docs: Object.assign({}, docs, { [key]: Object.assign({}, docs[key], { dirty: true }) }) });
        return key || null;
    });
    const zoneRevision = zone ? await page.evaluate((k) => FluteStudio.store.doc(k).revision, zone) : null;

    const dialog = page.locator('[data-studio-dialog="publish"]');
    const submit = dialog.locator('[data-studio-dialog-submit]');
    const row = (key) => dialog.locator('[data-studio-publish-row="' + key + '"]');
    // The kit checkbox paints over its native input: a person clicks the row's label.
    const untick = (box) => box.locator('xpath=..').click();

    await page.click('[data-studio-publish]');
    await dialog.waitFor({ state: 'visible' });
    await row('page:' + id).waitFor();
    const t = (key, replace) => page.evaluate(([k, r]) => FluteStudio.t(k, r), [key, replace || {}]);
    const pageRow = await row('page:' + id).locator('xpath=ancestor::*[contains(@class,"checkbox")][1]').textContent();
    check(pageRow.includes('E2E ' + slug) && /not published yet|ещё не опубликована/.test(pageRow), 'the never-published run page is listed as new: ' + pageRow.trim().replace(/\s+/g, ' '));
    check(!zone || (await row(zone).count()) === 1, 'dirty zone listed: ' + zone);
    const checked = await dialog.locator('[data-studio-publish-row]').evaluateAll((n) => n.filter((x) => x.checked).map((x) => x.getAttribute('data-studio-publish-row')));
    check(checked.join() === 'page:' + id, 'only this page is checked by default: ' + checked.join());
    check((await submit.textContent()).trim() === (await t('publish.page')) && !(await submit.isDisabled()), 'this page alone → «Опубликовать страницу»');
    check(await page.waitForFunction(() => document.activeElement && document.activeElement.matches('[data-studio-dialog="publish"] [data-studio-dialog-submit]'), null, { timeout: 3000 }).then(() => true, () => false),
        'the dialog opens with focus on its primary button, so Enter publishes');
    const site = await dialog.locator('.studio-publish__group').filter({ hasText: await t('publish.site_wide') }).count();
    check(!site || (await dialog.locator('.studio-publish__depends').isVisible()), 'unpublished site-wide drafts are named under this page');

    if (zone) {
        await untick(row(zone));
        check((await submit.textContent()).trim() === (await t('publish.selected', { count: 2 })), 'a second row → «Опубликовать выбранное: 2»');
    }

    await submit.click();
    await dialog.waitFor({ state: 'hidden' });
    const told = (await t('publish.done_list', { list: '' })).trim();
    await page.waitForFunction((text) => (document.querySelector('[data-studio-status]') || {}).textContent.includes(text), told);
    check(true, 'one line says what went out');
    const call = sent.find((s) => s.url.includes('studio.site'));
    check(call && call.body.getAll('pages[]').join() === String(id) && call.body.getAll('layers[]').length === 0, 'site publish sends only the checked page (mocked)');
    const content = sent.filter((s) => s.url.includes('studio.content'));
    check(zone ? content.length === 1 && content[0].body.get('zone') === zone.slice(5) && Number(content[0].body.get('revision')) === zoneRevision : content.length === 0, 'zone publish per checked zone, with its revision (mocked)');

    await page.waitForFunction(() => FluteStudio.store.get().pending.count === 0);
    check(await page.locator('[data-studio-publish-count]').isHidden(), 'badge updates after the mocked status');
    check((await page.evaluate(() => FluteStudio.history.size().undo)) === 0, 'history cleared after publish');

    await page.click('[data-studio-publish]');
    await dialog.waitFor({ state: 'visible' });
    await dialog.locator('.studio-publish__list, .studio-publish__empty:not(:empty)').first().waitFor();
    await page.waitForFunction(() => !document.querySelector('[data-studio-dialog="publish"] [data-studio-dialog-body]').textContent.includes(FluteStudio.t('common.loading')));
    const left = dialog.locator('[data-studio-publish-row]:checked');
    while (await left.count()) await untick(left.first());
    check(await submit.isDisabled(), 'nothing checked → publish disabled');
    await dialog.locator('button[value="cancel"]').click();
    await dialog.waitFor({ state: 'hidden' });
}, { ownPage: true });
