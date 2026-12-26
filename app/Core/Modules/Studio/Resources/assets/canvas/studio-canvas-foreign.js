// @ts-check
/**
 * A page Studio does not own (no `[data-fs-page]`): a module or the site renders it. Its content area is the
 * tallest part of `<main>`; hovering it outlines it with a name, a click picks it (`foreign-select`), and "+"
 * buttons offer the places an owner's block can go: `@0` before the first part of the content, `@<n>` after
 * part n. On load the shell gets `foreign {title, points, at}`: each place's anchor, and the place every
 * inserted block sits at now.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.foreign || document.querySelector('[data-fs-page]')) return;

    var KEY = 'insert:page';
    var SKIP = 'script, style, link, template, dialog, noscript, [data-fs-zone], [data-studio-ui], [data-fs-insert]';
    var MIN = 16;

    /** The content area outlined; `root` is where the places are (its tallest column when it has columns). @type {Element | null} */
    var outer = null;
    /** @type {Element | null} */
    var root = null;
    /** @type {Element[]} */
    var parts = [];
    var picked = false;
    var hovered = false;
    var nearest = -1;
    var area = mount(document.createElement('div'), 'studio-ov__slot studio-ov__area');
    /** @type {HTMLButtonElement[]} */
    var adds = [];

    area.setAttribute('data-name', C.config.text['foreign.content'] || '');

    /** @template {HTMLElement} T @param {T} el @param {string} cls @returns {T} */
    function mount(el, cls) {
        el.className = cls;
        el.hidden = true;
        el.setAttribute('data-studio-ui', '');
        C.overlay.layer.appendChild(el);

        return el;
    }

    /** @param {Element} el */
    function visible(el) {
        return !el.matches(SKIP) && el.getBoundingClientRect().height >= MIN;
    }

    /** @param {Element} el */
    function children(el) {
        return Array.prototype.filter.call(el.children, visible);
    }

    /** The tallest visible child of `<main>`, entered while one child fills it (a wrapper is not a part). */
    function measure() {
        var main = document.querySelector('main');
        /** @type {Element | null} */
        var best = null;

        outer = root = null;
        parts = [];
        if (!main) return;
        children(main).forEach(function (/** @type {Element} */ el) {
            if (!best || el.getBoundingClientRect().height > best.getBoundingClientRect().height) best = el;
        });
        // A wrapper that one child fills is not a part; columns side by side are not places one above another.
        // The card of an empty page is not content either: a block goes below it at full width, never inside.
        for (var depth = 0; best && !best.hasAttribute('data-fs-empty') && depth < 6; depth++) {
            var inner = children(best);
            var tallest = inner.reduce(function (/** @type {Element | null} */ a, /** @type {Element} */ b) { return a && a.getBoundingClientRect().height >= b.getBoundingClientRect().height ? a : b; }, null);

            if (inner.length === 1 && inner[0].getBoundingClientRect().height >= best.getBoundingClientRect().height * 0.9) best = inner[0];
            else if (!outer && inner.length > 1 && sideBySide(inner)) {
                outer = outer || best;
                best = tallest;
            } else break;
        }
        root = best;
        outer = outer || best;
        parts = root ? children(root) : [];
    }

    /** @param {Element[]} list */
    function sideBySide(list) {
        return list.some(function (part, i) { return i > 0 && part.getBoundingClientRect().top < list[i - 1].getBoundingClientRect().bottom - 1; });
    }

    /** @param {number} n */
    function partOf(n) {
        return parts[Math.max(0, n - 1)] || null;
    }

    /** The heading a person sees in a part, or '' (the shell then names the place by where it is). @param {Element} el */
    function nameOf(el) {
        var head = el.querySelector('h1, h2, h3, h4');
        var text = head ? (head.textContent || '').replace(/\s+/g, ' ').trim() : '';

        return Array.from(text).slice(0, 60).join('');
    }

    /** `@n` = the heading of the part place n follows (`@0`: of the first part); parts without one are left out. */
    function labels() {
        /** @type {Record<string, string>} */
        var out = {};

        for (var n = 0; n <= parts.length && parts.length; n++) {
            var name = nameOf(/** @type {Element} */ (partOf(n)));

            if (name) out['@' + n] = name;
        }

        return out;
    }

    /** @param {string} id */
    function find(id) {
        if (/^@\d+$/.test(id)) return partOf(Number(id.slice(1)));

        return document.querySelector('[data-fs-insert] [data-fs-id="' + CSS.escape(id) + '"]');
    }

    /** The y of place n on screen: the middle of the gap between that part and its neighbour. @param {number} n */
    function yOf(n) {
        var el = partOf(n);
        var rect = el ? el.getBoundingClientRect() : null;
        var near = el ? neighbour(el, n === 0) : null;
        var edge = near ? near.getBoundingClientRect() : null;

        if (!rect) return NaN;
        if (n === 0) return edge && edge.bottom <= rect.top ? (edge.bottom + rect.top) / 2 : rect.top;

        return edge && edge.top >= rect.bottom ? (rect.bottom + edge.top) / 2 : rect.bottom;
    }

    /** The visible sibling right before or after a part, an inserted block included. @param {Element} el @param {boolean} before */
    function neighbour(el, before) {
        var at = before ? el.previousElementSibling : el.nextElementSibling;

        while (at && (at.matches('script, style, link, template, dialog, noscript') || at.getBoundingClientRect().height === 0)) at = before ? at.previousElementSibling : at.nextElementSibling;

        return at;
    }

    function button() {
        var el = /** @type {HTMLButtonElement} */ (mount(document.createElement('button'), 'studio-ov__add studio-ov__add--sel'));
        var tpl = document.querySelector('template[data-studio-icon="plus"]');
        var glyph = tpl instanceof HTMLTemplateElement ? tpl.content.firstElementChild : null;

        el.type = 'button';
        el.setAttribute('aria-label', C.config.text['foreign.add_here'] || '');
        el.setAttribute('data-tip', C.config.text['foreign.add_here'] || '');
        if (glyph) el.appendChild(glyph.cloneNode(true));
        C.tip.attach(el);
        el.addEventListener('click', function (event) {
            var n = adds.indexOf(el);

            event.preventDefault();
            event.stopPropagation();
            C.bridge.send('insert', { doc: KEY, parent: '', after: n > 0 ? '@' + n : '', before: n === 0 ? '@0' : '' });
        });

        return el;
    }

    function layout() {
        var rect = outer && outer.isConnected ? outer.getBoundingClientRect() : null;
        var column = root && root.isConnected ? root.getBoundingClientRect() : rect;
        var top = rect ? C.view.inset(outer) : 0;
        var vh = document.documentElement.clientHeight;

        area.hidden = !rect || !(hovered || picked) || C.overlay.selection() !== null;
        area.classList.toggle('is-picked', picked);
        if (rect && !area.hidden) {
            area.style.width = rect.width + 'px';
            area.style.height = rect.height + 'px';
            area.style.transform = 'translate(' + rect.left + 'px,' + rect.top + 'px)';
        }
        while (adds.length < (parts.length ? parts.length + 1 : 0)) adds.push(button());
        adds.forEach(function (el, n) {
            var y = yOf(n);

            el.hidden = area.hidden || !(picked || n === nearest) || isNaN(y) || y < top || y > vh;
            if (!el.hidden && column) {
                var size = C.overlay.size(el);
                var x = C.insert.free(column.left + column.width / 2, y, column.left, column.right, size[0] / 2);

                C.overlay.put(el, x - size[0] / 2, y - size[1] / 2);
            }
        });
    }

    /** @param {EventTarget | null} target */
    function inside(target) {
        return target instanceof Element && !!outer && outer.contains(target) && !target.closest('[data-fs-id], [data-fs-insert], [data-fs-zone], [data-studio-ui]');
    }

    var frame = 0;
    document.addEventListener('pointermove', function (event) {
        var target = event.target;

        if (frame) return;
        frame = requestAnimationFrame(function () {
            frame = 0;
            var was = hovered + '|' + nearest;
            var y = /** @type {PointerEvent} */ (event).clientY;

            hovered = inside(target) || (target instanceof Element && !!target.closest('.studio-ov__area, .studio-ov__add') && hovered);
            nearest = -1;
            adds.forEach(function (_, n) {
                if (nearest < 0 || Math.abs(yOf(n) - y) < Math.abs(yOf(nearest) - y)) nearest = n;
            });
            if (was !== hovered + '|' + nearest) layout();
        });
    }, { passive: true });

    document.addEventListener('click', function (event) {
        if (event.target instanceof Element && event.target.closest('[data-studio-ui]')) return;
        var now = inside(event.target);

        if (now) C.bridge.send('foreign-select', {});
        if (now !== picked) {
            picked = now;
            layout();
        }
    }, true);

    document.addEventListener('studio:overlay-layout', function () {
        layout();
        edges();
    });

    /** Up / down of an inserted block follow the places, not its siblings; it has no copy and is not dragged. */
    function edges() {
        var sel = C.overlay.selection();
        var el = sel && sel.doc === KEY ? find(sel.id) : null;
        var wrap = el && el.parentElement && el.parentElement.closest('[data-fs-insert]');
        var bar = C.bar.el;
        var grip = /** @type {HTMLElement | null} */ (bar.querySelector('[data-studio-grip]'));
        var copy = /** @type {HTMLButtonElement | null} */ (bar.querySelector('[data-op="duplicate"]'));

        if (!el) return;
        if (copy) copy.hidden = true;
        if (grip) grip.hidden = true;
        if (grip && grip.nextElementSibling instanceof HTMLElement) grip.nextElementSibling.hidden = true;
        if (!wrap || el.parentElement !== wrap) return;
        var n = placeOf(wrap);
        var up = /** @type {HTMLButtonElement | null} */ (bar.querySelector('[data-op="up"]'));
        var down = /** @type {HTMLButtonElement | null} */ (bar.querySelector('[data-op="down"]'));

        if (up) up.disabled = n <= 0;
        if (down) down.disabled = n >= parts.length;
    }

    /** The place an inserted block sits at: how many parts come before it. @param {Element} wrap */
    function placeOf(wrap) {
        return parts.filter(function (part) { return !!(part.compareDocumentPosition(wrap) & Node.DOCUMENT_POSITION_FOLLOWING); }).length;
    }

    C.bridge.on('select', function (data) {
        if (typeof data.doc === 'string' && picked) {
            picked = false;
            layout();
        }
    });

    function ready() {
        measure();
        /** @type {Record<string, number>} */
        var at = {};
        var points = parts.length ? [{ anchor: C.foreignAnchor.fingerprint(parts[0]), position: 'before' }] : [];

        parts.forEach(function (part) { points.push({ anchor: C.foreignAnchor.fingerprint(part), position: 'after' }); });
        document.querySelectorAll('[data-fs-insert]').forEach(function (wrap) { at[wrap.getAttribute('data-fs-insert') || ''] = placeOf(wrap); });
        C.bridge.send('foreign', { title: String(document.title.split(' — ')[0] || '').trim(), points: points, at: at });
        C.guard.labels();
        layout();
    }

    C.foreign = { find: find, labels: labels };

    if (document.readyState === 'complete') ready();
    else global.addEventListener('load', ready);
})(window);
