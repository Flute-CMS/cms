// @ts-check
/**
 * Translations screen, the Flute AI job: batches run in parallel lanes and land as they return.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var ns = (global.__fluteTranslations = global.__fluteTranslations || /** @type {FluteTranslationsNs} */ ({ parts: {} }));
    if (ns.parts.run) return;

    /** @param {HTMLElement} t @param {string} mode @param {string} column @param {string} source @param {string} [only] @param {HTMLElement|null} [trigger] */
    function start(t, mode, column, source, only, trigger) {
        if (ns.running) return;
        var text = ns.texts();
        var work = ns.plan(t, mode, column, source, only);
        work.trigger = trigger || null;
        if (!work.batches.length && !work.moves.length) {
            ns.toast(text.none, 'info');
            return;
        }
        var go = work.overwrite ? ns.confirmed(String(text.overwrite).replace(':count', String(work.overwrite))) : Promise.resolve(true);
        go.then(function (ok) {
            if (!ok) return;
            // Text that sat in the wrong column lands in its own one as is.
            work.moves.forEach(function (m) { ns.fill(m.cell, m.text, 'changed', text.changed); });
            if (work.batches.length) run(t, work, text);
        });
    }

    /**
     * @param {HTMLElement} t
     * @param {FluteI18nWork} work
     * @param {Record<string, string>} text
     */
    function run(t, work, text) {
        var form = t.closest('form');
        var token = form && form.querySelector('[name="x-csrf-token"]');
        var bar = ns.toolbar();
        var status = bar && bar.querySelector('[data-i18n-status]');
        var cancel = bar && /** @type {HTMLElement|null} */ (bar.querySelector('[data-i18n-cancel]'));
        var controller = new AbortController();
        var queue = work.batches.slice();
        var done = 0;
        var filled = 0;
        var rejected = 0;
        /** @type {string|null} */
        var failure = null;
        var stopped = false;

        var menu = bar && bar.querySelector('[data-i18n-ai-menu] > summary');
        var magic = /** @type {HTMLElement|null} */ (work.trigger || menu);
        var label = magic && magic === menu ? magic.querySelector('span') : null;
        var idle = label ? label.textContent : '';
        // The ring fades out (250 ms) the moment the job ends, stopped or not.
        function settle() {
            if (!magic || !magic.classList.contains('flute-ai-working')) return;
            var m = magic;
            m.classList.replace('flute-ai-working', 'flute-ai-ending');
            if (label) label.textContent = idle;
            global.setTimeout(function () { m.classList.remove('flute-ai-ending'); }, 260);
        }
        if (magic) magic.classList.add('flute-ai-working');

        ns.running = { abort: function () { stopped = true; settle(); controller.abort(); } };
        t.setAttribute('data-busy', '');
        if (bar) bar.setAttribute('data-busy', '');
        if (cancel) cancel.hidden = false;

        // Per language when a run covers several: "Deutsch 12/34 · Français 3/20".
        /** @type {Object<string, {done: number, total: number}>} */
        var per = {};
        work.batches.forEach(function (b) {
            b.items.forEach(function (item) {
                item.targets.forEach(function (l) { per[l] = per[l] || { done: 0, total: 0 }; per[l].total++; });
            });
        });
        /** @type {Record<string, { name: string, flag?: string }>} */
        var langs = {};
        try { langs = JSON.parse(t.getAttribute('data-langs') || '{}'); } catch (e) { /* names only */ }

        function progress() {
            if (label) label.textContent = String(text.working).replace(':done', String(done)).replace(':total', String(work.cells));
            if (!status) return;
            var codes = Object.keys(per);
            status.textContent = codes.length > 1
                ? codes.map(function (l) { return (langs[l] ? langs[l].name : l) + ' ' + per[l].done + '/' + per[l].total; }).join(' · ')
                : label ? '' : String(text.progress).replace(':done', String(done)).replace(':total', String(work.cells));
        }

        /** The cells a batch in flight will fill shimmer until it lands, fails or stops. @param {FluteI18nBatch} batch @param {boolean} on */
        function thinking(batch, on) {
            batch.items.forEach(function (item) {
                var row = t.querySelector('[data-i18n-row="' + CSS.escape(item.key) + '"]');
                if (!row) return;
                var r = row;
                item.targets.forEach(function (l) {
                    var el = ns.shown(ns.cellOf(r, l));
                    if (el) el.classList.toggle('fx-thinking', on);
                });
            });
        }

        /** @returns {Promise<void>} */
        function next() {
            const batch = queue.shift();
            if (!batch || failure || stopped) return Promise.resolve();
            thinking(batch, true);
            return global.fetch(t.getAttribute('data-endpoint') || '', {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-Token': token ? /** @type {HTMLInputElement} */ (token).value : '',
                },
                body: JSON.stringify({ source: batch.source, items: batch.items }),
            })
                .then(function (res) {
                    return res.json().catch(function () { return {}; }).then(function (json) {
                        if (!res.ok) throw new Error(json && json.error ? json.error : text.failed);
                        return json;
                    });
                })
                .then(function (json) {
                    var results = json.results || {};
                    Object.keys(results).forEach(function (key) {
                        Object.keys(results[key]).forEach(function (locale) {
                            if (ns.put(t, key, locale, String(results[key][locale]), text)) filled++;
                        });
                    });
                    rejected += json.rejected || 0;
                    batch.items.forEach(function (item) {
                        done += item.targets.length;
                        item.targets.forEach(function (l) { if (per[l]) per[l].done++; });
                    });
                    progress();
                })
                .catch(function (err) {
                    if (!stopped && !failure) failure = err && err.message ? err.message : text.failed;
                })
                .then(function () { thinking(batch, false); })
                .then(next);
        }

        progress();
        var workers = [];
        for (var i = 0; i < Math.min(ns.PARALLEL, queue.length); i++) workers.push(next());

        Promise.all(workers).then(function () {
            settle();
            ns.running = null;
            t.removeAttribute('data-busy');
            if (bar) bar.removeAttribute('data-busy');
            if (cancel) cancel.hidden = true;
            if (status) status.textContent = '';
            if (stopped) ns.toast(String(text.stopped).replace(':done', String(filled)).replace(':total', String(work.cells)), 'info');
            else if (failure) ns.toast(failure, 'error');
            if (filled && !stopped) ns.toast(String(text.done).replace(':count', String(filled)), 'success');
            if (rejected) ns.toast(String(text.rejected).replace(':count', String(rejected)), 'warning');
        });
    }

    ns.start = start;
    ns.run = run;
    ns.parts.run = true;
    if (ns.boot) ns.boot();
})(window);
