// @ts-check
/**
 * Hover and selection outlines, the selection label, and where the block toolbar (studio-canvas-bar.js) sits.
 * All overlay DOM sits in one `.studio-ov[data-studio-ui]` layer that hit-testing and painting ignore.
 * The shell scales the canvas frame down on a narrow stage; `zoom` scales the chrome back up so
 * buttons and labels keep their size on screen (`put` / `size` work in canvas px either way).
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var GAP = 4;

    /** @type {{ doc: StudioDocKey, id: string, label: string, el: Element | null } | null} */
    var sel = null;
    /** @type {{ doc: StudioDocKey, id: string, el: Element } | null} */
    var hov = null;
    var frame = 0;
    /** @type {Element | null} */
    var laidSel = null;
    /** @type {Element | null} */
    var laidHov = null;
    var observer = typeof ResizeObserver === 'function' ? new ResizeObserver(schedule) : null;
    var zoom = 1;
    // A block selected before the canvas has it (just added, duplicated): shown and flashed once it is painted.
    var awaited = '';
    var sentSpot = '{}';

    var layer = make('div', 'studio-ov');
    layer.setAttribute('data-studio-ui', '');
    var hoverBox = layer.appendChild(make('div', 'studio-ov__hover'));
    var selBox = layer.appendChild(make('div', 'studio-ov__sel'));
    var label = layer.appendChild(make('div', 'studio-ov__label'));
    var bar = layer.appendChild(C.bar.el);
    layer.appendChild(C.tip.el);

    /** @param {string} tag @param {string} cls @returns {HTMLElement} */
    function make(tag, cls) {
        var el = document.createElement(tag);
        el.className = cls;
        return el;
    }

    /** Places zoomed chrome at canvas px. @param {HTMLElement} el @param {number} x @param {number} y */
    function put(el, x, y) {
        el.style.transform = 'translate(' + x / zoom + 'px,' + y / zoom + 'px)';
    }

    /** On-screen size of zoomed chrome, in canvas px. @param {HTMLElement} el @returns {[number, number]} */
    function size(el) {
        return [el.offsetWidth * zoom, el.offsetHeight * zoom];
    }

    /** @param {StudioDocKey} doc @param {string} id @returns {Element | null} */
    function find(doc, id) {
        if (doc.indexOf('insert:') === 0) return C.foreign ? C.foreign.find(id) : null;
        var at = doc.indexOf(':');
        var attr = doc.slice(0, at) === 'zone' ? 'data-fs-zone' : 'data-fs-page';
        // Every region container of the document (a shell zone has several), not only the first.
        return document.querySelector('[' + attr + '="' + CSS.escape(doc.slice(at + 1)) + '"] [data-fs-id="' + CSS.escape(id) + '"]');
    }

    /**
     * The box a block paints. Shell-zone blocks are `display: contents` wrappers inside theme regions:
     * their own rect is empty, so measure what they contain.
     * @param {Element} el @returns {DOMRect}
     */
    function rectOf(el) {
        var rect = el.getBoundingClientRect();
        if (rect.width || rect.height || getComputedStyle(el).display !== 'contents') return rect;

        var box = { l: Infinity, t: Infinity, r: -Infinity, b: -Infinity };
        Array.prototype.forEach.call(el.children, function (/** @type {Element} */ child) {
            // Closed popovers are fixed and visibility:hidden: they must not stretch the outline.
            if (getComputedStyle(child).visibility === 'hidden') return;
            var part = rectOf(child);
            if (!part.width && !part.height) return;
            box = { l: Math.min(box.l, part.left), t: Math.min(box.t, part.top), r: Math.max(box.r, part.right), b: Math.max(box.b, part.bottom) };
        });

        return box.l === Infinity ? rect : new DOMRect(box.l, box.t, box.r - box.l, box.b - box.t);
    }

    /** @param {HTMLElement} box @param {DOMRect | null} rect */
    function place(box, rect) {
        if (!rect || (rect.width === 0 && rect.height === 0)) {
            box.hidden = true;
            return;
        }
        box.hidden = false;
        box.style.width = rect.width + 'px';
        box.style.height = rect.height + 'px';
        box.style.transform = 'translate(' + rect.left + 'px,' + rect.top + 'px)';
    }

    /** @returns {Element | null} */
    function parentOf() {
        var up = sel && sel.el && sel.el.parentElement ? sel.el.parentElement.closest('[data-fs-id]') : null;

        return up && sel && C.guard.docOf(up) === sel.doc ? up : null;
    }

    function buildLabel() {
        var type = sel && sel.el ? sel.el.getAttribute('data-fs-block') || '' : '';
        var glyph = type ? C.bar.icon('type:' + type) : null;
        var text = document.createElement('span');
        var up = parentOf();

        text.textContent = sel ? sel.label : '';
        label.replaceChildren();
        if (up) {
            label.appendChild(C.bar.button('studio-ov__parent', 'parent', C.config.text.parent || '', '', function () {
                if (sel && up) C.bridge.send('select', { doc: sel.doc, id: up.getAttribute('data-fs-id') || '' });
            }));
        }
        if (glyph) label.appendChild(glyph);
        label.appendChild(text);
    }

    function layout() {
        frame = 0;
        if (hov && !hov.el.isConnected) hov = null;
        // Glide only when the target changes; scroll and layout shifts follow the content at once.
        var moved = (sel ? sel.el : null) !== laidSel || (hov ? hov.el : null) !== laidHov;
        laidSel = sel ? sel.el : null;
        laidHov = hov ? hov.el : null;
        layer.classList.toggle('is-moving', moved);
        place(hoverBox, hov && (!sel || sel.el !== hov.el) ? rectOf(hov.el) : null);

        var rect = sel && sel.el && sel.el.isConnected ? rectOf(sel.el) : null;
        place(selBox, rect);
        bar.hidden = label.hidden = selBox.hidden;
        var spot = '{}';
        if (sel && rect && !selBox.hidden) {
            var box = rect;
            var vw = document.documentElement.clientWidth;
            var vh = C.view.floor(sel.el);
            var bs = size(bar);
            var ls = size(label);
            // The site's sticky header covers the top of the canvas: chrome placed there would sit on it.
            var top = C.view.inset(sel.el);
            // Outside above, else inside the top edge when the block holds it (below would cover the next block),
            // else outside below, else inside; never off screen.
            var fits = Math.min(box.bottom, vh) - Math.max(top, box.top) >= bs[1] + GAP * 2;
            var barLeft = Math.min(Math.max(0, rect.right - bs[0]), Math.max(0, vw - bs[0]));
            var where = box.top - bs[1] - GAP >= top && !(fits && covers(barLeft, box.top - bs[1] - GAP, bs, /** @type {Element} */ (sel.el))) ? 'above' : fits ? 'inside' : box.bottom + GAP + bs[1] <= vh ? 'below' : 'inside';
            /** @param {number} h */
            var topFor = function (h) {
                var y = where === 'above' ? box.top - h - GAP : where === 'below' ? box.bottom + GAP : Math.max(top, box.top) + GAP;
                return Math.min(Math.max(top, y), Math.max(0, vh - h));
            };
            var labelLeft = Math.min(Math.max(0, rect.left), Math.max(0, vw - ls[0]));
            put(bar, barLeft, topFor(bs[1]));
            put(label, labelLeft, topFor(ls[1]));
            // Label and toolbar overlap on a narrow block: the toolbar wins.
            label.hidden = labelLeft + ls[0] + GAP > barLeft;
            spot = JSON.stringify({ top: Math.round(topFor(bs[1])), bottom: Math.round(topFor(bs[1]) + bs[1]), left: Math.round(barLeft), right: Math.round(barLeft + bs[0]) });
        }
        // The shell keeps its floating cards (the first-steps list) off the selected block's toolbar.
        if (spot !== sentSpot) C.bridge.send('sel-spot', JSON.parse(sentSpot = spot));
        if (bar.hidden) C.tip.hide();
        document.dispatchEvent(new CustomEvent('studio:overlay-layout', { detail: { hover: hov ? hov.el : null } }));
    }

    function schedule() {
        if (!frame) frame = requestAnimationFrame(layout);
    }

    /**
     * Whether a toolbar placed there would sit on a link, button or field of the page outside the selected block
     * (the block above's call to action): the toolbar then goes inside the block's top edge.
     * @param {number} x @param {number} y @param {[number, number]} bs @param {Element} own
     */
    function covers(x, y, bs, own) {
        for (var i = 0; i < 15; i++) {
            var hit = document.elementFromPoint(x + (bs[0] * (i % 5)) / 4, y + 2 + ((bs[1] - 4) * Math.floor(i / 5)) / 2);
            var control = hit ? hit.closest('a, button, input, select, textarea, [role="button"]') : null;

            if (control && !own.contains(control) && !control.closest('[data-studio-ui]')) return true;
        }

        return false;
    }

    /** @param {StudioDocKey | null} doc @param {string} [id] @param {boolean} [scroll] */
    function select(doc, id, scroll) {
        if (observer) observer.disconnect();
        if (!doc || !id) {
            sel = null;
            schedule();
            return;
        }
        var prev = sel && sel.doc === doc && sel.id === id ? sel : null;
        sel = { doc: doc, id: id, label: prev ? prev.label : '', el: find(doc, id) };
        if (sel.el && observer) observer.observe(sel.el);
        awaited = scroll && !sel.el ? id : '';
        if (sel.el && scroll) C.view.reveal(sel.el);
        C.bar.build();
        buildLabel();
        schedule();
    }

    /** @param {StudioDocKey | null} doc @param {string} [id] */
    function hover(doc, id) {
        var el = doc && id ? find(doc, id) : null;
        hov = doc && id && el ? { doc: doc, id: id, el: el } : null;
        schedule();
    }

    function refresh() {
        if (sel) {
            var el = find(sel.doc, sel.id);
            if (observer) observer.disconnect();
            sel.el = el;
            if (el && observer) observer.observe(el);
            buildLabel();
            C.bar.edges();
            if (el && awaited === sel.id) {
                awaited = '';
                C.view.reveal(el);
                C.view.flash(el);
            }
        }
        if (hov) hover(hov.doc, hov.id);
        schedule();
    }

    var pointer = /** @type {EventTarget | null} */ (null);
    function track() {
        var target = pointer;
        pointer = null;
        if (!(target instanceof Element) || target.closest('[data-studio-ui]')) return;

        var block = target.closest('[data-fs-id]');
        if ((block && hov && hov.el === block) || (!block && !hov)) return;
        var doc = block ? C.guard.docOf(block) : null;
        hov = block && doc ? { doc: doc, id: block.getAttribute('data-fs-id') || '', el: block } : null;
        C.bridge.send('hover', hov ? { doc: hov.doc, id: hov.id } : { doc: null });
        schedule();
    }

    document.addEventListener('pointermove', function (event) {
        if (!pointer) requestAnimationFrame(track);
        pointer = event.target;
    }, { passive: true });
    document.documentElement.addEventListener('pointerleave', function () {
        if (!hov) return;
        hov = null;
        C.bridge.send('hover', { doc: null });
        schedule();
    });
    global.addEventListener('scroll', schedule, { passive: true, capture: true });
    [bar, label].forEach(function (host) {
        host.addEventListener('pointerleave', C.tip.cool);
    });
    global.addEventListener('resize', schedule);
    global.addEventListener('load', schedule);

    /** @param {any} data @returns {[StudioDocKey | null, string]} */
    function target(data) {
        return typeof data.doc === 'string' && typeof data.id === 'string' ? [data.doc, data.id] : [null, ''];
    }

    C.bridge.on('select', function (data) {
        var at = target(data);
        select(at[0], at[1], !!data.scroll);
        if (sel) {
            sel.label = typeof data.label === 'string' ? data.label : '';
            buildLabel();
            schedule();
        }
        C.view.hidden(sel && !sel.el && data.hidden ? { doc: sel.doc, id: sel.id, label: sel.label } : null);
    });
    C.bridge.on('zoom', function (data) {
        var scale = Number(data.scale);

        zoom = scale > 0 && scale < 1 ? 1 / scale : 1;
        layer.style.setProperty('--studio-ov-zoom', String(zoom));
        // Chrome stays hidden until the shell names the scale: a fresh canvas would draw it at the wrong size first.
        layer.setAttribute('data-zoom', '');
        schedule();
    });
    C.bridge.on('hover', function (data) {
        var at = target(data);
        hover(at[0], at[1]);
    });

    C.overlay = {
        selection: function () {
            return sel ? { doc: sel.doc, id: sel.id } : null;
        },
        select: select,
        hover: hover,
        rect: rectOf,
        find: find,
        refresh: refresh,
        // The "+" insertion (studio-canvas-insert.js) draws into the same layer.
        layer: layer,
        rebuild: function () { C.bar.build(); },
        put: put,
        size: size,
        zoom: function () { return zoom; },
        ms: function (/** @type {string} */ name) {
            var v = getComputedStyle(layer).getPropertyValue(name).trim();

            return v.endsWith('ms') ? parseFloat(v) : (parseFloat(v) || 0) * 1000;
        },
        ease: function (/** @type {string} */ name) {
            return getComputedStyle(layer).getPropertyValue(name).trim() || 'ease-out';
        },
    };

    function mount() {
        document.body.appendChild(layer);
        // Images, fonts or a repaint above can move the selection without resizing it.
        if (typeof ResizeObserver === 'function') new ResizeObserver(schedule).observe(document.body);
        C.bar.build();
        schedule();
    }
    if (document.body) mount();
    else document.addEventListener('DOMContentLoaded', mount);
})(window);
