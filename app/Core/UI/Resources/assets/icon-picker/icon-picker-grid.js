// @ts-check
/**
 * Icon picker grid: a virtual list of icon sections; only rows near the viewport are in the DOM.
 */
(function (global) {
    'use strict';

    var found = global.__fluteIcons;

    if (!found || found.grid) return;

    var ns = /** @type {FluteIconsNs} */ (found);

    var CELL_MIN = 76;
    var CELL_H = 68;
    var GAP = 4;
    var HEAD_H = 36;
    var OVERSCAN = 3;

    /**
     * @param {HTMLElement} scroller
     * @param {FluteIconGridHooks} hooks
     * @returns {FluteIconGrid}
     */
    ns.grid = function (scroller, hooks) {
        var inner = ns.el('div', 'flute-ip__canvas');
        scroller.appendChild(inner);
        scroller.setAttribute('role', 'listbox');
        scroller.tabIndex = 0;

        /** @typedef {{top: number, h: number, section?: FluteIconSection, start: number, len: number}} GridRow */
        /** @type {FluteIconSection[]} */
        var sections = [];
        /** @type {FluteIconItem[]} */
        var items = [];
        /** @type {GridRow[]} */
        var rows = [];      // {top, h, section?} or {top, h, start, len}
        /** @type {number[]} */
        var rowOf = [];
        var cols = 1;
        var cellW = CELL_MIN;
        var active = -1;
        /** @type {Map<number, HTMLElement>} */
        var shown = new Map();
        var frame = 0;
        var uid = 'fip' + Math.random().toString(36).slice(2, 8);

        function layout() {
            var width = scroller.clientWidth - 2 * GAP;
            cols = Math.max(1, Math.floor((width + GAP) / (CELL_MIN + GAP)));
            cellW = (width - GAP * (cols - 1)) / cols;
            rows = [];
            rowOf = [];
            var top = 0;
            var start = 0;
            sections.forEach(function (sec) {
                if (!sec.items.length) return;
                if (sec.title) {
                    rows.push(/** @type {GridRow} */ ({ top: top, h: HEAD_H, section: sec }));
                    top += HEAD_H;
                }
                for (var i = 0; i < sec.items.length; i += cols) {
                    var len = Math.min(cols, sec.items.length - i);
                    for (var k = 0; k < len; k++) rowOf[start + i + k] = rows.length;
                    rows.push({ top: top, h: CELL_H + GAP, start: start + i, len: len });
                    top += CELL_H + GAP;
                }
                start += sec.items.length;
            });
            inner.style.height = top + GAP + 'px';
            shown.forEach(function (node) { node.remove(); });
            shown.clear();
        }

        /** @param {number} i */
        function cell(i) {
            var item = items[i];
            var b = /** @type {HTMLButtonElement} */ (ns.el('button', 'flute-ip__cell'));
            b.type = 'button';
            b.tabIndex = -1;
            b.id = uid + '-' + i;
            b.setAttribute('role', 'option');
            b.setAttribute('data-i', String(i));
            b.setAttribute('data-key', item.key);
            b.setAttribute('aria-selected', i === active ? 'true' : 'false');
            b.title = item.key;
            var label = ns.label(item);
            b.setAttribute('aria-label', label);
            var art = ns.el('span', 'flute-ip__art');
            var svg = ns.svg(item.key);
            if (svg) art.appendChild(svg);
            else art.classList.add('is-pending');
            b.append(art, ns.el('span', 'flute-ip__name', label));
            b.style.width = cellW + 'px';
            return b;
        }

        /** @param {number} r */
        function build(r) {
            var row = rows[r];
            var node = ns.el('div', row.section ? 'flute-ip__section' : 'flute-ip__row');
            node.style.transform = 'translateY(' + row.top + 'px)';
            if (row.section) {
                node.setAttribute('role', 'presentation');
                node.appendChild(ns.el('span', 'flute-ip__section-title', row.section.title));
                if (row.section.note) node.appendChild(ns.el('span', 'flute-ip__section-note', row.section.note));
                return node;
            }
            node.setAttribute('role', 'presentation');
            node.style.gap = GAP + 'px';
            /** @type {string[]} */
            var want = [];
            for (var i = row.start; i < row.start + row.len; i++) {
                node.appendChild(cell(i));
                if (ns.svg(items[i].key) === null) want.push(items[i].key);
            }
            if (want.length) ns.want(want);
            return node;
        }

        function paint() {
            frame = 0;
            var top = scroller.scrollTop;
            var bottom = top + scroller.clientHeight;
            var pad = OVERSCAN * (CELL_H + GAP);
            var keep = new Set();
            for (var r = 0; r < rows.length; r++) {
                var row = rows[r];
                if (row.top + row.h < top - pad) continue;
                if (row.top > bottom + pad) break;
                keep.add(r);
                if (!shown.has(r)) {
                    var node = build(r);
                    shown.set(r, node);
                    inner.appendChild(node);
                }
            }
            shown.forEach(function (node, r) {
                if (!keep.has(r)) {
                    node.remove();
                    shown.delete(r);
                }
            });
        }

        function schedule() {
            if (!frame) frame = global.requestAnimationFrame(paint);
        }

        /** @param {number} i */
        function option(i) {
            return scroller.querySelector('#' + uid + '-' + i);
        }

        /** @param {number} i */
        function reveal(i) {
            var row = rows[rowOf[i]];
            if (!row) return;
            var prev = rows[rowOf[i] - 1];
            var top = prev && prev.section ? prev.top : row.top;
            if (top < scroller.scrollTop) scroller.scrollTop = top;
            else if (row.top + row.h > scroller.scrollTop + scroller.clientHeight) {
                scroller.scrollTop = row.top + row.h - scroller.clientHeight + GAP;
            }
            paint();
        }

        /** @param {number} i @param {boolean} [quiet] */
        function setActive(i, quiet) {
            if (i < 0 || i >= items.length) return;
            var old = option(active);
            if (old) old.setAttribute('aria-selected', 'false');
            active = i;
            reveal(i);
            var now = option(i);
            if (now) now.setAttribute('aria-selected', 'true');
            scroller.setAttribute('aria-activedescendant', uid + '-' + i);
            if (!quiet) hooks.onActive(items[i]);
        }

        /**
         * Same column in the row `delta` icon rows away (headers skipped).
         * @param {number} delta
         */
        function vertical(delta) {
            if (active < 0) return 0;
            var r = rowOf[active];
            var col = active - rows[r].start;
            var step = delta > 0 ? 1 : -1;
            var left = Math.abs(delta);
            var target = r;
            for (var k = r + step; k >= 0 && k < rows.length && left > 0; k += step) {
                if (rows[k].section) continue;
                target = k;
                left--;
            }
            if (target === r) return delta < 0 ? -1 : active;
            return rows[target].start + Math.min(col, rows[target].len - 1);
        }

        scroller.addEventListener('scroll', schedule, { passive: true });

        // Tabbing in lands on an option, so focus always shows as the selection ring.
        scroller.addEventListener('focus', function () {
            if (active < 0 && items.length) setActive(0);
        });

        scroller.addEventListener('click', function (e) {
            var b = e.target instanceof Element ? e.target.closest('.flute-ip__cell') : null;
            if (b) setActive(Number(b.getAttribute('data-i')));
        });
        scroller.addEventListener('dblclick', function (e) {
            var b = e.target instanceof Element ? e.target.closest('.flute-ip__cell') : null;
            if (b) hooks.onPick(items[Number(b.getAttribute('data-i'))]);
        });

        scroller.addEventListener('keydown', function (e) {
            if (e.altKey || e.ctrlKey || e.metaKey) return;
            var page = Math.max(1, Math.floor(scroller.clientHeight / (CELL_H + GAP)) - 1);
            var next = null;
            switch (e.key) {
                case 'ArrowRight': next = Math.min(items.length - 1, active + 1); break;
                case 'ArrowLeft': next = Math.max(0, active - 1); break;
                case 'ArrowDown': next = active < 0 ? 0 : vertical(1); break;
                case 'ArrowUp': next = vertical(-1); break;
                case 'PageDown': next = vertical(page); break;
                case 'PageUp': next = Math.max(0, vertical(-page)); break;
                case 'Home': next = 0; break;
                case 'End': next = items.length - 1; break;
                case 'Enter':
                    if (active >= 0) {
                        e.preventDefault();
                        hooks.onPick(items[active]);
                    }
                    return;
                default:
                    if (e.key.length === 1 && e.key !== ' ') hooks.onType();
                    return;
            }
            e.preventDefault();
            if (next === -1) hooks.onEscapeUp();
            else if (next !== null) setActive(next);
        });

        var unlisten = ns.onSvg(function (keys) {
            var set = new Set(keys);
            scroller.querySelectorAll('.flute-ip__art.is-pending').forEach(function (art) {
                var b = art.parentElement;
                var key = b ? b.getAttribute('data-key') : '';
                if (!key || !set.has(key)) return;
                var svg = ns.svg(key);
                art.classList.remove('is-pending');
                if (svg) art.appendChild(svg);
                else art.classList.add('is-missing');
            });
        });

        var lastWidth = 0;
        var ro = new global.ResizeObserver(function () {
            if (scroller.clientWidth === lastWidth) return;
            lastWidth = scroller.clientWidth;
            layout();
            paint();
        });
        ro.observe(scroller);

        return {
            /** @param {FluteIconSection[]} next @param {string} [activeKey] */
            set: function (next, activeKey) {
                sections = next;
                items = [];
                sections.forEach(function (s) { items.push.apply(items, s.items); });
                active = -1;
                scroller.removeAttribute('aria-activedescendant');
                layout();
                scroller.scrollTop = 0;
                var at = activeKey ? items.findIndex(function (it) { return it.key === activeKey; }) : -1;
                paint();
                if (at >= 0) setActive(at, true);
            },
            first: function () { if (items.length) setActive(0); },
            activeItem: function () { return active >= 0 ? items[active] : null; },
            focus: function () { scroller.focus({ preventScroll: true }); },
            size: function () { return items.length; },
            destroy: function () {
                ro.disconnect();
                unlisten();
                if (frame) global.cancelAnimationFrame(frame);
            },
        };
    };
})(window);
