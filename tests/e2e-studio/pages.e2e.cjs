'use strict';
// page settings title round trip. A page created here (`e2e-studio-new`) is removed by SQL after the run.
const { run, check, sql, BASE, SLUG } = require('./harness.cjs');

const NEW = SLUG + '-new';

run('pages', async ({ page }) => {
    const studio = async (slug) => {
        await page.goto(BASE + '/' + slug + '?studio=1');
        await page.waitForFunction(() => window.FluteStudio && FluteStudio.store && FluteStudio.boot.page && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
    };
    const newPage = () => page.locator('[data-studio-pages-new]');
    const settings = () => page.locator('[data-studio-island-settings]');
    const dialog = (key) => page.locator('dialog[data-studio-dialog="' + key + '"]');
    const openMenu = async () => {
        await page.click('[data-studio-pages]');
        await page.waitForSelector('[data-studio-island][data-form="expanded"] [data-studio-pages-menu] [role="menuitem"]');
    };
    const list = () => page.evaluate(() => FluteStudio.wire.call('studio.pages', 'list').then((a) => a.events['studio:pages.state'].pages));
    const name = await page.evaluate(() => FluteStudio.boot.page.name);

    try {
        await openMenu();
        const current = await page.locator('[data-studio-pages-menu] [aria-current="page"]').innerText();
        check(current.includes(name) && current.includes('/' + SLUG), 'menu marks /' + SLUG + ' as current');
        await page.keyboard.press('Escape');
        await page.waitForSelector('[data-studio-island][data-form="compact"]');
        check(true, 'Esc closes the page card');

        await openMenu();
        const search = page.locator('[data-studio-island] .studio-pages__search input');
        if (await search.count()) {
            const focused = () => page.evaluate(() => (document.activeElement && document.activeElement.getAttribute('role')) || document.activeElement.tagName);
            await search.focus();
            await page.keyboard.press('ArrowDown');
            check((await focused()) === 'menuitem', '↓ from the search moves to the first page');
            await page.keyboard.press('ArrowUp');
            check((await focused()) === 'INPUT', '↑ from the first page returns to the search');
        }
        await page.keyboard.press('Escape');
        await page.waitForSelector('[data-studio-island][data-form="compact"]');

        // Other agents may add pages meanwhile: count only rows this dialog could have made.
        const mine = async () => (await list()).filter((p) => p.name === 'Новая страница' || p.url === '/' + SLUG).length;
        const before = await mine();
        await openMenu();
        await newPage().click();
        check(await dialog('new-page').evaluate((d) => d.open), 'new-page dialog opens');
        await dialog('new-page').locator('[name="name"]').fill('Новая страница');
        check(await dialog('new-page').locator('[name="slug"]').inputValue() === 'novaya-stranitsa', 'address is prefilled in latin from the name');
        await dialog('new-page').locator('[name="slug"]').fill(SLUG);
        await dialog('new-page').locator('[data-studio-dialog-submit]').click();
        await page.waitForFunction(() => document.querySelector('dialog[data-studio-dialog="new-page"] [name="slug"]').getAttribute('aria-invalid') === 'true');
        const error = await dialog('new-page').locator('[data-studio-error="slug"]').innerText();
        const malformed = await page.evaluate(() => FluteStudio.t('pages.errors.slug'));
        const taken = (text) => text.length > 0 && text !== malformed;
        check(taken(error), 'taken address explains itself under the address field: ' + error);
        check(await dialog('new-page').evaluate((d) => d.open), 'dialog stays open on the error');
        check((await mine()) === before, 'no page created for a taken address');

        await dialog('new-page').locator('[data-studio-mode="starter"]').click();
        await dialog('new-page').locator('.studio-starter').first().click();
        await dialog('new-page').locator('[data-studio-role]').first().waitFor();
        const roles = await dialog('new-page').locator('[data-studio-role] input:checked').count();
        check(roles > 0, 'starter plan ticks ' + roles + ' page roles; drafts it would replace stay unticked');
        await dialog('new-page').locator('button[value="cancel"]').click();
        check(!(await dialog('new-page').evaluate((d) => d.open)), 'cancel closes without applying');

        if ((await list()).some((p) => p.url === '/' + NEW)) {
            await studio(NEW);
        } else {
            await openMenu();
            await newPage().click();
            await dialog('new-page').locator('[name="name"]').fill('E2E Studio New');
            await dialog('new-page').locator('[name="slug"]').fill(NEW);
            await Promise.all([page.waitForURL('**/' + NEW + '?studio=1'), dialog('new-page').locator('[data-studio-dialog-submit]').click()]);
            await page.waitForFunction(() => window.FluteStudio && FluteStudio.boot.page);
        }
        check(await page.evaluate(() => FluteStudio.boot.page.path || location.pathname) === '/' + NEW, 'editor opened on /' + NEW);
        check((await page.locator('[data-studio-page-name]').innerText()).length > 0, 'topbar shows the new page name');

        await openMenu();
        await Promise.all([page.waitForURL('**/' + SLUG + '?studio=1'), page.locator('[data-studio-pages-menu] [role="menuitem"]').filter({ has: page.locator('[data-slot="description"]', { hasText: new RegExp('^/' + SLUG + '$') }) }).click()]);
        await studio(SLUG);
        check(await page.evaluate(() => location.pathname) === '/' + SLUG, 'menu switches back to /' + SLUG);

        await openMenu();
        await settings().click();
        await page.waitForFunction(() => document.querySelector('dialog[data-studio-dialog="page-settings"]').open);
        const revision = await page.evaluate(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).revision);
        await dialog('page-settings').locator('[name="slug"]').fill(NEW);
        await dialog('page-settings').locator('[data-studio-dialog-submit]').click();
        await page.waitForFunction(() => document.querySelector('dialog[data-studio-dialog="page-settings"] [name="slug"]').getAttribute('aria-invalid') === 'true');
        check(taken(await dialog('page-settings').locator('[data-studio-error="slug"]').innerText()), 'settings refuse another page\'s address inline');
        check(await page.evaluate(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).revision) === revision, 'no meta op sent for a taken address');
        await dialog('page-settings').locator('button[value="cancel"]').click();

        for (const title of [name + ' (e2e)', name]) {
            await openMenu();
            await settings().click();
            await page.waitForFunction(() => document.querySelector('dialog[data-studio-dialog="page-settings"]').open);
            check(await dialog('page-settings').locator('[name="slug"]').inputValue() === SLUG, 'settings show the address ' + SLUG);
            await dialog('page-settings').locator('[name="title"]').fill(title);
            await dialog('page-settings').locator('[data-studio-dialog-submit]').click();
            await page.waitForFunction(() => !document.querySelector('dialog[data-studio-dialog="page-settings"]').open);
            check(await page.locator('[data-studio-page-name]').innerText() === title, 'topbar page name is "' + title + '"');
        }

        // An address nobody owns: Studio opens there and creates the page at it through the same dialog.
        const free = 'e2e-free-' + Math.random().toString(36).slice(2, 8);
        let created = 0;
        try {
            const answer = await page.goto(BASE + '/' + free + '?studio=1');
            check(answer.status() === 200, 'a free address opens the editor (' + answer.status() + ')');
            await page.waitForSelector('[data-studio-missing] .button--primary');
            check((await page.locator('[data-studio-foreign]').innerText()).includes('/' + free), 'the Page tab names the free address');
            await page.locator('[data-studio-missing] .button--ghost').click();
            await page.waitForSelector('[data-studio-island][data-form="expanded"] [data-studio-pages-menu] [role="menuitem"]');
            check(true, '«Все страницы» opens the page list');
            await page.keyboard.press('Escape');
            await page.waitForSelector('[data-studio-island][data-form="compact"]');
            await page.locator('[data-studio-missing] .button--primary').click();
            await page.waitForFunction(() => document.querySelector('dialog[data-studio-dialog="new-page"]').open);
            check(await dialog('new-page').locator('[name="slug"]').inputValue() === free, 'the dialog holds the address');
            await dialog('new-page').locator('[name="name"]').fill('E2E free address');
            check(await dialog('new-page').locator('[name="slug"]').inputValue() === free, 'typing a name keeps the address');
            await Promise.all([page.waitForURL('**/' + free + '?studio=1'), dialog('new-page').locator('[data-studio-dialog-submit]').click()]);
            await page.waitForFunction(() => window.FluteStudio && FluteStudio.boot.page);
            created = await page.evaluate(() => FluteStudio.boot.page.id);
            check(await page.evaluate(() => FluteStudio.boot.page.path) === '/' + free && !(await page.locator('[data-studio-missing]').count()), 'the page exists at /' + free + ' and opens as a page');
            check((await list()).some((p) => p.url === '/' + free), 'the page list has it');
        } finally {
            if (created) sql('DELETE FROM flute_section_pages WHERE id=' + Number(created));
        }
    } finally {
        // The harness rewinds the draft of the page the editor is on: make sure that is /e2e-studio.
        if (!page.url().includes('/' + SLUG + '?')) await studio(SLUG);
    }
});
