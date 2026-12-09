// @ts-check
/**
 * flute-ui chunk: htmx hooks (wire CSRF, <main> retarget, morphing GET swaps, polled-fragment ETags,
 * head tag replacement) and the shared-element view transition.
 */
(function (global) {
    'use strict';

    if (global.FluteUI && global.FluteUI.__version) {
        return;
    }

    var ui = (global.__fluteUiParts = global.__fluteUiParts || /** @type {FluteUiParts} */ ({}));
    var doc = global.document;
    var csrfToken = ui.csrfToken;
    var wireUrl = ui.wireUrl;
    var cssEscape = ui.cssEscape;
    var applyTriggerHeader = ui.applyTriggerHeader;

    /** @type {Record<string, string>} ETag of the last body shown, by polled fragment address */
    var etags = {};

    /** @param {string} path */
    function isWire(path) {
        var wire = new global.URL(wireUrl(), global.location.href).pathname;
        return new global.URL(String(path), global.location.href).pathname === wire;
    }

    /**
     * The address of a polled wire fragment this htmx event is about; '' for any other request.
     * @param {any} event
     * @returns {string}
     */
    function polled(event) {
        var d = event && event.detail;
        var elt = d && d.elt;
        var path = d && d.xhr && d.pathInfo && (d.pathInfo.finalRequestPath || d.pathInfo.requestPath);
        if (!path || !elt || !elt.getAttribute || !/\bevery\b/.test(elt.getAttribute('hx-trigger') || '')) return '';
        return isWire(path) ? String(path) : '';
    }

    /**
     * The one-per-page head tags, as a selector of the tag already in place.
     * @param {Element} tag
     */
    function headKey(tag) {
        var name = tag.nodeName.toLowerCase();
        if (name === 'title') return 'title';
        if (name === 'link' && tag.getAttribute('rel') === 'canonical') return 'link[rel="canonical"]';
        if (name === 'link' && tag.getAttribute('rel') === 'alternate' && tag.hasAttribute('hreflang')) {
            return 'link[rel="alternate"][hreflang="' + cssEscape(tag.getAttribute('hreflang') || '') + '"]';
        }
        if (name !== 'meta') return '';
        var by = tag.hasAttribute('name') ? 'name' : tag.hasAttribute('property') ? 'property' : '';
        return by ? 'meta[' + by + '="' + cssEscape(tag.getAttribute(by) || '') + '"]' : '';
    }

    function bindHtmx() {
        // CSRF for htmx → /wire only (legacy live endpoints keep their own envelope).
        doc.body.addEventListener('htmx:configRequest', function (e) {
            var d = e && /** @type {CustomEvent<FluteUiHtmxDetail>} */ (e).detail;
            if (!d || !d.path || !isWire(d.path)) return;
            var token = csrfToken();
            if (token && d.headers) {
                d.headers['X-CSRF-Token'] = token;
            }
            if (d.headers) d.headers['X-Wire-Accept'] = 'body';
        });

        // A page answers htmx with its <main> alone. With no target element (a boost or an
        // HX-Location without hx-target) htmx draws that over <body> and the page loses its
        // header and footer, so such an answer replaces #main, as the navbar's boosts do.
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var d = /** @type {CustomEvent} */ (e).detail;
            var main = doc.getElementById('main');
            if (!d || d.target !== doc.body || !main || typeof d.serverResponse !== 'string') return;
            if (!/<main\b[^>]*\bid=["']?main\b/.test(d.serverResponse)) return;
            d.target = main;
            d.swapOverride = 'outerHTML transition:true';
        });

        // A GET that redraws the element it targets (a list after a filter, the next page of a feed,
        // a tab, a polled panel) morphs it in place: focus, scroll, typed text and open menus stay.
        // A page swap (#main), a load into a different box and `data-no-morph` keep a plain swap.
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var d = /** @type {CustomEvent} */ (e).detail;
            var target = d && d.target;
            var rc = d && d.requestConfig;
            if (!target || !target.id || target.id === 'main' || !rc || String(rc.verb).toLowerCase() !== 'get') return;
            if (!global.Idiomorph || typeof d.serverResponse !== 'string' || /\/live(?:[/?]|$)/.test(String(rc.path || ''))) return;
            var from = /** @type {Element | null} */ (rc.elt && rc.elt.closest ? rc.elt : null);
            if (target.closest('[data-no-morph]') || (from && from.closest('[data-no-morph]'))) return;
            var own = from ? from.closest('[hx-swap],[data-hx-swap]') : null;
            var spec = String(d.swapOverride || (own && (own.getAttribute('hx-swap') || own.getAttribute('data-hx-swap'))) || 'innerHTML');
            if (/^morph(?::|\s|$)/.test(spec)) return void holdOpen(target);
            if (!/^outerHTML(?:\s|$)/.test(spec)) return;
            if (d.serverResponse.indexOf('id="' + target.id + '"') === -1 && d.serverResponse.indexOf("id='" + target.id + "'") === -1) return;
            // Another page drawn into a shell's box (an admin screen) is a navigation, not a refresh.
            var to = d.pathInfo && (d.pathInfo.requestPath || d.pathInfo.finalRequestPath);
            if (to && new global.URL(String(to), global.location.href).pathname !== global.location.pathname) return;
            // A field the visitor changed while the request was out keeps the new value; a link (a
            // reset, a page) asks for the server's state, fields included.
            var keep = !(from && from.tagName === 'A');
            d.swapOverride = 'morph:{"morphStyle":"outerHTML","keepDirtyValues":' + keep + '}' + spec.slice('outerHTML'.length);
            holdOpen(target);
        });

        // A target named closer than the select it would inherit loads something else, and the outer
        // box's select would cut that answer down to nothing.
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var d = /** @type {CustomEvent} */ (e).detail;
            var from = /** @type {Element | null} */ (d && d.requestConfig && d.requestConfig.elt);
            if (!from || !from.closest || d.selectOverride) return;
            var target = from.closest('[hx-target],[data-hx-target]');
            var select = from.closest('[hx-select],[data-hx-select]');
            if (target && select && target !== select && select.contains(target)) d.selectOverride = 'unset';
        });

        // What the visitor has open inside a redrawn area (a select's list, a menu, a details) stays as it is
        // for this one morph: the server draws it closed. The morph reads the marker from the live node.
        /** @type {Element[]} */
        var held = [];
        /** @param {Element} target */
        function holdOpen(target) {
            /** @type {Element[]} */
            var open = [];
            try {
                open = Array.prototype.slice.call(target.querySelectorAll(
                    '[data-open="true"], :popover-open, [data-dropdown].active, details[open], dialog[open]'));
            } catch (err) {
                open = Array.prototype.slice.call(target.querySelectorAll('[data-open="true"], [data-dropdown].active, details[open], dialog[open]'));
            }
            open.forEach(function (el) {
                if (el.hasAttribute('data-morph-ignore')) return;
                el.setAttribute('data-morph-ignore', '');
                held.push(el);
            });
        }
        doc.body.addEventListener('htmx:afterSwap', function () {
            held.splice(0).forEach(function (el) { el.removeAttribute('data-morph-ignore'); });
        });

        // A document View Transition freezes rendering until htmx settles, so only a page swap
        // (#main) plays one; tabs, panels, fragments and self-swapping buttons swap in place —
        // a snapshot over them is what made a tab indicator stall and then jump.
        doc.body.addEventListener('htmx:beforeTransition', function (e) {
            var target = /** @type {CustomEvent} */ (e).detail && /** @type {CustomEvent} */ (e).detail.target;
            if (!target || target.id !== 'main' || doc.documentElement.getAttribute('data-reduce-motion') === 'true') {
                e.preventDefault();
                return;
            }
            shareFrom(lastPress);
        });

        doc.body.addEventListener('htmx:afterSwap', function () {
            // The old picture is taken by now: the source must give the name up before the
            // new one is (a user card stays open over the swap).
            if (sharedSource) sharedSource.style.viewTransitionName = '';
            sharedSource = null;
            if (!sharedKey) return;
            var main = doc.getElementById('main');
            var css = global.CSS && global.CSS.escape ? global.CSS.escape : function (/** @type {string} */ s) { return s; };
            var to = main && main.querySelector('[data-shared="' + css(sharedKey) + '"]');
            sharedKey = null;
            if (!to) return;
            var shared = /** @type {HTMLElement} */ (to);
            shared.style.viewTransitionName = 'flute-shared';
            global.setTimeout(function () { shared.style.viewTransitionName = ''; }, 1200);
        });

        // The answer of an htmx-sent action whose events came as the body: nothing to swap, events to fire.
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var detail = /** @type {CustomEvent} */ (e).detail;
            var xhr = detail && detail.xhr;
            if (!xhr || xhr.getResponseHeader('X-Wire-Events') !== 'body') return;
            detail.shouldSwap = false;
            applyTriggerHeader(xhr.responseText);
        });

        // A polled fragment (`hx-trigger="every 10s"`) names the version it already shows: unchanged,
        // the server answers 304 with no body and nothing is swapped — focus, scroll and motion stay.
        doc.body.addEventListener('htmx:beforeSend', function (e) {
            var known = polled(e) ? etags[polled(e)] : null;
            if (known) /** @type {CustomEvent} */ (e).detail.xhr.setRequestHeader('If-None-Match', known);
        });
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var key = polled(e);
            if (!key) return;
            var detail = /** @type {CustomEvent} */ (e).detail;
            var xhr = detail.xhr;
            if (xhr.status === 304) {
                detail.shouldSwap = false;
                return;
            }
            var tag = xhr.status === 200 ? xhr.getResponseHeader('ETag') : null;
            if (tag) etags[key] = tag;
            else delete etags[key];
        });

        // <head hx-head="append"> only adds: a tag of the next page that differs from the one in place
        // (title, description, og:*, canonical) would sit beside it. The new one takes its place.
        doc.body.addEventListener('htmx:addingHeadElement', function (e) {
            var fragment = /** @type {CustomEvent} */ (e).detail && /** @type {CustomEvent} */ (e).detail.headElement;
            var tag = fragment && (fragment.firstElementChild || fragment);
            var key = tag && tag.nodeType === 1 ? headKey(tag) : '';
            var old = key ? doc.head.querySelector(key) : null;
            if (old) {
                old.replaceWith(tag);
                e.preventDefault();
            }
        });
    }

    // A shared element flies from the clicked card to its place on the next page: the
    // clicked `[data-shared="key"]` (or the avatar of the clicked row, key "avatar") and
    // the first `[data-shared="key"]` of the new page wear one view-transition-name.
    /** @type {Element | null} */
    var lastPress = null;
    /** @type {string | null} */
    var sharedKey = null;
    /** @type {HTMLElement | null} the clicked side; a card or dialog it sits in outlives the swap */
    var sharedSource = null;
    doc.addEventListener('pointerdown', function (e) { lastPress = /** @type {Element} */ (e.target); }, true);
    /** @param {Element | null} from */
    var shareFrom = function (from) {
        sharedKey = null;
        // Only from the page or a passing layer (a user card, a dialog): a header or sidebar
        // element outlives the swap and would leave two elements with one name (the browser
        // then skips the transition).
        if (!from || !from.closest || !from.closest('#main, [popover], .popover, dialog')) return;
        // The nearest ancestor that holds an avatar is the clicked row (or card).
        var el = from.closest('[data-shared]');
        for (var node = /** @type {Element | null} */ (from), depth = 0; !el && node && depth < 6; node = node.parentElement, depth++) {
            el = node.querySelector('[data-shared], img[class*="avatar"], [class*="avatar"] img');
        }
        if (!el) return;
        sharedKey = el.getAttribute('data-shared') || 'avatar';
        sharedSource = /** @type {HTMLElement} */ (el);
        sharedSource.style.viewTransitionName = 'flute-shared';
        var held = sharedSource;
        // A request that fails never swaps: do not leave the name behind.
        global.setTimeout(function () { held.style.viewTransitionName = ''; }, 4000);
    };
    // The same flight across a full page load (cross-document view transition, enabled by
    // the theme's @view-transition): the key rides in sessionStorage to the next page.
    // A page on either side without @view-transition (Studio, the admin) aborts the transition, and Chrome
    // reports its rejected promises as uncaught errors. The abort is expected.
    /** @param {ViewTransition | null | undefined} vt */
    var quietTransition = function (vt) {
        if (!vt) return;
        var quiet = function () {};
        vt.ready.catch(quiet);
        vt.finished.catch(quiet);
        vt.updateCallbackDone.catch(quiet);
    };
    global.addEventListener('pageswap', function (e) {
        var ev = /** @type {Event & {viewTransition?: ViewTransition | null}} */ (e);
        quietTransition(ev.viewTransition);
        if (!ev.viewTransition) return;
        shareFrom(lastPress);
        try {
            if (sharedKey) global.sessionStorage.setItem('flute-shared', sharedKey);
        } catch (x) { /* storage closed: no flight */ }
    });
    global.addEventListener('pagereveal', function (e) {
        var ev = /** @type {Event & {viewTransition?: ViewTransition | null}} */ (e);
        quietTransition(ev.viewTransition);
        var key = null;
        try {
            key = global.sessionStorage.getItem('flute-shared');
            global.sessionStorage.removeItem('flute-shared');
        } catch (x) { /* storage closed */ }
        if (!ev.viewTransition || !key) return;
        var css = global.CSS && global.CSS.escape ? global.CSS.escape : function (/** @type {string} */ s) { return s; };
        var to = /** @type {HTMLElement | null} */ (doc.querySelector('#main [data-shared="' + css(key) + '"]'));
        if (!to) return;
        var shared = to;
        to.style.viewTransitionName = 'flute-shared';
        var clear = function () { shared.style.viewTransitionName = ''; };
        ev.viewTransition.finished.then(clear, clear);
    });

    ui.bindHtmx = bindHtmx;
})(window);
