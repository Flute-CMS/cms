// @ts-check
/**
 * The picker's preview card as `FluteStudio.palettePreview`: it floats beside the left panel over the canvas
 * edge and shows the highlighted block from the palette page (`?studio=palette`, one frame, loaded on intent).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.palettePreview) return;

    var doc = global.document;
    var boot = /** @type {StudioBootData} */ (S.boot || {});
    // The palette page lays blocks out at desktop width; the card shows it scaled down.
    var DESKTOP = 1280;
    // No `palette-ready` by then (the page failed or is slow): rows go on without a picture.
    var READY_MS = 6000;
    var DELAY = 120;
    var LINGER = 220;
    // A short block gets a short card, never a sliver; a tall one stops at the card's own proportion.
    var VIEW_MIN = 120;
    var VIEW_RATIO = 10 / 16;

    var card = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-palette-card]'));
    var frame = /** @type {HTMLIFrameElement | null} */ (null);
    var channel = /** @type {StudioChannel | null} */ (null);
    /** @type {Record<string, boolean> | null} */
    var cards = null;
    var current = /** @type {any} */ (null);
    var timer = 0;
    var low = false;
    /** @type {{ pick: (key: {type: string, preset: string}, edit: boolean) => void, add: (edit: boolean) => void, ready: () => void, key: (name: string) => void, text: (text: string) => void } | null} */
    var on = null;

    /** @param {string} cls */
    function part(cls) {
        return /** @type {HTMLElement} */ (/** @type {HTMLElement} */ (card).querySelector(cls));
    }

    /** @param {{type: string, preset: string}} row */
    function has(row) {
        return !!cards && !!cards[row.type + '|' + row.preset];
    }

    /** Loads the palette page once; nothing happens without the card markup. @param {typeof on} handlers */
    function warm(handlers) {
        on = handlers;
        if (!card || frame) return;
        var box = part('[data-studio-palette-view]');

        frame = /** @type {HTMLIFrameElement} */ (doc.createElement('iframe'));
        frame.className = 'studio-palette-card__frame';
        frame.title = S.t('palette.preview');
        frame.tabIndex = -1;
        frame.src = (boot.urls && boot.urls.palette) || '';
        box.appendChild(frame);
        // A transform, not `zoom`: browsers disagree on whether `zoom` on an iframe resizes its viewport.
        new ResizeObserver(function () {
            var width = box.clientWidth;
            var scale = Math.min(1, width / DESKTOP);

            if (!frame || width <= 0) return;
            frame.style.width = width / scale + 'px';
            frame.style.height = box.clientHeight / scale + 'px';
            frame.style.transform = 'scale(' + scale + ')';
        }).observe(box);
        channel = S.bridge.connect(frame);
        var fallback = global.setTimeout(function () { if (!cards) ready([]); }, READY_MS);

        channel.on('palette-ready', function (data) {
            global.clearTimeout(fallback);
            ready(Array.isArray(data.keys) ? data.keys : []);
        });
        channel.on('palette-size', function (data) {
            var asked = Number(data.h) || 0;
            var height = asked > 0 ? Math.round(Math.max(VIEW_MIN, Math.min(asked, box.clientWidth * VIEW_RATIO))) : 0;

            if (Math.abs(height - (parseFloat(box.style.height) || 0)) < 2) return;
            box.style.height = height ? height + 'px' : '';
        });
        channel.on('palette-pick', function (data) { if (on) on.pick({ type: String(data.type || ''), preset: String(data.preset || '') }, !!data.shift); });
        channel.on('palette-key', function (data) {
            if (!on) return;
            if (data.text) on.text(String(data.text));
            else on.key(String(data.key || ''));
        });
        part('[data-studio-palette-add]').addEventListener('click', function (event) { if (on) on.add(event.shiftKey); });
        card.addEventListener('pointerenter', function () { global.clearTimeout(timer); });
        card.addEventListener('pointerleave', function () { hide(LINGER); });
    }

    /** @param {any[]} keys */
    function ready(keys) {
        cards = {};
        keys.forEach(function (/** @type {any} */ key) { /** @type {Record<string, boolean>} */ (cards)[String(key.type) + '|' + String(key.preset || '')] = true; });
        if (card) card.toggleAttribute('data-ready', true);
        if (current) paint(current);
        if (on) on.ready();
    }

    /** Beside the panel, on the half of it away from the insertion line; none when the canvas is too narrow to hold it. */
    function place() {
        var panel = doc.querySelector('[data-studio-panel]');
        var stage = doc.querySelector('[data-studio-stage]');

        if (!card || !panel || !stage) return false;
        var style = global.getComputedStyle(card);
        var gap = parseFloat(style.getPropertyValue('--studio-gap')) || 8;
        var left = panel.getBoundingClientRect().right + 2 * gap;
        var room = stage.getBoundingClientRect().right - left - 2 * gap;
        var width = Math.min(parseFloat(style.getPropertyValue('--studio-palette-card-w')) || 560, room);

        if (width < 320) return false;
        card.style.width = width + 'px';
        card.style.left = left + 'px';
        var edge = panel.getBoundingClientRect();

        card.style.top = low ? edge.top + 'px' : 'auto';
        card.style.bottom = low ? 'auto' : global.innerHeight - edge.bottom + 'px';

        return true;
    }

    /** @param {any} row */
    function paint(row) {
        if (!card) return;
        var none = !!cards && !has(row);
        var glyph = part('.studio-palette-card__glyph');

        part('.studio-palette-card__label').textContent = row.label;
        part('.studio-palette-card__hint').textContent = row.hint;
        card.toggleAttribute('data-none', none);
        glyph.replaceChildren(S.icon('type:' + row.type));
        if (channel && cards && !none) channel.send('palette-show', { key: { type: row.type, preset: row.preset } });
    }

    /**
     * The card for this row: after a short pause when it was away, at once when it is up.
     * @param {any} row @param {boolean} [off] the place is full: no «Add»
     */
    function show(row, off) {
        if (!card || !row) return hide(0);
        global.clearTimeout(timer);
        current = row;
        part('[data-studio-palette-add]').toggleAttribute('disabled', !!off);
        if (card.hasAttribute('data-open')) return paint(row);
        timer = global.setTimeout(function () {
            if (!place()) return;
            paint(row);
            /** @type {HTMLElement} */ (card).setAttribute('data-open', '');
        }, S.motion.reduced() ? 0 : DELAY);
    }

    /** @param {number} [after] ms to wait (the pointer may be on its way to the card) */
    function hide(after) {
        global.clearTimeout(timer);
        timer = global.setTimeout(function () {
            if (card) card.removeAttribute('data-open');
        }, after || 0);
    }

    function isShown() {
        return !!card && card.hasAttribute('data-open');
    }

    S.palettePreview = {
        warm: warm,
        show: show,
        hide: hide,
        isShown: isShown,
        /** The insertion line sits in the lower half of the canvas: the card goes up. @param {boolean} below */
        line: function (below) {
            if (low === below) return;
            low = below;
            if (isShown()) place();
        },
        loaded: function () { return !!cards; },
        has: has,
        contains: function (/** @type {Node | null} */ node) { return !!card && !!node && (card.contains(node) || node === frame); },
    };
})(window);
