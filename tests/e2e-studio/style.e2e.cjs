'use strict';
// Site-wide layers cannot be isolated per page: finally restores both to their start revisions
// (draft only), or — when the layer journal has no entry (aged out) — writes the changed values back.
const { run, check, paintMark } = require('./harness.cjs');

const layers = (page) => page.evaluate(() => Object.assign({}, FluteStudio.store.get().layers));

/** Canvas root custom property (test-only peek into the same-origin frame). */
const canvasVar = (page, name) => page.evaluate((n) => {
    const d = document.querySelector('[data-studio-frame]').contentDocument;
    return d && d.documentElement ? getComputedStyle(d.documentElement).getPropertyValue(n).trim() : null;
}, name);

/** Resolves true once the canvas root custom property reads `value`, false after the timeout. */
const canvasVarIs = (page, name, value) => page.waitForFunction(([n, v]) => {
    const d = document.querySelector('[data-studio-frame]').contentDocument;
    return d && d.documentElement && getComputedStyle(d.documentElement).getPropertyValue(n).trim().toLowerCase() === String(v).toLowerCase();
}, [name, value], { timeout: 8000 }).then(() => true, () => false);

/** The harness paint mark on the canvas window: a reload drops it. */
let token = null;
const mark = async (page) => { token = (await paintMark(page)).token; };
const marked = (page) => page.evaluate((t) => (document.querySelector('[data-studio-frame]').contentWindow || {}).__e2eMark === t, token);
const reloaded = (page) => page.waitForFunction((t) => {
    const w = document.querySelector('[data-studio-frame]').contentWindow;
    return w && w.__e2eMark !== t && w.document.readyState === 'complete' && w.document.documentElement.hasAttribute('data-nav-style');
}, token, { timeout: 15000 });

const navStyle = (page) => page.evaluate(() => document.querySelector('[data-studio-frame]').contentDocument.documentElement.getAttribute('data-nav-style'));
const navOf = (v) => (v === 'side' ? 'sidebar' : 'default');
// The Site tab offers the sidebar zone only while the frame puts navigation on the side (it reads store.frame).
const sidebarGroup = (page, on) => page.waitForFunction((o) => ((FluteStudio.store.get().frame || {})['header.layout'] === 'side') === o, on, { timeout: 5000 })
    .then(() => true, () => false);

async function layerMoved(page, name, from) {
    await page.waitForFunction(([n, r]) => FluteStudio.store.get().layers[n] !== r, [name, from], { timeout: 10000 });
}

/** Opens a token row's popover on `scheme` and types `value`; Esc flushes it and closes. */
async function editToken(page, tok, scheme, value) {
    const row = page.locator(`[data-studio-style] [data-style-control="${tok}"]`);
    await row.locator('[data-color-picker-trigger]').click();
    const pop = row.locator('[data-color-picker-popover]');
    await pop.locator(`.studio-seg [data-value="${scheme}"]`).click();
    const hex = pop.locator('[data-color-text]');
    await hex.waitFor({ state: 'visible' });
    await hex.fill(value);
    await page.keyboard.press('Escape');
    return pop;
}

async function undo(page) {
    await page.evaluate(() => document.activeElement && document.activeElement.blur && document.activeElement.blur());
    await page.keyboard.press('Meta+z');
}

