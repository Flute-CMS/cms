// @ts-check
/**
 * Translations screen: Flute AI fills cells for review; batches land as they return, and nothing saves until the admin saves.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var ns = (global.__fluteTranslations = global.__fluteTranslations || /** @type {FluteTranslationsNs} */ ({ parts: {} }));
    var LANG_KEY = 'flute.i18n.column';

    // The view re-runs this script on every swap of the screen.
    if (global.__fluteTranslationsReady) return;
    global.__fluteTranslationsReady = true;

    var openedHere = false;

    /** @param {string} locale */
    function showLang(locale) {
        var t = ns.table();
        var bar = ns.toolbar();
        if (!t) return;
        var source = t.getAttribute('data-source') || '';
        var locales = (t.getAttribute('data-columns') || '').split(',').filter(function (l) { return l !== source; });
        if (locales.indexOf(locale) === -1 || !bar || !bar.querySelector('[data-i18n-langs]')) locale = locales[0] || '';
        t.querySelectorAll('[data-locale]').forEach(function (cell) {
            var code = cell.getAttribute('data-locale');
            cell.classList.toggle('is-phone-off', code !== locale && code !== source);
        });
        if (bar) bar.querySelectorAll('[data-i18n-lang]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', btn.getAttribute('data-i18n-lang') === locale ? 'true' : 'false');
        });
    }

    /** @param {string} query */
    function filter(query) {
        var t = ns.table();
        if (!t) return;
        var q = query.trim().toLowerCase();
        t.querySelectorAll('tbody').forEach(function (body) {
            var any = false;
            body.querySelectorAll('[data-i18n-row]').forEach(function (row) {
                var hay = (row.getAttribute('data-i18n-row') + ' ' + row.textContent + ' ' + Array.prototype.map.call(
                    row.querySelectorAll('textarea, input[name]'), function (f) { return f.value; }).join(' ')).toLowerCase();
                var hit = q === '' || hay.indexOf(q) !== -1;
                /** @type {HTMLElement} */ (row).hidden = !hit;
                any = any || hit;
            });
            /** @type {HTMLElement} */ (body).hidden = !any;
        });
    }

    function init() {
        var t = ns.table();
        if (!t || t.hasAttribute('data-i18n-ready')) return;
        t.setAttribute('data-i18n-ready', '');
        t.querySelectorAll('textarea').forEach(function (el) { ns.grow(/** @type {HTMLElement} */ (el)); });
        var stored = '';
        try { stored = global.localStorage.getItem(LANG_KEY) || ''; } catch (e) { /* storage blocked */ }
        showLang(stored);
        // A search reloads the list: typing goes on where it stopped.
        var search = /** @type {HTMLInputElement|null} */ (doc.querySelector('[data-i18n-search]'));
        if (search && search.value !== '' && doc.activeElement === doc.body) {
            search.focus();
            search.setSelectionRange(search.value.length, search.value.length);
        }
    }

    /** A cell the admin retypes is theirs: no "wrong language", no "AI" mark. @param {HTMLInputElement|HTMLTextAreaElement} el */
    function edited(el) {
        var cell = el.closest('[data-i18n-row] [data-locale]');
        if (!cell) return;
        ns.grow(el);
        cell.removeAttribute('data-wrong');
        cell.toggleAttribute('data-empty', el.value.trim() === '');
        var preview = cell.querySelector('[data-preview]');
        if (preview) preview.textContent = el.value.trim() || '—';
        var text = ns.texts();
        ns.mark(cell, el.value !== el.defaultValue ? 'changed' : '', el.value !== el.defaultValue ? text.changed : '');
    }

    /**
     * Moves texts written in another site language out of the default cell, leaving the default empty to translate.
     *
     * @param {HTMLElement} t @param {string} locale
     */
    function moveAll(t, locale) {
        var text = ns.texts();
        var def = t.getAttribute('data-default') || '';
        var moved = 0;
        t.querySelectorAll('[data-i18n-row]').forEach(function (row) {
            var from = ns.cellOf(row, def);
            var to = ns.cellOf(row, locale);
            if (!from || !to || !from.hasAttribute('data-wrong') || (from.getAttribute('data-guess') || locale) !== locale || ns.valueOf(to) !== '') return;
            if (!ns.fill(to, ns.valueOf(from), '', '')) return;
            ns.fill(from, '', '', '');
            from.setAttribute('data-empty', '');
            var preview = from.querySelector('[data-preview]');
            if (preview) preview.textContent = '—';
            moved++;
        });
        var bar = t.querySelector('[data-i18n-stray]');
        if (bar && moved) /** @type {HTMLElement} */ (bar).hidden = true;
        ns.toast(moved ? String(text.movedAll).replace(':count', String(moved)) : text.none, moved ? 'success' : 'info');
    }

    /** @param {Element} row */
    function openAll(row) {
        var t = ns.table();
        var dialog = t && /** @type {HTMLDialogElement|null} */ (t.querySelector('[data-i18n-dialog]'));
        if (!t || !dialog) return;
        /** @type {Record<string, { name: string, flag?: string }>} */
        var langs = {};
        try { langs = JSON.parse(t.getAttribute('data-langs') || '{}'); } catch (e) { /* codes only */ }
        var body = /** @type {HTMLElement} */ (dialog.querySelector('[data-i18n-dialog-body]'));
        var title = dialog.querySelector('[data-i18n-dialog-title]');
        if (title) title.textContent = (row.querySelector('th[scope="row"] .flute-i18n__label') || row).textContent.replace(/\s+/g, ' ').trim();
        body.textContent = '';
        (t.getAttribute('data-locales') || '').split(',').forEach(function (l) {
            const real = /** @type {HTMLTextAreaElement|null} */ (ns.field(ns.cellOf(row, l)));
            if (!real) return;
            var label = doc.createElement('label');
            label.className = 'flute-i18n__dialog-row';
            var name = doc.createElement('span');
            name.className = 'flute-i18n__dialog-lang';
            if (langs[l] && langs[l].flag) {
                var img = doc.createElement('img');
                img.className = 'flute-flag';
                img.src = langs[l].flag;
                img.alt = '';
                img.width = 16;
                img.height = 16;
                name.appendChild(img);
            }
            name.appendChild(doc.createTextNode(langs[l] ? langs[l].name : l));
            var proxy = doc.createElement('textarea');
            proxy.className = 'flute-i18n__text';
            proxy.rows = 1;
            proxy.placeholder = '—';
            proxy.value = real.value;
            proxy.addEventListener('input', function () {
                real.value = proxy.value;
                real.dispatchEvent(new Event('input', { bubbles: true }));
                edited(real);
                ns.grow(proxy);
            });
            label.appendChild(name);
            label.appendChild(proxy);
            body.appendChild(label);
        });
        dialog.showModal();
        body.querySelectorAll('textarea').forEach(function (el) { ns.grow(/** @type {HTMLElement} */ (el)); });
    }

    // The chunks may arrive in any order when the shell swaps the screen in.
    ns.boot = function () {
        if (ns.booted || !ns.parts.cells || !ns.parts.run) return;
        ns.booted = true;

        doc.addEventListener('click', function (e) {
            var target = /** @type {Element} */ (e.target);
            if (!target.closest) return;
            if (target.closest('[data-i18n-cancel]')) {
                if (ns.running) ns.running.abort();
                return;
            }
            var lang = target.closest('[data-i18n-lang]');
            if (lang) {
                var locale = lang.getAttribute('data-i18n-lang') || '';
                try { global.localStorage.setItem(LANG_KEY, locale); } catch (err) { /* storage blocked */ }
                showLang(locale);
                return;
            }
            var t = ns.table();
            var move = target.closest('[data-i18n-move]');
            if (move && t) {
                moveAll(t, move.getAttribute('data-i18n-move') || '');
                return;
            }
            var one = target.closest('[data-i18n-one]');
            if (one && t) {
                var cell = /** @type {Element} */ (one.closest('td[data-locale]'));
                var row = /** @type {Element} */ (one.closest('[data-i18n-row]'));
                ns.start(t, ns.valueOf(cell) === '' ? 'missing' : 'redo', cell.getAttribute('data-locale') || '', '', row.getAttribute('data-i18n-row') || '', /** @type {HTMLElement} */ (one));
                return;
            }
            var all = target.closest('[data-i18n-all]');
            if (all) {
                openAll(/** @type {Element} */ (all.closest('[data-i18n-row]')));
                return;
            }
            if (target.closest('[data-i18n-dialog-close]')) {
                var dlg = /** @type {HTMLDialogElement|null} */ (target.closest('dialog'));
                if (dlg) dlg.close();
                return;
            }
            var btn = /** @type {HTMLButtonElement|null} */ (target.closest('[data-i18n-run]'));
            if (btn && t && !btn.disabled) {
                ns.start(t, btn.getAttribute('data-i18n-run') || 'missing', btn.getAttribute('data-i18n-column') || '', btn.getAttribute('data-i18n-source') || '');
                return;
            }
            if (target.closest('[data-i18n-table] [data-flute-surface-open]')) openedHere = true;
        });

        /** @type {ReturnType<typeof setTimeout>|null} */
        var searchTimer = null;
        doc.addEventListener('input', function (e) {
            var el = /** @type {HTMLInputElement} */ (e.target);
            if (!el.closest) return;
            if (el.matches('[data-i18n-search]')) {
                filter(el.value);
                // The page holds only a part of the list, so once typing pauses the server searches all of it.
                if (searchTimer) clearTimeout(searchTimer);
                searchTimer = setTimeout(function () {
                    searchTimer = null;
                    if (el.form) el.form.requestSubmit();
                }, 500);
                return;
            }
            if (e.isTrusted) edited(el);
        });

        // An item saved in its own form (opened from a row): show the new text.
        doc.body.addEventListener('flute:surface.close', function () {
            if (!openedHere) return;
            openedHere = false;
            var form = ns.table() && /** @type {HTMLElement} */ (ns.table()).closest('form');
            if (form && !form.hasAttribute('data-dirty')) global.location.reload();
        });

        init();
        doc.addEventListener('DOMContentLoaded', init);
        doc.body.addEventListener('htmx:afterSettle', init);
    };
    ns.boot();
})(window);
