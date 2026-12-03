// @ts-check
/**
 * Period-aware chart cards (<x-admin::chart-card>). The choice persists in the flute_chart_<key> cookie, so the server paints the next visit with it.
 * Reloads from GET <data-chart-source>?period=…&from=…&to=…&<filter>=…; with data-url-state the URL carries <key>_period/_from/_to/_<filter>.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var FC = /** @type {NonNullable<Window['FluteCharts']>} */ (global.FluteCharts);
    if (!doc || !FC || global.FluteChartCards) {
        return;
    }

    /** @param {Element} card @returns {FluteVizCardState} */
    function stateOf(card) {
        /** @type {FluteVizCardState} */
        var state = { period: '', from: '', to: '', f: {} };
        var on = card.querySelector('[data-viz-period][aria-pressed="true"]');
        state.period = on ? on.getAttribute('data-viz-period') || '' : '';
        if (state.period === 'custom') {
            var from = /** @type {HTMLInputElement|null} */ (card.querySelector('[data-viz-from]'));
            var to = /** @type {HTMLInputElement|null} */ (card.querySelector('[data-viz-to]'));
            state.from = from ? from.value : '';
            state.to = to ? to.value : '';
        }
        card.querySelectorAll('[data-viz-filter]').forEach(function (sel) {
            state.f[sel.getAttribute('data-viz-filter') || ''] = /** @type {HTMLSelectElement} */ (sel).value;
        });
        return state;
    }

    /** @param {Element} card @param {FluteVizCardState} state */
    function query(card, state) {
        var params = new URLSearchParams();
        /** @type {Record<string, unknown>} */
        var fixed = {};
        try { fixed = JSON.parse(card.getAttribute('data-chart-params') || '{}') || {}; } catch (e) { fixed = {}; }
        Object.keys(fixed).forEach(function (k) { params.set(k, String(fixed[k])); });
        params.set('periods', card.getAttribute('data-periods') || '');
        if (state.period) { params.set('period', state.period); }
        if (state.period === 'custom') { params.set('from', state.from); params.set('to', state.to); }
        Object.keys(state.f).forEach(function (k) { if (state.f[k] !== '') { params.set(k, state.f[k]); } });
        return params;
    }

    /** @param {Element} card @param {FluteVizCardState} state */
    function persist(card, state) {
        var key = card.getAttribute('data-chart-key') || '';
        var saved = new URLSearchParams();
        saved.set('period', state.period);
        if (state.period === 'custom') { saved.set('from', state.from); saved.set('to', state.to); }
        Object.keys(state.f).forEach(function (k) { saved.set('f[' + k + ']', state.f[k]); });
        doc.cookie = 'flute_chart_' + key + '=' + encodeURIComponent(saved.toString())
            + '; path=/admin; max-age=31536000; samesite=lax';

        if (!card.hasAttribute('data-url-state')) { return; }
        var url = new URL(global.location.href);
        ['period', 'from', 'to'].forEach(function (k) { url.searchParams.delete(key + '_' + k); });
        url.searchParams.set(key + '_period', state.period);
        if (state.period === 'custom') {
            url.searchParams.set(key + '_from', state.from);
            url.searchParams.set(key + '_to', state.to);
        }
        Object.keys(state.f).forEach(function (k) {
            if (state.f[k] === '') { url.searchParams.delete(key + '_' + k); } else { url.searchParams.set(key + '_' + k, state.f[k]); }
        });
        global.history.replaceState(global.history.state, '', url.toString());
    }

    /** @param {string|null} text */
    function numberOf(text) {
        var n = Number(String(text).replace(/[\s  ]/g, '').replace(',', '.'));
        return isFinite(n) ? n : null;
    }

    /** @param {unknown} v */
    function fmt(v) {
        if (typeof v !== 'number') { return v === null || v === undefined ? '—' : String(v); }
        return new Intl.NumberFormat(doc.documentElement.lang || undefined, { maximumFractionDigits: 1 }).format(v);
    }

    /** @param {Element} card @param {Array<{label?: string, value?: unknown, of?: string}>|undefined} stats the server's stat rows */
    function paintStats(card, stats) {
        const dl = card.querySelector('[data-viz-stats]');
        if (!dl) { return; }
        var old = Array.prototype.map.call(dl.querySelectorAll('dd b'), function (/** @type {Element} */ b) {
            return b.hasAttribute('data-flute-count') ? numberOf(b.getAttribute('data-flute-count')) : null;
        });
        dl.replaceChildren();
        (stats || []).forEach(function (stat, i) {
            var row = doc.createElement('div');
            var dt = doc.createElement('dt');
            dt.textContent = stat.label || '';
            var dd = doc.createElement('dd');
            var b = doc.createElement('b');
            b.textContent = fmt(stat.value);
            if (typeof stat.value === 'number') {
                b.setAttribute('data-flute-count', String(stat.value));
                if (old[i] !== null && old[i] !== undefined) { b.setAttribute('data-flute-count-from', String(old[i])); }
            }
            dd.appendChild(b);
            if (stat.of) {
                var span = doc.createElement('span');
                span.textContent = ' ' + stat.of;
                dd.appendChild(span);
            }
            row.appendChild(dt);
            row.appendChild(dd);
            dl.appendChild(row);
        });
        /** @type {HTMLElement} */ (dl).hidden = !(stats || []).length;
        FC.mount(dl);
    }

    /** @param {FluteVizCard} card */
    function load(card) {
        var src = card.getAttribute('data-chart-source');
        const chart = /** @type {FluteVizRoot|null} */ (card.querySelector('[data-flute-chart]'));
        if (!src || !chart) { return; }
        var state = stateOf(card);
        if (state.period === 'custom' && (!state.from || !state.to)) { return; }
        persist(card, state);
        if (card.__vizAbort) { card.__vizAbort.abort(); }
        var abort = new AbortController();
        card.__vizAbort = abort;
        card.classList.add('is-loading');
        card.setAttribute('aria-busy', 'true');

        fetch(src + '?' + query(card, state).toString(), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: abort.signal,
        }).then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.json();
        }).then(function (/** @type {any} */ data) {
            var base = chart.__fluteViz ? chart.__fluteViz.cfg : {};
            var cfg = Object.assign({}, base, data);
            delete cfg.stats;
            delete cfg.note;
            delete cfg.period;
            if (card.hasAttribute("data-viz-lazy")) { delete cfg.empty; }
            FC.update(chart, cfg);
            paintStats(card, data.stats);
            var note = card.querySelector('[data-viz-note]');
            // A source without notes still clears the "failed" line an earlier answer left.
            if (note && (data.note !== undefined || note.hasAttribute('data-viz-error'))) {
                note.removeAttribute('data-viz-error');
                note.textContent = data.note || '';
                /** @type {HTMLElement} */ (note).hidden = !data.note;
            }
            if (data.period) { labelRange(card, data.period); }
        }).catch(function (e) {
            if (e && e.name === 'AbortError') { return; }
            var note = card.querySelector('[data-viz-note]');
            if (note) {
                note.setAttribute('data-viz-error', '');
                note.textContent = /** @type {any} */ (global).FluteAdminL10n ? /** @type {any} */ (global).FluteAdminL10n.load_failed : 'Error';
                /** @type {HTMLElement} */ (note).hidden = false;
            }
        }).finally(function () {
            if (card.__vizAbort === abort) {
                card.classList.remove('is-loading');
                card.removeAttribute('aria-busy');
            }
        });
    }

    /** The custom button shows the active range ("12 Aug – 20 Aug"), else its label. @param {Element} card @param {{period: string, from?: string, to?: string}} period */
    function labelRange(card, period) {
        var btn = card.querySelector('[data-viz-range-toggle]');
        if (!btn) { return; }
        if (period.period !== 'custom') { btn.textContent = btn.getAttribute('data-label') || ''; return; }
        var f = new Intl.DateTimeFormat(doc.documentElement.lang || undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' });
        btn.textContent = f.format(new Date(period.from + 'T00:00:00Z')) + ' – ' + f.format(new Date(period.to + 'T00:00:00Z'));
    }

    /** @param {Element} card @param {string} period */
    function press(card, period) {
        card.querySelectorAll('[data-viz-period]').forEach(function (b) {
            b.setAttribute('aria-pressed', b.getAttribute('data-viz-period') === period ? 'true' : 'false');
        });
    }

    /** @param {Element} card @param {boolean} open */
    function openRange(card, open) {
        var pop = /** @type {HTMLElement|null} */ (card.querySelector('.flute-viz-card__range-pop'));
        var btn = card.querySelector('[data-viz-range-toggle]');
        if (!pop || !btn) { return; }
        pop.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            var first = /** @type {HTMLElement|null} */ (pop.querySelector('input:not([type="hidden"])'));
            if (first) { first.focus(); }
        }
    }

    doc.addEventListener('click', function (e) {
        var target = /** @type {Element} */ (e.target);
        // The range dates open the kit picker on <body>; its re-rendered days are detached by now, so read the dispatch path.
        if (e.composedPath().some(function (n) { return n instanceof Element && (n.classList.contains('flute-dp') || n.classList.contains('flute-dp-backdrop')); })) { return; }
        var card = target.closest && target.closest('[data-viz-card]');
        doc.querySelectorAll('.flute-viz-card__range-pop:not([hidden])').forEach(function (pop) {
            if (!pop.parentElement || !pop.parentElement.contains(target)) { openRange(/** @type {Element} */ (pop.closest('[data-viz-card]')), false); }
        });
        if (!card) { return; }
        if (target.closest('[data-viz-range-toggle]')) {
            var pop = card.querySelector('.flute-viz-card__range-pop');
            openRange(card, !!pop && pop.hasAttribute('hidden'));
            return;
        }
        if (target.closest('[data-viz-range-apply]')) {
            press(card, 'custom');
            openRange(card, false);
            var toggle = /** @type {HTMLElement|null} */ (card.querySelector('[data-viz-range-toggle]'));
            if (toggle) { toggle.focus(); }
            load(card);
            return;
        }
        var btn = target.closest('[data-viz-period]');
        if (btn && btn.getAttribute('aria-pressed') !== 'true') {
            press(card, btn.getAttribute('data-viz-period') || '');
            labelRange(card, { period: '' });
            load(card);
        }
    });

    doc.addEventListener('change', function (e) {
        var target = /** @type {Element} */ (e.target);
        if (target.matches && target.matches('[data-viz-filter]')) {
            var card = target.closest('[data-viz-card]');
            if (card) { load(card); }
        }
    });

    doc.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        var pop = doc.querySelector('.flute-viz-card__range-pop:not([hidden])');
        if (!pop) { return; }
        var card = /** @type {Element} */ (pop.closest('[data-viz-card]'));
        openRange(card, false);
        var toggle = /** @type {HTMLElement|null} */ (card.querySelector('[data-viz-range-toggle]'));
        if (toggle) { toggle.focus(); }
    });

    /** @param {ParentNode} root */
    function initLabels(root) {
        (typeof root.querySelectorAll === 'function' ? root : doc).querySelectorAll('[data-viz-card]').forEach(function (card) {
            var from = /** @type {HTMLInputElement|null} */ (card.querySelector('[data-viz-from]'));
            var to = /** @type {HTMLInputElement|null} */ (card.querySelector('[data-viz-to]'));
            var custom = card.querySelector('[data-viz-period="custom"][aria-pressed="true"]');
            if (custom && from && to) { labelRange(card, { period: 'custom', from: from.value, to: to.value }); }
        });
    }

    if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { initLabels(doc); }); } else { initLabels(doc); }
    doc.addEventListener('htmx:afterSettle', function (e) { initLabels(/** @type {any} */ (e).target || doc); });

    global.FluteChartCards = { load: load };
})(window);
