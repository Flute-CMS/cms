'use strict';
// Код: a site-wide template edit reaches every block of the type and undoes; "Сохранить как вариант…"
// changes only the selected block; resetting a fork in use is refused inline (danger confirm); a dropped
// contract hook disables Save. Leaves the `blocks` layer as it found it.
const { run, check, confirmLogin, outline, code } = require('./harness.cjs');

const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';
const MARK = 'E2E-CODE';

/** The template with a marker paragraph in front (templates are fragments, not one root). */
const marked = (template) => '<p>' + MARK + '</p>' + template;

run('code', async ({ page, canvas, seed }) => {
    confirmLogin(page);
    const docKey = await page.evaluate(() => 'page:' + FluteStudio.boot.page.id);
    const sheet = (type) => page.evaluate((t) => FluteStudio.wire.call('studio.blocks', 'read', { type: t })
        .then((a) => a.events['studio:blocks.state']), type);
    const layer = () => page.evaluate(() => FluteStudio.store.get().layers.blocks);
    const layerMoved = (from) => page.waitForFunction((r) => FluteStudio.store.get().layers.blocks !== r, from, { timeout: 10000 });
    const blur = () => page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });
    const markup = code(page.locator('[data-studio-inspector] .studio-code__block').first());
    const save = page.locator('[data-studio-code-save]');
    const lintLine = page.locator('[data-studio-code-lint]');
    const hadHero = !!((await sheet('hero')).override || {}).hero;
    const forks = [];
    let heroId = null;

    try {
        await seed(['hero', 'hero', 'ui.html']);
        const [a, b] = (await outline(page)).filter((r) => r.type === 'hero').map((r) => r.id);
        heroId = a;
        const blockA = canvas.locator('[data-fs-id="' + a + '"]');
        const blockB = canvas.locator('[data-fs-id="' + b + '"]');

        await page.evaluate(() => { try { localStorage.removeItem('flute.studio.code.shown'); } catch (e) { /* storage off */ } });
        await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [docKey, a]);
        await page.locator('[data-studio-inspector-tab="look"]').waitFor();
        check(!(await page.locator('[data-studio-inspector-tab="code"]').count()), 'Код is not a tab beside Настройки and Вид until someone opens it');
        await page.locator('.studio-inspector__head [aria-haspopup="menu"]').click();
        await page.locator('[data-studio-menu-code]').click();
        await markup.ready();
        check(await page.locator('[data-studio-inspector-tab="code"][aria-selected="true"]').count() === 1, '«Код блока» in the block menu opens Код, which then stays in the tab row');
        check(await page.evaluate(() => localStorage.getItem('flute.studio.code.shown') === '1'), 'the editor remembers that Код was opened');
        const scope = await page.locator('[data-studio-inspector] .studio-inspector__body').evaluate((n) => {
            const first = n.querySelector('.studio-code__scope');
            return { first: !!first && first === n.querySelector('p'), size: first ? parseFloat(getComputedStyle(first).fontSize) : 0, body: parseFloat(getComputedStyle(document.body).fontSize) };
        });
        check(scope.first && scope.size >= 14, 'the «меняет вид всех блоков» line comes first, at body size (' + scope.size + 'px)');
        const panelWidth = () => page.locator('[data-studio-panel]').evaluate((n) => n.getBoundingClientRect().width);
        check(await page.evaluate(() => document.body.hasAttribute('data-studio-wide-panel')) && (await panelWidth()) > 500, 'the panel widens while Код is open');
        await markup.wrap.locator('.tok-typeName').first().waitFor({ timeout: 10000 });
        check(await markup.wrap.locator('.cm-lineNumbers .cm-gutterElement').count() > 1, 'CodeMirror loaded lazily: highlighted, line numbers');
        check(await markup.wrap.locator('.cm-studio-tag').count() > 0, 'template tags {{…}} are marked apart from HTML');
        check(await markup.wrap.locator('.cm-content').getAttribute('spellcheck') === 'false', 'spellcheck is off');
        const original = await markup.value();
        check(original.length > 0 && !original.includes(MARK), 'markup holds the default template');
        check(await page.locator('[data-studio-code-save]').isDisabled(), 'Save disabled while nothing changed');

        // Site-wide save → both heroes, then undo → both back.
        let from = await layer();
        // Lint: a dropped attribute warns (Save stays), a removed hook errors (Save off, reason in the tooltip).
        await markup.fill('<div onclick="x">' + original + '</div>');
        await markup.wrap.locator('.cm-lintRange-warning').first().waitFor({ timeout: 10000 });
        check(/1 /.test(await lintLine.textContent()) && !(await save.isDisabled()), 'onclick warns, Save stays on: ' + (await lintLine.textContent()));
        await markup.wrap.locator('.cm-lintRange-warning').first().hover();
        const tip = await page.locator('.cm-tooltip-lint').first().textContent({ timeout: 5000 }).catch(() => '');
        check(tip.includes('onclick'), 'hover names the dropped attribute: ' + tip.trim());
        const heroHooks = ((await sheet('hero')).contract || {});
        const need = (heroHooks.ids || []).map((i) => ['id', i]).concat((heroHooks.hooks || []).map((h) => [h, null]));
        if (need.length) {
            const [attr, val] = need[0];
            const re = val ? new RegExp('\\sid="' + val + '"') : new RegExp('\\s' + attr + '(="[^"]*")?', 'g');
            await markup.fill(original.replace(re, ''));
            await markup.wrap.locator('.cm-lintRange-error, .cm-lint-marker-error').first().waitFor({ timeout: 10000 });
            await page.waitForFunction(() => document.querySelector('[data-studio-code-save]').disabled);
            check(true, 'a removed hook is an error and disables Save');
            check(((await page.locator('.studio-code__save').getAttribute('data-tooltip')) || '').length > 0, 'the disabled Save says why in its tooltip');
            await page.screenshot({ path: 'tmp/e2e-studio/code-lint.png' });
        } else {
            await markup.fill('<p>{{&nope}}</p>' + original);
            await markup.wrap.locator('.cm-lintRange-warning').first().waitFor({ timeout: 10000 });
            await markup.fill('');
            await page.waitForFunction(() => document.querySelector('[data-studio-code-save]').disabled && document.querySelector('[data-studio-code-lint][data-errors]'), null, { timeout: 10000 });
            check(true, 'an empty template is an error and disables Save (hero has no required hooks)');
        }
        await markup.fill(original);
        await page.waitForFunction(() => !document.querySelector('[data-studio-code-lint][data-errors]'), null, { timeout: 10000 });

        await markup.fill(marked(original));
        await page.waitForFunction(() => !document.querySelector('[data-studio-code-save]').disabled, null, { timeout: 10000 });
        check(true, 'Save enabled after an edit');
        await page.locator('[data-studio-code-save]').click();
        await layerMoved(from);
        await blockA.filter({ hasText: MARK }).waitFor({ timeout: 15000 });
        await blockB.filter({ hasText: MARK }).waitFor({ timeout: 15000 });
        check(true, 'saved template shows on both heroes (site-wide)');
        check(await page.getByText(await page.evaluate(() => FluteStudio.t('code.saved'))).first().isVisible(), 'toast «saved»');

        from = await layer();
        await blur();
        await page.keyboard.press(MOD + '+z');
        await layerMoved(from);
        await canvas.locator('[data-fs-id="' + a + '"]:not(:has-text("' + MARK + '"))').waitFor({ timeout: 15000 });
        await canvas.locator('[data-fs-id="' + b + '"]:not(:has-text("' + MARK + '"))').waitFor({ timeout: 15000 });
        check(true, MOD + '+Z: both heroes back to the standard template');
        await page.waitForFunction(() => !FluteStudio.codeEditor.of(document.querySelector('[data-studio-inspector] .studio-code-editor')).value().includes('E2E-CODE'));
        check(true, 'the editor shows the restored template after undo');

        // Fork: only the selected hero changes.
        await markup.fill(marked(await markup.value()));
        await page.locator('[data-studio-code-fork]').click();
        const dialog = page.locator('dialog[data-studio-dialog="variant"][open]');
        await dialog.waitFor();
        await dialog.locator('[data-studio-code-label]').fill('E2E');
        await dialog.locator('[data-studio-code-label]').press('Enter'); // Enter = «Сохранить», not «Отмена»
        await page.waitForFunction(([d, id]) => /^v[a-z0-9]+$/.test((FluteStudio.store.block(d, id) || {}).variant || ''), [docKey, a], { timeout: 10000 });
        const variant = await page.evaluate(([d, id]) => FluteStudio.store.block(d, id).variant, [docKey, a]);
        forks.push('hero@' + variant);
        await blockA.filter({ hasText: MARK }).waitFor({ timeout: 15000 });
        await page.waitForTimeout(500);
        check(!(await blockB.textContent()).includes(MARK), 'the fork changes only the selected hero (' + variant + ')');
        check((await sheet('hero')).override.hero === undefined || hadHero, 'the site-wide hero look is untouched');
        check(await page.evaluate((v) => FluteStudio.boot.palette.some((r) => r.variant === v && r.category === 'saved'), variant), 'the fork of a listed type is offered under saved blocks');

        // The tab follows the block onto its fork; resetting it while in use is refused inline.
        await page.locator('.studio-code__scope', { hasText: 'E2E' }).waitFor({ timeout: 10000 });
        check(true, 'Код scope names the variant');

        // Clean slate: the fork's classes leave the base sheet, the other hero keeps its look, undo brings them back.
        const fresh = page.locator('[data-studio-code-fresh]');
        check(await fresh.isVisible(), 'a template on the base classes offers the clean slate');
        from = await layer();
        await fresh.click();
        await page.getByText(await page.evaluate(() => FluteStudio.t('code.fresh_done'))).first().waitFor({ timeout: 10000 });
        check(true, 'the island says the standard look is gone and undo returns it');
        await layerMoved(from);
        await blockA.locator('[class*="own-hero__"]').first().waitFor({ timeout: 15000 });
        check(await blockA.locator('[class*="fs-hero__"]').count() === 0, 'the clean slate renames the block\'s classes in the canvas');
        check(await blockB.locator('[class*="own-"]').count() === 0, 'the other hero keeps the standard look');
        await page.waitForFunction(() => !FluteStudio.codeEditor.of(document.querySelector('[data-studio-inspector] .studio-code-editor')).value().includes('fs-hero__'));
        await fresh.waitFor({ state: 'hidden', timeout: 10000 });
        check(true, 'the editor shows the renamed classes and the offer leaves');
        await page.screenshot({ path: 'tmp/e2e-studio/code-fresh.png' });
        from = await layer();
        await blur();
        await page.keyboard.press(MOD + '+z');
        await layerMoved(from);
        await blockA.locator('[class*="fs-hero__"]').first().waitFor({ timeout: 15000 });
        await fresh.waitFor({ state: 'visible', timeout: 10000 });
        check(true, MOD + '+Z returns the standard look and the offer');
        await page.locator('[data-studio-code-reset]').click();
        const confirm = page.locator('dialog[data-studio-dialog="confirm"][open]');
        await confirm.waitFor();
        check(await confirm.locator('[data-studio-dialog-submit].button--danger').count() === 1, 'reset confirm uses the danger button');
        await confirm.locator('[data-studio-dialog-submit]').click();
        await page.locator('[data-studio-code-alert]:not([hidden])').waitFor({ timeout: 10000 });
        const reason = await page.locator('[data-studio-code-alert]').textContent();
        const pageName = await page.evaluate(() => FluteStudio.boot.page.name);
        check(reason.includes(pageName) && !reason.includes('— switch'), 'localized refusal names the page: ' + reason.trim());
        check(await page.locator('dialog[data-studio-dialog="confirm"] [data-studio-dialog-submit].button--danger').count() === 0, 'confirm button style restored after close');
        await page.screenshot({ path: 'tmp/e2e-studio/code-refused.png' });

        // Contract: dropping a required hook disables Save (never saved).
        const zone = await page.evaluate(() => FluteStudio.store.get().order.filter((k) => k.indexOf('zone:') === 0));
        let probe = null;
        for (const key of zone) {
            const rows = await page.evaluate((k) => (FluteStudio.store.doc(k) || { blocks: [] }).blocks.map((r) => ({ id: r.id, type: r.type })), key);
            for (const row of rows) {
                const s = await sheet(row.type);
                if (s && s.contract && s.contract.hooks && s.contract.hooks.length) { probe = { key, row, hooks: s.contract.hooks }; break; }
            }
            if (probe) break;
        }
        if (!probe) {
            console.log('  skip contract check: no zone block with contract hooks');
        } else {
            await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [probe.key, probe.row.id]);
            await page.locator('[data-studio-inspector-tab="code"]').click();
            await markup.ready();
            await page.waitForFunction((t) => { const n = document.querySelector('[data-studio-inspector] .studio-code-editor'); return !!n && FluteStudio.codeEditor.of(n).value().includes(t); }, probe.hooks[0]);
            const hook = probe.hooks[0];
            const text = await markup.value();
            await markup.fill(text.split(new RegExp('\\s' + hook.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '(="[^"]*")?', 'g')).join(''));
            await page.locator('[data-studio-code-hooks] [data-missing]').first().waitFor();
            await markup.wrap.locator('.cm-lint-marker-error').first().waitFor({ timeout: 10000 });
            check(/1 /.test(await lintLine.textContent()) && (await lintLine.getAttribute('data-errors')) !== null, 'the missing hook is a lint error: ' + (await lintLine.textContent()));
            check(((await page.locator('.studio-code__save').getAttribute('data-tooltip')) || '').includes(hook), 'the disabled Save names the hook in its tooltip');
            check(await page.locator('[data-studio-code-save]').isDisabled(), 'Save disabled without the [' + hook + '] hook (' + probe.row.type + ')');
            check(await page.locator('[data-studio-code-fork]').isDisabled(), 'Save as variant disabled too');
            await page.screenshot({ path: 'tmp/e2e-studio/code-hook.png' });
        }

        // The standard hero's Код lists the fork with «Удалить»: refused while in use, gone once unused.
        await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [docKey, b]);
        const drop = page.locator('[data-studio-code-drop="' + variant + '"]');
        await drop.waitFor({ timeout: 10000 });
        check(true, 'Код of the standard hero lists the fork');
        await drop.click();
        await confirm.waitFor();
        await confirm.locator('[data-studio-dialog-submit]').click();
        await page.locator('[data-studio-code-alert]:not([hidden])').waitFor({ timeout: 10000 });
        check((await page.locator('[data-studio-code-alert]').textContent()).includes(pageName), 'deleting a fork in use is refused naming the page');
        await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [docKey, a]);
        // A refusal is a passing line with its reason, never «Не сохранено / Повторить».
        check(await page.evaluate(() => FluteStudio.store.get().status) === 'refused', 'the refused delete is not a lasting failure');
        await page.waitForFunction(() => document.querySelector('[data-studio-island]').getAttribute('data-form') === 'compact', null, { timeout: 10000 });
        check(true, 'the refusal line passes on its own');
        await page.evaluate(([d, id]) => FluteStudio.ops.apply(d, 'variant', { section: id, variant: 'default' }), [docKey, a]);
        await page.waitForFunction(() => FluteStudio.store.get().status === 'idle', null, { timeout: 10000 });
        check(true, 'the status line clears once a later write succeeds');
        await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [docKey, b]);
        await drop.waitFor({ timeout: 10000 });
        const from2 = await layer();
        await drop.click();
        await confirm.waitFor();
        await confirm.locator('[data-studio-dialog-submit]').click();
        await layerMoved(from2);
        await page.getByText(await page.evaluate(() => FluteStudio.t('code.fork_removed'))).first().waitFor();
        await drop.waitFor({ state: 'detached', timeout: 10000 });
        check(true, 'an unused fork is deleted from the list (toast «Вариант удалён»)');
        forks.length = 0;

        // The raw-HTML block has no template: Код points at its field, which is the same code editor.
        const htmlId = (await outline(page)).find((r) => r.type === 'ui.html').id;
        await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [docKey, htmlId]);
        await page.locator('[data-studio-inspector-tab="code"]').click();
        await page.locator('[data-studio-code-raw]').click();
        const htmlField = code(page.locator('[data-studio-inspector] [data-studio-field="code"]'));
        await htmlField.ready();
        await page.waitForFunction(() => !!document.activeElement && !!document.activeElement.closest('[data-studio-field="code"] .cm-editor'), null, { timeout: 5000 });
        check(true, 'HTML block: Код explains its markup is the field and the button focuses it (CodeMirror)');
        await htmlField.fill('<p>Unclosed <b>' + MARK + '</p>');
        await htmlField.wrap.locator('.cm-lint-marker-error, .cm-lint-marker-warning').first().waitFor({ timeout: 10000 });
        await canvas.locator('[data-fs-id="' + htmlId + '"]').filter({ hasText: MARK }).waitFor({ timeout: 15000 });
        check(true, 'the HTML field marks the broken nesting and still saves the code');
        await page.evaluate(([d, id]) => FluteStudio.app.select(d, id, true), [docKey, a]);
        await page.locator('[data-studio-inspector-tab="code"]').click();
        await markup.ready();
        await page.locator('[data-studio-inspector-back]').click();
        await page.waitForFunction(() => !document.body.hasAttribute('data-studio-wide-panel'));
        // The grid column glides back (--studio-dur-move): wait for it to settle.
        await page.waitForFunction(() => document.querySelector('[data-studio-panel]').getBoundingClientRect().width < 500, null, { timeout: 3000 }).catch(() => null);
        check((await panelWidth()) < 500, 'the panel narrows again after leaving Код (' + Math.round(await panelWidth()) + 'px)');
    } finally {
        // Leave the blocks layer as found: no fork of this run, no site-wide hero override unless there was one.
        if (forks.length && heroId) {
            await page.evaluate(([d, id]) => FluteStudio.ops.apply(d, 'variant', { section: id, variant: 'default' }, { record: false }), [docKey, heroId]).catch(() => null);
        }
        const keys = forks.slice();
        if (!hadHero && ((await sheet('hero').catch(() => ({}))).override || {}).hero) keys.push('hero');
        for (const key of keys) {
            const answer = await page.evaluate((k) => FluteStudio.wire.call('studio.blocks', 'read', { type: 'hero' }).then((s) =>
                FluteStudio.wire.call('studio.blocks', 'reset', { key: k, revision: s.events['studio:blocks.state'].revision })), key);
            if (!answer.ok) console.warn('  could not reset', key, answer.status);
        }
    }
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
