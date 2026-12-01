'use strict';
const { run, check, outline } = require('./harness.cjs');

// Hint budget, «done for good», reset from the help menu and the shortcut sheet on `?`.
run('hints', async ({ page, canvas, seed }) => {
    await seed(['hero', 'faq', 'cta-banner']);
    const saved = page.waitForResponse((r) => r.url().includes('_surface=studio.hints') && (r.request().postData() || '').includes('reset=1'));
    await page.evaluate(() => { FluteStudio.hints.reset(); sessionStorage.clear(); });
    await saved;
    await page.reload();
    await page.waitForFunction(() => !!window.FluteStudio && !!FluteStudio.hints);

    const offered = (key, auto) => page.evaluate(([k, a]) => FluteStudio.hints.offer(k, { auto: a, show: () => () => {} }), [key, auto]);

    check(!(await offered('add', true)), 'no hint comes by itself in the first seconds');
    await page.evaluate(() => { FluteStudio.hints.dismiss(); });
    await page.waitForTimeout(6100);
    check(await offered('add', true), 'after the calm an auto hint shows');
    await page.evaluate(() => FluteStudio.hints.dismiss());
    check(!(await offered('inline', true)), 'a second auto hint in the same session is refused');

    await page.evaluate(() => FluteStudio.hints.done('add'));
    check(!(await page.evaluate(() => FluteStudio.hints.want('add'))), 'a hint whose action was done is never offered again');

    const faq = (await outline(page)).find((b) => b.type === 'faq').id;
    await canvas.locator('[data-fs-id="' + faq + '"]').click({ position: { x: 30, y: 20 } });
    await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, faq);
    await page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });
    await page.keyboard.press('Shift+Slash');
    await page.locator('dialog[data-studio-keysheet][open]').waitFor();
    check(await page.locator('dialog[data-studio-keysheet] kbd').count() > 10, 'the shortcut sheet lists the key map');
    await page.keyboard.press('Escape');
    check(!(await page.locator('dialog[data-studio-keysheet][open]').count()), 'Esc closes the sheet');
    check(!!(await page.evaluate(() => FluteStudio.store.get().selection)), 'Esc on the sheet keeps the selection');

    await page.click('[data-studio-help-open]');
    await page.locator('#studio-help:popover-open').waitFor();
    await page.click('#studio-help [data-studio-help="again"]');
    check(await page.evaluate(() => FluteStudio.hints.want('add')), 'the help menu brings hints back');
}, { hints: true }).catch((e) => { console.error(e); process.exit(1); });
