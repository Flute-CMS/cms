'use strict';
// Deleting a page from the editor: right after an edit, with its menu link, and at an address a section of the site answers.
const { run, check, sql, createPage, dropPage, BASE } = require('./harness.cjs');

const TITLE = 'E2E delete';
const links = (url) => Number(sql('SELECT COUNT(*) FROM flute_navbar_items WHERE url="' + url + '"'));
const exists = (id) => sql('SELECT COUNT(*) FROM flute_section_pages WHERE id=' + Number(id)) === '1';
const link = (url) => sql('INSERT INTO flute_navbar_items (title, url, position) VALUES ("' + TITLE + '", "' + url + '", 990)');

run('pages-delete', async ({ page, tolerate, slug, pageId }) => {
    const made = [];
    const open = async (at) => {
        await page.goto(BASE + '/' + at + '?studio=1');
        await page.waitForFunction(() => window.FluteStudio && FluteStudio.store && FluteStudio.boot.page && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
    };
    const remove = async () => {
        await page.evaluate(() => { FluteStudio.pageDelete.ask(); });
        await page.locator('dialog[open] [data-studio-dialog-submit]').click();
    };

    try {
        // The delete waits for the edit still on its way and names the revision that edit produced.
        link('/' + slug);
        await page.evaluate(() => { FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'add', { type: 'faq' }); });
        await remove();
        await page.waitForFunction((at) => !location.pathname.includes(at), slug, { timeout: 15000 });
        check(!exists(pageId), 'a page deleted right after an edit is gone, with no «changed elsewhere» refusal');
        check(links('/' + slug) === 0, 'its menu link goes with it');

        // Another editor moved the page on: the delete built on an older revision is refused.
        const second = await createPage(page);
        made.push(second.id);
        await open(second.slug);
        sql('UPDATE flute_section_pages SET revision = revision + 1 WHERE id=' + second.id);
        await tolerate(async () => {
            const refused = page.waitForResponse((r) => /_surface=studio\.pages&_action=delete/.test(r.url()));
            await remove();
            await refused;
        });
        check(exists(second.id), 'a page changed elsewhere since it was opened is not deleted');

        // The page behind an address a section of the site answers goes; that section's menu link stays.
        const third = await createPage(page);
        made.push(third.id);
        link('/admin');
        sql('UPDATE flute_section_pages SET draft = JSON_SET(draft, "$.meta.slug", "admin") WHERE id=' + third.id);
        const revision = Number(sql('SELECT revision FROM flute_section_pages WHERE id=' + third.id));
        await page.evaluate(([id, r]) => FluteStudio.wire.call('studio.pages', 'delete', { page: id, revision: r }), [third.id, revision]);
        check(!exists(third.id), 'a page at an address a section of the site answers can be deleted');
        check(links('/admin') === 1, 'the menu link of that section stays');
    } finally {
        made.forEach((id) => dropPage(id));
        sql('DELETE FROM flute_navbar_items WHERE title="' + TITLE + '"');
    }
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
