'use strict';
const { run, check, outline, change, choose, code } = require('./harness.cjs');

const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';

run('look', async ({ page, canvas, seed }) => {
    await seed(['hero']);
    const hero = (await outline(page)).find((b) => b.type === 'hero').id;
    const look = page.locator('[data-studio-inspector] .studio-look');
    const inspect = () => page.evaluate((id) => FluteStudio.ops.inspect('page:' + FluteStudio.boot.page.id, id), hero);
    // painted() only matches block ids, which the old DOM still has: wait for the repainted value itself.
    const until = async (read, ok, what) => {
        for (let i = 0; i < 50; i++) { if (ok(await read())) return check(true, what); await page.waitForTimeout(100); }
        check(false, what + ' (last: ' + (await read()) + ')');
    };
    const attr = (name) => () => canvas.locator('[data-fs-id="' + hero + '"]').getAttribute(name);
    const blur = () => page.locator('[data-studio-panel]').evaluate((n) => { n.tabIndex = -1; n.focus(); });

    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, true), hero);
    await page.locator('[data-studio-inspector-tab="look"]').click();
    await look.waitFor({ state: 'visible' });
    check(true, 'Вид tab opens');
    const tiles = await look.evaluate((root) => ({
        rows: root.querySelectorAll('.studio-seg--tiles').length,
        cut: [...root.querySelectorAll('.studio-seg--tiles .studio-seg__label')].filter((l) => l.scrollWidth > l.clientWidth + 1 || l.scrollHeight > l.clientHeight + 1).map((l) => l.textContent),
        bare: [...root.querySelectorAll('.studio-seg--tiles [data-ui-toggle]')].filter((b) => !b.querySelector('svg') || !b.querySelector('.studio-seg__label')).length,
        devices: [...root.querySelectorAll('[data-studio-look="vis-device"] .studio-seg__label')].map((l) => l.textContent),
    }));
    check(tiles.rows >= 5 && !tiles.bare, 'layout rows draw each value with a glyph over its word (' + tiles.rows + ' rows)');
    check(!tiles.cut.length, 'no value word is cut (' + (tiles.cut.join(', ') || 'none') + ')');
    check(tiles.devices.length === 4, 'every device choice is named without hovering (' + tiles.devices.join(', ') + ')');

    const variant = look.locator('[data-studio-field="variant"]');
    check((await variant.locator('[data-choice-option]').count()) >= 2, 'variant select lists default + cinematic');
    await change(page, () => choose(variant, 'cinematic'));
    await until(attr('class'), (c) => / fs-v-cinematic( |$)/.test(c), 'variant reaches the canvas class');
    await change(page, () => choose(variant, 'default'));

    const fork = 'e2e' + Math.random().toString(36).slice(2, 8);
    const blocks = (action, data) => page.evaluate(([a, d]) => FluteStudio.wire.call('studio.blocks', a, d)
        .then((r) => r.events['studio:blocks.state'] || {}), [action, data]);
    const sheet = await blocks('read', { type: 'hero' });
    const saved = await blocks('save', { key: 'hero@' + fork, template: sheet.template, css: '& { outline-offset: 2px; } & > * { display: grid; }', label: 'E2E fork', revision: sheet.revision });
    check(saved.status === 'saved', 'forked hero@' + fork + ' saved (' + (saved.reason || saved.status) + ')');
    try {
        await page.evaluate(() => FluteStudio.store.forget());
        await page.locator('[data-studio-inspector-tab="settings"]').click();
        await page.locator('[data-studio-inspector-tab="look"]').click();
        await look.locator('[data-studio-field="variant"] [data-choice-option][data-value="' + fork + '"]').waitFor({ state: 'attached' });
        check(true, 'forked variant is listed in the select');
        await change(page, () => choose(variant, fork));
        await until(attr('class'), (c) => new RegExp(' fs-v-' + fork + '( |$)').test(c), 'forked variant reaches the canvas class');

        // The ladder. A stand-in for the base sheet: later in the page and seven classes heavy.
        await canvas.locator('head').evaluate((head) => {
            const style = document.createElement('style');
            style.setAttribute('data-e2e-base', '');
            style.textContent = '.fs.fs.fs.fs.fs.fs[data-fs-block="hero"] { outline-offset: 9px; }';
            head.appendChild(style);
        });
        const offset = () => canvas.locator('[data-fs-id="' + hero + '"]').evaluate((n) => getComputedStyle(n).outlineOffset);
        const own = (css) => change(page, () => page.evaluate(([id, text]) => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'css', { section: id, classes: '', css: text }), [hero, css]));
        await until(offset, (v) => v === '2px', 'a variant\'s plain rule beats a heavier rule of the base sheet');
        const shown = await canvas.locator('[data-fs-id="' + hero + '"] > *').first().evaluate((n) => {
            const before = getComputedStyle(n).display;
            n.hidden = true;
            const hidden = getComputedStyle(n).display;
            n.hidden = false;
            return before + ' → ' + hidden;
        });
        check(shown === 'grid → none', 'a part a behaviour hides stays hidden under a look that sets its display (' + shown + ')');
        // Away from Вид: its «Классы и CSS» section would open for the CSS and remember that.
        await page.locator('[data-studio-inspector-tab="settings"]').click();
        await own('& { outline-offset: 3px; }');
        await until(offset, (v) => v === '3px', 'the block\'s own CSS outranks its variant');
        await own('');
        await until(offset, (v) => v === '2px', 'without its own CSS the block is back on the variant\'s rule');
        await canvas.locator('style[data-e2e-base]').evaluate((n) => n.remove());
        await page.locator('[data-studio-inspector-tab="look"]').click();
        await look.waitFor({ state: 'visible' });
        await change(page, () => choose(variant, 'default'));
    } finally {
        const now = await blocks('read', { type: 'hero' });
        const gone = await blocks('reset', { key: 'hero@' + fork, revision: now.revision });
        if (gone.status !== 'saved') console.warn('  fork not reset', gone.status, gone.reason || '');
    }

    const width = look.locator('[data-studio-look="axis-width"]');
    const before = await attr('data-width')();
    const next = before === 'wide' ? 'narrow' : 'wide';
    check(await width.locator('[data-studio-look-reset]').isHidden(), 'no reset while width is not overridden');
    // Four widths, each a glyph over its word: a segment, not a dropdown.
    await change(page, () => width.locator('[data-ui-toggle][data-value="' + next + '"]').click());
    await until(attr('data-width'), (v) => v === next, 'width ' + before + ' → ' + next + ' in the canvas');
    await width.locator('[data-studio-look-reset]').waitFor({ state: 'visible' });
    check(await width.locator('[data-ui-toggle][data-value="' + next + '"]').getAttribute('aria-pressed') === 'true', 'the segment marks the chosen width');
    await change(page, () => width.locator('[data-studio-look-reset]').click());
    await until(attr('data-width'), (v) => v === before, 'reset puts ' + before + ' back');
    await width.locator('[data-studio-look-reset]').waitFor({ state: 'hidden' });
    check(true, 'reset hides once the override is gone');

    await change(page, () => look.locator('[data-studio-look="vis-device"] [data-value="mobile"]').click());
    check((await inspect()).visibility.device === 'mobile', 'device rule saves');
    await change(page, () => look.locator('[data-studio-look="vis-device"] [data-value="all"]').click());
    check(!((await inspect()).visibility || {}).device, 'device "all" clears the rule');

    await change(page, () => look.locator('[data-studio-field="visible"]').click());
    check((await outline(page)).find((b) => b.id === hero).hidden === true, 'switch hides the block');
    await change(page, () => page.evaluate((id) => FluteStudio.app.act('page:' + FluteStudio.boot.page.id, id, 'toggle'), hero));
    await page.evaluate((id) => FluteStudio.app.select('page:' + FluteStudio.boot.page.id, id, true), hero);
    await look.waitFor({ state: 'visible' });

    await page.evaluate(() => {
        const act = FluteStudio.controls.iconButton({ icon: 'reset', tip: 'probe', onClick: () => { window.__probeActs = (window.__probeActs || 0) + 1; } });
        const sec = FluteStudio.controls.section({ title: 'probe', collapsible: true, open: true, action: act });
        sec.root.setAttribute('data-probe-sec', '');
        sec.body.textContent = 'probe';
        document.querySelector('[data-studio-inspector] .studio-look').appendChild(sec.root);
    });
    const probe = look.locator('[data-probe-sec]');
    const probeAct = probe.locator('.studio-icon-btn');
    await probeAct.click();
    await probeAct.focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Space');
    await page.waitForTimeout(400);
    check(await page.evaluate(() => window.__probeActs) === 3 && (await probe.getAttribute('open')) !== null, 'a section action (click, Enter, Space) acts without folding the section');
    await probe.evaluate((n) => n.remove());

    const advanced = look.locator('details.studio-sec:has([data-studio-look="css"])');
    check(!(await advanced.getAttribute('open')), '«Классы и CSS» starts closed for a block without classes or CSS');
    await advanced.locator('summary').click();
    const css = code(look.locator('[data-studio-look="css"]'));
    const reason = look.locator('[data-studio-look="css"] [data-studio-field-error]');
    const BROKEN = '& { color: red';
    await css.fill(BROKEN);
    await blur();
    await reason.waitFor({ state: 'visible' });
    const said = (await reason.textContent()).trim();
    check(['В CSS не закрыта скобка или кавычка', 'The CSS has an unclosed bracket or quote'].includes(said), 'unbalanced CSS: the reason shows under the editor: ' + said);
    await page.waitForTimeout(600); // any re-render after the refusal has landed by now
    check(await code(look.locator('[data-studio-look="css"]')).value() === BROKEN, 'the refused buffer stays in the editor');
    check((await inspect()).css === '', 'the stored block CSS is unchanged');
    await css.fill('& { outline: 3px solid red }');
    await change(page, () => blur());
    const outlined = () => canvas.locator('[data-fs-id="' + hero + '"]').evaluate((n) => getComputedStyle(n).outline);
    await until(outlined, (v) => /rgb\(255, 0, 0\) solid 3px/.test(v), 'block CSS outlines the block in the canvas');
    check((await inspect()).css.includes('outline'), 'css saved on the block');
    await advanced.locator('summary').click();
    await page.waitForFunction(() => !document.querySelector('[data-studio-inspector] details.studio-sec:has([data-studio-look="css"])').open);
    await page.evaluate(() => FluteStudio.inspector.refresh());
    await page.waitForTimeout(300);
    check(!(await look.locator('details.studio-sec:has([data-studio-look="css"])').getAttribute('open')), 'a folded «Классы и CSS» stays folded across a re-render, CSS or not');
    await page.screenshot({ path: 'tmp/e2e-studio/look.png' });

    await change(page, () => page.keyboard.press(MOD + '+z'));
    await until(outlined, (v) => !/rgb\(255, 0, 0\) solid 3px/.test(v), MOD + '+Z removes the outline');
    check((await inspect()).css === '', 'undo restores the empty block CSS');
    check(await reason.isHidden(), 'a saved edit clears the reason');

    await page.evaluate(() => { FluteStudio.boot.can.css = false; FluteStudio.inspector.refresh(); });
    await page.waitForFunction(() => document.querySelector('[data-studio-inspector] .studio-look') && !document.querySelector('[data-studio-look="css"]'));
    check(true, 'without sections.css the classes + CSS editor is not shown');
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
