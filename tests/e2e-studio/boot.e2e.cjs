'use strict';
// Shell boot: three regions, empty AI slot, op answers stay small, light + dark screenshots.
const fs = require('fs');
const path = require('path');
const { run, check } = require('./harness.cjs');

const SHOTS = path.join(__dirname, '..', '..', 'tmp', 'e2e-studio');

run('boot', async ({ page, canvas, seed, tolerate }) => {
    check(await page.locator('[data-studio-topbar]').isVisible(), 'topbar visible');
    check(await page.locator('[data-studio-panel]').isVisible(), 'panel visible');
    check(await page.locator('[data-studio-frame]').isVisible(), 'canvas frame visible');
    // AI is on when the dev config has a key: then check the payload and continue in manual mode.
    const ai = await page.evaluate(() => FluteStudio.boot.ai);
    if (ai === null) {
        // No assistant at all: empty; an assistant that does not work here: only the offer of how to get it.
        check(await page.locator('[data-studio-mode-slot]').evaluate((n) => (n.childElementCount === 0 && !n.textContent.trim())
            || (n.childElementCount === 2 && !!n.querySelector('[data-dropdown-open="studio-ai-offer"]') && !!n.querySelector('#studio-ai-offer a[href]'))), 'AI mode slot empty or the AI offer only');
    } else {
        const values = JSON.stringify(ai).match(/"[^"]*"/g) || [];
        check(typeof ai.base === 'string' && Array.isArray(ai.scope) && ai.scope.length > 0, 'boot.ai has base and scope');
        check(!values.some((v) => /key|secret|token|sk-|bearer/i.test(v) || /[A-Za-z0-9]{24,}/.test(v)), 'boot.ai carries no secret-looking value');
        // Run lock: a live run (mocked flag) forces AI mode and refuses every draft write before it leaves the browser.
        const sent = [];
        const spy = (r) => { if (/_action=(restore|publish|preset)/.test(r.url())) sent.push(r.url()); };
        page.on('request', spy);
        const lock = await page.evaluate(async () => {
            FluteStudio.ai.mode.busy(true);
            const w = FluteStudio.wire;
            const res = [await w.call('studio.versions', 'restore', { id: 1 }), await w.call('studio.site', 'publish', { layers: '', pages: '' }), await w.call('studio.theme', 'preset', { preset: 'x' })];
            const mode = FluteStudio.store.get().mode;
            FluteStudio.ai.mode.busy(false);
            return { mode: mode, statuses: res.map((a) => a.status) };
        });
        page.off('request', spy);
        check(lock.mode === 'ai', 'busy forces AI mode');
        check(lock.statuses.every((st) => st === 'busy') && sent.length === 0, 'busy refuses restore/publish/style writes (' + lock.statuses.join(',') + ', sent ' + sent.length + ')');
        await page.locator('[data-studio-island-act]').waitFor({ state: 'hidden', timeout: 15000 });
        await page.evaluate(() => FluteStudio.ai.mode.set('manual'));
    }
    check(await page.evaluate(() => FluteStudio.boot.wire.startsWith('/')), 'boot wire is path-only');

    const tablet = page.locator('[data-studio-device]').nth(1);
    await tablet.click();
    check((await page.locator('[data-studio-stage]').getAttribute('data-device')) === (await tablet.getAttribute('data-studio-device'))
        && (await tablet.getAttribute('aria-pressed')) === 'true', 'device switch sets the stage width');
    await page.locator('[data-studio-device]').first().click();
    if (await page.locator('[data-studio-tab="style"]').count()) {
        await page.locator('[data-studio-tab="style"]').click();
        check(await page.locator('[data-studio-style]').isVisible() && !(await page.locator('[data-studio-structure]').isVisible()), 'Style tab shows its host');
        await page.locator('[data-studio-tab="structure"]').click();
    }
    check((await page.locator('[data-studio-undo]').getAttribute('aria-disabled')) === 'true', 'undo disabled with an empty history');
    check((await page.locator('[data-studio-undo]').getAttribute('data-tooltip')) === (await page.evaluate(() => FluteStudio.t('topbar.undo_none'))), 'and its tooltip says there is nothing to undo');

    await seed(['hero', 'faq']);
    check(await page.locator('[data-studio-ai-slot]').evaluate((n, on) => n.hidden && (on || n.childElementCount === 0), ai !== null), 'AI panel slot hidden' + (ai ? '' : ' and empty'));
    await page.evaluate(() => { const k = 'page:' + FluteStudio.boot.page.id; FluteStudio.app.select(k, FluteStudio.store.doc(k).blocks[0].id); });
    await canvas.locator('.studio-ov__btn').first().waitFor();
    const labels = await canvas.locator('.studio-ov__btn').evaluateAll((list) => list.map((b) => b.getAttribute('aria-label') || ''));
    if (ai === null) check(labels.length > 0 && !labels.some((l) => /AI|ИИ/.test(l)), 'canvas toolbar has no AI action (' + labels.length + ' buttons)');
    const [response] = await Promise.all([
        page.waitForResponse((r) => r.url().includes('_action=op') && r.request().method() === 'POST'),
        page.evaluate(() => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'toggle',
            { section: FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).blocks[0].id }, { record: false })),
    ]);
    const header = response.headers()['hx-trigger'] || '';
    check(header.length > 0 && header.length < 8192, 'op HX-Trigger under 8 KB (' + header.length + ' B)');
    check(!header.includes('"html"') && !header.includes('"doc"'), 'op answer carries no html/doc');

    // Status island: each failure kind gets its own words; retry only where a state refresh helps.
    const line = () => page.evaluate(() => ({ status: FluteStudio.store.get().status, text: document.querySelector('[data-studio-status]').textContent, retry: !document.querySelector('[data-studio-island-act]').hidden && !document.querySelector('[data-studio-island-action]').hidden }));
    const toggleFirst = (rev) => page.evaluate((r) => {
        const key = 'page:' + FluteStudio.boot.page.id;
        const id = FluteStudio.store.doc(key).blocks[0].id;
        if (r !== undefined) FluteStudio.store.putDoc(key, Object.assign({}, FluteStudio.store.doc(key), { revision: r }));
        return FluteStudio.ops.apply(key, 'toggle', { section: id }, { record: false });
    }, rev);
    let now = await line();
    // A quick save leaves the status island at rest (saving/saved show only past the busy delay — island.e2e).
    check(now.status === 'idle' && !now.retry && (await page.locator('[data-studio-island-act]').isHidden()), 'saved after an op, island at rest');

    // A stale op is sent once more on the fresh revision; only a second refusal reaches the person.
    await page.route(/_action=op/, (route) => route.fulfill({ status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:content.state': { status: 'stale' } }) }, body: '' }));
    await toggleFirst();
    await page.unroute(/_action=op/);
    now = await line();
    // The island may show the server's own toast first; the status words queue behind it (island.e2e).
    check(now.text.includes(await page.evaluate(() => FluteStudio.t('status.stale'))) && !now.retry, 'stale answer says the edit was not saved: ' + now.text);

    // An op that found no network waits in S.sync and goes out on Retry.
    await page.route(/_action=op/, (route) => route.abort());
    const parked = toggleFirst();
    await page.waitForFunction(() => FluteStudio.store.get().status === 'offline' && FluteStudio.sync.waiting() === 1);
    await page.unroute(/_action=op/);
    now = await line();
    check(now.status === 'offline' && now.retry && now.text === (await page.evaluate(() => FluteStudio.t('status.offline_waiting', { edits: FluteStudio.plural(1, 'status.edits_waiting') }))), 'offline names the waiting edit: ' + now.text + ' + retry');
    await page.evaluate(() => FluteStudio.sync.retry());
    await parked;
    await page.waitForFunction((text) => document.querySelector('[data-studio-status]').textContent.includes(text), await page.evaluate(() => FluteStudio.t('status.back_online')));
    check((await line()).status === 'idle', 'sent after the connection is back, and said so');

    // A refused CSRF token is already replaced by the answer: the edit goes again by itself.
    let renewed = {};
    await tolerate(async () => {
        await page.evaluate(() => { document.querySelector('meta[name="csrf-token"]').setAttribute('content', 'expired'); });
        renewed = await toggleFirst();
    });
    now = await line();
    check(renewed.ok && now.status === 'idle', 'refused CSRF token: renewed and the edit sent again (' + renewed.status + ', ' + now.status + ')');

    fs.mkdirSync(SHOTS, { recursive: true });
    for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        await page.reload();
        await page.waitForFunction(() => window.FluteStudio && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
        await page.waitForTimeout(800);
        check((await page.evaluate(() => document.documentElement.getAttribute('data-theme'))) === scheme, 'chrome follows ' + scheme);
        await page.screenshot({ path: path.join(SHOTS, 'boot-' + scheme + '.png') });
    }
}, { ownPage: true }).catch((e) => { console.error(e); process.exit(1); });
