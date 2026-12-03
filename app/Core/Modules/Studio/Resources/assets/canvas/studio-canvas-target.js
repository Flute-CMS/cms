// @ts-check
/**
 * Where the picker puts a block. While it is open the shell sends `target {doc, parent, after, before, label}`
 * (`{doc: null}` clears it) and a line with that label marks the spot. A picker row dragged over the page shows
 * the drag guide under the pointer instead; dropping it sends `target-drop {doc, parent, after, before}`.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.target) return;

    var TYPE = 'application/x-flute-studio-block';
    var BODIES = '[data-fs-zone], [data-fs-page]';
    var COLUMN = '[data-fs-block="layout.stack"]';
    var LINE = 2;
    var SCROLL = [56, 14];
    var calm = global.matchMedia('(prefers-reduced-motion: reduce)');

    /** @type {{ doc: StudioDocKey, parent: string, after: string, before: string } | null} */
    var at = null;
    var dragging = false;
    var below = /** @type {boolean | null} */ (null);
    var line = mount('studio-ov__mark');
    var tag = mount('studio-ov__mark-label');
    var guide = mount('studio-ov__guide');

    /** @param {string} cls */
    function mount(cls) {
        var el = document.createElement('div');

        el.className = cls;
        el.hidden = true;
        el.setAttribute('data-studio-ui', '');
        C.overlay.layer.appendChild(el);

        return el;
    }

    /** @param {Element | null} el */
    function idOf(el) {
        return el ? el.getAttribute('data-fs-id') || '' : '';
    }

    /** @param {StudioDocKey} doc */
    function bodyOf(doc) {
        var cut = doc.indexOf(':');

        return document.querySelector('[' + (doc.slice(0, cut) === 'zone' ? 'data-fs-zone' : 'data-fs-page') + '="' + CSS.escape(doc.slice(cut + 1)) + '"]');
    }

    /** Blocks directly inside a block or a document body. @param {Element} box */
    function kids(box) {
        return Array.prototype.filter.call(box.querySelectorAll('[data-fs-id]'), function (/** @type {Element} */ el) {
            return !!el.parentElement && el.parentElement.closest('[data-fs-id], ' + BODIES) === box;
        });
    }

    /** @param {Element} el @param {boolean} bottom */
    function edge(el, bottom) {
        var rect = C.overlay.rect(el);

        return rect.width || rect.height ? { x: rect.left, y: bottom ? rect.bottom : rect.top, w: rect.width } : null;
    }

    /** The line of a target in canvas px; a block the canvas does not render gives way to the next clue. */
    function spot(/** @type {any} */ t) {
        var after = t.after ? C.overlay.find(t.doc, t.after) : null;
        var before = t.before ? C.overlay.find(t.doc, t.before) : null;
        var box = t.parent ? C.overlay.find(t.doc, t.parent) : bodyOf(t.doc);

        if (after) return edge(after, true);
        if (before) return edge(before, false);
        if (!box) return null;
        var list = kids(box);
        var rect = C.overlay.rect(box);

        return list.length ? edge(list[list.length - 1], true) : { x: rect.left, y: rect.top + rect.height / 2, w: rect.width };
    }

    /** @param {HTMLElement} el @param {{ x: number, y: number, w: number }} s */
    function lay(el, s) {
        el.hidden = false;
        el.style.width = s.w + 'px';
        el.style.height = LINE * C.overlay.zoom() + 'px';
        el.style.transform = 'translate(' + s.x + 'px,' + (s.y - LINE * C.overlay.zoom() / 2) + 'px)';
    }

    function draw() {
        var s = at && !dragging ? spot(at) : null;

        line.hidden = tag.hidden = !s;
        if (!s) return;
        lay(line, s);
        tag.hidden = false;
        var size = C.overlay.size(tag);

        C.overlay.put(tag, s.x + Math.min(16, s.w / 4), s.y - size[1] / 2);
        // The shell keeps the preview card off the half the line is in.
        if (below !== (s.y > document.documentElement.clientHeight / 2)) {
            below = s.y > document.documentElement.clientHeight / 2;
            C.bridge.send('target-at', { below: below });
        }
    }

    function reveal() {
        var s = at ? spot(at) : null;
        var top = C.view.inset();
        var vh = document.documentElement.clientHeight;

        if (!s || (s.y > top + 40 && s.y < vh - 80)) return;
        global.scrollTo({ top: global.scrollY + s.y - Math.max(top + 80, vh / 3), behavior: calm.matches ? 'auto' : 'smooth' });
    }

    /** What a drop at a canvas point would add next to, or null where nothing can go. @param {number} x @param {number} y */
    function placeAt(x, y) {
        var under = document.elementFromPoint(x, y);

        if (!under || under.closest('[data-studio-ui]')) return null;
        var block = under.closest('[data-fs-id]');
        var body = block ? null : under.closest(BODIES);
        var doc = C.guard.docOf(block || body || under);

        if (!doc || doc.indexOf('zone:shell.') === 0) return null;
        if (body || (block && block.matches(COLUMN))) {
            var box = /** @type {Element} */ (body || block);
            var list = kids(box);
            var last = list[list.length - 1] || null;

            return { doc: doc, parent: body ? '' : idOf(box), after: idOf(last), before: '', line: last ? edge(last, true) : spot({ doc: doc, parent: body ? '' : idOf(box) }) };
        }
        if (!block) return null;
        var rect = C.overlay.rect(block);
        var below = y > rect.top + rect.height / 2;
        var sibs = C.guard.siblings(block);
        var pos = sibs.indexOf(block);
        var owner = block.parentElement ? block.parentElement.closest('[data-fs-id], ' + BODIES) : null;

        return {
            doc: doc,
            parent: owner && owner.hasAttribute('data-fs-id') ? idOf(owner) : '',
            after: below ? idOf(block) : idOf(sibs[pos - 1] || null),
            before: below ? idOf(sibs[pos + 1] || null) : idOf(block),
            line: edge(block, below),
        };
    }

    /** @param {DragEvent} event */
    function ours(event) {
        return !!event.dataTransfer && Array.prototype.indexOf.call(event.dataTransfer.types, TYPE) !== -1;
    }

    function stopDrag() {
        dragging = false;
        guide.hidden = true;
        draw();
    }

    document.addEventListener('dragover', function (event) {
        if (!ours(event)) return;
        var place = placeAt(event.clientX, event.clientY);

        dragging = true;
        line.hidden = tag.hidden = true;
        var edgeDir = event.clientY < SCROLL[0] ? -1 : event.clientY > global.innerHeight - SCROLL[0] ? 1 : 0;

        if (edgeDir) global.scrollBy(0, edgeDir * SCROLL[1]);
        if (!place || !place.line) {
            guide.hidden = true;
            return;
        }
        event.preventDefault();
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
        lay(guide, place.line);
    });

    document.addEventListener('dragleave', function (event) {
        if (ours(event) && !event.relatedTarget) stopDrag();
    });

    document.addEventListener('drop', function (event) {
        if (!ours(event)) return;
        var place = placeAt(event.clientX, event.clientY);

        event.preventDefault();
        stopDrag();
        if (place) C.bridge.send('target-drop', { doc: place.doc, parent: place.parent, after: place.after, before: place.before });
    });

    C.bridge.on('target', function (data) {
        var fresh = data && typeof data.doc === 'string' ? { doc: data.doc, parent: String(data.parent || ''), after: String(data.after || ''), before: String(data.before || '') } : null;
        var moved = JSON.stringify(fresh) !== JSON.stringify(at);

        at = fresh;
        document.documentElement.classList.toggle('studio-picking', !!fresh || !!(data && data.open));
        if (data && data.label) tag.textContent = String(data.label);
        if (!fresh) stopDrag();
        draw();
        if (moved && fresh && !data.still) reveal();
    });

    document.addEventListener('studio:overlay-layout', draw);
    document.addEventListener('studio:zone-painted', function () { global.requestAnimationFrame(draw); });
    global.addEventListener('scroll', draw, { passive: true });
    global.addEventListener('resize', draw);

    C.target = {};
})(window);
