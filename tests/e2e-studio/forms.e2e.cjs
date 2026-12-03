'use strict';
const { run, check, confirmLogin, outline, sql, createPage, dropPage } = require('./harness.cjs');

// A raw HTML block reaches visitors with the page alone (a component needs a site-wide publish, which the harness mocks);
// the endpoint reads the fields from the rendered block either way.
const MARK = 'E2E-FORM-' + Math.random().toString(36).slice(2, 8);
const FORM = '<form data-lx-form="contact" class="e2e-form"><h2>Связаться</h2>'
    + '<label for="e2e-name">Имя</label><input id="e2e-name" name="name" required maxlength="60">'
    + '<label for="e2e-text">Сообщение</label><textarea id="e2e-text" name="message" required></textarea>'
    + '<button data-lx-submit type="submit">Отправить</button></form>';
const ADMIN = process.env.FLUTE_USER || 'admin';
const notices = () => Number(sql('SELECT COUNT(*) FROM flute_notifications n JOIN flute_users u ON u.id=n.user_id WHERE u.login="' + ADMIN + '" AND n.content LIKE "%' + MARK + '%"'));

run('forms', async ({ page, canvas, seed, slug, base, pageId }) => {
    confirmLogin(page);
    const key = 'page:' + pageId;
    const posts = [];
    page.context().on('request', (r) => { if (r.url().includes('/_sections/form/')) posts.push(r.url()); });

    await seed(['ui.html']);
    const block = (await outline(page)).find((r) => r.type === 'ui.html').id;
    const guest = await page.context().browser().newContext({ viewport: { width: 1440, height: 900 } });

    try {
        await page.evaluate(([k, s, c]) => FluteStudio.ops.apply(k, 'settings', { section: s, settings: { code: c } }), [key, block, FORM]);
        const inCanvas = canvas.locator('[data-fs-id="' + block + '"] .e2e-form');
        await inCanvas.waitFor({ timeout: 10000 });
        await inCanvas.locator('button').click();
        await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, block, { timeout: 3000 }).catch(() => null);
        check(posts.length === 0, 'canvas: the submit button sends nothing (' + posts.length + ')');
        check((await page.evaluate(() => (FluteStudio.store.get().selection || {}).id)) === block, 'canvas: the click selects the block');

        await page.evaluate(() => FluteStudio.ops.idle());
        sql('UPDATE flute_section_pages SET published=draft, published_at=NOW(), slug="' + slug + '" WHERE id=' + Number(pageId));
        dropPage((await createPage(page)).id); // drops the cached slug map

        const site = await guest.newPage();
        const sent = [];
        site.on('request', (r) => { if (r.url().includes('/_sections/form/')) sent.push(r.url()); });
        await site.goto(base + '/' + slug);
        await site.waitForFunction(() => !!window.FluteComponentForms);
        const form = site.locator('.e2e-form');

        await form.locator('button').click();
        await site.waitForSelector('.e2e-form [data-lx-field-error]', { timeout: 5000 });
        check(sent.length === 1 && sent[0].endsWith('/_sections/form/page/' + pageId + '/' + block + '/contact'), 'site: an empty send goes to the block address once (' + sent.join() + ')');
        check(await form.locator('#e2e-name').getAttribute('aria-invalid') === 'true' && await site.evaluate(() => document.activeElement && document.activeElement.id) === 'e2e-name', 'site: the server marks the empty field and the focus lands on it');

        await form.locator('#e2e-name').fill('Гость');
        await form.locator('#e2e-text').fill('Хочу в админы ' + MARK);
        await form.locator('button').click();
        await site.waitForSelector('.e2e-form[data-lx-state=done]', { timeout: 5000 });
        check(site.url() === base + '/' + slug && sent.length === 2, 'site: sent without leaving the page, one request per send');
        check(await form.locator('#e2e-name').inputValue() === '' && (await form.locator('[data-lx-form-line]').textContent()).length > 0, 'site: the form empties and says it was sent');
        check(notices() === 1, 'the admin got one notification with the values (' + notices() + ')');
    } finally {
        await guest.close();
        sql('UPDATE flute_section_pages SET published=NULL, published_at=NULL, slug=NULL WHERE id=' + Number(pageId));
        sql('DELETE FROM flute_notifications WHERE content LIKE "%' + MARK + '%"');
    }
}, { ownPage: true });
