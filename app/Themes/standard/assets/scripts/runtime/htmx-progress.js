// @ts-check

(function () {
    'use strict';

    // Only requests slower than the delay show the bar; the safety timeout kills a
    // spinner left behind by a request that never reports completion.
    var PROGRESS_DELAY = 200;
    // A navigation shows the bar almost at once, but a page answered from memory (prefetch.js,
    // ~40 ms) lands before it and never blinks it.
    var NAV_DELAY = 80;
    var SAFETY_TIMEOUT = 15000;

    /** @type {number|null} */
    var startTimer = null;
    /** @type {number|null} */
    var safetyTimer = null;
    var active = false;
    /** @type {Element|null} */
    var navLink = null;

    // Page navigation (boosted link / #main swap) answers the click at once: the
    // bar starts immediately, the clicked link shows it is working, and the page
    // dims a little if the response takes a while (CSS: html[data-navigating]).
    /** @param {FluteThemeHtmxEvent} event */
    function isNavigation(event) {
        var d = event && event.detail;
        if (!d) return false;
        if (d.boosted || (d.requestConfig && d.requestConfig.boosted)) return true;
        var target = d.target;
        return !!(target && target.id === 'main');
    }

    // A poll (hx-trigger="every …") refreshes a region in the background: the page-level bar
    // would blink on every tick, so polls never show it nor end a running one.
    /** @param {FluteThemeHtmxEvent} event */
    function isPoll(event) {
        var trigger = event && event.detail && event.detail.elt;
        return !!(trigger && trigger.getAttribute && /(^|,)\s*every\s/.test(trigger.getAttribute('hx-trigger') || ''));
    }

    function settleNavigation() {
        document.documentElement.removeAttribute('data-navigating');
        if (navLink) navLink.removeAttribute('data-nav-busy');
        navLink = null;
    }

    function done() {
        settleNavigation();
        clearTimeout(startTimer ?? undefined);
        startTimer = null;
        clearTimeout(safetyTimer ?? undefined);
        safetyTimer = null;
        active = false;
        if (typeof NProgress !== 'undefined') NProgress.done();
    }

    function kick() {
        startTimer = null;
        if (typeof NProgress === 'undefined') return;

        active = true;
        NProgress.start();
        clearTimeout(safetyTimer ?? undefined);
        safetyTimer = setTimeout(done, SAFETY_TIMEOUT);
    }

    /** @param {FluteThemeHtmxEvent|null} event @param {boolean} immediate @param {number} [delay] */
    function start(event, immediate, delay) {
        var trigger = event && event.detail && event.detail.elt;
        if (trigger && trigger.hasAttribute('data-noprogress')) return;
        if (startTimer || active) return;

        if (immediate) kick();
        else startTimer = setTimeout(kick, delay || PROGRESS_DELAY);
    }

    if (!htmx) return;

    htmx.on('htmx:beforeRequest', function (evt) {
        // A cancelled request never ends, so it must not start the bar either.
        if (evt.defaultPrevented) return;
        var event = /** @type {FluteThemeHtmxEvent} */ (evt);
        var trigger = event.detail && event.detail.elt;
        // A region that shows its own busy state opts out of the page-level feedback.
        if (trigger && trigger.closest && trigger.closest('[data-noprogress]')) return;
        if (isPoll(event)) return;
        if (isNavigation(event)) {
            var elt = event.detail.elt;
            navLink = elt && elt.closest ? elt.closest('a, button') : null;
            // Not aria-busy: its inline spinner widens the link and shifts the whole row.
            if (navLink) navLink.setAttribute('data-nav-busy', '');
            document.documentElement.setAttribute('data-navigating', '');
            start(event, false, NAV_DELAY);
            return;
        }
        start(event, false);
    });
    htmx.on('htmx:afterRequest', function (evt) {
        var event = /** @type {FluteThemeHtmxEvent} */ (evt);
        var trigger = event && event.detail && event.detail.elt;
        if (trigger && trigger.hasAttribute('data-noprogress')) return;
        if (isPoll(event)) return;
        done();
    });
    htmx.on('htmx:sendError', done);

    // Back/forward navigation has no beforeRequest — arm on popstate and history hits.
    window.addEventListener('popstate', function (event) {
        if (event.state && event.state.htmx) start(null, true);
    });
    htmx.on('htmx:historyCacheMiss', function () { start(null, true); });
    htmx.on('htmx:historyCacheHit', function () { start(null, true); });
    htmx.on('htmx:historyCacheMissLoadError', done);
    htmx.on('htmx:historyRestore', done);

    try {
        sessionStorage.removeItem('htmx-history-cache');
    } catch (e) { }

    window.FluteProgress = { start: function () { start(null, true); }, done: done };
})();
