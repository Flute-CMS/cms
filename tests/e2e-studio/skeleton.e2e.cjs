'use strict';
// Draft layers only (`skeleton`, and `frame` when the theme's side layout has to be on); both are put back in finally.
const fs = require('fs');
const path = require('path');
const { run, check, confirmLogin, shot, code, editorWithout } = require('./harness.cjs');
const { sheet, settled, slots, preview, onScreen } = require('./skeleton-kit.cjs');

process.env.DESIGN_PHASE = process.env.DESIGN_PHASE || 'p6-skeleton';

const MOVED = '<div class="ly">\n{{&header}}\n{{&main}}\n{{&sidebar}}\n{{&footer}}\n</div>\n';
const CSS = '.ly { --e2e-skeleton: 1; }\n@media (max-width: 600px) { .ly { --e2e-skeleton: 2; } }\n';
const NO_SIDE = '{{&header}}\n{{&main}}\n<aside id="sidebar-nav">{{&zone:shell.sidebar}}</aside>\n{{&footer}}\n';
const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';
const SAVE = /_surface=studio\.skeleton&_action=save/;
const LINT = /_surface=studio\.skeleton&_action=lint/;

const owner = (scheme) => run('skeleton (' + scheme + ')', async ({ page, base, tolerate }) => {
    confirmLogin(page);
    const panel = page.locator('[data-studio-inspector]');
    const tpl = code(panel);
    const css = code(panel, 1);
    const save = panel.locator('[data-studio-code-save]');
    const revision = () => page.evaluate(() => FluteStudio.store.get().layers.skeleton || 0);
    const moved = async (from) => {
        await page.waitForFunction((r) => (FluteStudio.store.get().layers.skeleton || 0) !== r, from);
        await settled(page);
    };
    const enabled = () => page.waitForFunction(() => !document.querySelector('[data-studio-inspector] [data-studio-code-save]').disabled);
    const probe = () => page.evaluate(() => {
        const ly = document.querySelector('[data-studio-frame]').contentDocument.querySelector('.ly');
        return ly ? getComputedStyle(ly).getPropertyValue('--e2e-skeleton').trim() : '';
    });
    const frame = () => page.evaluate(() => FluteStudio.wire.call('studio.frame', 'state', {}).then((a) => a.events['studio:frame.state']));
    const setFrame = async (key, value) => page.evaluate(([k, v, r]) => FluteStudio.wire.call('studio.frame', 'update', { key: k, value: v, revision: r }), [key, value, (await frame()).revision]);

    const before = await sheet(page);
    const layout = (await frame()).values['header.layout'];
    check(before.available && before.draft === null, 'sheet available, no draft at start');

    try {
        await page.click('[data-studio-tab="site"]');
        const node = page.locator('[data-studio-skeleton]');
        await node.waitFor();
        check(await page.evaluate(() => FluteStudio.boot.skeleton.available === true) && (await node.textContent()).trim() === await page.evaluate(() => FluteStudio.t('skeleton.node')), 'node «' + (await node.textContent()).trim() + '» visible for the admin');
        await shot(page, 'skeleton-node');
        await node.click();
        await tpl.ready();
        await css.ready();
        check(await page.evaluate(() => { const s = FluteStudio.store.get(); return s.selection.doc === 'skeleton' && s.selection.id === '' && s.panel === 'inspector'; }), 'selection = {doc: skeleton, id: ""}, inspector open, no tab strip: ' + await panel.locator('.studio-inspector__tabs').isHidden());
        check(await panel.locator('[data-studio-skeleton-part]').count() === before.parts.length && await panel.locator('[data-studio-skeleton-part="main"] .chip:not(.studio-code__key)').count() === 1, 'every theme part listed, main marked required');
        check(await save.isDisabled() && await panel.locator('[data-studio-code-reset]').isHidden(), 'save disabled while clean, reset hidden without a draft');

        const file = path.join(__dirname, '..', '..', 'app', 'Themes', before.theme, 'skeleton.html');
        const own = fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : before.template;
        check((await tpl.value()).trim() === own.trim(), 'default template = the theme\'s skeleton.html');
        await shot(page, 'skeleton-code-default');

        await tpl.fill('{{&header}}\n{{&sidebar}}\n');
        await page.waitForFunction(() => document.querySelector('[data-studio-inspector] [data-studio-code-lint]').hasAttribute('data-errors'));
        const why = await panel.locator('.studio-code__save').getAttribute('data-tooltip');
        check(await save.isDisabled() && /main/.test(why || ''), 'no {{&main}}: save disabled, the reason names it (' + why + ')');
        await shot(page, 'skeleton-code-lint');

        await page.route(LINT, (route) => route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:skeleton.lint': { diagnostics: { template: [], css: [] } } }) }, body: '' }));
        await tpl.fill('{{&header}}\n{{&sidebar}}\n{{&footer}}\n');
        await enabled();
        const rev0 = await revision();
        await tolerate(async () => {
            await save.click();
            await panel.locator('[data-studio-code-alert]:not([hidden])').waitFor({ timeout: 10000 });
        });
        check(/main/.test(await panel.locator('[data-studio-code-alert]').textContent()) && (await sheet(page)).draft === null && (await revision()) === rev0, 'refused save: the panel shows the server\'s reason, nothing stored (' + (await panel.locator('[data-studio-code-alert]').textContent()).trim() + ')');
        await page.unroute(LINT);

        await tpl.fill(MOVED);
        await css.fill(CSS);
        await enabled();
        let from = await revision();
        await save.click();
        await moved(from);
        const order = await slots(page);
        check(order.indexOf('main') !== -1 && order.indexOf('main') < order.indexOf('sidebar'), 'canvas reloaded: sidebar placed after main (' + order.join(' ') + ')');
        check((await probe()) === '1', 'the template\'s own CSS reached the canvas');
        check((await sheet(page)).draft.template.trim() === MOVED.trim() && await page.evaluate(() => FluteStudio.history.size().undo === 1), 'draft stored, one history entry');
        check(await page.evaluate(() => FluteStudio.store.get().selection.doc === 'skeleton') && await panel.locator('[data-studio-code-reset]').isVisible(), 'node still selected after the reload, reset shown');
        await page.waitForFunction(() => document.querySelector('[data-studio-frame]').contentDocument.querySelectorAll('.studio-ov__slot:not([hidden])').length >= 3);
        check(true, 'placed parts are outlined on the canvas');
        await page.waitForTimeout(3000); // the «saved» island line passes
        await shot(page, 'skeleton-code-saved');

        const typed = MOVED.replace('class="ly"', 'class="ly e2e-typed"');
        await tpl.fill(typed);
        await enabled();
        await page.route(SAVE, (route) => route.continue({ postData: route.request().postData().replace(/revision=\d+/, 'revision=' + (from - 1)) }));
        await tolerate(async () => {
            await save.click();
            await page.waitForFunction((t) => [...document.querySelectorAll('[data-studio-inspector] .studio-code__note')].some((n) => !n.hidden && n.textContent === t), await page.evaluate(() => FluteStudio.t('skeleton.stale')), { timeout: 10000 });
        });
        await page.unroute(SAVE);
        check((await tpl.value()) === typed && (await sheet(page)).draft.template.trim() === MOVED.trim(), 'stale save: note shown, the typed text kept, the stored draft untouched');
        await tpl.fill(MOVED);

        const dialog = page.locator('[data-studio-dialog="publish"]');
        await page.click('[data-studio-publish]');
        await dialog.locator('[data-studio-publish-row="layer:skeleton"]').waitFor({ timeout: 10000 });
        check((await dialog.textContent()).includes(await page.evaluate(() => FluteStudio.t('skeleton.node'))), 'publish dialog lists «Шаблон сайта»');
        await shot(page, 'skeleton-publish');
        // The dialog asks the checks once its rows are up: wait for that answer before judging «no warning».
        const asked = () => page.waitForResponse((r) => /_surface=studio\.check&_action=state/.test(r.url()));
        const noted = () => dialog.locator('[data-studio-publish-warnings="skeleton"] li').allTextContents();
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        let answered = asked();
        await page.click('[data-studio-publish]');
        await answered;
        await dialog.locator('[data-studio-publish-row="layer:skeleton"]').waitFor({ timeout: 10000 });
        check((await noted()).length === 0, 'publish dialog: no warning under a template that places every part');
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        const issues = () => page.evaluate(() => FluteStudio.wire.call('studio.check', 'state', {}).then((a) => ((a.events['studio:check.state'] || {}).issues || []).filter((i) => i.check === 'skeleton').map((i) => i.message)));
        check((await issues()).length === 0, 'a template that places every part raises no site-template warning');
        await preview(page, base, { width: 390, height: 844 }, async (site) => {
            check(await site.locator('body[data-fs-skeleton]').count() === 1, 'draft preview renders the template');
            const toggle = site.locator('#mobile-sidebar-toggle');
            const nav = site.locator('#sidebar-nav');
            if (await toggle.count() && await onScreen(toggle)) {
                check(!(await onScreen(nav)), '390 px: the navigation drawer starts closed');
                await toggle.click();
                await site.waitForTimeout(600);
                check(await onScreen(nav), '390 px: the drawer toggle opens #sidebar-nav');
            } else {
                check(await site.locator('#tabbar').isVisible(), '390 px: no drawer in this frame, the tab bar is the phone menu');
            }
            await site.screenshot({ path: path.join('tmp', 'e2e-studio', 'design', process.env.DESIGN_PHASE, 'skeleton-phone-390-' + scheme + '.png') });
        });

        if (layout !== 'side') await setFrame('header.layout', 'side');
        from = await revision();
        await tpl.fill(NO_SIDE);
        await enabled();
        await save.click();
        await moved(from);
        const warned = await issues();
        check(warned.length === 1, 'side layout without the sidebar part: the pre-publish check warns (' + warned.join(' | ') + ')');
        answered = asked();
        await page.click('[data-studio-publish]');
        await answered;
        await dialog.locator('[data-studio-publish-warnings="skeleton"]').waitFor({ timeout: 10000 });
        check((await noted()).join(' | ') === warned.join(' | '), 'publish dialog shows that warning under «Шаблон сайта» (' + (await noted()).join(' | ') + ')');
        check(await dialog.locator('[data-studio-publish-warnings="skeleton"]').evaluate((list) => list.previousElementSibling.querySelector('[data-studio-publish-row="layer:skeleton"]') !== null
            && !document.querySelector('[data-studio-dialog="publish"] [data-studio-dialog-submit]').disabled), 'the warning sits under its row and does not block the publish button');
        await shot(page, 'skeleton-publish-warning');
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });

        await panel.locator('.studio-inspector__title').click();
        from = await revision();
        await page.keyboard.press(MOD + '+z');
        await moved(from);
        check((await slots(page)).indexOf('main') < (await slots(page)).indexOf('sidebar') && (await sheet(page)).draft.template.trim() === MOVED.trim(), '⌘Z: the previous template is back on the canvas and in the draft');
        from = await revision();
        await page.keyboard.press(MOD + '+z');
        await moved(from);
        check((await slots(page)).length === 0 && (await sheet(page)).draft === null, '⌘Z again: the theme\'s own layout renders (no placed parts), no draft');
        await page.waitForFunction((t) => FluteStudio.codeEditor.of(document.querySelector('[data-studio-inspector] .studio-code-editor')).value() === t, before.template);
        from = await revision();
        await page.keyboard.press(MOD + '+Shift+z');
        await moved(from);
        check((await slots(page)).indexOf('main') < (await slots(page)).indexOf('sidebar') && (await probe()) === '1', '⇧⌘Z: moved again');

        from = await revision();
        await panel.locator('[data-studio-code-reset]').click();
        await page.locator('dialog[open] [data-studio-dialog-submit]').waitFor();
        await shot(page, 'skeleton-reset-confirm');
        await page.locator('dialog[open] [data-studio-dialog-submit]').click();
        await moved(from);
        check((await sheet(page)).draft === null && (await slots(page)).length === 0, 'reset: draft gone, the theme\'s own layout renders');
        await panel.locator('[data-studio-inspector-back]').click();
        check(await page.evaluate(() => FluteStudio.store.get().selection === null) && await page.locator('body[data-studio-wide-panel]').count() === 0, 'back deselects, the panel is narrow again');
    } finally {
        await page.unroute(SAVE).catch(() => {});
        await page.unroute(LINT).catch(() => {});
        const now = await sheet(page).catch(() => null);
        if (now && now.draft) console.warn('  cleanup: reset the site template draft', (await page.evaluate((r) => FluteStudio.wire.call('studio.skeleton', 'reset', { revision: r }), now.revision)).status);
        if ((await frame()).values['header.layout'] !== layout) await setFrame('header.layout', layout);
    }
}, { colorScheme: scheme });

const stranger = () => run('skeleton without the CSS right', async ({ page, tolerate }) => {
    await page.click('[data-studio-tab="site"]');
    await page.locator('.studio-tree__group').first().waitFor();
    check(await page.locator('[data-studio-skeleton]').count() === 0, 'no «Шаблон сайта» node for an editor without sections.css');
    const read = await tolerate(() => page.evaluate(() => FluteStudio.wire.call('studio.skeleton', 'read', {}).then((r) => ({ ok: r.ok, state: r.events['studio:skeleton.state'] || null }))));
    check(!read.ok && !read.state, 'the surface refuses that editor');
}, { as: editorWithout('sections.css') });

(async () => {
    const only = process.argv[2];
    if (!only || only === 'light') await owner('light');
    if (!only || only === 'dark') await owner('dark');
    if (!only || only === 'stranger') await stranger();
})().catch((e) => { console.error(e); process.exit(1); });
