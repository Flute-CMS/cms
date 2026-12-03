// @ts-check
/**
 * Flute AI — what the top-bar launcher says while the panel is shut.
 * States from the run's `flute:ai-status` events: working (pulse + step count), waiting (accent, the one loud state),
 * done and error (a quiet dot until the panel is opened).
 * A full reload loses the page: a live state is kept per tab and the hidden dock is
 * warmed (FluteAIDock.warm) so the runner re-follows the run; no word from it in
 * 8 s and the launcher goes back to rest.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIStatus) {
        return;
    }

    var KEY = 'flute.ai.status';
    var STATES = ['working', 'waiting', 'done', 'error'];
    var state = 'idle';
    var steps = 0;
    var waiting = false;
    var heard = false;

    function T() { return (/** @type {any} */ (global).FluteAIL10n || {}).dock || {}; }
    function button() { return doc.querySelector('.flute-shell__tbtn--ai'); }

    function visible() {
        var dock = /** @type {any} */ (global).FluteAIDock;
        return !!doc.querySelector('#screen-container [data-flute-ai-app]') || !!(dock && dock.isOpen());
    }

    /** Plural forms (one|few|many, or one|other) by the page language's plural rules. */
    /** @param {number} n @param {string} [forms] */
    function plural(n, forms) {
        var list = String(forms || '').split('|');
        var rule = 'other';
        try { rule = new Intl.PluralRules(doc.documentElement.lang || 'en').select(n); } catch (e) { /* old engine */ }
        var index = { one: 0, few: 1, many: 2 }[rule];
        return list[Math.min(index === undefined ? list.length - 1 : index, list.length - 1)] || '';
    }

    /** @param {string} shown */
    function words(shown) {
        var t = T();
        if (shown === 'working') {
            return (t.st_working || '') + (steps > 0 ? ' · ' + steps + ' ' + plural(steps, t.st_steps) : '');
        }
        return t['st_' + shown] || '';
    }

    function paint() {
        const btn = button();
        if (!btn) { return; }
        var shown = visible() ? '' : (waiting ? 'waiting' : state);
        if (shown === 'idle') { shown = ''; }
        STATES.forEach(function (s) { btn.classList.toggle('is-ai-' + s, shown === s); });
        var label = btn.querySelector('span');
        if (label) {
            if (!label.hasAttribute('data-ai-rest')) { label.setAttribute('data-ai-rest', label.textContent || ''); }
            label.textContent = shown ? words(shown) : label.getAttribute('data-ai-rest');
        }
    }

    function remember() {
        try {
            if (state === 'working' || waiting) { global.sessionStorage.setItem(KEY, 'live'); } else { global.sessionStorage.removeItem(KEY); }
        } catch (e) { /* storage blocked: a reload forgets the run, the panel still has it */ }
    }

    doc.addEventListener('flute:ai-status', function (/** @type {any} */ e) {
        var d = (e && e.detail) || {};
        heard = true;
        if (d.state === 'working') {
            state = 'working';
            steps = Number(d.steps) || 0;
        } else if (d.state === 'waiting') {
            state = 'working';
            waiting = true;
        } else if (d.state === 'resumed') {
            waiting = false;
        } else {
            waiting = false;
            steps = 0;
            // Seen as it happened: nothing to tell later.
            state = (d.state === 'done' || d.state === 'error') && !visible() ? d.state : 'idle';
        }
        remember();
        paint();
    });

    // The sudo prompt of an approval: the run waits for a password.
    doc.addEventListener('flute:elevation', function (/** @type {any} */ e) {
        if (state !== 'working') { return; }
        waiting = !!(e && e.detail && e.detail.open);
        paint();
    });

    /** Opening the panel (or landing on /admin/ai) is reading the news. */
    function seen() {
        if (visible() && (state === 'done' || state === 'error')) { state = 'idle'; }
        paint();
    }

    function boot() {
        var host = doc.querySelector('[data-ai-dock]');
        if (host) { new MutationObserver(seen).observe(host, { attributes: true, attributeFilter: ['hidden'] }); }
        doc.body.addEventListener('htmx:afterSettle', seen);

        var live = false;
        try { live = global.sessionStorage.getItem(KEY) === 'live'; } catch (e) { live = false; }
        var dock = /** @type {any} */ (global).FluteAIDock;
        if (!live || visible() || !dock || !dock.warm) { return; }

        state = 'working';
        paint();
        dock.warm();
        global.setTimeout(function () {
            if (!heard) { state = 'idle'; remember(); paint(); }
        }, 8000);
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    global.FluteAIStatus = { paint: paint };
})(window);
