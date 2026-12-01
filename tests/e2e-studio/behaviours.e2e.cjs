'use strict';
const { run, check, confirmLogin, outline, painted, paintMark } = require('./harness.cjs');

const FORK = 'ui.stat@e2e-lx';
const SHOTS = process.env.E2E_SHOTS || '';
const PROVIDERS = /youtube|ytimg|twitch\.tv|vk\.com|rutube\.ru/;
const TEMPLATE = '<div class="fs-stat__box e2e-lx">'
    + '<svg class="e2e-art" viewBox="0 0 120 40" width="240" height="80" aria-hidden="true"><defs>'
    + '<linearGradient id="e2e-grad" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#e11d48"/><stop offset="1" stop-color="#2563eb"/></linearGradient>'
    + '<clipPath id="e2e-clip"><rect width="120" height="40" rx="12"/></clipPath></defs>'
    + '<rect id="e2e-bar" width="120" height="40" fill="url(#e2e-grad)" clip-path="url(#e2e-clip)"/><use href="#e2e-bar" opacity=".3"/></svg>'
    + '<svg class="e2e-wide" width="600" height="60" viewBox="0 0 600 60"><rect width="600" height="60" rx="30" fill="url(#e2e-grad)"/></svg>'
    + '<span class="fs-stat__value">{{value}}</span>'
    + '<div class="e2e-video" data-lx-embed="youtube" data-lx-video="dQw4w9WgXcQ" title="Trailer"><img src="/assets/img/auth-modal.jpg" alt=""><button data-lx-play aria-label="Play"></button></div>'
    + '<div class="e2e-marquee" data-lx-marquee><ul class="e2e-row"><li>Rust</li><li>CS2</li><li>Minecraft</li><li>Dota 2</li></ul></div>'
    + '<div class="e2e-until" data-fs-until="2099-01-01T00:00:00+00:00"><span data-fs-unit="d">0</span>:<span class="e2e-s" data-fs-unit="s">00</span><p data-fs-after hidden>Live</p></div>'
    + '<a class="e2e-zoom" href="/assets/img/auth-modal.jpg" data-lightbox="e2e"><img src="/assets/img/auth-modal.jpg" alt="Shot" width="80"></a>'
    + '<h3 class="e2e-enter" data-lx-enter="fade-up">Entrance</h3></div>';
const CSS = '& .e2e-video { max-width: 420px; border-radius: 12px; } & .e2e-row { display: flex; gap: 2rem; margin: 0; padding: 0; list-style: none; }';

async function shoot(target, name, width) {
    if (!SHOTS) return;
    await target.setViewportSize({ width, height: width < 600 ? 844 : 900 });
    await new Promise((r) => setTimeout(r, 600));
    // a wide fixed panel of the site (a chat, a cookie plate) would cover the block on a phone
    if (width < 600) {
        await target.evaluate(() => document.querySelectorAll('body *').forEach((n) => {
            const box = n.getBoundingClientRect();
            if (getComputedStyle(n).position === 'fixed' && box.width > 300 && box.height > 120) n.style.visibility = 'hidden';
        }));
    }
    await target.screenshot({ path: SHOTS + '/' + name + '-' + width + '.png', fullPage: width < 600 });
}

