'use strict';
const { run, check, confirmLogin, outline, painted, paintMark, sql, createPage, dropPage } = require('./harness.cjs');

const FORK = 'ui.stat@e2e-live';
const TEMPLATE = '<div class="fs-stat__box e2e-live" data-lx-live="10s" hx-get="/admin" onclick="x()">'
    + '<span class="fs-stat__value" data-lx-count>{{value}}</span>'
    + '<button class="e2e-toggle" data-lx-toggle="more">More</button>'
    + '<div class="e2e-panel" data-lx-target="more" data-lx-dialog>Panel</div><script>window.__e2eXss = 1</script></div>';
const POLL = (word) => '<div class="e2e-poll" data-lx-live="10s" data-lx-tabs><button data-lx-tab="a">A</button><button data-lx-tab="b">B</button>'
    + '<p data-lx-panel="a">' + word + '</p><p data-lx-panel="b">second <b class="e2e-n" data-lx-count>900</b></p></div>';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

run('live', async ({ page, canvas, seed, slug, base, pageId }) => {
    confirmLogin(page);
    const key = 'page:' + pageId;
    const polls = [];
    page.context().on('request', (r) => { if (r.url().includes('/_sections/live/')) polls.push(r.url()); });
    const sheet = () => page.evaluate(() => FluteStudio.wire.call('studio.blocks', 'read', { type: 'ui.stat' }).then((a) => a.events['studio:blocks.state']));

    await seed(['ui.stat', 'ui.html']);
    const rows = await outline(page);
    const stat = rows.find((r) => r.type === 'ui.stat').id;
    const html = rows.find((r) => r.type === 'ui.html').id;
    const fragment = (id) => base + '/_sections/live/page/' + pageId + '/' + id;

    try {
        await page.evaluate(([k, s, h, c]) => FluteStudio.ops.apply(k, 'settings', { section: s, settings: { value: '1500' } })
            .then(() => FluteStudio.ops.apply(k, 'settings', { section: h, settings: { code: c } })), [key, stat, html, POLL('LIVE-ONE')]);
        const before = await sheet();
        const lint = await page.evaluate((t) => FluteStudio.wire.call('studio.blocks', 'lint', { key: 'ui.stat', template: t, css: '' }).then((a) => a.events['studio:blocks.lint']), TEMPLATE);
        const codes = (lint.template || []).map((d) => d.code + ':' + d.message);
        check(codes.some((c) => c.startsWith('scripted_attribute:') && c.includes('data-lx-live')) && codes.some((c) => c.startsWith('script_tag:')),
            'lint points a raw hx-* / <script> at the hooks (' + codes.map((c) => c.split(':')[0]).join() + ')');
        const saved = await page.evaluate(([k, t, r]) => FluteStudio.wire.call('studio.blocks', 'save', { key: k, template: t, css: '', label: 'E2E live', revision: r }).then((a) => a.events['studio:blocks.state']), [FORK, TEMPLATE, before.revision]);
        check(saved.status === 'saved', 'the fork with the declarative hooks saves (' + saved.status + ')');
        const mark = await paintMark(page);
        await page.evaluate(([b, a, k, s]) => { FluteStudio.ops.layer('blocks', b, a); return FluteStudio.ops.apply(k, 'variant', { section: s, variant: 'e2e-live' }); }, [before.revision, saved.revision, key, stat]);
        await painted(page, mark);

        const block = canvas.locator('[data-fs-id="' + stat + '"]');
        await block.locator('.e2e-live[data-lx-live="10s"]').waitFor({ timeout: 10000 });
        const stray = await block.evaluate((n) => (n.hasAttribute('hx-get') ? ['hx-get on the block'] : []).concat(Array.from(n.querySelectorAll('[hx-get], [onclick], script')).map((x) => x.outerHTML.slice(0, 90))));
        check(!stray.length, 'canvas: the hook is kept, no htmx attribute, no author hx-*/on*/script (' + stray.join(' | ') + ')');
        check(!(await canvas.locator('[data-fs-id="' + html + '"]').evaluate((n) => n.hasAttribute('hx-get'))), 'canvas: the raw-HTML live block is inert too');
        check(await block.locator('.e2e-panel').evaluate((n) => n.hidden && getComputedStyle(n).display === 'none'), 'canvas: the toggle target starts closed');
        await block.locator('.e2e-toggle').click();
        check(await block.evaluate((n) => !n.querySelector('.e2e-panel').hidden && n.querySelector('.e2e-toggle').getAttribute('aria-expanded') === 'true'), 'canvas: a click on the toggle opens the panel (aria-expanded)');
        // The canvas tells the shell by postMessage: the selection lands a moment after the click.
        await page.waitForFunction((id) => (FluteStudio.store.get().selection || {}).id === id, stat, { timeout: 3000 }).catch(() => null);
        check((await page.evaluate(() => (FluteStudio.store.get().selection || {}).id)) === stat, 'canvas: the toggle click also selects the block');
        await block.locator('[data-lx-count][data-lx-counted]').filter({ hasText: /^1500$/ }).waitFor({ timeout: 8000 });
        check((await block.locator('[data-lx-count]').textContent()) === '1500' && await block.locator('[data-lx-count]').evaluate((n) => n.hasAttribute('data-lx-counted')), 'canvas: the count-up ends on the written number');
        check(!(await page.evaluate(() => 'window.__e2eXss' in window)) && !(await canvas.locator('body').evaluate(() => '__e2eXss' in window)), 'the author script never ran');

        const revision = await page.evaluate((k) => FluteStudio.ops.idle().then(() => FluteStudio.store.doc(k).revision), key);
        // The harness mocks every publish: the throwaway page alone goes live by hand, the site is not published.
        await page.evaluate(() => FluteStudio.ops.idle());
        sql('UPDATE flute_section_pages SET published=draft, published_at=NOW(), slug="' + slug + '" WHERE id=' + Number(pageId));
        dropPage((await createPage(page)).id); // creating a page drops the cached slug map, so the new address resolves
        await sleep(11000);
        check(polls.length === 0, 'canvas: 11 s with a 10 s live block and no fragment request (' + polls.length + ')');

        const site = await page.context().newPage();
        // `studio=off`: an editor's session may still hold a draft preview, which renders the draft (and no polling).
        await site.goto(base + '/' + slug + '?studio=off');
        const live = site.locator('[data-fs-id="' + html + '"]');
        check((await live.getAttribute('hx-get')) === '/_sections/live/page/' + pageId + '/' + html, 'site: the server wrote hx-get on the live block (' + await live.getAttribute('hx-get') + ')');
        check(/^every 10s \[/.test(await live.getAttribute('hx-trigger') || ''), 'site: polling trigger with the pause filter');
        check(!(await site.locator('[data-fs-id="' + stat + '"]').evaluate((n) => n.hasAttribute('hx-get'))), 'site: the block whose fork is not published does not poll');
        await live.locator('[data-lx-tab="b"]').click();
        await live.evaluate((n) => { n.__e2eOld = true; document.activeElement.blur(); });
        await site.mouse.move(2, 2);
        const answer = await site.waitForResponse((r) => r.url() === fragment(html), { timeout: 25000 });
        const body = await answer.text();
        check(answer.status() === 200 && body.includes('LIVE-ONE') && !body.includes('<html') && !body.includes('data-fs-page'), 'site: the fragment request fires and answers the block alone (' + answer.status() + ', ' + body.length + ' B)');
        await site.waitForFunction((id) => { const n = document.querySelector('[data-fs-id="' + id + '"]'); return n && !n.__e2eOld && n.hasAttribute('hx-get'); }, html, { timeout: 5000 });
        check((await site.locator('[data-fs-id="' + html + '"]').count()) === 1 && (await site.locator('.e2e-poll').count()) === 1, 'site: the block is swapped in place, once, and keeps polling');
        // The block that polls is the one holding the sheet and the form texts: a swap must not take them off the page.
        check(await live.evaluate((n) => !!n.querySelector('link[rel="stylesheet"]') && !!n.querySelector('template[data-lx-form-text]')), 'site: the block sheet and the form texts are on the page after the swap');
        await site.waitForFunction(() => document.querySelector('.e2e-poll [data-lx-tab="b"]').getAttribute('aria-selected') === 'true', null, { timeout: 3000 });
        check(await live.evaluate((n) => n.querySelector('[data-lx-panel="a"]').hidden && !n.querySelector('[data-lx-panel="b"]').hidden), 'site: the tab the visitor chose survives the swap');
        await sleep(150);
        check((await live.locator('.e2e-n').textContent()) === '900', 'site: a refreshed block does not replay its count-up');
        await site.evaluate((id) => { const n = document.querySelector('[data-fs-id="' + id + '"]'); const copy = n.cloneNode(true); copy.querySelector('.e2e-n').removeAttribute('data-lx-counted'); copy.removeAttribute('hx-get'); copy.removeAttribute('hx-trigger'); copy.id = 'e2e-copy'; copy.setAttribute('data-fs-id', 'e2e-copy'); n.after(copy); }, html);
        await site.waitForFunction(() => { const n = document.querySelector('#e2e-copy .e2e-n'); return n.hasAttribute('data-lx-counted') && n.textContent !== '900'; }, null, { timeout: 3000 });
        await site.evaluate(() => document.getElementById('e2e-copy').remove());
        check(true, 'site: a block that arrives without a live swap counts up');

        await live.hover();
        const seen = polls.length;
        await sleep(11000);
        check(polls.length === seen, 'site: no poll while the visitor is on the block (' + (polls.length - seen) + ')');
        await site.mouse.move(2, 2);

        await page.evaluate(([k, h, c]) => FluteStudio.ops.apply(k, 'settings', { section: h, settings: { code: c } }), [key, html, POLL('DRAFT-TWO')]);
        const get = (url, guest) => site.evaluate(([u, g]) => fetch(u, { cache: 'no-store', credentials: g ? 'omit' : 'same-origin' }).then(async (r) => ({ status: r.status, text: await r.text()})), [url, !!guest]);
        const mine = await get(fragment(html));
        check(mine.status === 200 && mine.text.includes('LIVE-ONE') && !mine.text.includes('DRAFT-TWO'), 'fragment: the published block, never the draft');
        const guest = await get(fragment(html), true);
        check(guest.status === 200 && guest.text.includes('LIVE-ONE'), 'fragment: a guest reads a public page (' + guest.status + ')');
        check((await get(fragment(stat))).status === 404, 'fragment: a block that is not live is a 404');
        check((await get(fragment('s_nope'))).status === 404 && (await get(base + '/_sections/live/page/99999999/' + html)).status === 404, 'fragment: unknown block / page is a 404');
        sql('UPDATE flute_section_pages SET visible_only_for_logged_in=1 WHERE id=' + Number(pageId));
        // Visitors read the page row from the cache; a raw statement does not drop it, a draft write through the service does.
        await page.evaluate(([k, h, c]) => FluteStudio.ops.apply(k, 'settings', { section: h, settings: { code: c } }, { record: false }), [key, html, POLL('DRAFT-THREE')]);
        check((await get(fragment(html), true)).status === 404 && (await get(fragment(html))).status === 200, 'fragment: a members-only page answers a guest 404, a member 200');
        await site.evaluate((id) => document.querySelector('[data-fs-id="' + id + '"]').insertAdjacentHTML('beforeend',
            '<div class="e2e-box"><button class="e2e-toggle" data-lx-toggle="d">D</button><div class="e2e-panel" data-lx-target="d" data-lx-dialog>P</div>'
            + '<button class="e2e-other" data-lx-toggle="o" aria-expanded="true">O</button><div class="e2e-open" data-lx-target="o">O</div></div>'), stat);
        const box = site.locator('.e2e-box');
        await site.waitForFunction(() => document.querySelector('.e2e-box .e2e-toggle').getAttribute('aria-expanded') === 'false');
        check(await box.evaluate((n) => n.querySelector('.e2e-panel').hidden && !n.querySelector('.e2e-open').hidden), 'site: targets start closed unless the button says aria-expanded="true"');
        await box.locator('.e2e-toggle').click();
        check(!(await box.locator('.e2e-panel').evaluate((n) => n.hidden)), 'site: the toggle opens its panel');
        await site.keyboard.press('Escape');
        check(await box.evaluate((n) => n.querySelector('.e2e-panel').hidden && !n.querySelector('.e2e-open').hidden && n.querySelector('.e2e-toggle').getAttribute('aria-expanded') === 'false'), 'site: Escape closes the data-lx-dialog only');
        await site.emulateMedia({ reducedMotion: 'reduce' });
        await site.evaluate(() => document.querySelector('.e2e-box').insertAdjacentHTML('beforeend', '<b class="e2e-still" data-lx-count>2 400</b>'));
        await sleep(300);
        check((await site.locator('.e2e-still').textContent()) === '2 400' && await site.locator('.e2e-still').evaluate((n) => n.hasAttribute('data-lx-counted')), 'site: reduced motion leaves the number as written');
        await site.close();
    } finally {
        await page.evaluate(([k, s]) => FluteStudio.ops.apply(k, 'variant', { section: s, variant: 'default' }, { record: false }), [key, stat]).catch(() => null);
        sql('UPDATE flute_section_pages SET published=NULL, published_at=NULL, slug=NULL WHERE id=' + Number(pageId));
        const now = await sheet();
        if ((now.override || {})[FORK]) {
            const back = await page.evaluate(([k, r]) => FluteStudio.wire.call('studio.blocks', 'reset', { key: k, revision: r }).then((a) => a.events['studio:blocks.state']), [FORK, now.revision]);
            if (back.status !== 'saved') console.warn('  fork not removed: ' + JSON.stringify(back).slice(0, 200));
        }
    }
}, { ownPage: true });
