'use strict';
// Translation mode: ?studio_lang marks the texts, a text edited on the canvas becomes the checked translation,
// content ops refuse, and the language menu leads back to the original. AI batches are mocked (paid calls).
const { run, check, BASE } = require('./harness.cjs');

run('translate', async ({ page, seed, slug }) => {
    await seed(['hero']);
    const other = await page.evaluate(() => (FluteStudio.boot.lang ? FluteStudio.boot.lang.list.find((l, i) => i > 0) : null));
    check(other, 'the site has a second language');
    await page.goto(BASE + '/' + slug + '?studio=1&studio_lang=' + other.code);
    await page.waitForFunction(() => window.FluteStudio && FluteStudio.translate);
    await page.evaluate(() => FluteStudio.hints.setEnabled(false));
    const frame = page.frameLocator('[data-studio-frame]');
    const mark = frame.locator('[data-fs-id] [data-studio-tr="missing"]').first();
    await mark.waitFor({ timeout: 15000 });

    const refused = await page.evaluate(() => {
        const key = 'page:' + FluteStudio.boot.page.id;
        const block = FluteStudio.store.doc(key).blocks[0];
        return FluteStudio.ops.apply(key, 'settings', { section: block.id, settings: { title: 'x' } });
    });
    check(refused.status === 'busy', 'content ops refuse while translating');

    await mark.dblclick();
    await page.keyboard.press('ControlOrMeta+A');
    await page.keyboard.type('Translated words');
    await page.keyboard.press('Enter');
    await frame.locator('[data-studio-tr="ok"]', { hasText: 'Translated words' }).waitFor({ timeout: 15000 });
    // What stays after the repaint is the server's render in that language, not the typed DOM.
    await page.waitForTimeout(1500);
    check(await frame.locator('[data-studio-tr="ok"]', { hasText: 'Translated words' }).count() === 1, 'the repainted block speaks the translation');

    const back = page.locator('[data-studio-lang-menu] [data-studio-lang-go]').first();
    await page.click('[data-studio-lang-open]');
    await Promise.all([page.waitForURL((url) => !url.search.includes('studio_lang')), back.click()]);
    await page.waitForFunction(() => window.FluteStudio && FluteStudio.translate && FluteStudio.translate.locale === null);
    const original = await page.frameLocator('[data-studio-frame]').locator('[data-fs-id]').first().innerText();
    check(!original.includes('Translated words'), 'the original keeps its own words');

    // A changed original leaves its translation outdated; «accept all» marks it checked again.
    await page.evaluate(() => {
        const key = 'page:' + FluteStudio.boot.page.id;
        const block = FluteStudio.store.doc(key).blocks[0];
        return FluteStudio.ops.apply(key, 'settings', { section: block.id, settings: { eyebrow: 'Сезон пять' } });
    });
    await page.evaluate(() => FluteStudio.ops.idle());
    await page.goto(BASE + '/' + slug + '?studio=1&studio_lang=' + other.code);
    await page.waitForFunction(() => window.FluteStudio && FluteStudio.translate);
    const fresh = page.frameLocator('[data-studio-frame]');
    await fresh.locator('[data-studio-tr="stale"]', { hasText: 'Translated words' }).waitFor({ timeout: 15000 });
    await page.click('[data-studio-lang-open]');
    await page.click('[data-studio-lang-act="accept"]');
    await fresh.locator('[data-studio-tr="ok"]', { hasText: 'Translated words' }).waitFor({ timeout: 15000 });
}, { ownPage: true });
