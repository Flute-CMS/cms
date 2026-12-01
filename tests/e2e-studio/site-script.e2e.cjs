'use strict';
const { run, check, confirmLogin, shot, code, editorWithout } = require('./harness.cjs');

process.env.DESIGN_PHASE = process.env.DESIGN_PHASE || 'p6-scripts';

const MARK = "flute.site.ready(function () {\n  document.body.setAttribute('data-e2e-ui-script', '1');\n});";
const THROWS = 'var ok = 1;\nflute.site.ready(function () {\n  missingSiteFunction();\n});';
const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';

const delivery = () => run('site-script', async ({ page, canvas, base }) => {
    confirmLogin(page);
    const scripts = (action, data) => page.evaluate(([a, d]) => FluteStudio.wire.call('studio.scripts', a, d)
        .then((r) => r.events['studio:scripts.state'] || {}), [action, data || {}]);
    const reload = () => page.evaluate(() => { FluteStudio.app.layerChanged('scripts'); return FluteStudio.app.settled(); });
    const save = async (script) => {
        const state = await scripts('save', { script, revision: (await scripts('read')).revision });
        check(state.status === 'saved', 'draft saved (' + state.status + ' ' + (state.detail || '') + ')');
        await reload();
    };
    const guest = (path) => page.evaluate((p) => fetch(p, { credentials: 'omit' }).then((r) => r.text()), path);
    const note = async () => {
        const sent = page.waitForRequest((r) => r.url().includes('_action=look'));
        await page.evaluate(() => FluteStudio.ai.look.take('e2e-site-script', { call: 'studio.look(viewport)' }));
        return String((await sent).postDataJSON().note || '');
    };

    check((await scripts('read')).status === 'ok', 'owner reads the layer state');

    try {
        await save("flute.site.ready(function () {\n  document.body.setAttribute('data-e2e-site-script', String(Number(document.body.getAttribute('data-e2e-site-script') || 0) + 1));\n});");
        await canvas.locator('body[data-e2e-site-script="1"]').waitFor({ state: 'attached', timeout: 15000 });
        check(true, 'draft script ran on the canvas through flute.site.ready');
        check(await canvas.locator('script[data-studio-site-script][defer]').count() === 1, 'one deferred script tag on the canvas');

        for (const path of ['/', '/?studio=canvas', '/?studio=preview']) {
            const html = await guest(path);
            check(html.includes('</html>') && !html.includes('data-studio-site-script') && !html.includes('data-e2e-site-script'), 'guest on ' + path + ' gets no draft script');
        }

        // The API's promise: ready() runs again after a boosted navigation. Draft preview is the canvas without the guard.
        const site = await page.context().newPage();
        try {
            await site.goto(base + '/?studio=preview');
            await site.locator('body[data-e2e-site-script="1"]').waitFor({ state: 'attached', timeout: 15000 });
            const href = await site.evaluate(() => {
                const link = Array.from(document.querySelectorAll('a[href]')).find((a) => {
                    if (new URL(a.href).origin !== location.origin || a.getAttribute('href').startsWith('#')) return false;
                    const boost = a.closest('[hx-boost]');
                    const path = new URL(a.href).pathname;

                    return boost && boost.getAttribute('hx-boost') !== 'false' && path !== location.pathname && !/^\/(admin|logout|api)/.test(path) && a.target !== '_blank';
                });

                if (link) link.setAttribute('data-e2e-nav', '');

                return link ? link.getAttribute('href') : '';
            });
            check(href !== '', 'a boosted link exists on the preview page');
            await site.locator('[data-e2e-nav]').first().evaluate((a) => a.click());
            await site.locator('body[data-e2e-site-script="2"]').waitFor({ state: 'attached', timeout: 15000 });
            check(true, 'ready() ran again after the boosted navigation to ' + href);
            await site.waitForTimeout(500);
            check(await site.locator('body').getAttribute('data-e2e-site-script') === '2', 'exactly once per navigation');
            check(await site.locator('script[data-studio-site-script]').count() === 1, 'the swapped page did not add a second script tag');
        } finally {
            await site.goto(base + '/?studio=off');
            await site.close();
        }

        if (await page.evaluate(() => !!(FluteStudio.ai && FluteStudio.ai.look))) {
            check(!(await note()).includes('SITE SCRIPT ERROR'), 'a clean script leaves the look note alone');

            await save("var ok = 1;\nflute.site.ready(function () {\n  missingSiteFunction();\n});");
            const runtime = await note();
            check(/^SITE SCRIPT ERROR: missingSiteFunction is not defined line 3\n/.test(runtime), 'runtime error + line in the look note: ' + runtime.split('\n')[0]);
            check(runtime.includes('canvas: '), 'measurements still follow');

            // The broken script is the point of this step: its page error is expected from here on.
            page.removeAllListeners('pageerror');
            await save("var a = 1;\nvar b = 2;\nvar c = ;\n");
            const syntax = await note();
            check(/^SITE SCRIPT ERROR: .*Unexpected token.* line 3\n/.test(syntax), 'syntax error + line in the look note: ' + syntax.split('\n')[0]);
            check(await canvas.locator('#main, main').count() > 0, 'the page still renders with a broken script');
        } else {
            console.warn('  AI is off on this server: look note checks skipped');
        }

        const refused = await scripts('save', { script: 'document.write("x")', revision: (await scripts('read')).revision });
        check(refused.status === 'invalid' && refused.diagnostics[0].code === 'forbidden', 'document.write is refused by the surface');
    } finally {
        const gone = await scripts('reset', { revision: (await scripts('read')).revision });
        check(gone.status === 'saved' && gone.bytes === 0, 'draft reset');
        await reload();
        check(await canvas.locator('script[data-studio-site-script]').count() === 0, 'no script tag after the reset');
    }
});

