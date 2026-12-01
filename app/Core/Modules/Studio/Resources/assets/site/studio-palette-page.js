// @ts-check
/**
 * Inside the picker's preview card: shows the card the shell names (`palette-show`) and reports click and keys back.
 * Each block is laid out at desktop width and cropped to what it paints. Nothing in a thumbnail navigates or submits.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.parent === global) return;

    var PROTOCOL = 'studio';
    var KEYS = ['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Enter', 'Escape'];
    // A block is cropped to what it paints, plus this margin (layout px), and scaled within these bounds.
    var PAD = 16;
    var MIN = 0.25;
    var MAX = 2;
    var SKIP = /^(SCRIPT|STYLE|TEMPLATE|LINK|META|NOSCRIPT)$/;
    var SOLID = /^(IMG|SVG|VIDEO|CANVAS|PICTURE|INPUT|SELECT|TEXTAREA|IFRAME)$/i;
    var CLEAR = /(\/\s*0|,\s*0)\)$|^transparent$/;
    var dark = global.matchMedia('(prefers-color-scheme: dark)');
    var site = doc.querySelector('template[data-spp-site]');
    var queued = false;

    /** @returns {HTMLElement[]} */
    function cards() {
        return Array.prototype.slice.call(doc.querySelectorAll('[data-spp-type]'));
    }

    /** @param {string} type @param {object} [data] */
    function send(type, data) {
        global.parent.postMessage({ flute: PROTOCOL, v: 2, type: type, data: data || {} }, global.location.origin);
    }

    /** @param {Element} card */
    function keyOf(card) {
        return { type: card.getAttribute('data-spp-type') || '', preset: card.getAttribute('data-spp-preset') || '' };
    }

    /** @param {Element} card @param {{type: string, preset?: string} | null | undefined} key */
    function same(card, key) {
        return !!key && card.getAttribute('data-spp-type') === key.type && ( card.getAttribute('data-spp-preset') || '' ) === ( key.preset || '' );
    }

    /** @param {Element} el */
    function visible(el) {
        return typeof el.checkVisibility === 'function'
            ? el.checkVisibility({ opacityProperty: true, visibilityProperty: true })
            : el.getClientRects().length > 0;
    }

    /** @param {Element} el */
    function paints(el) {
        if (SOLID.test(el.tagName)) return true;

        var style = global.getComputedStyle(el);
        var border = parseFloat(style.borderTopWidth) + parseFloat(style.borderRightWidth) + parseFloat(style.borderBottomWidth) + parseFloat(style.borderLeftWidth);

        return style.backgroundImage !== 'none' || !CLEAR.test(style.backgroundColor) || border > 0 || style.boxShadow !== 'none';
    }

    /**
     * A frame block goes back into the theme containers it sits in at `spot` on this site (that chain
     * only, no neighbours), so `.navbar__actions li` and the header's colours and sizes apply as there.
     * @param {HTMLElement} scale @param {Element | null} spot null = the bare block
     */
    function place(scale, spot) {
        var block = scale.querySelector('[data-fs-block]');
        var wrap = /** @type {Element | null} */ (block);

        if (!block) return;
        for (var at = spot ? spot.parentElement : null; at && wrap; at = at.parentElement) {
            var copy = /** @type {Element} */ (at.cloneNode(false));

            copy.removeAttribute('id');
            copy.appendChild(wrap);
            wrap = copy;
        }
        scale.textContent = '';
        if (wrap) scale.appendChild(wrap);
    }

    /** A hidden copy, like an unused sidebar, is tried and skipped. @param {HTMLElement} card */
    function spots(card) {
        var type = CSS.escape(card.getAttribute('data-spp-type') || '');

        return site instanceof HTMLTemplateElement ? Array.prototype.slice.call(site.content.querySelectorAll('[data-fs-block="' + type + '"]')) : [];
    }

    /**
     * The union of what `root` paints (elements and text runs), in the scale box's own px.
     * @param {HTMLElement} scale @param {Element} root
     * @returns {{x: number, y: number, w: number, h: number} | null}
     */
    function painted(scale, root) {
        var origin = scale.getBoundingClientRect();
        var zoom = scale.offsetWidth ? origin.width / scale.offsetWidth : 1;
        var box = { l: Infinity, t: Infinity, r: -Infinity, b: -Infinity };
        var range = doc.createRange();
        // A track scrolled sideways (slider, strip gallery) paints only inside the block: its hidden slides do not count.
        var edge = root.getBoundingClientRect();
        var clip = edge.width > 0 ? edge : null;

        function add(/** @type {DOMRect} */ rect) {
            var l = clip ? Math.max(rect.left, clip.left) : rect.left;
            var r = clip ? Math.min(rect.right, clip.right) : rect.right;

            if (r - l < 2 || rect.height < 2) return;
            box.l = Math.min(box.l, l);
            box.t = Math.min(box.t, rect.top);
            box.r = Math.max(box.r, r);
            box.b = Math.max(box.b, rect.bottom);
        }

        [root].concat(Array.prototype.slice.call(root.querySelectorAll('*'))).forEach(function (/** @type {Element} */ el) {
            if (SKIP.test(el.tagName) || el.closest('svg') !== el && el.closest('svg') || !visible(el)) return;
            if (paints(el)) add(el.getBoundingClientRect());
            Array.prototype.forEach.call(el.childNodes, function (/** @type {Node} */ node) {
                if (node.nodeType !== 3 || !( node.textContent || '' ).trim()) return;
                range.selectNodeContents(node);
                add(range.getBoundingClientRect());
            });
        });

        if (box.r <= box.l) return null;

        return { x: ( box.l - origin.left ) / zoom, y: ( box.t - origin.top ) / zoom, w: ( box.r - box.l ) / zoom, h: ( box.b - box.t ) / zoom };
    }

    /** @param {HTMLElement} card */
    function frame(card) {
        var thumb = card.querySelector('.spp__thumb');
        var scale = card.querySelector('.spp__scale');

        if (!( thumb instanceof HTMLElement ) || !( scale instanceof HTMLElement )) return;

        var shell = card.getAttribute('data-spp-category') === 'shell';
        var tries = shell && !card.hasAttribute('data-spp-context') ? spots(card).concat([null]) : [];
        var box = null;

        card.removeAttribute('data-spp-empty');
        // A translate keeps the box the containing block of a fixed header while it is measured.
        scale.style.transform = 'translate(0px, 0px)';

        // Lazily, the first time the card shows: the first place on the site where the block paints.
        for (var i = 0; i < tries.length && !box; i++) {
            place(scale, tries[i]);
            card.setAttribute('data-spp-context', tries[i] ? 'site' : 'none');
            box = painted(scale, scale.querySelector('[data-fs-block]') || scale);
        }
        if (!tries.length) box = painted(scale, shell && scale.querySelector('[data-fs-block]') || scale);
        // Images may still be on their way: an empty result is tried again on the next fit, never kept.
        if (!box) card.removeAttribute('data-spp-context');

        var width = thumb.clientWidth;
        var height = thumb.clientHeight;

        card.toggleAttribute('data-spp-empty', !box);
        card.setAttribute('data-spp-box', box ? Math.round(box.w) + 'x' + Math.round(box.h) : '0x0');
        if (!box) return send('palette-size', { h: 0 });

        var outer = { w: box.w + 2 * PAD, h: box.h + 2 * PAD };

        // The height the block asks for at this width, whatever the card is now: the shell sizes the card to it.
        send('palette-size', { h: Math.ceil(Math.max(MIN, Math.min(shell ? MAX : 1, width / outer.w)) * outer.h) });
        // A page block never grows past its real size: a short heading would read as a poster.
        var ratio = Math.max(MIN, Math.min(shell ? MAX : 1, width / outer.w, height / outer.h));

        // A column (footer links) fills half the card's width at least; a long frame row (a menu) shows its start
        // at a readable size rather than all of it unreadably small. The cut side starts at the content.
        if (box.h > box.w) ratio = Math.max(ratio, Math.min(MAX, width / 2 / outer.w));
        else if (shell && box.w > 6 * box.h) ratio = Math.max(ratio, Math.min(1, height / 4 / box.h));

        var x = ratio * outer.w > width ? ratio * ( PAD - box.x ) : width / 2 - ratio * ( box.x + box.w / 2 );
        var y = ratio * outer.h > height ? ratio * ( PAD - box.y ) : height / 2 - ratio * ( box.y + box.h / 2 );

        scale.style.transform = 'translate(' + x + 'px, ' + y + 'px) scale(' + ratio + ')';
    }

    function fit() {
        var grid = doc.querySelector('.spp');

        queued = false;
        doc.documentElement.setAttribute('data-theme', dark.matches ? 'dark' : 'light');
        // The shell scales the frame down to give the theme a desktop viewport; the grid zooms back to its real size.
        if (grid instanceof HTMLElement) {
            grid.style.zoom = String(1 / shrink());
            // The one card shown fills the frame (in the grid's real px).
            grid.style.setProperty('--spp-h', global.innerHeight * shrink() + 'px');
        }

        cards().forEach(function (card) { if (!card.hidden) frame(card); });
    }

    function later() {
        if (queued) return;
        queued = true;
        global.requestAnimationFrame(fit);
    }

    /** How much smaller the frame shows than it lays out. */
    function shrink() {
        var host = global.frameElement;
        var shown = host ? host.getBoundingClientRect().width : 0;

        return shown > 0 && global.innerWidth > 0 ? Math.min(1, shown / global.innerWidth) : 1;
    }

    /** Only the named card shows; it fades in (a filter, not `opacity`: a refit measures with checkVisibility). @param {{type: string, preset?: string} | null} key */
    function show(key) {
        cards().forEach(function (card) { card.hidden = !same(card, key); });
        fit();
    }

    global.addEventListener('message', function (event) {
        var payload = event.data;
        var data = payload && payload.data ? payload.data : {};

        if (event.origin !== global.location.origin || event.source !== global.parent || !payload || payload.flute !== PROTOCOL || payload.v !== 2) return;
        if (payload.type === 'palette-show') show(data.key || null);
    });

    doc.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        var card = target ? target.closest('[data-spp-type]') : null;

        event.preventDefault();
        event.stopPropagation();
        if (card) send('palette-pick', Object.assign(keyOf(card), { shift: event.shiftKey }));
    }, true);

    // Letters typed while the card has focus go to the search field.
    doc.addEventListener('keydown', function (event) {
        var letter = event.key.length === 1 && !event.metaKey && !event.ctrlKey && !event.altKey;

        if (KEYS.indexOf(event.key) < 0 && !letter) return;
        event.preventDefault();
        send('palette-key', letter ? { text: event.key } : { key: event.key });
    });

    doc.addEventListener('submit', function (event) { event.preventDefault(); }, true);

    global.addEventListener('resize', later);
    dark.addEventListener('change', later);
    // Fonts and images arrive late and change what a block paints (`load` does not bubble: capture).
    doc.addEventListener('load', later, true);
    if (doc.fonts) doc.fonts.ready.then(later);
    fit();
    // The shell lists blocks without a card (failed render) by name.
    send('palette-ready', { keys: cards().map(keyOf) });
})(window);
