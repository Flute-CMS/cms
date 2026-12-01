// @ts-check
/**
 * Translation mode on the canvas (`?studio_lang=<locale>`): the shell sends `translations {rows}`, one per text of
 * the page and its zones with what the canvas shows for it, its state and its tip (in the editor's language, which
 * the canvas does not speak here). The smallest element of the block whose
 * whole text is that text gets marked (`data-studio-tr`: ai, stale, missing; ok stays unmarked but editable). A
 * double-click edits it in place (C.inline.edit) and sends `translation {unit, key, text}`; a text with markup
 * inside asks the shell for its dialog instead (`translation {unit, key, rich: true}`).
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var locale = new URLSearchParams(global.location.search).get('studio_lang');

    if (!C || C.translate || !locale) return;

    var MARK = 'data-studio-tr';
    /** @type {{ unit: string, key: string, node: string, state: string, html: boolean, text: string, tip: string }[]} */
    var rows = [];
    /** @type {WeakMap<Element, number>} */
    var spots = new WeakMap();

    document.documentElement.setAttribute('data-studio-translating', locale);

    /** The smallest element inside the block whose whole text is exactly this text (whitespace aside). @param {Element} root @param {string} wanted @returns {Element | null} */
    function find(root, wanted) {
        var key = wanted.replace(/\s+/g, '');
        /** @type {Element | null} */
        var best = null;

        if (!key) return null;
        root.querySelectorAll('*').forEach(function (el) {
            if (el.closest('[data-studio-ui]') || /^(SCRIPT|STYLE|TEMPLATE|svg)$/i.test(el.tagName)) return;
            if ((el.textContent || '').replace(/\s+/g, '') !== key) return;
            if (!best || best.contains(el)) best = el;
        });

        return /** @type {Element | null} */ (best);
    }

    function mark() {
        document.querySelectorAll('[' + MARK + ']').forEach(function (el) {
            el.removeAttribute(MARK);
            el.removeAttribute('title');
        });
        spots = new WeakMap();
        rows.forEach(function (row, i) {
            var root = document.querySelector('[data-fs-id="' + global.CSS.escape(row.node) + '"]');
            var el = /** @type {Element | null} */ (root ? find(root, row.text) : null);

            if (!el || spots.has(el)) return;
            spots.set(el, i);
            el.setAttribute(MARK, row.state);
            if (row.state !== 'ok') el.setAttribute('title', row.tip);
        });
    }

    /** @param {MouseEvent} event */
    function edit(event) {
        var target = event.target instanceof Element ? event.target.closest('[' + MARK + ']') : null;
        var i = target ? spots.get(target) : undefined;

        if (!(target instanceof HTMLElement) || i === undefined || C.inline.editing()) return;
        var row = rows[i];

        // The page's own listeners and the block editing never see this double-click.
        event.preventDefault();
        event.stopImmediatePropagation();
        if (row.html && target.children.length) return void C.bridge.send('translation', { unit: row.unit, key: row.key, rich: true });
        C.inline.edit(target, function (value) {
            if (value === null) return;
            // Plain words typed into a text with markup stay words, not tags.
            var text = row.html ? value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') : value;

            C.bridge.send('translation', { unit: row.unit, key: row.key, text: text });
        });
    }

    global.addEventListener('dblclick', edit, true);
    document.addEventListener('studio:zone-painted', mark);
    C.bridge.on('translations', function (data) {
        rows = Array.isArray(data.rows) ? data.rows.filter(function (/** @type {any} */ row) { return row && typeof row.node === 'string' && typeof row.text === 'string'; }) : [];
        mark();
    });

    C.translate = { locale: locale };
})(window);