/** The «Скрипты сайта» node and its Code panel, as the owner. @param {'light' | 'dark'} scheme */
const panelRun = (scheme) => run('site-script panel (' + scheme + ')', async ({ page, canvas }) => {
    confirmLogin(page);
    const sheet = () => page.evaluate(() => FluteStudio.wire.fragment('studio.scripts', 'sheet', {}).then(JSON.parse));
    const revision = () => page.evaluate(() => FluteStudio.store.get().layers.scripts || 0);
    const moved = async (from) => {
        await page.waitForFunction((r) => (FluteStudio.store.get().layers.scripts || 0) !== r, from);
        await page.evaluate(() => FluteStudio.app.settled());
    };
    const panel = page.locator('[data-studio-inspector]');
    const editor = code(panel);
    const saveButton = panel.locator('[data-studio-code-save]');
    const live = panel.locator('[data-studio-script-error]');
    const shown = (text) => page.waitForFunction((t) => {
        const wrap = document.querySelector('[data-studio-inspector] .studio-code-editor');
        return !!wrap && FluteStudio.codeEditor.of(wrap).value() === t;
    }, text);
    const saveText = async (text) => {
        const from = await revision();
        await editor.fill(text);
        await page.waitForFunction(() => !document.querySelector('[data-studio-inspector] [data-studio-code-save]').disabled);
        await saveButton.click();
        await moved(from);
    };

    try {
        check((await sheet()).script === '', 'no draft script at start');
        check(await page.evaluate(() => FluteStudio.boot.scripts.available === true), 'boot.scripts.available for the owner');
        await page.click('[data-studio-tab="site"]');
        const node = page.locator('[data-studio-scripts]');
        await node.waitFor();
        // Asked of the document in one step: the tree is rebuilt several times while the editor boots, and a node
        // resolved before a rebuild is detached by the time it is looked at.
        check(await page.evaluate(() => {
            const row = document.querySelector('[data-studio-scripts]');
            const above = row && row.previousElementSibling;

            return !!row && (!document.querySelector('[data-studio-skeleton]') || (!!above && above.hasAttribute('data-studio-skeleton')));
        }), 'node sits right under «Шаблон сайта»');
        await shot(page, 'scripts-node');

        await node.click();
        await editor.ready();
        check(await page.evaluate(() => { const s = FluteStudio.store.get(); return s.selection.doc === 'scripts' && s.selection.id === '' && s.panel === 'inspector'; }), 'selection = {doc: scripts, id: ""}, inspector open');
        check(await node.evaluate((n) => n.classList.contains('is-selected')), 'node marked selected');
        check(await panel.locator('.studio-inspector__tabs').isHidden(), 'no tab strip');
        check(await panel.locator('.studio-code-editor').count() === 1, 'one editor');
        check(await saveButton.isDisabled() && await panel.locator('[data-studio-code-reset]').isHidden(), 'save disabled and reset hidden without a draft');
        check(await live.isHidden(), 'no runtime error shown for an empty draft');

        // Valid syntax, refused by the server lint only.
        await editor.fill('var a = 1;\ndocument.write("x");');
        await page.waitForFunction(() => document.querySelector('[data-studio-inspector] [data-studio-code-lint]').hasAttribute('data-errors'));
        check(await saveButton.isDisabled(), 'save disabled by the server lint');
        check(await panel.locator('.cm-lintRange-error').count() > 0, 'the refused line is marked in the editor');
        check(await panel.locator('.tok-keyword').count() > 0, 'JavaScript is highlighted');
        await shot(page, 'scripts-lint');

        const entries = await page.evaluate(() => FluteStudio.history.size().undo);
        await editor.fill(MARK);
        await page.waitForFunction(() => !document.querySelector('[data-studio-inspector] [data-studio-code-save]').disabled);
        await shot(page, 'scripts-code');
        const start = await revision();
        await saveButton.click();
        await moved(start);
        await canvas.locator('body[data-e2e-ui-script="1"]').waitFor({ state: 'attached', timeout: 15000 });
        check(true, 'saved draft runs on the reloaded canvas');
        check((await sheet()).script === MARK, 'draft stored');
        check(await page.evaluate(() => FluteStudio.history.size().undo) === entries + 1, 'one history entry per save');
        check(await page.evaluate(() => FluteStudio.store.get().selection.doc === 'scripts'), 'node still selected after the canvas reload');
        check(await panel.locator('[data-studio-code-reset]').isVisible(), 'reset shown with a draft');
        check(await live.isHidden(), 'a clean script shows no runtime error');
        await page.evaluate(() => FluteStudio.store.set({ aiBusy: true }));
        check(await panel.locator('[data-studio-code-reset][data-studio-locked]').count() === 1, 'save and reset lock while an AI run is busy');
        await page.evaluate(() => FluteStudio.store.set({ aiBusy: false }));
        check(await panel.locator('[data-studio-code-reset][data-studio-locked]').count() === 0, 'and unlock after it');

        await saveText(THROWS);
        await live.waitFor({ state: 'visible', timeout: 15000 });
        const said = await live.textContent();
        check(/missingSiteFunction/.test(said) && /\b3\b/.test(said), 'runtime error with its line in the panel: ' + said);
        await page.waitForTimeout(3000); // the «saved» island line passes
        await shot(page, 'scripts-runtime');

        // The canvas spoke before this mount: a re-opened panel asks again.
        await page.evaluate(() => FluteStudio.app.select(null));
        await node.click();
        await live.waitFor({ state: 'visible', timeout: 15000 });
        check(/missingSiteFunction/.test(await live.textContent()), 're-opened panel shows the error again');

        if (await page.evaluate(() => !!(FluteStudio.ai && FluteStudio.ai.mode && FluteStudio.ai.chat))) {
            await page.evaluate(() => { FluteStudio.ai.mode.set('ai'); FluteStudio.app.select('scripts', ''); });
            await page.locator('[data-studio-ai-chips] .studio-ai__chip').first().waitFor();
            check(await page.locator('[data-studio-ai-chips] .studio-ai__chip').count() === 1 && await page.locator('[data-studio-ai-chips] .studio-ai__manual').count() === 0, 'AI mode: the chat shows the page chip only, no block chip for the node');
            await page.evaluate(() => { FluteStudio.ai.mode.set('manual'); FluteStudio.app.select('scripts', ''); });
            await editor.ready();
        }

        // ⌘Z from outside the editor (typing owns the key inside it).
        await page.evaluate(() => { if (document.activeElement instanceof HTMLElement) document.activeElement.blur(); });
        let from = await revision();
        await page.keyboard.press(MOD + '+z');
        await moved(from);
        check((await sheet()).script === MARK, 'undo: the previous script is back in the draft');
        await shown(MARK);
        await canvas.locator('body[data-e2e-ui-script="1"]').waitFor({ state: 'attached', timeout: 15000 });
        await live.waitFor({ state: 'hidden', timeout: 15000 });
        check(true, 'undo: panel, canvas and the error line follow');
        from = await revision();
        await page.keyboard.press(MOD + '+Shift+z');
        await moved(from);
        check((await sheet()).script === THROWS, 'redo: the throwing script again');
        await live.waitFor({ state: 'visible', timeout: 15000 });

        from = await revision();
        await panel.locator('[data-studio-code-reset]').click();
        await page.locator('dialog[open] [data-studio-dialog-submit]').click();
        await moved(from);
        check((await sheet()).script === '', 'reset: draft empty');
        await shown('');
        check(await canvas.locator('script[data-studio-site-script]').count() === 0, 'reset: no script tag on the canvas');
        await live.waitFor({ state: 'hidden', timeout: 15000 });
        check(await panel.locator('[data-studio-code-reset]').isHidden(), 'reset hidden again');
    } finally {
        const now = await sheet().catch(() => null);
        if (now && now.script) await page.evaluate((r) => FluteStudio.wire.call('studio.scripts', 'reset', { revision: r }), now.revision);
    }
}, { colorScheme: scheme });

const stranger = () => run('site-script non-owner', async ({ page, tolerate }) => {
    await page.click('[data-studio-tab="site"]');
    await page.locator('.studio-tree__group, [data-studio-skeleton]').first().waitFor();
    check(await page.evaluate(() => FluteStudio.boot.scripts.available === false), 'boot.scripts.available is false without the owner right');
    check(await page.locator('[data-studio-scripts]').count() === 0, 'no «Скрипты сайта» node for an editor');
    const read = await tolerate(() => page.evaluate(() => FluteStudio.wire.call('studio.scripts', 'read', {}).then((r) => ({ ok: r.ok, state: r.events['studio:scripts.state'] || null }))));
    check(!read.ok && !read.state, 'the surface refuses that editor');
}, { as: editorWithout('admin.boss') });

(async () => {
    const only = process.argv[2];
    if (!only || only === 'delivery') await delivery();
    if (!only || only === 'panel') await panelRun('light');
    if (!only || only === 'panel' || only === 'dark') await panelRun('dark');
    if (!only || only === 'stranger') await stranger();
})().catch((e) => { console.error(e); process.exit(1); });
