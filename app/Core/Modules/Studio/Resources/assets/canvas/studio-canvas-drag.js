// @ts-check
/**
 * Drag a block on the canvas: one line shows where it lands — horizontal above or below a block (a move),
 * vertical at its left or right edge (the two become columns). Releasing sends
 * `drop {doc, id, target, side}`; the shell turns it into one op. Never in a shell zone: the theme's
 * regions lay those out.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.drag) return;

    // A press becomes a drag past this distance; below it the click still selects.
    var START = 6;
    // The share of a block's width, from either edge, that means "beside it" (clamped in px).
    var SIDE = [0.25, 24, 96];
    // How close to a container's outer edge a drop leaves the container.
    var OUT = 10;
    var LINE = 3;
    // Near the viewport's top or bottom the page scrolls under the drag.
    var SCROLL = [56, 14];

    /** @type {{ x: number, y: number, el: Element, doc: StudioDocKey, on: boolean } | null} */
    var drag = null;
    /** @type {{ target: Element, side: string } | null} */
    var drop = null;
    var pointer = { x: 0, y: 0 };
    var frame = 0;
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

    /** @param {HTMLElement} el @param {number} x @param {number} y @param {number} w @param {number} h */
    function box(el, x, y, w, h) {
        el.hidden = false;
        el.style.width = w + 'px';
        el.style.height = h + 'px';
        el.style.transform = 'translate(' + x + 'px,' + y + 'px)';
    }

    /** The selected block when the press is inside it, else the innermost. @param {Element} target */
    function source(target) {
        var sel = C.overlay.selection();
        var picked = sel ? C.overlay.find(sel.doc, sel.id) : null;

        return picked && picked.contains(target) ? picked : target.closest('[data-fs-id]');
    }

    /** @returns {{ target: Element, side: string } | null} */
    function resolve() {
        var held = drag;
        var under = document.elementFromPoint(pointer.x, pointer.y);
        var block = under && !under.closest('[data-studio-ui]') ? under.closest('[data-fs-id]') : null;

        if (!held || !block || held.el.contains(block) || C.guard.docOf(block) !== held.doc) return null;

        var rect = C.overlay.rect(block);
        var reach = Math.max(SIDE[1], Math.min(SIDE[2], rect.width * SIDE[0]));
        var side = pointer.x < rect.left + reach ? 'left' : pointer.x > rect.right - reach ? 'right' : pointer.y < rect.top + rect.height / 2 ? 'top' : 'bottom';

        // At the very top or bottom edge of the columns a block sits in, the drop means "outside them".
        for (var outer = block.parentElement && block.parentElement.closest('[data-fs-id]'); outer && (side === 'top' || side === 'bottom'); outer = outer.parentElement && outer.parentElement.closest('[data-fs-id]')) {
            var around = C.overlay.rect(outer);

            // A column is not a place of its own: only what holds the columns is.
            if (outer.getAttribute('data-fs-block') !== 'layout.stack' && Math.abs(pointer.y - (side === 'top' ? around.top : around.bottom)) <= OUT) block = outer;
        }

        return { target: block, side: side };
    }

    function paint() {
        frame = 0;
        if (!drag || !drag.on) return;

        var edge = pointer.y < SCROLL[0] ? -1 : pointer.y > global.innerHeight - SCROLL[0] ? 1 : 0;
        if (edge) global.scrollBy(0, edge * SCROLL[1]);

        drop = resolve();
        if (!drop) guide.hidden = true;
        else {
            var rect = C.overlay.rect(drop.target);
            var upright = drop.side === 'left' || drop.side === 'right';

            guide.classList.toggle('studio-ov__guide--upright', upright);
            if (upright) box(guide, (drop.side === 'left' ? rect.left : rect.right) - LINE / 2, rect.top, LINE, rect.height);
            else box(guide, rect.left, (drop.side === 'top' ? rect.top : rect.bottom) - LINE / 2, rect.width, LINE);
        }
        if (edge) frame = requestAnimationFrame(paint);
    }

    /** @param {{ target: Element, side: string } | null} [at] where it was dropped; none = it goes back */
    function stop(at) {
        if (drag && drag.on) {
            C.lift.down(at ? drag.el.getAttribute('data-fs-id') || '' : '');
        }
        drag = drop = null;
        guide.hidden = true;
        document.documentElement.classList.remove('studio-dragging');
    }

    /** @param {Event} event */
    function swallow(event) {
        event.preventDefault();
        event.stopPropagation();
    }

    document.addEventListener('pointerdown', function (event) {
        var target = event.target;

        if (event.button !== 0 || !(target instanceof Element)) return;

        // The toolbar's grip carries the selected block; any other editor control is not a place to drag from.
        var sel = target.closest('[data-studio-grip]') ? C.overlay.selection() : null;
        if (!sel && target.closest('[data-studio-ui], input, textarea, select, [contenteditable]:not([contenteditable="false"])')) return;

        var el = sel ? C.overlay.find(sel.doc, sel.id) : source(target);
        var doc = el ? C.guard.docOf(el) : null;

        if (el && doc && doc.indexOf('zone:shell.') !== 0 && doc.indexOf('insert:') !== 0) drag = { x: event.clientX, y: event.clientY, el: el, doc: doc, on: false };
    }, true);

    document.addEventListener('pointermove', function (event) {
        if (!drag) return;
        pointer = { x: event.clientX, y: event.clientY };
        if (!drag.on) {
            if (Math.abs(pointer.x - drag.x) < START && Math.abs(pointer.y - drag.y) < START) return;
            drag.on = true;
            C.lift.up(drag.el, drag.x, drag.y);
            document.documentElement.classList.add('studio-dragging');
            var picked = global.getSelection();
            if (picked) picked.removeAllRanges();
        }
        C.lift.move(pointer.x, pointer.y);
        if (!frame) frame = requestAnimationFrame(paint);
    }, { passive: true });

    document.addEventListener('pointerup', function () {
        var held = drag;
        var at = held && held.on ? resolve() : null;

        if (held && held.on) {
            // The release would otherwise select whatever block sits under the pointer.
            // On the window: ahead of the guard's own click handler.
            global.addEventListener('click', swallow, true);
            // A release that fires no click must not cost the next real one.
            setTimeout(function () { global.removeEventListener('click', swallow, true); }, 0);
        }
        stop(at);
        if (held && at) C.bridge.send('drop', { doc: held.doc, id: held.el.getAttribute('data-fs-id') || '', target: at.target.getAttribute('data-fs-id') || '', side: at.side });
    }, true);

    document.addEventListener('pointercancel', function () { stop(); }, true);
    global.addEventListener('blur', function () { stop(); });
    global.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && drag && drag.on) { event.stopImmediatePropagation(); stop(); }
    }, true);
    // A pressed image or link must not start the browser's own drag, and a drag must not select text.
    ['dragstart', 'selectstart'].forEach(function (type) {
        document.addEventListener(type, function (event) { if (drag) event.preventDefault(); }, true);
    });

    C.drag = {};
})(window);
