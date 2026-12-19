// @ts-check

(function () {
    'use strict';

    var htmx = window.htmx;
    if (!htmx) return;

    // A page that takes longer than this to bring its styles is drawn anyway.
    var STYLE_WAIT = 2000;

    // head-support adds the new page's stylesheets only after the swap, and a module's own <link>
    // inside #main starts loading once it is in the page: the content is drawn bare first. The
    // answer is held until those sheets are in, then htmx goes on as usual.
    /** @type {WeakSet<XMLHttpRequest>} */
    var stale = new WeakSet();
    /** @type {XMLHttpRequest|null} */
    var latest = null;

    /** @param {FluteThemeHtmxDetail | undefined} d */
    function isNavigation(d) {
        if (!d) return false;
        if (d.boosted || (d.requestConfig && d.requestConfig.boosted)) return true;
        return !!(d.target && d.target.id === 'main');
    }

    /** @param {HTMLLinkElement} link */
    function loaded(link) {
        return new Promise(function (resolve) {
            link.addEventListener('load', resolve, { once: true });
            link.addEventListener('error', resolve, { once: true });
        });
    }

    /**
     * Starts every stylesheet of the answer this page does not have yet. Each one loads under
     * media="print", so the page still shown does not change; the returned call turns them on.
     * @param {string} html
     * @returns {{ ready: Promise<unknown>, apply: () => void } | null}
     */
    function prepare(html) {
        // Only real elements of the answer: a <link> written inside a script or a text is not one.
        var doc = new DOMParser().parseFromString(html, 'text/html');
        /** @type {Set<string>} */
        var have = new Set();
        // A sheet held only by the old #main leaves with it, so the new page needs its own stand-in.
        document.querySelectorAll('link[rel~="stylesheet"]').forEach(function (l) {
            if (l instanceof HTMLLinkElement && l.sheet && !l.closest('#main')) have.add(l.href);
        });

        /** @type {Array<{ link: HTMLLinkElement, media: string|null }>} */
        var added = [];
        doc.querySelectorAll('link[rel~="stylesheet"]').forEach(function (found) {
            // The parser runs without scripts, so <noscript> fallbacks come out as elements too.
            if (!(found instanceof HTMLLinkElement) || found.closest('noscript')) return;
            var link = /** @type {HTMLLinkElement} */ (document.importNode(found, false));
            var media = link.getAttribute('media');
            if (media === 'print' || !link.getAttribute('href')) return;
            var href = new URL(link.getAttribute('href') || '', document.baseURI).href;
            if (have.has(href)) return;
            have.add(href);

            // A head link goes in as the very tag head-support will compare and keep; one from the
            // page body is a stand-in until its own tag has the sheet from cache.
            var copy = doc.head.contains(found) ? link : /** @type {HTMLLinkElement} */ (link.cloneNode());
            if (copy !== link) copy.setAttribute('data-nav-early', '');
            copy.media = 'print';
            document.head.appendChild(copy);
            added.push({ link: copy, media: media });
        });
        if (!added.length) return null;

        return {
            ready: Promise.race([
                Promise.all(added.map(function (a) { return loaded(a.link); })),
                new Promise(function (resolve) { setTimeout(resolve, STYLE_WAIT); }),
            ]),
            apply: function () {
                added.forEach(function (a) {
                    if (a.media === null) a.link.removeAttribute('media');
                    else a.link.media = a.media;
                });
            },
        };
    }

    // htmx sets xhr.onload before this event, and the prefetch answer calls it too.
    htmx.on('htmx:beforeRequest', function (evt) {
        var d = /** @type {FluteThemeHtmxEvent} */ (evt).detail;
        if (!d || !d.xhr || !isNavigation(d) || typeof d.xhr.onload !== 'function') return;
        var xhr = d.xhr;
        latest = xhr;
        var onload = d.xhr.onload;
        xhr.onload = function (event) {
            var styles = xhr.status === 200 ? prepare(String(xhr.responseText || '')) : null;
            if (!styles) return onload.call(xhr, event);
            var held = styles;
            held.ready.then(function () {
                // A newer click went out while these styles loaded: this answer must not cover it.
                if (latest !== xhr) stale.add(xhr);
                held.apply();
                onload.call(xhr, event);
            });
        };
    });

    htmx.on('htmx:beforeSwap', function (evt) {
        var d = /** @type {FluteThemeHtmxEvent} */ (evt).detail;
        if (d && d.xhr && stale.has(d.xhr)) d.shouldSwap = false;
    });

    // The stand-ins are not in the new head: head-support would drop them before the page's own
    // tags have their sheets.
    htmx.on('htmx:removingHeadElement', function (evt) {
        var el = /** @type {CustomEvent<{ headElement?: Element }>} */ (evt).detail.headElement;
        if (el && el.hasAttribute('data-nav-early')) evt.preventDefault();
    });

    htmx.on('htmx:afterSettle', function () {
        document.querySelectorAll('link[data-nav-early]').forEach(function (early) {
            if (!(early instanceof HTMLLinkElement)) return;
            var own = Array.prototype.find.call(document.body.querySelectorAll('link[rel~="stylesheet"]'), function (/** @type {HTMLLinkElement} */ l) {
                return l.href === early.href;
            });
            if (!own || own.sheet) {
                early.remove();
                return;
            }
            var drop = function () { early.remove(); };
            own.addEventListener('load', drop, { once: true });
            own.addEventListener('error', drop, { once: true });
        });
    });
})();
