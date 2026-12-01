'use strict';
const { run, check, outline, painted } = require('./harness.cjs');

run('motion', async ({ page, seed }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await seed(['hero', 'faq', 'cta-banner']);
    const key = await page.evaluate(() => 'page:' + FluteStudio.boot.page.id);
    // A container with one child gives the tree a group to collapse.
    await page.evaluate(async (k) => {
        const made = await FluteStudio.ops.apply(k, 'add', { type: 'layout.stack' }, { record: false });
        const parent = made.blocks.find((b) => b.type === 'layout.stack').id;
        await FluteStudio.ops.apply(k, 'add', Object.assign({ type: 'ui.text' }, FluteStudio.ops.place(k, { doc: k, parent })), { record: false });
    }, key);
    await painted(page);
    const [first] = await outline(page);

    const running = () => page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => done(
        document.getAnimations().filter((a) => a.playState === 'running')
            .map((a) => (a.animationName || a.transitionProperty || a.id || 'waapi') + '@' + ((a.effect && a.effect.target && a.effect.target.className) || '')),
    )))));
    const still = async (what) => {
        const left = await running();
        const dur = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--studio-dur-move').trim());
        check(left.length === 0 && dur === '0ms', what + ': 0 running animations, --studio-dur-move ' + dur + (left.length ? ' (' + left.join(', ') + ')' : ''));
    };

    await page.evaluate(([k, id]) => FluteStudio.app.select(k, id, true), [key, first.id]);
    await page.locator('[data-studio-inspector-back]').waitFor();
    await still('select (push)');

    await page.click('[data-studio-inspector-back]');
    await page.locator('[data-studio-inspector-back]').waitFor({ state: 'detached' }).catch(() => {});
    await still('back (pop)');

    await page.click('[data-studio-tab="structure"]');
    const groupId = await page.locator('[data-studio-panel] [role="treeitem"][aria-expanded="true"]').first().getAttribute('data-id');
    const group = page.locator('[data-studio-panel] [role="treeitem"][data-id="' + groupId + '"]');
    await group.focus();
    await page.keyboard.press('ArrowLeft');
    check((await group.getAttribute('aria-expanded')) === 'false', 'the tree group collapsed');
    await still('collapse a tree group');

    await page.evaluate(([k, id]) => FluteStudio.app.act(k, id, 'down'), [key, first.id]);
    await painted(page);
    check((await outline(page))[1].id === first.id, 'the block moved down');
    await still('move a block down (FLIP)');

    await page.evaluate((k) => FluteStudio.palette.open({ doc: k }), key);
    await page.waitForFunction(() => FluteStudio.palette.isOpen());
    await still('open the palette');
    await page.evaluate(() => FluteStudio.palette.close());
    await page.waitForFunction(() => !FluteStudio.palette.isOpen());
    await still('close the palette');

    // A hint demo under reduced motion is two still frames.
    await page.evaluate(() => {
        const host = document.createElement('div');
        host.setAttribute('data-e2e-demo', '');
        document.body.appendChild(host);
        FluteStudio.hintsDemo.play('add', host);
    });
    check(await page.locator('[data-e2e-demo].is-still').count() > 0, 'the add demo shows still frames');
    await still('a hint demo');
    await page.evaluate(() => document.querySelector('[data-e2e-demo]').remove());

    // Motion exists: without the preference the same push animates.
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.evaluate(() => FluteStudio.app.select(null));
    await page.waitForTimeout(600);
    await page.evaluate(([k, id]) => FluteStudio.app.select(k, id, true), [key, first.id]);
    const moving = await page.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running').length);
    check(moving >= 1, 'no-preference: the push runs ' + moving + ' animation(s)');
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
