// @ts-check
/**
 * Menu and footer editor, dragging a row: up and down changes the order, sideways changes the nesting.
 * The places are measured once at the start, so the rows giving way never move the target under the pointer.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.__fluteStructureDrag) return;
    global.__fluteStructureDrag = true;

    var START_PX = 4;
    var STEP_PX = 26;
    var EDGE_PX = 56;
    var EASE = 'cubic-bezier(.2, .8, .3, 1)';

    /** @returns {FluteStructureNs|undefined} */
    function tree() {
        return global.__fluteStructure;
    }

    function calm() {
        return global.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    /** @param {Element} li */
    function rowOf(li) {
        return /** @type {HTMLElement} */ (li.querySelector(':scope > .stree__row'));
    }

    /** @param {Element} node @returns {Element} */
    function scrollerOf(node) {
        for (var p = node.parentElement; p && p !== doc.body; p = p.parentElement) {
            if (/(auto|scroll)/.test(getComputedStyle(p).overflowY) && p.scrollHeight > p.clientHeight) return p;
        }
        return doc.scrollingElement || doc.documentElement;
    }

    /**
     * The row under the pointer: a copy without names, so the form neither posts nor compares it.
     * @param {HTMLElement} row
     */
    function copyOf(row) {
        var copy = /** @type {HTMLElement} */ (row.cloneNode(true));
        var from = row.querySelectorAll('input');
        copy.querySelectorAll('input').forEach(function (input, i) { input.value = from[i].value; });
        [copy].concat(Array.prototype.slice.call(copy.querySelectorAll('*'))).forEach(function (node) {
            ['id', 'name', 'for', 'data-field', 'data-name'].forEach(function (attr) { node.removeAttribute(attr); });
        });
        copy.classList.add('stree__float');
        copy.setAttribute('aria-hidden', 'true');
        copy.inert = true;
        return copy;
    }

    /**
     * @param {FluteStructureNs} ns
     * @param {HTMLElement} li
     * @param {HTMLElement} list the positioned wrapper of the whole tree
     * @param {Element} zone
     * @param {PointerEvent} press
     */
    function drag(ns, li, list, zone, press) {
        ns.normalizeLevels(zone);

        var root = /** @type {HTMLElement} */ (list.querySelector('.stree__branch--root'));
        var row = rowOf(li);
        var base = list.getBoundingClientRect();
        var rect = row.getBoundingClientRect();
        var grab = { x: press.clientX - rect.left, y: press.clientY - rect.top };
        var height = rect.height;
        var max = ns.maxLevels(zone);
        var below = ns.depthBelow(li);
        var level = ns.levelOf(li);
        var kids = li.querySelectorAll('li[data-structure-item]').length;

        var gap = ns.el('li', 'stree__gap');
        gap.style.height = height + 'px';
        li.before(gap);
        li.classList.add('is-lifted');
        doc.documentElement.classList.add('is-tree-dragging');

        var copy = copyOf(row);
        if (kids) copy.appendChild(ns.el('span', 'stree__float-count', '+' + kids));
        copy.style.width = rect.width + 'px';
        list.appendChild(copy);

        var others = Array.prototype.slice.call(root.querySelectorAll('li[data-structure-item]'))
            .filter(function (other) { return other !== li && !li.contains(other); });
        // The edges between the rows, as they lie with the dragged one taken out.
        gap.hidden = true;
        var top = list.getBoundingClientRect().top;
        var edges = others.map(function (other) { return rowOf(other).getBoundingClientRect().top - top; });
        edges.push(root.getBoundingClientRect().bottom - top);
        var levels = others.map(function (other) { return ns.levelOf(other); });
        gap.hidden = false;

        var scroller = scrollerOf(list);
        var pointer = { x: press.clientX, y: press.clientY };
        var place = '';
        var frame = 0;

        function slide(/** @type {() => void} */ change) {
            if (calm()) { change(); return; }
            var shown = others.map(rowOf);
            var before = shown.map(function (node) { return node.getBoundingClientRect(); });
            change();
            shown.forEach(function (node, i) {
                var after = node.getBoundingClientRect();
                var x = before[i].left - after.left;
                var y = before[i].top - after.top;
                if (!x && !y) return;
                node.animate([{ transform: 'translate(' + x + 'px,' + y + 'px)' }, { transform: 'none' }], { duration: 160, easing: EASE });
            });
        }

        /** @param {number} index @param {number} depth */
        function put(index, depth) {
            var key = index + ':' + depth;
            if (key === place) return;
            var first = place === '';
            place = key;
            var change = function () {
                for (var i = index - 1; i >= 0; i--) {
                    if (levels[i] === depth) { others[i].after(gap); return; }
                    if (levels[i] === depth - 1) {
                        var branch = ns.nested(others[i]);
                        if (branch) branch.prepend(gap);
                        return;
                    }
                }
                root.prepend(gap);
            };
            if (first) change(); else slide(change);
        }

        // A branch too deep for a place is offered the nearest one it fits in.
        function update() {
            base = list.getBoundingClientRect();
            var x = pointer.x - base.left - grab.x;
            var y = pointer.y - base.top - grab.y;
            copy.style.transform = 'translate(' + x + 'px,' + y + 'px)';

            var index = -1;
            edges.forEach(function (edge, i) {
                if (i < levels.length && levels[i] > max - below) return;
                if (index < 0 || Math.abs(edge - y) < Math.abs(edges[index] - y)) index = i;
            });
            var most = index > 0 ? Math.min(levels[index - 1] + 1, max - below) : 1;
            var least = index < levels.length ? levels[index] : 1;
            var wanted = level + Math.round((pointer.x - press.clientX) / STEP_PX);
            put(index, Math.max(least, Math.min(most, wanted)));
        }

        function edgeScroll() {
            frame = global.requestAnimationFrame(edgeScroll);
            var pane = scroller === doc.scrollingElement ? { top: 0, bottom: global.innerHeight } : scroller.getBoundingClientRect();
            var up = pane.top + EDGE_PX - pointer.y;
            var down = pointer.y - (pane.bottom - EDGE_PX);
            var by = up > 0 ? -up : down > 0 ? down : 0;
            if (!by) return;
            scroller.scrollTop += Math.max(-18, Math.min(16, by / 5));
            update();
        }

        /** @param {PointerEvent} e */
        function move(e) {
            if (e.pointerId !== press.pointerId) return;
            e.preventDefault();
            pointer = { x: e.clientX, y: e.clientY };
            update();
        }

        /** @param {boolean} keep */
        function finish(keep) {
            global.cancelAnimationFrame(frame);
            doc.removeEventListener('pointermove', move);
            doc.removeEventListener('pointerup', up);
            doc.removeEventListener('pointercancel', cancel);
            doc.removeEventListener('keydown', key, true);
            doc.documentElement.classList.remove('is-tree-dragging');

            var was = li.previousElementSibling === gap || li.nextElementSibling === gap;
            if (keep && !was && zone.isConnected) {
                gap.before(li);
            }
            gap.remove();
            li.classList.remove('is-lifted');

            var done = function () {
                copy.remove();
                row.classList.remove('is-landing');
            };
            var form = ns.formOf(li);
            if (keep && !was && form) ns.commit(form);

            if (calm()) { done(); return; }
            base = list.getBoundingClientRect();
            var to = row.getBoundingClientRect();
            row.classList.add('is-landing');
            var land = copy.animate(
                [{ transform: copy.style.transform, width: copy.style.width }, {
                    transform: 'translate(' + (to.left - base.left) + 'px,' + (to.top - base.top) + 'px)',
                    width: to.width + 'px',
                }],
                { duration: 180, easing: EASE, fill: 'forwards' }
            );
            land.onfinish = done;
            land.oncancel = done;
        }

        /** @param {PointerEvent} e */
        function up(e) { if (e.pointerId === press.pointerId) finish(true); }
        /** @param {PointerEvent} e */
        function cancel(e) { if (e.pointerId === press.pointerId) finish(false); }
        /** @param {KeyboardEvent} e */
        function key(e) {
            if (e.key !== 'Escape') return;
            e.preventDefault();
            e.stopPropagation();
            finish(false);
        }

        doc.addEventListener('pointermove', move);
        doc.addEventListener('pointerup', up);
        doc.addEventListener('pointercancel', cancel);
        doc.addEventListener('keydown', key, true);
        update();
        edgeScroll();
    }

    doc.addEventListener('pointerdown', function (e) {
        var ns = tree();
        var grip = e.target instanceof Element ? e.target.closest('.stree__grip') : null;
        var li = /** @type {HTMLElement|null} */ (grip && grip.closest('li[data-structure-item]'));
        var zone = li && li.closest('[data-structure-zone], [data-structure-socials]');
        var list = /** @type {HTMLElement|null} */ (li && li.closest('.stree__list'));
        if (!ns || !ns.parts.tree || !li || !zone || !list || e.button !== 0 || !e.isPrimary) return;
        if (list.querySelector('.is-lifted, .stree__float')) return;
        e.preventDefault();

        /** @param {PointerEvent} m */
        function watch(m) {
            if (m.pointerId !== e.pointerId || Math.hypot(m.clientX - e.clientX, m.clientY - e.clientY) < START_PX) return;
            stop();
            drag(
                /** @type {FluteStructureNs} */ (ns),
                /** @type {HTMLElement} */ (li),
                /** @type {HTMLElement} */ (list),
                /** @type {Element} */ (zone),
                e
            );
        }
        function stop() {
            doc.removeEventListener('pointermove', watch);
            doc.removeEventListener('pointerup', stop);
            doc.removeEventListener('pointercancel', stop);
        }
        doc.addEventListener('pointermove', watch);
        doc.addEventListener('pointerup', stop);
        doc.addEventListener('pointercancel', stop);
    });
})(window);
