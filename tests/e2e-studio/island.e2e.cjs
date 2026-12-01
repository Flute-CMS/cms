'use strict';
// With DESIGN_PHASE set, also shots of every form at 1440 × light/dark.
const { run, check, shot } = require('./harness.cjs');

const island = '[data-studio-island]';
const shape = '[data-studio-island-shape]';

/** Island state as the user sees it. */
const state = (page) => page.evaluate(() => {
    const root = document.querySelector('[data-studio-island]');
    const act = root.querySelector('[data-studio-island-act]');
    const action = root.querySelector('[data-studio-island-action]');
    return {
        rest: act.hidden,
        form: root.getAttribute('data-form'),
        text: root.querySelector('[data-studio-status]').textContent,
        tone: act.getAttribute('data-tone'),
        busy: root.hasAttribute('data-busy'),
        action: act.hidden || action.hidden ? '' : action.textContent,
        meta: root.querySelector('[data-studio-island-meta]').hidden ? '' : root.querySelector('[data-studio-island-meta]').textContent,
        name: root.querySelector('[data-studio-page-name]').textContent,
        bubble: root.querySelector('[data-studio-island-bubble]').hidden ? '' : root.querySelector('[data-studio-island-bubble]').getAttribute('aria-label'),
        status: FluteStudio.store.get().status,
    };
});
const atRest = (page) => page.waitForFunction(() => document.querySelector('[data-studio-island]').getAttribute('data-form') === 'compact', null, { timeout: 10000 });
const textIs = (page, x, timeout) => page.waitForFunction((t) => document.querySelector('[data-studio-status]').textContent === t, x, { timeout: timeout || 8000 });
const toggleFirst = (page, rev) => page.evaluate((r) => {
    const key = 'page:' + FluteStudio.boot.page.id;
    const id = FluteStudio.store.doc(key).blocks[0].id;
    if (r !== undefined) FluteStudio.store.putDoc(key, Object.assign({}, FluteStudio.store.doc(key), { revision: r }));
    return FluteStudio.ops.apply(key, 'toggle', { section: id }, { record: false });
}, rev);
const still = (page) => page.waitForFunction(() => !document.querySelector('[data-studio-island-shape]').getAnimations().length, null, { timeout: 3000 });
const slowOps = (page, ms) => page.route(/_action=op/, async (route) => { await new Promise((r) => setTimeout(r, ms)); await route.continue(); });

