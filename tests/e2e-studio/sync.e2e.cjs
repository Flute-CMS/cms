'use strict';
// A draft changed by another editor reaches an editor that sits idle in view: no click, no tab switch.
const { run, check, sql, outline } = require('./harness.cjs');

run('sync', async ({ page, canvas, seed, pageId }) => {
    await seed(['faq', 'rich-text']);
    const key = 'page:' + pageId;
    const before = await page.evaluate((k) => FluteStudio.store.doc(k).revision, key);
    const gone = (await outline(page)).find((b) => b.type === 'faq').id;

    // The other editor: one block removed, the revision moved on.
    sql('UPDATE flute_section_pages SET revision = revision + 1, draft = JSON_REMOVE(draft, "$.sections[0]") WHERE id=' + pageId);

    await page.waitForFunction(([k, r]) => FluteStudio.store.doc(k).revision > r, [key, before], { timeout: 40000 });
    check(!(await outline(page)).some((b) => b.id === gone), 'the idle editor shows the draft as the other editor left it');
    const said = await page.locator('[data-studio-island]').innerText();
    check(said.trim() !== '', 'and says the page was changed elsewhere (' + said.trim().split('\n')[0] + ')');
    const left = await canvas.locator('[data-fs-id="' + gone + '"]').waitFor({ state: 'detached', timeout: 10000 }).then(() => true, () => false);
    check(left, 'the canvas no longer shows the removed block');
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
