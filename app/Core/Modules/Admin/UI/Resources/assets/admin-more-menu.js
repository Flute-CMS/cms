// @ts-check
/**
 * Record-header menu (`<x-admin::more-menu>`): closes on outside click, after a pick and on Esc; arrow keys move focus.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc) {
        return;
    }

    /**
     * Visible items of the panel itself: a nested [role=menu] (submenu) runs its own keys.
     * @param {Element} details @returns {HTMLElement[]}
     */
    function items(details) {
        return Array.prototype.slice.call(details.querySelectorAll('.flute-more__menu :is([role="menuitem"], [role="menuitemradio"], [role="menuitemcheckbox"])')).filter(function (/** @type {HTMLElement} */ el) {
            var own = el.closest('[role="menu"]');
            return (!own || own === el.closest('.flute-more__menu')) && el.getClientRects().length > 0;
        });
    }

    /** @param {Element|null} except */
    function closeAll(except) {
        doc.querySelectorAll('details.flute-more[open]').forEach(function (d) {
            if (d !== except) { d.removeAttribute('open'); }
        });
    }

    doc.addEventListener('click', function (e) {
        var t = e.target instanceof Element ? e.target : null;
        var menu = t && t.closest('details.flute-more');
        // A checkbox item is ticked several in a row: its menu stays open.
        closeAll(t && menu && (!t.closest('.flute-more__menu') || t.closest('[role="menuitemcheckbox"]')) ? menu : null);
    });

    doc.addEventListener('keydown', function (e) {
        var t = e.target instanceof Element ? e.target : null;
        var details = t && /** @type {HTMLDetailsElement|null} */ (t.closest('details.flute-more'));

        if (e.key === 'Escape') {
            var open = doc.querySelector('details.flute-more[open]');
            // Tells the modal's Esc handler this press was the menu's.
            if (open) { e.preventDefault(); }
            closeAll(null);
            var summary = open && open.querySelector('summary');
            if (summary instanceof HTMLElement) { summary.focus(); }
            return;
        }
        if (!details) { return; }

        if (t && t.tagName === 'SUMMARY' && (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown')) {
            details.classList.add('is-instant');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (details.open) {
                    var firstItem = items(details)[0];
                    if (firstItem) { firstItem.focus(); }
                } else {
                    details.setAttribute('open', '');
                }
            }
            return;
        }

        var list = items(details);
        var at = list.indexOf(/** @type {HTMLElement} */ (t));
        if (at === -1) { return; }
        var next = /** @type {Record<string, number>} */ ({ ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: list.length - 1 })[e.key];
        if (next === undefined) { return; }
        e.preventDefault();
        list[(next + list.length) % list.length].focus();
    });

        // Top-layer popover: no table, card or modal ancestor can clip it or paint over it.
    var GAP = 6;
    var EDGE = 8;
    var placeTries = new WeakMap();

    /** @param {Element} details */
    function panel(details) {
        var m = details.querySelector(':scope > .flute-more__menu');
        return m instanceof HTMLElement && typeof m.showPopover === 'function' && m.hasAttribute('popover') ? m : null;
    }

    /** @param {Element} details */
    function place(details) {
        var m = panel(details);
        var trigger = details.querySelector(':scope > summary');
        if (!m || !trigger) { return; }
        // The interface scale zooms the shell: rects and the viewport are measured after the zoom, the panel is placed before it.
        var zoom = global.Flute && details.parentElement ? global.Flute.zoomIn(details.parentElement) : 1;
        var rect = trigger.getBoundingClientRect();
        var r = { left: rect.left / zoom, right: rect.right / zoom, top: rect.top / zoom, bottom: rect.bottom / zoom };
        var w = m.offsetWidth;
        var h = m.offsetHeight;
        // Still unrendered (details content flipping): measure again next frame.
        var tries = (placeTries.get(m) || 0) + 1;
        placeTries.set(m, w ? 0 : tries);
        if (!w && tries < 10) {
            global.requestAnimationFrame(function () { place(details); });
            return;
        }
        var vw = doc.documentElement.clientWidth / zoom;
        var vh = global.innerHeight / zoom;
        // Right-aligned to the trigger; a trigger near the left edge of the
        // content column opens rightwards instead of sliding over the sidebar.
        var column = details.closest('.flute-shell__main, #flute-admin-overlay');
        var minLeft = column ? column.getBoundingClientRect().left / zoom + EDGE : EDGE;
        var left = r.right - w < minLeft ? r.left : r.right - w;
        left = Math.max(EDGE, Math.min(left, vw - w - EDGE));
        var up = r.bottom + GAP + h > vh - EDGE && r.top - GAP - h >= EDGE;
        var top = up ? r.top - GAP - h : Math.max(EDGE, Math.min(r.bottom + GAP, vh - h - EDGE));
        m.style.left = left + 'px';
        m.style.top = top + 'px';
        m.style.transformOrigin = (up ? 'bottom ' : 'top ') + (left + w >= r.right - 1 ? 'right' : 'left');
    }

    function placeOpen() {
        doc.querySelectorAll('details.flute-more[open]').forEach(place);
    }

    global.addEventListener('resize', placeOpen);
    doc.addEventListener('scroll', placeOpen, true);

    doc.addEventListener('toggle', function (e) {
        const d = e.target;
        if (!(d instanceof HTMLDetailsElement) || !d.classList.contains('flute-more')) { return; }
        var m = panel(d);
        if (!d.open) {
            d.classList.remove('is-instant');
            if (m && m.matches(':popover-open')) { m.hidePopover(); }
            return;
        }
        if (m) {
            if (!m.matches(':popover-open')) { m.showPopover(); }
            place(d);
            // The details slot may still be mid content-visibility flip on the
            // toggle tick (panel measures 0 wide): place again once laid out.
            global.requestAnimationFrame(function () { place(d); });
        }
        if (d.classList.contains('is-instant')) {
            // The top-layer panel takes focus only once laid out (a few frames on first open).
            var tries = 0;
            var focusFirst = function () {
                var first = items(d)[0];
                if (!first || !d.open) { return; }
                first.focus();
                if (doc.activeElement !== first && ++tries < 10) {
                    global.requestAnimationFrame(focusFirst);
                }
            };
            global.requestAnimationFrame(focusFirst);
        }
    }, true);
})(window);
