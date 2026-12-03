// @ts-check
/**
 * "+" insertion: a round button in the middle of the selected block's top and bottom edges, the same button on
 * the hovered block's edge while the pointer is near it, and one "Add block" pill in every empty zone body and in
 * every empty column. An empty page gets one start group instead: a line, "Add block" and the shell's other ways in.
 * A click sends `insert {doc, parent, after, before}` — sibling ids, not a rendered index: hidden
 * blocks are not rendered, so the shell places against its outline.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var BODIES = '[data-fs-zone], [data-fs-page]';
    var COLUMN = '[data-fs-block="layout.stack"]';
    // How close to an edge the pointer must be, in screen px (the canvas may be scaled down).
    var REACH = 16;
    var CONTROLS = 'a[href], button, input, select, textarea, summary, label, [role="tab"], [role="button"], [tabindex]:not([tabindex="-1"])';

    /** @type {Element | null} */
    var target = null;
    var below = false;
    var pointerY = -1;
    var pointerX = -1;
    var frame = 0;
    var line = mount(document.createElement('div'));
    line.className = 'studio-ov__line';
    var add = button('studio-ov__add', false);
    var above = button('studio-ov__add studio-ov__add--sel', false);
    var under = button('studio-ov__add studio-ov__add--sel', false);
    /** @type {HTMLButtonElement[]} */
    var empties = [];
    /** @type {Element[]} */
    var emptyBodies = [];
    var start = startGroup();
    /** What the shell says of the page (hidden blocks, the AI mode); until it does, the canvas' own view. */
    var told = { empty: true, ai: false };

    /** @template {HTMLElement} T @param {T} el @returns {T} */
    function mount(el) {
        el.hidden = true;
        el.setAttribute('data-studio-ui', '');
        var layer = C.overlay ? C.overlay.layer : null;
        (layer || document.body || document.documentElement).appendChild(el);
        return el;
    }

    /** @param {string} cls @param {boolean} named @returns {HTMLButtonElement} */
    function button(cls, named) {
        var el = document.createElement('button');
        var tpl = document.querySelector('template[data-studio-icon="plus"]');
        var glyph = tpl instanceof HTMLTemplateElement ? tpl.content.firstElementChild : null;

        el.type = 'button';
        el.className = cls;
        el.setAttribute('aria-label', C.config.text['add.here'] || C.config.text.add || '');
        if (glyph) el.appendChild(glyph.cloneNode(true));
        if (named) el.appendChild(document.createElement('span')).textContent = C.config.text.add || '';
        else {
            el.setAttribute('data-tip', C.config.text['add.here'] || '');
            C.tip.attach(el);
        }
        return mount(el);
    }

    function startGroup() {
        var group = mount(document.createElement('div'));
        var row = document.createElement('div');
        var first = button('studio-ov__add studio-ov__add--empty studio-ov__add--page', true);

        group.className = 'studio-ov__start';
        group.appendChild(document.createElement('p')).textContent = C.config.text['start.title'] || '';
        row.className = 'studio-ov__start-row';
        group.appendChild(row).appendChild(first).hidden = false;
        first.addEventListener('click', function () {
            var body = document.querySelector('[data-fs-page]');

            if (body) C.bridge.send('insert', { doc: C.guard.docOf(body), parent: '', after: '', before: '' });
        });
        (C.config.start || []).forEach(function (way) {
            var el = row.appendChild(document.createElement('button'));
            var tpl = document.querySelector('template[data-studio-icon="' + CSS.escape(way.icon) + '"]');
            var glyph = tpl instanceof HTMLTemplateElement ? tpl.content.firstElementChild : null;

            el.type = 'button';
            el.className = 'studio-ov__start-way';
            el.setAttribute('data-way', way.act);
            if (glyph) el.appendChild(glyph.cloneNode(true));
            el.appendChild(document.createElement('span')).textContent = way.label;
            el.addEventListener('click', function () { C.bridge.send('start', { act: way.act }); });
        });

        return group;
    }

    /** @param {Element | null} el */
    function idOf(el) {
        return el ? el.getAttribute('data-fs-id') || '' : '';
    }

    /** Centres zoomed chrome on a canvas point. @param {HTMLElement} el @param {number} x @param {number} y */
    function show(el, x, y) {
        el.hidden = false;
        var size = C.overlay.size(el);
        C.overlay.put(el, x - size[0] / 2, y - size[1] / 2);
    }

    /** @param {Element} block @param {boolean} after */
    function insertAt(block, after) {
        var list = C.guard.siblings(block);
        var owner = block.parentElement ? block.parentElement.closest('[data-fs-id], ' + BODIES) : null;
        var at = list.indexOf(block);

        C.bridge.send('insert', {
            doc: C.guard.docOf(block),
            parent: owner && owner.hasAttribute('data-fs-id') ? idOf(owner) : '',
            after: after ? idOf(block) : idOf(list[at - 1] || null),
            before: after ? idOf(list[at + 1] || null) : idOf(block),
        });
    }

    /** @returns {Element | null} */
    function selected() {
        var sel = C.overlay.selection();
        var el = sel ? C.overlay.find(sel.doc, sel.id) : null;

        return el && el.isConnected ? el : null;
    }

    function layoutSelected() {
        var el = selected();
        var rect = el ? C.overlay.rect(el) : null;
        var top = el ? C.view.inset(el) : 0;
        var vh = el ? C.view.floor(el) : 0;

        if (!rect || (!rect.width && !rect.height)) {
            above.hidden = under.hidden = true;
            return;
        }
        above.hidden = rect.top < top || rect.top > vh;
        under.hidden = rect.bottom < top || rect.bottom > vh;
        var upX = clear(rect, rect.top);
        var downX = clear(rect, rect.bottom);

        above.hidden = above.hidden || isNaN(upX);
        under.hidden = under.hidden || isNaN(downX);
        if (!above.hidden) show(above, upX, rect.top);
        if (!under.hidden) show(under, downX, rect.bottom);
    }

    /**
     * The edge's middle, or beside the toolbar when it sits on that edge (narrow blocks, phone mode); NaN = no room.
     * @param {DOMRect} rect @param {number} y
     */
    function clear(rect, y) {
        var mid = rect.left + rect.width / 2;
        var bar = C.bar.el;
        var half = 18 * C.overlay.zoom();
        var at = bar.hidden ? null : bar.getBoundingClientRect();

        if (!at || y + half < at.top || y - half > at.bottom || mid + half < at.left || mid - half > at.right) return free(mid, y, rect.left, rect.right, half);
        if (at.right + half <= rect.right) return at.right + half;
        if (at.left - half >= rect.left) return at.left - half;

        return NaN;
    }

    /** @param {number} x @param {number} y @param {number} half */
    function covers(x, y, half) {
        return [[0, 0], [-half, -half], [half, -half], [-half, half], [half, half]].some(function (d) {
            return document.elementsFromPoint(x + d[0], y + d[1]).some(function (el) {
                return !el.closest('[data-studio-ui]') && !!el.closest(CONTROLS);
            });
        });
    }

    /**
     * Where along an edge a "+" covers no control of the page (a tab, a link, a button): `x` when it is free, else
     * the nearest free spot between `left` and `right`, else just outside them, else `x`.
     * @param {number} x @param {number} y @param {number} left @param {number} right @param {number} half
     */
    function free(x, y, left, right, half) {
        var step = half * 2 + 4;

        // ponytail: 16 probes of 5 hit tests on each layout; a wider scan if long tab bars still trap it.
        for (var k = 0; k < 16; k++) {
            var to = x + (k % 2 ? 1 : -1) * Math.ceil(k / 2) * step;

            if (to - half < left || to + half > right) continue;
            if (!covers(to, y, half)) return to;
        }
        // A control runs the whole width (a tab bar): the gutter beside the edge.
        var outside = [left - half - 2, right + half + 2].filter(function (to) {
            return to - half >= 0 && to + half <= document.documentElement.clientWidth && !covers(to, y, half);
        });

        return outside.length ? outside[0] : x;
    }

    function layoutEdge() {
        frame = 0;
        var rect = target && target.isConnected ? C.overlay.rect(target) : null;
        var reach = REACH * C.overlay.zoom();
        var near = rect && pointerX >= rect.left && pointerX <= rect.right ? [Math.abs(pointerY - rect.top), Math.abs(pointerY - rect.bottom)] : null;
        // The button sits half outside the block: keep it while the pointer is on it.
        if (!add.hidden && add.matches(':hover')) return;
        if (!rect || !near || Math.min(near[0], near[1]) > reach) {
            line.hidden = add.hidden = true;
            return;
        }
        below = near[1] < near[0];
        var y = below ? rect.bottom : rect.top;
        var sel = selected();
        var own = sel ? C.overlay.rect(sel) : null;

        // The selected block's own "+" already sits on this edge.
        if (own && Math.abs(own.left - rect.left) < 2 && (Math.abs(own.top - y) < 2 || Math.abs(own.bottom - y) < 2)) {
            line.hidden = add.hidden = true;
            return;
        }
        line.hidden = false;
        line.style.width = rect.width + 'px';
        line.style.transform = 'translate(' + rect.left + 'px,' + (y - line.offsetHeight / 2) + 'px)';
        show(add, rect.left + rect.width / 2, y);
    }

    function layoutEmpties() {
        emptyBodies = Array.prototype.filter.call(document.querySelectorAll(BODIES), function (/** @type {Element} */ body) {
            // An empty region of a shell zone cannot say which region the new block belongs to: the tree fills those.
            if ((body.getAttribute('data-fs-zone') || '').indexOf('shell.') === 0 || body.hasAttribute('data-fs-page')) return false;
            return !body.querySelector('[data-fs-id]') && !(body.parentElement && body.parentElement.closest(BODIES));
        }).concat(Array.prototype.filter.call(document.querySelectorAll(COLUMN), function (/** @type {Element} */ column) {
            // A column nobody filled yet: the same pill adds its first block.
            return !column.querySelector('[data-fs-id]');
        }));
        while (empties.length < emptyBodies.length) {
            var pill = button('studio-ov__add studio-ov__add--empty', true);
            pill.addEventListener('click', clickEmpty);
            empties.push(pill);
        }
        empties.forEach(function (pill, i) {
            var body = emptyBodies[i];
            var box = body ? body.getBoundingClientRect() : null;
            // A body the theme does not display (an unplaced zone) has no width: nothing to fill there. An empty zone
            // that takes no height would float its pill over the content around it: the Page tab lists it instead.
            if (box && (box.width === 0 || (box.height === 0 && body.hasAttribute('data-fs-zone')))) box = null;
            pill.hidden = !box;
            pill.classList.toggle('studio-ov__add--page', !!body && !body.matches(COLUMN));
            if (box) show(pill, box.left + box.width / 2, box.top + box.height / 2);
        });
        var page = document.querySelector('[data-fs-page]');
        var area = page && !page.querySelector('[data-fs-id]') ? page.getBoundingClientRect() : null;

        start.hidden = !area || area.width === 0;
        // Only hidden blocks: the page is not empty, the group shrinks to its «Add block». In AI mode the
        // assistant is already open.
        /** @type {HTMLElement} */ (start.firstElementChild).hidden = !told.empty;
        start.querySelectorAll('.studio-ov__start-way').forEach(function (el) {
            /** @type {HTMLElement} */ (el).hidden = !told.empty || (told.ai && el.getAttribute('data-way') === 'ai');
        });
        if (area && !start.hidden) show(start, area.left + area.width / 2, area.top + area.height / 2);
    }

    /** @param {Event} event */
    function clickEmpty(event) {
        var body = emptyBodies[empties.indexOf(/** @type {HTMLButtonElement} */ (event.currentTarget))];
        if (body) C.bridge.send('insert', { doc: C.guard.docOf(body), parent: body.matches(COLUMN) ? idOf(body) : '', after: '', before: '' });
    }

    document.addEventListener('studio:overlay-layout', function (event) {
        var hovered = /** @type {CustomEvent} */ (event).detail.hover;
        if (hovered || !add.matches(':hover')) target = hovered;
        layoutSelected();
        layoutEdge();
        layoutEmpties();
    });

    document.addEventListener(
        'pointermove',
        function (event) {
            pointerX = event.clientX;
            pointerY = event.clientY;
            if (!frame) frame = requestAnimationFrame(layoutEdge);
        },
        { passive: true },
    );

    add.addEventListener('click', function () {
        if (target) insertAt(target, below);
    });
    [[above, false], [under, true]].forEach(function (pair) {
        var el = /** @type {HTMLButtonElement} */ (pair[0]);

        el.addEventListener('click', function () {
            var block = selected();
            if (block) insertAt(block, !!pair[1]);
        });
    });

    // The shell's add hint points at the selected block's "+": the lower one first, it is where a block lands next.
    C.bridge.on('add-spot', function () {
        var el = !under.hidden ? under : !above.hidden ? above : null;
        var rect = el ? el.getBoundingClientRect() : null;

        C.bridge.send('add-spot', rect ? { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 } : {});
    });

    C.bridge.on('start', function (data) {
        told = { empty: data.empty !== false, ai: !!data.ai };
        layoutEmpties();
    });

    C.insert = { free: free };
})(window);
