// @ts-check
/**
 * The divider between two columns: a handle in the gap of a two-column row under the pointer (or around
 * the selection). The columns follow the pointer while it is dragged and glide to the nearest of the
 * row's ratios on release, which sends `ratio {doc, id, ratio}`. Esc puts the old ratio back. Any other
 * change of a row's tracks (inspector, undo) glides the same way after its repaint.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.split) return;

    var ROW = '[data-fs-block="layout.row"]';
    // The left column's share → the row's `ratio` setting.
    /** @type {Record<string, string>} */
    var RATIOS = { 30: '30-70', 40: '40-60', 50: 'even', 60: '60-40', 70: '70-30' };
    var WIDTH = 20;
    // How close to a ratio, in points of the row's width, the divider sticks to it.
    var MAGNET = 2.5;
    var calm = global.matchMedia('(prefers-reduced-motion: reduce)');

    /** @type {Element | null} */
    var row = null;
    /** @type {{ grid: Element, from: string, now: string } | null} */
    var drag = null;
    var handle = document.createElement('div');
    var share = document.createElement('span');

    handle.className = 'studio-ov__split';
    handle.hidden = true;
    handle.setAttribute('data-studio-ui', '');
    handle.setAttribute('role', 'separator');
    handle.setAttribute('aria-orientation', 'vertical');
    handle.setAttribute('aria-label', C.config.text['split.tip'] || '');
    handle.setAttribute('data-tip', C.config.text['split.tip'] || '');
    handle.appendChild(document.createElement('i'));
    handle.appendChild(share);
    C.overlay.layer.appendChild(handle);
    C.tip.attach(handle);

    /** @param {Element} el @returns {Element[]} the row's own columns, as drawn */
    function columns(el) {
        return Array.prototype.filter.call(el.querySelectorAll('[data-fs-id]'), function (/** @type {Element} */ child) {
            return child.parentElement && child.parentElement.closest('[data-fs-id]') === el;
        });
    }

    /** @param {Element} el the row block @returns {Element} the element that carries `data-fs-ratio` */
    function gridOf(el) {
        return el.matches('[data-fs-ratio]') ? el : el.querySelector('[data-fs-ratio]') || el;
    }

    /** @param {string} ratio */
    function words(ratio) {
        var left = Object.keys(RATIOS).filter(function (key) { return RATIOS[key] === ratio; })[0] || '50';

        return left + ' / ' + (100 - Number(left));
    }

    function place() {
        var cols = row && row.isConnected ? columns(row) : [];
        var a = cols.length === 2 ? C.overlay.rect(cols[0]) : null;
        var b = a ? C.overlay.rect(cols[1]) : null;

        // Two columns side by side only: on a phone they are stacked and there is nothing to divide.
        if (!row || !a || !b || b.left < a.right - 1) {
            handle.hidden = true;
            return;
        }

        var all = C.overlay.rect(row);

        handle.hidden = false;
        handle.style.height = all.height + 'px';
        handle.style.transform = 'translate(' + ((a.right + b.left) / 2 - WIDTH / 2) + 'px,' + all.top + 'px)';
        share.textContent = words(drag ? drag.now : gridOf(row).getAttribute('data-fs-ratio') || 'even');
    }

    document.addEventListener('studio:overlay-layout', function (event) {
        if (drag) return place();

        var sel = C.overlay.selection();
        var near = /** @type {CustomEvent} */ (event).detail.hover || (sel ? C.overlay.find(sel.doc, sel.id) : null);
        var found = near instanceof Element ? near.closest(ROW) : null;
        var doc = found ? C.guard.docOf(found) : null;

        // The pointer on the handle is over no block: the row stays.
        if (!found && handle.matches(':hover')) return place();
        row = doc && doc.indexOf('zone:shell.') !== 0 ? found : null;
        place();
    });

    /** @param {Element} grid @returns {string} the column tracks as laid out, in px */
    function tracks(grid) {
        return getComputedStyle(grid).gridTemplateColumns;
    }

    /** @param {Element} grid @param {string} from */
    function glide(grid, from) {
        // Read before the animation starts: a running one answers its own frame.
        var to = tracks(grid);

        if (calm.matches || from === to || from.split(' ').length !== to.split(' ').length || !(grid instanceof HTMLElement)) return to;
        grid.animate([{ gridTemplateColumns: from }, { gridTemplateColumns: to }], { duration: C.overlay.ms('--studio-ov-dur-settle'), easing: C.overlay.ease('--studio-ov-ease-move') });

        return to;
    }

    // Any change of a row's tracks glides — the inspector's ratio, undo, a column added — not only the divider:
    // the tracks before a repaint are kept per row and compared after it.
    /** @type {Record<string, string>} */
    var before = {};
    function remember() {
        before = {};
        document.querySelectorAll(ROW).forEach(function (el) { before[el.getAttribute('data-fs-id') || ''] = tracks(gridOf(el)); });
    }
    document.addEventListener('studio:zone-painted', function () {
        /** @type {Record<string, string>} */
        var now = {};

        document.querySelectorAll(ROW).forEach(function (el) {
            var id = el.getAttribute('data-fs-id') || '';

            now[id] = before[id] ? glide(gridOf(el), before[id]) : tracks(gridOf(el));
        });
        before = now;
    });
    remember();

    /** @param {string} ratio back to the stylesheet's own tracks */
    function settle(ratio) {
        if (!drag) return;

        var grid = /** @type {HTMLElement} */ (drag.grid);
        var from = tracks(grid);

        grid.style.gridTemplateColumns = grid.style.gridAutoFlow = grid.style.minHeight = '';
        grid.setAttribute('data-fs-ratio', ratio);
        if (row) before[row.getAttribute('data-fs-id') || ''] = glide(grid, from);
        handle.classList.remove('is-held');
        document.documentElement.classList.remove('studio-splitting');
        drag = null;
        place();
    }

    handle.addEventListener('pointerdown', function (event) {
        if (event.button !== 0 || !row) return;
        event.preventDefault();
        handle.setPointerCapture(event.pointerId);
        var grid = gridOf(row);
        var from = grid.getAttribute('data-fs-ratio') || 'even';

        drag = { grid: grid, from: from, now: from };
        // Text re-wraps as the columns move: the row may grow, but the page under it must not jump up and back.
        /** @type {HTMLElement} */ (grid).style.minHeight = grid.getBoundingClientRect().height + 'px';
        handle.classList.add('is-held');
        document.documentElement.classList.add('studio-splitting');
        C.tip.hide();
    });

    // The columns follow the pointer freely; the ratio they will snap to is the nearest step.
    handle.addEventListener('pointermove', function (event) {
        if (!drag || !row) return;

        var all = C.overlay.rect(row);
        var left = Math.max(30, Math.min(70, ((event.clientX - all.left) / all.width) * 100));
        var step = Math.round(left / 10) * 10;
        var grid = /** @type {HTMLElement} */ (drag.grid);

        // Near a ratio the columns hold it: what is on screen at release is what gets saved.
        if (Math.abs(left - step) < MAGNET) left = step;
        grid.style.gridAutoFlow = 'row';
        grid.style.gridTemplateColumns = 'minmax(0, ' + left + 'fr) minmax(0, ' + (100 - left) + 'fr)';
        drag.now = RATIOS[step];
        place();
    });

    handle.addEventListener('pointerup', function () {
        var done = drag;

        if (!done || !row) return;
        settle(done.now);
        if (done.now !== done.from) C.bridge.send('ratio', { doc: C.guard.docOf(row), id: row.getAttribute('data-fs-id') || '', ratio: done.now });
    });

    // Also a cancel or a capture lost to the window going away; a normal release has cleared `drag` already.
    handle.addEventListener('lostpointercapture', function () {
        if (drag) settle(drag.from);
    });

    global.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !drag) return;
        event.stopImmediatePropagation();
        settle(drag.from);
    }, true);

    C.split = {};
})(window);
