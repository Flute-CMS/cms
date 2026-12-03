// @ts-check
/** ⌘K palette helpers with no palette state: recent admin pages from this browser, surface opening and link navigation. */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.FluteAdminPalette) {
        return;
    }

    var RECENTS_KEY = 'flute-admin-recents';

    /** @returns {{ href: string, label: string }[]} */
    function readRecents() {
        try {
            var raw = JSON.parse(global.localStorage.getItem(RECENTS_KEY) || '[]');
            return (Array.isArray(raw) ? raw : []).filter(function (i) {
                // Only admin paths are ever stored (shell-product-trail.js); anything else in storage is not a link to follow.
                return i && typeof i.href === 'string' && typeof i.label === 'string' && i.href.indexOf('/admin') === 0
                    && i.href !== global.location.pathname;
            }).slice(0, 5);
        } catch (err) {
            return [];
        }
    }

    /** @param {string} id @param {string|null} record */
    function openSurface(id, record) {
        /** @type {FluteAdminSurfacePayload} */
        var detail = { id: id, type: 'modal' };
        if (record) { detail.record = record; }
        doc.body.dispatchEvent(new CustomEvent('flute:surface.open', { detail: detail }));
    }

    /** location.assign / window.open run a `javascript:` URL: only http(s) links are followed. @param {string} href */
    function isWebLink(href) {
        try {
            return /^https?:$/.test(new URL(href, global.location.href).protocol);
        } catch (err) {
            return false;
        }
    }

    /** @param {string} hash */
    function fireHash(hash) {
        // Tab deep links listen to hashchange; the same hash again fires nothing.
        if (global.location.hash === hash) {
            global.dispatchEvent(new HashChangeEvent('hashchange'));
        } else {
            global.location.hash = hash;
        }
    }

    /** Swap the screen like the sidebar does (htmx into #screen-container). */
    /** @param {string} href */
    function navigate(href) {
        var hx = /** @type {any} */ (global).htmx;
        if (!hx || !doc.getElementById('screen-container')) { return false; }
        /** @type {URL} */
        var url;
        try { url = new URL(href, global.location.href); } catch (err) { return false; }
        if (url.origin !== global.location.origin) { return false; }
        var target = url.pathname + url.search;
        if (target === global.location.pathname + global.location.search) {
            if (!url.hash) { return false; }
            fireHash(url.hash);
            return true;
        }
        if (url.hash) {
            var settle = function () {
                doc.body.removeEventListener('htmx:afterSettle', settle);
                global.history.replaceState(null, '', target + url.hash);
                fireHash(url.hash);
            };
            doc.body.addEventListener('htmx:afterSettle', settle);
        }
        // A throwaway hx link, so htmx owns history (push, snapshot, back button).
        var a = doc.createElement('a');
        a.href = target;
        a.hidden = true;
        a.setAttribute('hx-get', target);
        a.setAttribute('hx-target', '#screen-container');
        a.setAttribute('hx-swap', 'outerHTML show:window:top');
        a.setAttribute('hx-push-url', 'true');
        a.addEventListener('htmx:afterRequest', function () { a.remove(); });
        doc.body.appendChild(a);
        try {
            hx.process(a);
        } catch (err) {
            a.remove();
            return false;
        }
        a.click();
        return true;
    }

    global.__fluteAdminPalette = { readRecents: readRecents, openSurface: openSurface, isWebLink: isWebLink, navigate: navigate };
})(window);
