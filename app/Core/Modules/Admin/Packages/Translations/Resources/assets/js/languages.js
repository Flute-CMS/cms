// @ts-check
/**
 * Languages screen: the phrases of a language from a file, and Flute AI's draft in several lanes with live progress.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    // The view re-runs this script on every swap of the screen.
    if (global.__fluteLanguagesReady) return;
    global.__fluteLanguagesReady = true;

    var LANES = 4;
    var importUrl = '';
    var running = false;
    var stopped = false;

    /** @returns {HTMLElement|null} */
    function bar() { return doc.querySelector('[data-language-bar]'); }

    /** @returns {Record<string, string>} */
    function texts() {
        var el = bar();
        try { return JSON.parse((el && el.getAttribute('data-text')) || '{}'); } catch (e) { return {}; }
    }

    /** @param {string} message @param {string} type */
    function toast(message, type) {
        doc.body.dispatchEvent(new global.CustomEvent('flute:ui.toast', { detail: { message: message, type: type } }));
    }

    /** @param {string} message @returns {Promise<boolean>} */
    function confirmed(message) {
        var tables = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
        if (tables && typeof tables.confirm === 'function') return tables.confirm(message, null, 'primary');
        return Promise.resolve(global.confirm(message));
    }

    /** @param {string} template @param {Record<string, string|number>} values */
    function fill(template, values) {
        return Object.keys(values).reduce(function (text, key) {
            return text.split(':' + key).join(String(values[key]).replace(/\B(?=(\d{3})+$)/g, '\u00a0'));
        }, String(template || ''));
    }

    /** @param {string} url @param {BodyInit} body @param {Record<string, string>} [headers] @returns {Promise<any>} */
    function post(url, body, headers) {
        var el = bar();
        return global.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: Object.assign({ Accept: 'application/json', 'X-CSRF-Token': (el && el.getAttribute('data-csrf')) || '' }, headers || {}),
            body: body,
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                if (!res.ok) throw new Error(json.error || texts().failed);
                return json;
            });
        });
    }

    function refresh() {
        doc.body.dispatchEvent(new global.CustomEvent('flute:component.reload', { detail: { id: 'languages-table' } }));
    }

    /** @param {string} code @param {number} done */
    function draw(code, done) {
        var cell = doc.querySelector('[data-language-row="' + CSS.escape(code) + '"]');
        if (!cell) return;
        var total = Number(cell.getAttribute('data-total')) || 1;
        var line = cell.querySelector('progress');
        var percent = cell.querySelector('[data-language-percent]');
        var count = cell.querySelector('[data-language-count]');
        if (line) line.value = done;
        if (percent) percent.textContent = Math.floor((done * 100) / total) + '%';
        if (count) count.textContent = fill(texts().count, { done: done, total: total });
    }

    /** @param {string} url */
    function draft(url) {
        var code = url.split('/').pop() || '';
        var cell = doc.querySelector('[data-language-row="' + CSS.escape(code) + '"]');
        if (running || !cell) return;
        var total = Number(cell.getAttribute('data-total')) || 0;
        var done = Number(cell.getAttribute('data-done')) || 0;
        var missing = total - done;
        confirmed(fill(texts().confirm, { count: missing })).then(function (ok) {
            if (ok) run(url, code, done, missing);
        });
    }

    /** @param {string} url @param {string} code @param {number} done @param {number} missing */
    function run(url, code, done, missing) {
        var el = bar();
        var box = /** @type {HTMLElement|null} */ (el && el.querySelector('[data-language-run]'));
        var saved = 0;
        var asked = 0;
        var failure = '';
        running = true;
        stopped = false;
        if (box) box.hidden = false;

        function progress() {
            var status = doc.querySelector('[data-language-status]');
            if (status) status.textContent = fill(texts().working, { done: asked, total: missing });
            draw(code, done + saved);
        }

        /** @param {number} lane @param {string} after @returns {Promise<void>} */
        function next(lane, after) {
            if (stopped || failure) return Promise.resolve();
            return post(url + '/draft', JSON.stringify({ lane: lane, after: after }), { 'Content-Type': 'application/json' })
                .then(function (json) {
                    if (!json.asked) return undefined;
                    saved += json.saved;
                    asked += json.asked;
                    progress();
                    return next(lane, json.after);
                })
                .catch(function (err) { failure = failure || (err && err.message) || texts().failed; });
        }

        progress();
        var lanes = [];
        for (var i = 0; i < LANES; i++) lanes.push(next(i, ''));
        Promise.all(lanes).then(function () {
            running = false;
            if (box) box.hidden = true;
            if (failure) toast(failure, 'error');
            if (stopped) toast(fill(texts().stopped, { count: saved }), 'info');
            else if (!failure) {
                toast(fill(texts().done, { count: saved }), 'success');
                if (asked > saved) toast(fill(texts().left, { count: asked - saved }), 'warning');
            }
            refresh();
        });
    }

    doc.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        if (!target) return;
        var from = target.closest('[data-language-import]');
        if (from) {
            importUrl = from.getAttribute('data-language-import') || '';
            var input = /** @type {HTMLInputElement|null} */ (doc.querySelector('[data-language-file]'));
            if (input) { input.value = ''; input.click(); }
            return;
        }
        var ask = target.closest('[data-language-draft]');
        if (ask) { draft(ask.getAttribute('data-language-draft') || ''); return; }
        if (target.closest('[data-language-stop]')) stopped = true;
    });

    doc.addEventListener('change', function (event) {
        var input = event.target;
        if (!(input instanceof HTMLInputElement) || !input.matches('[data-language-file]') || !input.files || !input.files[0]) return;
        var body = new FormData();
        body.append('file', input.files[0]);
        post(importUrl + '/import', body)
            .then(function (json) { toast(json.message, 'success'); refresh(); })
            .catch(function (err) { toast((err && err.message) || texts().unreadable, 'error'); });
    });

    // The draft goes on in this tab only.
    global.addEventListener('beforeunload', function (event) {
        if (running) event.preventDefault();
    });
})(window);
