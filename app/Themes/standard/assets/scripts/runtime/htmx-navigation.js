// @ts-check

(function () {
    'use strict';

    /** @param {Element} el */
    function stripTransition(el) {
        var swap = el.getAttribute('hx-swap') || '';
        if (!swap.includes('transition:true')) return;

        el.setAttribute('hx-swap', swap.replace(/\s*transition:true/g, ''));
    }

    // Gecko freezes the whole screen into one snapshot for the swap and paints fixed canvases over it,
    // so the header and sidebar blink with every page; a plain swap there changes only #main.
    function viewTransitionsUsable() {
        return typeof document.startViewTransition === 'function' && !/\bGecko\/\d/.test(navigator.userAgent);
    }

    function dropUnsupportedViewTransitions() {
        if (viewTransitionsUsable()) return;

        document.querySelectorAll('[hx-swap*="transition:true"]').forEach(stripTransition);
        htmx?.on('htmx:afterProcessNode', function (evt) {
            var el = /** @type {FluteThemeHtmxEvent} */ (evt).detail.elt;
            if (el && typeof el.getAttribute === 'function') stripTransition(el);
        });
    }

    // htmx starts a view transition per swap and drops the handle: a click during one aborts it (an unhandled rejection) and two pages briefly share `main-content`.
    function serializeViewTransitions() {
        if (typeof document.startViewTransition !== 'function') return;

        var start = document.startViewTransition.bind(document);
        /** @type {ViewTransition | null} */
        var active = null;
        var quiet = function () {};
        document.startViewTransition = /** @type {typeof document.startViewTransition} */ (function (update) {
            if (active) active.skipTransition();
            var transition = start(update);
            active = transition;
            transition.ready.catch(quiet);
            transition.updateCallbackDone.catch(quiet);
            transition.finished.catch(quiet).then(function () {
                if (active === transition) active = null;
            });
            return transition;
        });
    }

    /** @param {Element|null|undefined} target */
    function isMainTarget(target) {
        return !!target && !!target.tagName && target.tagName.toLowerCase() === 'main';
    }

    // Boosted profile links inherit `hx-target="#main"` but not `hx-select`, so a full
    // profile document would be swapped into #main. Pin the selection to #main.
    /** @param {Element|null} link */
    function pinProfileSelect(link) {
        if (!link || link.tagName?.toLowerCase() !== 'a') return;

        var href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;

        try {
            var url = new URL(href, window.location.origin);
            if (url.origin !== window.location.origin || !url.pathname.startsWith('/profile/')) return;
        } catch (e) {
            return;
        }

        var target = link.getAttribute('hx-target') || link.closest('[hx-target]')?.getAttribute('hx-target') || null;
        var boost = link.getAttribute('hx-boost') || link.closest('[hx-boost]')?.getAttribute('hx-boost') || null;
        var isBoosted = boost === '' || boost === 'true';

        if (target === '#main' && isBoosted && !link.getAttribute('hx-select')) {
            link.setAttribute('hx-select', '#main');
        }
    }

    /** @param {Node|null|undefined} root */
    function scanProfileLinks(root) {
        if (!root) return;

        if (root instanceof Element && root.matches('a[href]')) pinProfileSelect(root);
        /** @type {Partial<ParentNode>} */ (root).querySelectorAll?.('a[href]').forEach(pinProfileSelect);
    }

    // Marks the page as arrived once its blocks have risen in; the theme plays the entry only before that.
    function settleEntry() {
        var main = document.getElementById('main');
        if (!main) return;
        var page = main;
        var rising = page.getAnimations({ subtree: true }).filter(function (a) {
            return a instanceof CSSAnimation && a.animationName === 'flute-rise';
        });
        if (!rising.length) return void page.setAttribute('data-entered', '');
        // A block swapped in mid-entry rises too, so look again instead of cutting it short.
        Promise.allSettled(rising.map(function (a) { return a.finished; })).then(settleEntry);
    }

    dropUnsupportedViewTransitions();
    settleEntry();
    serializeViewTransitions();
    scanProfileLinks(document);

    document.addEventListener('click', function (event) {
        var link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (link) pinProfileSelect(link);
    }, true);

    document.body.addEventListener('htmx:load', function (event) {
        scanProfileLinks(/** @type {FluteThemeHtmxEvent} */ (event).detail?.elt || /** @type {Node|null} */ (event.target));
    });

    if (!htmx) return;

    // Short pages leave blank space when the swap keeps the old scroll offset.
    htmx.on('htmx:beforeSwap', function (evt) {
        var event = /** @type {FluteThemeHtmxEvent} */ (evt);
        if (isMainTarget(event.detail && event.detail.target)) {
            window.scrollTo({ top: 0, behavior: 'instant' });
        }
    });

    // A menu link shows as the current page at the press, not when the answer is drawn; a
    // failed request puts the mark back on the page the visitor stayed on.
    htmx.on('htmx:beforeRequest', function (evt) {
        var event = /** @type {FluteThemeHtmxEvent} */ (evt);
        var elt = event.detail && event.detail.elt;
        if (!(elt instanceof HTMLAnchorElement) || !isMainTarget(event.detail.target)) return;
        // A link an owner typed may lead to a file: its bytes must never be drawn as a page.
        if (/\.[a-z0-9]{2,5}$/i.test(elt.pathname) && !/\.(html?|php)$/i.test(elt.pathname)) {
            evt.preventDefault();
            window.location.assign(elt.href);
            return;
        }
        if (!elt.closest('[data-nav-link], .navbar-dropdown__items, .sidebar-nav__nav')) return;
        window.FluteNavActive?.mark(elt.pathname);
    });
    ['htmx:responseError', 'htmx:sendError', 'htmx:timeout'].forEach(function (name) {
        htmx.on(name, function () {
            window.FluteNavActive?.mark(window.location.pathname);
        });
    });

    // History-restore swaps carry no detail.target / detail.pathInfo — guard every read.
    htmx.on('htmx:historyRestore', settleEntry);
    htmx.on('htmx:afterSwap', function (evt) {
        settleEntry();
        var event = /** @type {FluteThemeHtmxEvent} */ (evt);
        var target = event.detail && event.detail.target;
        if (!isMainTarget(target)) return;

        var pathInfo = event.detail.pathInfo;
        window.FluteNavActive?.mark((pathInfo && pathInfo.requestPath) || '/');
    });

    htmx.on('htmx:historyRestore', function () {
        window.scrollTo({ top: 0, behavior: 'instant' });
        window.FluteNavActive?.mark(new URL(window.location.href).pathname || '/');
    });

    // A restored entry that now answers 404/401 or redirects leaves the OLD content
    // under the NEW url — reload so page and address bar match.
    htmx.on('htmx:historyCacheMissLoadError', function () {
        window.location.reload();
    });
})();
