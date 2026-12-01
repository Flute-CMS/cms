// @ts-check
/** Admin tables runtime: horizontal tab strips wider than their column — the edge that hides tabs fades, a mouse wheel scrolls the strip, and a step button at that edge pages it. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    var STRIPS = '.flute-list-tabs:not(:has(> .flute-list-tabs__scroll)), .flute-list-tabs__scroll, .flute-tabs__list';

    /** @param {HTMLElement} strip */
    function markOverflow(strip) {
        var max = strip.scrollWidth - strip.clientWidth;
        var start = strip.scrollLeft > 2;
        var end = strip.scrollLeft < max - 2;
        var edge = max <= 2 ? '' : start && end ? 'both' : start ? 'start' : end ? 'end' : '';
        if (edge) {
            strip.setAttribute('data-overflow', edge);
        } else {
            strip.removeAttribute('data-overflow');
        }
    }

    // A wheel has no horizontal axis: over a strip that overflows it scrolls the strip, and the page once the strip is at its end.
    /** @param {WheelEvent} e */
    function wheelStrip(e) {
        var strip = /** @type {HTMLElement} */ (e.currentTarget);
        var max = strip.scrollWidth - strip.clientWidth;
        if (max <= 2 || e.ctrlKey || Math.abs(e.deltaX) >= Math.abs(e.deltaY)) {
            return;
        }
        var next = Math.max(0, Math.min(max, strip.scrollLeft + e.deltaY));
        if (next === strip.scrollLeft) {
            return;
        }
        e.preventDefault();
        strip.scrollTo({ left: next, behavior: 'instant' });
    }

    function initStrips() {
        /** @type {WeakSet<Element>} */
        var bound = new WeakSet();
        var resized = 'ResizeObserver' in global
            ? new ResizeObserver(function (entries) {
                entries.forEach(function (entry) {
                    markOverflow(/** @type {HTMLElement} */ (entry.target));
                });
            })
            : null;

        function bindStrips() {
            /** @type {NodeListOf<HTMLElement>} */ (doc.querySelectorAll(STRIPS)).forEach(function (strip) {
                markOverflow(strip);
                if (bound.has(strip)) {
                    return;
                }
                bound.add(strip);
                strip.addEventListener('wheel', wheelStrip, { passive: false });
                strip.addEventListener('scroll', function () {
                    markOverflow(strip);
                }, { passive: true });
                if (resized) {
                    resized.observe(strip);
                }
            });
        }

        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var step = hit && hit.closest && hit.closest('[data-flute-strip-step]');
            var strip = step && step.parentElement && step.parentElement.querySelector('.flute-list-tabs__scroll');
            if (!step || !strip) {
                return;
            }
            strip.scrollBy({
                left: (step.getAttribute('data-flute-strip-step') === 'prev' ? -0.8 : 0.8) * strip.clientWidth,
                behavior: global.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
            });
        });

        bindStrips();
        doc.body.addEventListener('htmx:afterSettle', bindStrips);
        doc.body.addEventListener('flute:admin.component.reloaded', bindStrips);
    }

    ns.initStrips = initStrips;
})(window);