run('island', async ({ page, seed, tolerate, slug }) => {
    await seed(['hero']);
    const t = (key, rep) => page.evaluate(([k, r]) => FluteStudio.t(k, r), [key, rep || {}]);

    let now = await state(page);
    if (!now.rest) console.log(JSON.stringify(now));
    await atRest(page);
    now = await state(page);
    check(now.rest && now.form === 'compact' && now.name.length > 0, 'compact shows the page name «' + now.name + '»');

    await page.click('[data-studio-pages]');
    await page.waitForSelector(island + '[data-form="expanded"] [data-studio-pages-menu] [role="menuitem"]');
    await still(page);
    const box = await page.locator(shape).boundingBox();
    check(box.width > 400 && box.height > 150, 'the shape itself grew into the card (' + Math.round(box.width) + '×' + Math.round(box.height) + ')');
    check((await page.getAttribute('[data-studio-pages]', 'aria-expanded')) === 'true', 'aria-expanded=true while expanded');
    check(await page.locator('[data-studio-pages-menu] [aria-current="page"]').count() === 1, 'the card lists the pages with the current one marked');
    check(await page.locator('[data-studio-island-preview]').count() === 1, 'the card has the preview action');
    await page.keyboard.press('Escape');
    await atRest(page);
    check(await page.evaluate(() => document.activeElement === document.querySelector('[data-studio-pages]')), 'Esc collapses and focus returns to the island button');
    check((await page.getAttribute('[data-studio-pages]', 'aria-expanded')) === 'false', 'aria-expanded=false after Esc');
    await page.keyboard.press(process.platform === 'darwin' ? 'Meta+Slash' : 'Control+Slash');
    await page.waitForSelector(island + '[data-form="expanded"]');
    await page.mouse.click(400, 24);
    await atRest(page);
    check(true, '⌘/ opens the card, a click outside closes it');

    // Only meaningful when the server answers inside the busy delay; a slow dev server shows «saving» legitimately.
    const began = Date.now();
    await toggleFirst(page);
    const took = Date.now() - began;
    now = await state(page);
    if (took < 250) check(now.status === 'idle' && now.rest, 'quick save (' + took + 'ms) leaves the island compact');
    else console.log('  skip quick-save check: the op took ' + took + 'ms');
    await atRest(page);

    await slowOps(page, 900);
    const slow = toggleFirst(page);
    await page.waitForFunction(() => document.querySelector('[data-studio-island]').hasAttribute('data-busy'), null, { timeout: 3000 });
    now = await state(page);
    check(!now.rest && now.busy && now.text === (await t('status.saving')), 'slow save shows ' + now.text);
    await slow;
    await page.unroute(/_action=op/);
    now = await state(page);
    const savedPrefix = (await t('status.saved_at', { time: '' })).trim();
    check(!now.busy && now.tone === 'success' && now.text.startsWith(savedPrefix), 'then ' + now.text);
    await atRest(page);
    check(true, 'and returns to the page name');
    const resting = (await page.locator('[data-studio-island-saved]').textContent()).trim();
    check(resting.startsWith((await t('island.saved_short', { time: '' })).trim()) && /\d/.test(resting), 'the resting island keeps ' + resting);

    // Refused as stale twice: the second refusal is the one the person sees.
    await page.route(/_action=op/, (route) => route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:content.state': { status: 'stale' } }) }, body: '' }));
    await toggleFirst(page);
    await page.unroute(/_action=op/);
    now = await state(page);
    check(now.text === (await t('status.stale')) && !now.action, 'stale: ' + now.text);
    await page.route(/_action=op/, (route) => route.abort());
    const parked = toggleFirst(page);
    await page.waitForFunction(() => FluteStudio.store.get().status === 'offline' && FluteStudio.sync.waiting() === 1);
    await page.unroute(/_action=op/);
    now = await state(page);
    check(now.status === 'offline' && now.tone === 'danger' && now.action === (await t('status.retry')), 'offline: ' + now.text + ' + ' + now.action);
    await page.click('[data-studio-status]');
    await page.waitForSelector(island + '[data-form="expanded"]');
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => document.querySelector('[data-studio-island]').getAttribute('data-form') === 'activity');
    check(true, 'a click on the failure opens the card; Esc brings the failure back');
    await page.evaluate(() => FluteStudio.sync.retry());
    await parked;
    await textIs(page, await t('status.back_online'));
    check(true, 'the waiting edit goes out on Retry: ' + (await t('status.back_online')));
    // A refused CSRF token is renewed and the edit sent again; a 5xx is the lasting failure with Retry.
    await page.route(/_action=op/, (route) => route.fulfill({ status: 500, body: '' }));
    await tolerate(() => toggleFirst(page));
    await page.unroute(/_action=op/);
    await textIs(page, await t('status.server'));
    now = await state(page);
    check(now.status === 'error' && now.action, 'server error: ' + now.text);
    await page.waitForTimeout(6500);
    check(!(await state(page)).rest, 'a failure with retry does not time out');
    await page.click('[data-studio-island-action]');
    await page.waitForFunction(() => FluteStudio.store.get().status === 'idle');
    await atRest(page);
    check(true, 'retry reloads the documents and the island returns to rest');

    const answer = (status, headers) => page.route(/_action=op/, (route) => route.fulfill({ status, headers: headers || {}, body: '' }));
    await answer(422, { 'HX-Trigger': JSON.stringify({ 'flute:toast': { message: 'REFUSED-REASON', type: 'error' } }) });
    await tolerate(() => toggleFirst(page));
    await page.unroute(/_action=op/);
    await textIs(page, 'REFUSED-REASON');
    now = await state(page);
    check(now.status === 'refused' && now.tone === 'danger' && !now.action, 'refusal shows its reason: ' + now.text + ', no retry');
    await atRest(page);
    check(true, 'the refusal passes on its own');
    await answer(409);
    await tolerate(() => toggleFirst(page));
    await page.unroute(/_action=op/);
    await textIs(page, await t('status.failed'));
    now = await state(page);
    check(now.status === 'refused' && now.tone === 'danger' && !now.action, 'an unexplained refusal: ' + now.text + ', no retry');
    await atRest(page);

    await page.evaluate(() => {
        window.__fail = FluteStudio.island.say({ key: 'f', text: 'FAIL', tone: 'danger', ttl: Infinity });
        FluteStudio.island.say({ text: 'A', ttl: 400 });
        FluteStudio.island.say({ text: 'B', ttl: 400 });
    });
    await textIs(page, 'B', 3000);
    check(true, 'failure + A + B: B shows without waiting for the failure');
    await textIs(page, 'FAIL', 3000);
    await page.evaluate(() => window.__fail.done());
    await atRest(page);

    await page.evaluate(() => {
        FluteStudio.island.say({ text: 'PUSHED', ttl: 5000 });
        const f = FluteStudio.island.say({ key: 'f2', text: 'F0', tone: 'danger', ttl: Infinity });
        let i = 0;
        window.__f2 = f;
        window.__f2t = setInterval(() => { if (++i <= 8) f.update({ text: 'F' + i }); }, 500);
    });
    await textIs(page, 'PUSHED', 3300);
    check(true, 'a failure updated every 500ms still lets the pushed toast through within ~3s');
    await page.evaluate(() => { clearInterval(window.__f2t); window.__f2.done(); });
    await page.waitForFunction(() => !/^F\d$/.test(document.querySelector('[data-studio-status]').textContent), null, { timeout: 3000 });
    await page.evaluate(() => FluteStudio.island.say({ text: 'clear', ttl: 1 }));
    await atRest(page);

    await page.evaluate(() => {
        window.__g = FluteStudio.island.say({ key: 'g', text: 'G', tone: 'danger', ttl: Infinity });
        window.__h = FluteStudio.island.say({ key: 'h', text: 'H', tone: 'danger', ttl: Infinity });
    });
    await page.waitForTimeout(300);
    check((await state(page)).text === 'G', 'a second failure waits behind the first');
    await page.evaluate(() => window.__g.update({ busy: true, text: 'G busy' }));
    await page.waitForTimeout(500);
    now = await state(page);
    check(now.text === 'H' && now.bubble === 'G busy', 'G turning busy lets H through; G rides in the bubble');
    await page.evaluate(() => { window.__g.done(); window.__h.done(); });
    await atRest(page);

    const frames = await page.evaluate(() => new Promise((resolve) => {
        const h = FluteStudio.island.say({ key: 'm', busy: true, text: 'Short' });
        setTimeout(() => {
            h.update({ text: 'A much longer line that needs a wider island' });
            const anim = document.querySelector('[data-studio-island-shape]').getAnimations().find((a) => a.id === 'morph');
            const kf = anim ? anim.effect.getKeyframes() : [];
            resolve({ from: kf.length ? parseFloat(kf[0].width) : 0, to: kf.length ? parseFloat(kf[kf.length - 1].width) : 0, h });
        }, 100);
    }).then((r) => { window.__m = r.h; return { from: r.from, to: r.to }; }));
    await page.waitForTimeout(700);
    const settled = (await page.locator(shape).boundingBox()).width;
    check(frames.to - frames.from > 40 && Math.abs(frames.to - settled) < 2, 'morph mid-flight goes ' + Math.round(frames.from) + ' → ' + Math.round(frames.to) + 'px (settles at ' + Math.round(settled) + ')');

    await page.evaluate(() => window.__m.update({ text: 'Step two', meta: '3 edits' }));
    check(await page.locator('.studio-island__tick').count() === 1, 'update({text}) runs the ticker (old line leaving)');
    await page.waitForTimeout(400);
    now = await state(page);
    check(now.text === 'Step two' && now.meta === '3 edits' && await page.locator('.studio-island__tick').count() === 0, 'visible text «' + now.text + '», meta «' + now.meta + '»');

    await page.evaluate(() => { window.__s = FluteStudio.island.say({ key: 's2', busy: true, text: 'Saving side' }); });
    await page.waitForTimeout(500);
    now = await state(page);
    check(now.bubble === 'Saving side' && now.text === 'Step two', 'a second busy say rides in the bubble («' + now.bubble + '»)');
    const gap = await page.evaluate(() => {
        const s = document.querySelector('[data-studio-island-shape]').getBoundingClientRect();
        const b = document.querySelector('[data-studio-island-bubble]').getBoundingClientRect();
        return Math.round(b.left - s.right);
    });
    check(gap >= 6 && gap <= 10, 'the bubble sits ' + gap + 'px right of the island');
    await page.evaluate(() => window.__m.done());
    await page.waitForFunction(() => document.querySelector('[data-studio-island-bubble]').hidden, null, { timeout: 3000 });
    now = await state(page);
    check(now.text === 'Saving side' && now.busy, 'finishing the main one merges the bubble into the island');
    await page.evaluate(() => window.__s.done());
    await atRest(page);

    await page.evaluate(() => FluteStudio.wire.toast('x', 'error'));
    now = await state(page);
    check(!now.rest && now.tone === 'danger' && now.text === 'x', 'error toast → danger tone');
    await page.evaluate(() => {
        window.__runs = 0;
        FluteStudio.wire.toast('with action', 'default', { label: 'Go', run: () => { window.__runs++; } });
    });
    await textIs(page, 'with action', 5000);
    await page.click('[data-studio-island-action]');
    await atRest(page);
    check((await page.evaluate(() => window.__runs)) === 1, 'the action runs once and the island returns to rest');

    await page.evaluate(() => FluteStudio.island.say({ key: 'long', text: 'A long failure message '.repeat(6), tone: 'danger' }));
    await page.waitForTimeout(600);
    const tall = await page.locator(shape).boundingBox();
    check(await page.locator(island + '[data-tall]').count() === 1 && tall.height >= 43, 'long text opens the island to ' + Math.round(tall.height) + 'px');
    await page.evaluate(() => FluteStudio.island.say({ key: 'long', text: 'short', ttl: 1 }));
    await atRest(page);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.mouse.move(0, 0);
    await page.waitForFunction(() => document.getAnimations().length === 0, null, { timeout: 3000 });
    await page.evaluate(() => {
        const h = FluteStudio.island.say({ key: 'rm', busy: true, text: 'still' });
        h.update({ text: 'still two' });
        h.done({ text: 'done', tone: 'success' });
        FluteStudio.island.expand(true);
    });
    check(await page.locator(island + '[data-form="expanded"]').count() === 1, 'reduced motion: the card opens');
    const left = await page.evaluate(() => document.getAnimations().map((a) => (a.animationName || a.transitionProperty || a.id || 'waapi') + '@' + (a.effect && a.effect.target ? a.effect.target.className : '')));
    check(left.length === 0, 'reduced motion: document.getAnimations() empty after say/update/done/expand ' + left.join(', '));
    await page.keyboard.press('Escape');
    await page.emulateMedia({ reducedMotion: null });

    await page.click('[data-studio-pages]');
    const other = page.locator('[data-studio-pages-menu] [data-studio-page-row]:not([aria-current]):not(:disabled)').first();
    const href = await other.locator('[data-slot="description"]').innerText();
    await Promise.all([page.waitForURL('**' + href + '?studio=1'), other.click()]);
    check(!page.url().includes('/' + slug + '?'), 'picking ' + href + ' in the card switches the editor');
}, { ownPage: true }).then(async () => {
    if (!process.env.DESIGN_PHASE) return;
    for (const colorScheme of ['light', 'dark']) {
        await run('island shots ' + colorScheme, async ({ page, seed }) => {
            await seed(['hero', 'faq']);
            const freeze = (ms) => page.evaluate((at) => document.getAnimations().forEach((a) => { a.pause(); a.currentTime = at; }), ms);
            const thaw = () => page.evaluate(() => document.getAnimations().forEach((a) => a.play()));
            await page.mouse.move(0, 0);
            await page.waitForTimeout(500);
            await shot(page, 'island-compact');
            await page.evaluate(() => { window.__ai = FluteStudio.island.say({ key: 'ai', busy: true, glyph: 'ai', text: 'Building the hero', meta: '3 edits', action: { label: 'Stop', run() {} } }); });
            await page.waitForTimeout(700);
            await shot(page, 'island-activity');
            // Updated and paused in one step, so both ticker lines are still on screen.
            await page.evaluate(() => {
                window.__ai.update({ text: 'Adding the FAQ', meta: '4 edits' });
                document.getAnimations().forEach((a) => { a.pause(); a.currentTime = 25; });
            });
            await shot(page, 'island-ticker');
            await thaw();
            await page.waitForTimeout(400);
            await page.evaluate(() => { window.__sv = FluteStudio.island.say({ key: 'save', busy: true, text: FluteStudio.t('status.saving') }); });
            await page.waitForTimeout(700);
            await shot(page, 'island-bubble');
            await page.evaluate(() => { window.__sv.done(); window.__ai.done(); });
            await page.waitForTimeout(600);
            await page.evaluate(() => { window.__f = FluteStudio.island.say({ key: 'save', busy: true, text: FluteStudio.t('status.saving') }); });
            await page.waitForTimeout(600);
            await page.evaluate(() => window.__f.update({ text: FluteStudio.t('status.saved_at', { time: '14:32' }), glyph: 'check', tone: 'success', busy: false, ttl: 4000 }));
            await freeze(180);
            await shot(page, 'island-result');
            await thaw();
            await page.evaluate(() => window.__f.done());
            await page.waitForTimeout(700);
            await page.click('[data-studio-pages]');
            await page.waitForTimeout(800);
            await shot(page, 'island-expanded');
        }, { ownPage: true, viewport: { width: 1440, height: 900 }, colorScheme });
    }
}).catch((e) => { console.error(e); process.exit(1); });