run('behaviours', async ({ page, canvas, seed, slug, base, pageId }) => {
    confirmLogin(page);
    const key = 'page:' + pageId;
    const sheet = () => page.evaluate(() => FluteStudio.wire.call('studio.blocks', 'read', { type: 'ui.stat' }).then((a) => a.events['studio:blocks.state']));

    await seed(['ui.stat']);
    const stat = (await outline(page)).find((r) => r.type === 'ui.stat').id;

    try {
        const lint = await page.evaluate((t) => FluteStudio.wire.call('studio.blocks', 'lint', { key: 'ui.stat', template: t, css: '' }).then((a) => a.events['studio:blocks.lint']), TEMPLATE);
        check((lint.template || []).length === 0, 'lint: the SVG picture, embed, marquee and entrance drop nothing (' + (lint.template || []).map((d) => d.code).join() + ')');

        const before = await sheet();
        const saved = await page.evaluate(([k, t, c, r]) => FluteStudio.wire.call('studio.blocks', 'save', { key: k, template: t, css: c, label: 'E2E lx', revision: r }).then((a) => a.events['studio:blocks.state']), [FORK, TEMPLATE, CSS, before.revision]);
        check(saved.status === 'saved', 'the fork saves (' + saved.status + ')');
        const mark = await paintMark(page);
        await page.evaluate(([b, a, k, s]) => { FluteStudio.ops.layer('blocks', b, a); return FluteStudio.ops.apply(k, 'variant', { section: s, variant: 'e2e-lx' }); }, [before.revision, saved.revision, key, stat]);
        await painted(page, mark);

        const block = canvas.locator('[data-fs-id="' + stat + '"]');
        await block.locator('.e2e-lx').waitFor({ timeout: 10000 });
        const picture = (locator) => locator.evaluate((n) => {
            const grad = n.querySelector('#e2e-grad');
            const bar = n.querySelector('#e2e-bar');
            return grad instanceof SVGLinearGradientElement && n.querySelector('clipPath') instanceof SVGClipPathElement
                && n.querySelector('svg').getAttribute('viewBox') === '0 0 120 40'
                && /url\("?#e2e-grad"?\)/.test(getComputedStyle(bar).fill) && bar.getBoundingClientRect().width > 100;
        });
        check(await picture(block), 'canvas: the gradient, clip path and viewBox arrive in SVG case and paint');
        await block.locator('[data-lx-play]').click();
        check((await block.locator('iframe').count()) === 0, 'canvas: a click on play selects the block, the video stays a picture');

        const site = await page.context().newPage();
        const asked = [];
        const errors = [];
        site.on('pageerror', (e) => errors.push(e.message));
        site.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
        await site.route(PROVIDERS, (route) => { asked.push(route.request().url()); return route.abort(); });
        await site.goto(base + '/' + slug + '?studio=preview');
        const live = site.locator('[data-fs-id="' + stat + '"]');
        await live.locator('.e2e-lx').waitFor({ timeout: 10000 });
        check(await picture(live), 'preview: the SVG picture paints on the site');
        await site.waitForTimeout(800);
        check(asked.length === 0, 'preview: nothing is asked of the provider before play (' + asked.join() + ')');
        await shoot(site, 'preview', 1440);
        await shoot(site, 'preview', 390);
        if (SHOTS) check(await live.locator('.e2e-wide').evaluate((n) => n.getBoundingClientRect().right <= innerWidth), 'preview 390: a picture wider than the phone is held to the column');
        await site.setViewportSize({ width: 1440, height: 900 });
        await live.locator('[data-lx-play]').click();
        const src = await live.locator('.e2e-video iframe').getAttribute('src');
        check(src === 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', 'preview: play puts in the no-cookie player (' + src + ')');
        check(await live.locator('.e2e-video iframe').evaluate((f) => f.title === 'Trailer' && f.allow.includes('fullscreen')), 'preview: the player has a title and the allow list');

        check(await live.locator('.e2e-marquee').evaluate((n) => n.hasAttribute('data-lx-marquee-on')
            && getComputedStyle(n.querySelector('[data-lx-marquee-track]')).animationName === 'lx-marquee'
            && n.querySelectorAll('[data-lx-marquee-group]')[1].getAttribute('aria-hidden') === 'true'), 'preview: the marquee scrolls two copies, the second hidden from screen readers');
        await live.locator('.e2e-marquee').hover();
        check(await live.locator('[data-lx-marquee-track]').evaluate((n) => getComputedStyle(n).animationPlayState === 'paused'), 'preview: the marquee pauses under the pointer');
        await live.locator('.e2e-enter').scrollIntoViewIfNeeded();
        await site.waitForFunction(() => { const h = document.querySelector('.e2e-enter'); return h && h.getAttribute('data-fs-enter') === 'fade-up' && h.classList.contains('is-in'); }, null, { timeout: 5000 });
        check(true, 'preview: data-lx-enter plays the motion runtime entrance');

        await site.waitForFunction(() => document.querySelector('.e2e-until [data-fs-unit="d"]').textContent !== '0', null, { timeout: 4000 });
        check(await live.locator('.e2e-until [data-fs-after]').evaluate((n) => n.hidden), 'preview: data-fs-until in a template ticks the countdown, the after line stays hidden');
        await live.locator('.e2e-zoom').click();
        await site.locator('dialog[open] .lightbox__img').waitFor({ timeout: 4000 });
        check(true, 'preview: data-lightbox opens the kit viewer');
        await site.keyboard.press('Escape');

        await site.emulateMedia({ reducedMotion: 'reduce' });
        await site.reload();
        await live.locator('.e2e-marquee').waitFor();
        check(await live.locator('.e2e-marquee').evaluate((n) => !n.hasAttribute('data-lx-marquee-on') && !n.querySelector('[data-lx-marquee-track]')), 'preview: reduced motion leaves the marquee still');
        check(errors.length === 0, 'preview: no script errors (' + errors.join(' | ').slice(0, 300) + ')');
        await site.close();

        await shoot(page, 'canvas', 1440);
    } finally {
        await page.evaluate(([k, s]) => FluteStudio.ops.apply(k, 'variant', { section: s, variant: 'default' }, { record: false }), [key, stat]).catch(() => null);
        const now = await sheet();
        if ((now.override || {})[FORK]) {
            const back = await page.evaluate(([k, r]) => FluteStudio.wire.call('studio.blocks', 'reset', { key: k, revision: r }).then((a) => a.events['studio:blocks.state']), [FORK, now.revision]);
            if (back.status !== 'saved') console.warn('  fork not removed: ' + JSON.stringify(back).slice(0, 200));
        }
    }
}, { ownPage: true });
