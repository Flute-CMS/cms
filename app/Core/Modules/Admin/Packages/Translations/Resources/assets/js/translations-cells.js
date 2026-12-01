// @ts-check
/**
 * Translations screen, cells: reading, planning the AI batches and filling what comes back.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var ns = (global.__fluteTranslations = global.__fluteTranslations || /** @type {FluteTranslationsNs} */ ({ parts: {} }));
    if (ns.parts.cells) return;
    var PARALLEL = 4;
    // Replies are output-bound (~0.1 s per short label): spread a job over the
    // lanes, 8…40 texts per request; a long rich text goes almost alone.
    var MIN_ITEMS = 8;
    var MAX_ITEMS = 40;
    var MAX_CHARS = 6000;

    function table() {
        return /** @type {HTMLElement|null} */ (doc.querySelector('[data-i18n-table]'));
    }

    function toolbar() {
        return /** @type {HTMLElement|null} */ (doc.querySelector('[data-i18n-toolbar]'));
    }

    /** @returns {Record<string, string>} */
    function texts() {
        var t = table();
        try {
            return JSON.parse((t && t.getAttribute('data-text')) || '{}');
        } catch (e) {
            return {};
        }
    }

    /** @param {string} message @param {string} type */
    function toast(message, type) {
        doc.body.dispatchEvent(new global.CustomEvent('flute:ui.toast', { detail: { message: message, type: type } }));
    }

    /** @param {string} message @returns {Promise<boolean>} */
    function confirmed(message) {
        var tables = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
        if (tables && typeof tables.confirm === 'function') return tables.confirm(message);
        return Promise.resolve(global.confirm(message));
    }

    /** @param {Element|null} cell @returns {HTMLInputElement|null} */
    function field(cell) {
        return cell ? /** @type {HTMLInputElement|null} */ (cell.querySelector('textarea[name], input[name]')) : null;
    }

    /** @param {Element} row @param {string} locale @returns {HTMLElement|null} */
    function cellOf(row, locale) {
        return /** @type {HTMLElement|null} */ (row.querySelector('[data-locale="' + locale + '"]'));
    }

    /** @param {Element|null} cell */
    function valueOf(cell) {
        var f = field(cell);
        return f ? f.value.trim() : '';
    }

    /** @param {Element|null} cell */
    function usable(cell) {
        return !!cell && valueOf(cell) !== '' && !cell.hasAttribute('data-wrong');
    }

    /**
     * Text of `locale` for a row: its own cell, or a cell in that language that gets moved over.
     *
     * @param {Element} row @param {string} locale
     * @returns {{text: string, move: HTMLElement|null}|null}
     */
    function sourceOf(row, locale) {
        var cell = cellOf(row, locale);
        if (usable(cell)) return { text: valueOf(cell), move: null };
        var stray = row.querySelector('[data-wrong][data-guess="' + locale + '"]');
        if (!stray || valueOf(stray) === '') return null;
        return { text: valueOf(stray), move: cell && field(cell) && valueOf(cell) === '' ? cell : null };
    }

    /** @param {Element} cell */
    function needs(cell) {
        return valueOf(cell) === '' || cell.hasAttribute('data-wrong');
    }

    /** @param {Element} cell @param {string} kind @param {string} text */
    function mark(cell, kind, text) {
        var state = cell.querySelector('[data-i18n-state]');
        if (!state) return;
        if (kind) {
            state.setAttribute('data-kind', kind);
            state.setAttribute('data-tooltip', text);
        } else {
            state.removeAttribute('data-kind');
            state.removeAttribute('data-tooltip');
        }
    }

    /**
     * Cells to translate, grouped into requests of one source and one target set.
     *
     * @param {HTMLElement} t @param {string} mode @param {string} column @param {string} source @param {string} [only] one row key
     * @returns {FluteI18nWork}
     */
    function plan(t, mode, column, source, only) {
        var locales = (t.getAttribute('data-locales') || '').split(',').filter(Boolean);
        /** @type {Object<string, {source: string, items: Array<{key: string, text: string, format: string, targets: string[]}>}>} */
        var groups = {};
        var cells = 0;
        var overwrite = 0;
        /** @type {Array<{cell: HTMLElement, text: string}>} */
        var moves = [];

        t.querySelectorAll('[data-i18n-row]').forEach(function (row) {
            if (/** @type {HTMLElement} */ (row).hidden && !only) return;
            if (only && row.getAttribute('data-i18n-row') !== only) return;
            var from = '';
            var src = null;
            (mode === 'missing' || !source ? locales : [source]).some(function (l) {
                src = sourceOf(row, l);
                from = l;
                return !!src;
            });
            if (!src) return;
            var found = /** @type {{text: string, move: HTMLElement|null}} */ (src);
            if (found.move) moves.push({ cell: found.move, text: found.text });
            var targets = (mode === 'missing' && !column ? locales : [column]).filter(function (l) {
                var cell = cellOf(row, l);
                return l !== from && !!field(cell) && (mode === 'redo' || needs(/** @type {Element} */ (cell)));
            });
            if (!targets.length) return;
            targets.forEach(function (l) { if (valueOf(cellOf(row, l)) !== '') overwrite++; });
            cells += targets.length;
            var sig = from + '|' + targets.join(',');
            groups[sig] = groups[sig] || { source: from, items: [] };
            groups[sig].items.push({
                key: row.getAttribute('data-i18n-row') || '',
                text: found.text,
                format: row.getAttribute('data-format') || 'text',
                targets: targets,
            });
        });

        /** @type {Array<{source: string, items: Array<{key: string, text: string, format: string, targets: string[]}>}>} */
        var batches = [];
        Object.keys(groups).forEach(function (sig) {
            var group = groups[sig];
            var per = Math.max(MIN_ITEMS, Math.min(MAX_ITEMS, Math.ceil(group.items.length / PARALLEL)));
            /** @type {typeof group.items} */
            var batch = [];
            var chars = 0;
            group.items.forEach(function (item) {
                var size = item.text.length * item.targets.length;
                if (batch.length && (batch.length >= per || chars + size > MAX_CHARS)) {
                    batches.push({ source: group.source, items: batch });
                    batch = [];
                    chars = 0;
                }
                batch.push(item);
                chars += size;
            });
            if (batch.length) batches.push({ source: group.source, items: batch });
        });

        return { batches: batches, cells: cells, overwrite: overwrite, moves: moves };
    }

    /** @param {HTMLElement} t @param {string} key @param {string} locale @param {string} value @param {Record<string, string>} text */
    function put(t, key, locale, value, text) {
        var row = t.querySelector('[data-i18n-row="' + (global.CSS && CSS.escape ? CSS.escape(key) : key) + '"]');
        return fill(row && cellOf(row, locale), value, 'ai', text.ai);
    }

    /** @param {HTMLElement|null} cell @param {string} value @param {string} kind @param {string} label */
    function fill(cell, value, kind, label) {
        var f = field(cell);
        if (!cell || !f) return false;
        f.value = value;
        f.disabled = false;
        var preview = cell.querySelector('[data-preview]');
        if (preview) preview.textContent = value.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 400) || '—';
        cell.removeAttribute('data-wrong');
        cell.removeAttribute('data-empty');
        mark(cell, kind, label);
        f.dispatchEvent(new Event('input', { bubbles: true }));
        grow(f);
        if (kind === 'ai') reveal(cell);
        return true;
    }

    /** What a cell shows: its field, or the preview standing in for a hidden one. @param {Element|null} cell @returns {Element|null} */
    function shown(cell) {
        var f = field(cell);
        return f && !f.hidden && f.type !== 'hidden' ? f : cell && cell.querySelector('[data-preview]');
    }

    /** @param {Element} cell */
    function reveal(cell) {
        var fx = global.FluteEffects;
        var el = shown(cell);
        if (fx && fx.reveal && el) fx.reveal(el);
    }

    /** Auto-grow where `field-sizing: content` is missing (Safari, Firefox). @param {HTMLElement} el */
    function grow(el) {
        if (el.tagName !== 'TEXTAREA' || (global.CSS && CSS.supports && CSS.supports('field-sizing', 'content'))) return;
        el.style.height = 'auto';
        el.style.height = el.scrollHeight + 'px';
    }

    ns.table = table;
    ns.toolbar = toolbar;
    ns.texts = texts;
    ns.toast = toast;
    ns.confirmed = confirmed;
    ns.field = field;
    ns.cellOf = cellOf;
    ns.valueOf = valueOf;
    ns.usable = usable;
    ns.sourceOf = sourceOf;
    ns.needs = needs;
    ns.mark = mark;
    ns.plan = plan;
    ns.put = put;
    ns.fill = fill;
    ns.reveal = reveal;
    ns.shown = shown;
    ns.grow = grow;
    ns.PARALLEL = PARALLEL;
    ns.parts.cells = true;
    if (ns.boot) ns.boot();
})(window);