run('style', async ({ page }) => {
    const start = await layers(page);
    let undoBy = [];
    try {
        await page.click('[data-studio-tab="style"]');
        await page.locator('[data-studio-style] [data-style-control="radius"]').waitFor({ state: 'visible' });
        check(await page.locator('[data-studio-style] [data-style-key]').count() > 0, 'frame controls from the theme schema');
        check(await page.locator('[data-studio-style] .studio-style__section:last-child .switch').count() === 1, 'brand section has the show-name switch');
        const layout = await page.evaluate(() => FluteStudio.boot.frame.values['header.layout']);
        check(await sidebarGroup(page, layout === 'side'), `Structure: Сайдбар group follows header.layout=${layout}`);

        // A colour row opens its popover once and nothing around it moves (the popover's own `toggle`
        // must not replay the enclosing group's collapse); a mouse open draws no focus ring.
        const first = page.locator('[data-studio-style] [data-style-group] .studio-token').first();
        const opener = first.locator('[data-color-picker-trigger]');
        await opener.scrollIntoViewIfNeeded();
        await page.waitForTimeout(400);
        await first.evaluate((row) => {
            const pop = row.querySelector('[data-color-picker-popover]');
            const seen = { opens: 0, closes: 0, tops: new Set() };
            const t0 = performance.now();
            pop.addEventListener('toggle', (e) => { seen[e.newState === 'open' ? 'opens' : 'closes']++; });
            (function tick() {
                seen.tops.add(Math.round(row.getBoundingClientRect().top) + ' / ' + Math.round(row.closest('[data-style-group]').getBoundingClientRect().height));
                if (performance.now() - t0 < 1500) requestAnimationFrame(tick);
            })();
            window.__e2ePop = () => ({ opens: seen.opens, closes: seen.closes, tops: [...seen.tops], open: pop.matches(':popover-open'), rect: pop.getBoundingClientRect().toJSON(),
                ring: document.activeElement.getAttribute('data-focus-visible'), inside: pop.contains(document.activeElement) });
        });
        await opener.click();
        await page.waitForTimeout(800);
        let seen = await page.evaluate(() => window.__e2ePop());
        check(seen.opens === 1 && seen.closes === 0 && seen.open, `colour popover opened exactly once and is still open after 800 ms (${seen.opens} open, ${seen.closes} close)`);
        check(seen.tops.length === 1, `neither the colour row nor its group moved while the popover opened (top / group height: ${seen.tops.join(', ')})`);
        check(seen.inside && seen.ring === null, 'focus lands in the popover without a focus ring on a mouse open');
        check(seen.rect.left >= 0 && seen.rect.top >= 0 && seen.rect.right <= 1440 && seen.rect.bottom <= 900, 'colour popover stays inside the viewport');
        const shownAt = JSON.stringify(seen.rect);
        await first.locator('.studio-seg [data-value="dark"]').click();
        await first.locator('.studio-seg [data-value="light"]').click();
        await page.waitForTimeout(300);
        seen = await page.evaluate(() => window.__e2ePop());
        check(seen.opens === 1 && seen.closes === 0 && seen.open && JSON.stringify(seen.rect) === shownAt, 'switching Light/Dark keeps the popover open and in place');
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => !document.querySelector('[data-studio-style] [data-color-picker-popover]:popover-open'), null, { timeout: 5000 });

        const fonts = page.locator('[data-studio-style] .studio-prop:not([hidden]) > [data-ui-choice="select"]').first();
        await fonts.locator('[data-choice-trigger]').click();
        await fonts.locator('[data-choice-popover]:popover-open').waitFor();
        const grouped = await fonts.evaluate((root) => [...root.querySelectorAll('.list-box-section')].map((s) => {
            const head = s.querySelector('[data-slot="heading"]');
            const option = s.querySelector('[data-choice-option]');
            return { name: head ? head.textContent : '', options: s.querySelectorAll('[data-choice-option]').length,
                inset: head && option ? Math.round(head.getBoundingClientRect().left + parseFloat(getComputedStyle(head).paddingLeft) - option.getBoundingClientRect().left - parseFloat(getComputedStyle(option).paddingLeft)) : null };
        }));
        check(grouped.length >= 2 && grouped.every((g) => g.name && g.options > 0) && new Set(grouped.map((g) => g.name)).size === grouped.length,
            `font select: every group has its own header (${grouped.map((g) => g.name + ' ' + g.options).join(', ')})`);
        check(grouped.every((g) => g.inset === 0), 'font select: group headers share the options\' text inset');
        check(await fonts.evaluate((root) => root.querySelectorAll('[data-choice-listbox] > [data-choice-option]').length === 0), 'font select: no font sits outside a group');
        await page.keyboard.press('Escape');
        await fonts.locator('[data-choice-popover]:popover-open').waitFor({ state: 'detached', timeout: 5000 }).catch(() => fonts.locator('[data-choice-popover]').waitFor({ state: 'hidden', timeout: 5000 }));

        const name = await page.evaluate(() => '--' + FluteStudio.boot.theme.segments.radius.token.replace(/\./g, '-'));
        const before = await canvasVar(page, name);
        const next = await page.evaluate((v) => FluteStudio.boot.theme.segments.radius.options.find((o) => o !== v), before);
        await mark(page);
        let rev = (await layers(page)).theme;
        undoBy.push(['studio.theme', { control: 'radius', value: before }]);
        await page.click(`[data-style-control="radius"] [data-value="${next}"]`);
        await layerMoved(page, 'theme', rev);
        check(await canvasVarIs(page, name, next) && await marked(page), `${name} ${before} → ${next} on the canvas without a reload`);
        check(await page.getAttribute(`[data-style-control="radius"] [data-value="${next}"]`, 'aria-pressed') === 'true', 'segment shows the new value');

        rev = (await layers(page)).theme;
        await undo(page);
        await layerMoved(page, 'theme', rev);
        check(await canvasVarIs(page, name, before) && await marked(page), `undo: ${name} back to ${before} on the canvas, still no reload`);
        await page.waitForFunction((v) => document.querySelector(`[data-style-control="radius"] [data-value="${v}"]`).getAttribute('aria-pressed') === 'true', before, { timeout: 5000 });
        check(true, 'undo: segment re-read the theme state');

        const accentBefore = (await canvasVar(page, '--accent')).toLowerCase();
        const accentNext = accentBefore === '#2f6fdf' ? '#d9480f' : '#2f6fdf';
        // The row keeps the value as the theme stores it (hex), the canvas may print another notation (oklch).
        const rowBefore = await page.locator('[data-studio-style] [data-style-control="accent"]').getAttribute('data-style-light');
        await page.evaluate(() => { document.querySelector('[data-style-group="accent"]').open = true; });
        await mark(page);
        rev = (await layers(page)).theme;
        undoBy.push(['studio.theme', { control: 'accent', value: accentBefore, scheme: 'light' }]);
        const pop = await editToken(page, 'accent', 'light', accentNext);
        await layerMoved(page, 'theme', rev);
        check(await canvasVarIs(page, '--accent', accentNext) && await marked(page), `--accent ${accentBefore} → ${accentNext} on the canvas without a reload`);
        // Esc starts the kit's exit animation; the popover leaves the top layer when it settles.
        const closed = await pop.evaluate((p) => new Promise((done) => {
            const t0 = Date.now();
            (function poll() {
                if (!p.matches(':popover-open')) return done('');
                if (Date.now() - t0 > 3000) return done([p.getAttribute('data-exiting'), p.getAttribute('data-open'), p.getAnimations().map((x) => x.animationName + ':' + x.playState).join(',')].join(' | '));
                requestAnimationFrame(poll);
            })();
        }));
        check(closed === '', 'colour popover closed ' + closed);
        check(await page.evaluate(() => document.activeElement && document.activeElement.matches('[data-style-control="accent"] [data-color-picker-trigger]')), 'Esc returns focus to the accent row');

        rev = (await layers(page)).theme;
        await undo(page);
        await layerMoved(page, 'theme', rev);
        check(await canvasVarIs(page, '--accent', accentBefore) && await marked(page), `undo: --accent back to ${accentBefore}, still no reload`);
        await page.waitForFunction((v) => document.querySelector('[data-studio-style] [data-style-control="accent"]').getAttribute('data-style-light') === v, rowBefore, { timeout: 5000 });
        check(true, 'undo: accent row re-read the theme state');

        // `border`: its light side repaints the canvas var; the popover reset brings the preset back for that side only.
        // A light side already edited in the draft is reset first, so the round trip has a known end.
        const color = await page.evaluate(() => FluteStudio.wire.call('studio.theme', 'state').then((a) => {
            const changed = a.events['studio:theme.state'].changed || {};
            const groups = FluteStudio.boot.theme.colors;
            const all = Object.keys(groups).flatMap((g) => Object.keys(groups[g]).map((t) => [g, t, (changed[t] || []).includes('light'), (changed[t] || []).includes('dark')]));
            return all.find(([, t]) => t === 'border') || all[0] || null;
        }));
        check(!!color, `a colour token to try: ${color && color[1]}`);
        const [group, tok, edited, darkEdited] = color;
        const cssVar = '--' + tok.replace(/\./g, '-');
        await page.evaluate((g) => { document.querySelector(`[data-style-group="${g}"]`).open = true; }, group);
        const tokenRow = page.locator(`[data-studio-style] [data-style-control="${tok}"]`);
        if (edited) {
            undoBy.push(['studio.theme', { control: tok, value: (await canvasVar(page, cssVar)).toLowerCase(), scheme: 'light' }]);
            rev = (await layers(page)).theme;
            await tokenRow.locator('[data-color-picker-trigger]').click();
            await tokenRow.locator('.studio-seg [data-value="light"]').click();
            await tokenRow.locator(`[data-style-reset="${tok}"]`).click();
            await layerMoved(page, 'theme', rev);
            await page.keyboard.press('Escape');
            await page.waitForFunction((t) => document.querySelector(`[data-style-control="${t}"] [data-color-picker-popover]:popover-open`) === null, tok, { timeout: 5000 });
            await canvasVarIs(page, cssVar, await tokenRow.getAttribute('data-style-light'));
        }
        const colorBefore = (await canvasVar(page, cssVar)).toLowerCase();
        const colorNext = colorBefore === '#3a5f2b' ? '#7b2d8e' : '#3a5f2b';
        const shownBefore = await tokenRow.getAttribute('data-style-light');
        await mark(page);
        rev = (await layers(page)).theme;
        undoBy.push(['studio.theme', { control: tok, value: colorBefore, scheme: 'light' }]);
        await editToken(page, tok, 'light', colorNext);
        await layerMoved(page, 'theme', rev);
        check(await canvasVarIs(page, cssVar, colorNext) && await marked(page), `${cssVar} ${colorBefore} → ${colorNext} on the canvas without a reload`);
        await page.waitForFunction((t) => document.querySelector(`[data-style-control="${t}"]`).hasAttribute('data-style-changed'), tok, { timeout: 5000 });
        check(true, `${tok}: the row shows the changed dot once the token is edited`);
        await tokenRow.locator('[data-color-picker-trigger]').click();
        await tokenRow.locator('.studio-seg [data-value="light"]').click();
        const reset = tokenRow.locator(`[data-style-reset="${tok}"]`);
        await reset.waitFor({ state: 'visible', timeout: 5000 });
        if (!darkEdited) {
            await tokenRow.locator('.studio-seg [data-value="dark"]').click();
            check(await reset.isHidden(), `${tok}: the dark side is untouched, so no reset there`);
            await tokenRow.locator('.studio-seg [data-value="light"]').click();
        }
        rev = (await layers(page)).theme;
        await reset.click();
        await layerMoved(page, 'theme', rev);
        check(await canvasVarIs(page, cssVar, colorBefore) && await marked(page), `reset: ${cssVar} back to ${colorBefore}, no reload`);
        await reset.waitFor({ state: 'hidden', timeout: 5000 });
        await page.waitForFunction(([t, d]) => document.querySelector(`[data-style-control="${t}"]`).hasAttribute('data-style-changed') === d, [tok, darkEdited], { timeout: 5000 });
        check(true, `reset: the popover reset hides; the ${tok} changed dot ${darkEdited ? 'stays for the edited dark side' : 'goes away'}`);
        await page.waitForFunction(([t, v]) => document.querySelector(`[data-style-control="${t}"]`).getAttribute('data-style-light') === v, [tok, shownBefore], { timeout: 5000 });
        check(true, `reset: the ${tok} row shows ${shownBefore} light again`);
        await page.keyboard.press('Escape');
        await page.keyboard.press('ArrowDown');
        check(await page.evaluate((t) => !!document.activeElement.closest('.studio-token') && !document.activeElement.closest(`[data-style-control="${t}"]`), tok), 'ArrowDown moves focus to the next colour row');

        const elevBefore = await page.evaluate(() => FluteStudio.wire.call('studio.theme', 'state').then((a) => a.events['studio:theme.state'].vars.light['--elevation'] || 'soft'));
        const elevNext = elevBefore === 'strong' ? 'none' : 'strong';
        rev = (await layers(page)).theme;
        undoBy.push(['studio.theme', { control: 'elevation', value: elevBefore }]);
        await page.click(`[data-style-control="elevation"] [data-value="${elevNext}"]`);
        await layerMoved(page, 'theme', rev);
        const saved = await page.evaluate(() => FluteStudio.wire.call('studio.theme', 'state').then((a) => a.events['studio:theme.state']));
        check(saved.vars.light['--elevation'] === elevNext && (saved.changed.elevation || []).length === 2, `elevation ${elevBefore} → ${elevNext} saved to the draft`);
        check(await canvasVarIs(page, '--elevation', elevNext), 'elevation repaints the canvas');

        const other = layout === 'side' ? 'top' : 'side';
        await mark(page);
        rev = (await layers(page)).frame;
        undoBy.push(['studio.frame', { key: 'header.layout', value: layout }]);
        await page.click(`[data-style-key="header.layout"] [data-value="${other}"]`);
        await layerMoved(page, 'frame', rev);
        await reloaded(page);
        check((await navStyle(page)) === navOf(other), `header.layout ${layout} → ${other}: canvas reloaded with ${navOf(other)} navigation`);
        check(await sidebarGroup(page, other === 'side'), `Structure: Сайдбар group ${other === 'side' ? 'shown' : 'hidden'}`);

        await mark(page);
        rev = (await layers(page)).frame;
        await undo(page);
        await layerMoved(page, 'frame', rev);
        await reloaded(page);
        check((await navStyle(page)) === navOf(layout), `undo: canvas reloaded with ${navOf(layout)} navigation`);
        await page.waitForFunction((v) => document.querySelector(`[data-style-key="header.layout"] [data-value="${v}"]`).getAttribute('aria-pressed') === 'true', layout, { timeout: 5000 });
        check(await sidebarGroup(page, layout === 'side'), `undo: header.layout control re-read (${layout}), Сайдбар group ${layout === 'side' ? 'shown' : 'hidden'} again`);
        undoBy = [];
    } finally {
        const now = await layers(page);
        const failed = new Set();
        for (const layer of ['theme', 'frame']) {
            if (now[layer] === start[layer]) continue;
            const back = await page.evaluate(([n, to, r]) => FluteStudio.wire.call('studio.site', 'restore', { layer: n, to, revision: r }), [layer, start[layer], now[layer]]);
            if (!back.ok) { failed.add(layer); console.warn('  layer', layer, 'not restored to', start[layer], back.status); }
        }
        // Journal entry gone (aged out or capped): put the changed values back by hand, only where restore failed.
        for (const [surface, data] of undoBy) {
            if (!failed.has(surface.replace('studio.', ''))) continue;
            await page.evaluate(([s, d]) => FluteStudio.wire.call(s, 'state').then((a) => {
                const state = a.events[s.replace('studio.', 'studio:') + '.state'];
                return FluteStudio.wire.call(s, 'update', Object.assign({ revision: state.revision }, d));
            }), [surface, data]);
        }
    }
}, { ownPage: true });
