// @ts-check
// Prefetch on intent (hover, press, focus): the answer is kept briefly and handed to htmx on click, so the click sends no second request.
// Prefetches carry X-Flute-Prefetch and write nothing; a page's view-triggered writes run when it is shown, not here.
(function () {
    var w = /** @type {any} */ (window);
    if (w.FlutePrefetch && w.FlutePrefetch.__ready) return;

    /**
     * @typedef {{ status: number, statusText: string, body: string, headers: Headers, url: string }} Answer
     * @typedef {{ promise: Promise<Answer | null>, time: number, done?: boolean }} Entry
     */

    var config = { hoverDelay: 65, ttl: 30000, maxEntries: 24, maxConcurrent: 2, perMinute: 20, paintFirst: true };
    /** @type {number[]} start times of the prefetches of the last minute */
    var recent = [];
    /** @type {Map<string, Entry>} */
    var cache = new Map();
    var active = 0;
    /** @type {ReturnType<typeof setTimeout> | undefined} */
    var hoverTimer;
    /** @type {Element | null} */
    var hovered = null;

    var blockedPath = /\/(?:logout|login|register|delete|destroy|remove|clear|reset|install|uninstall|enable|disable|activate|deactivate|download|export|wire|live|api)(?:\/|$)/i;
    var blockedExt = /\.(?:7z|zip|rar|tar|gz|pdf|docx?|xlsx?|csv|xml|json|rss|png|jpe?g|gif|webp|svg|ico|css|js|mjs|map|woff2?|ttf|eot|mp4|webm|mp3|wav)$/i;

    // Save-Data, a slow link, a hidden tab or a burst of hovers: the click asks the network itself.
    function sparing() {
        var c = /** @type {any} */ (navigator).connection;
        if (document.hidden || (c && (c.saveData || /(?:^|-)[23]g$/.test(c.effectiveType || '')))) return true;
        var now = Date.now();
        while (recent.length && now - recent[0] > 60000) recent.shift();
        return recent.length >= config.perMinute;
    }

    /**
     * The value htmx itself would read for an attribute: the element's own or an ancestor's.
     * @param {Element} el
     * @param {string} name
     */
    function attr(el, name) {
        var host = el.closest('[' + name + '],[data-' + name + ']');
        return host ? host.getAttribute(name) ?? host.getAttribute('data-' + name) : null;
    }

    /**
     * The id htmx sends as HX-Target for this element; '' for <body>; null when it cannot be told.
     * @param {Element} el
     * @returns {string | null}
     */
    function targetId(el) {
        var spec = attr(el, 'hx-target');
        if (!spec) return '';
        /** @type {Element | null} */
        var target = null;
        try {
            if (spec === 'this') target = el.closest('[hx-target],[data-hx-target]');
            else if (spec.indexOf('closest ') === 0) target = el.closest(spec.slice(8));
            else if (/^[#.\[a-z]/i.test(spec)) target = document.querySelector(spec);
        } catch (e) {
            return null;
        }
        return target ? (target === document.body ? '' : target.id) : null;
    }

    /**
     * What htmx would request for this link, when it is a page that may be read ahead.
     * @param {Element} el
     * @returns {{ url: string, key: string, headers: Record<string, string> } | null}
     */
    function requestOf(el) {
        if (el.closest('[data-no-prefetch],[data-no-preload],form,[hx-boost="false"]')) return null;
        if (el.hasAttribute('download') || el.hasAttribute('data-modal-open') || el.hasAttribute('data-dropdown-open')) return null;
        if (el.hasAttribute('data-wire-action') || el.hasAttribute('hx-post') || el.hasAttribute('hx-confirm')) return null;
        var hxGet = el.getAttribute('hx-get') || el.getAttribute('data-hx-get');
        var boosted = !hxGet && el.matches('a[href]') && attr(el, 'hx-boost') === 'true';
        if (!hxGet && !boosted) return null;
        if (hxGet === 'render' || /\b(?:load|revealed|intersect|every)\b/.test(el.getAttribute('hx-trigger') || '')) return null;
        if (el.hasAttribute('hx-include') || el.hasAttribute('hx-vals') || el.hasAttribute('hx-params')) return null;
        if (boosted && (el.getAttribute('target') || '_self') !== '_self') return null;

        var url;
        try {
            url = new URL(hxGet || el.getAttribute('href') || '', location.href);
        } catch (e) {
            return null;
        }
        url.hash = '';
        if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) return null;
        if (url.pathname === location.pathname && url.search === location.search) return null;
        // Crossing site <-> admin is a full page load (HtmxShellMiddleware).
        if (/^\/admin(\/|$)/.test(url.pathname) !== /^\/admin(\/|$)/.test(location.pathname)) return null;
        if (blockedPath.test(url.pathname) || blockedExt.test(url.pathname)) return null;
        if (/(?:^|[?&])(?:export|download|token|signature|key|action|_action)=/i.test(url.search)) return null;

        var target = targetId(el);
        if (target === null) return null;
        /** @type {Record<string, string>} */
        var headers = { 'HX-Request': 'true', 'HX-Current-URL': location.href };
        if (boosted) headers['HX-Boosted'] = 'true';
        if (target) headers['HX-Target'] = target;
        return { url: url.href, key: keyOf(url.href, target, boosted), headers: headers };
    }

    /** @param {string} url @param {string} target @param {boolean} boosted */
    function keyOf(url, target, boosted) {
        return url + '|' + target + '|' + (boosted ? 'b' : '');
    }

    /** @param {string} key */
    function fresh(key) {
        var entry = cache.get(key);
        if (entry && Date.now() - entry.time > config.ttl) {
            cache.delete(key);
            return null;
        }
        return entry || null;
    }

    function invalidate() {
        cache.clear();
    }

    /**
     * @param {Element} el
     * @param {AbortSignal} [signal] a touch that turns into a scroll drops its prefetch
     */
    function prefetch(el, signal) {
        var req = requestOf(el);
        if (!config.ttl || !req || fresh(req.key) || active >= config.maxConcurrent || sparing()) return;
        // A navigation already under way goes first.
        if (document.documentElement.hasAttribute('data-navigating')) return;
        if (cache.size >= config.maxEntries) cache.delete(cache.keys().next().value || '');

        var headers = /** @type {Record<string, string>} */ (Object.assign({}, req.headers, { 'X-Flute-Prefetch': 'true' }));
        var csrf = document.querySelector('meta[name="csrf-token"]');
        if (csrf) headers['X-CSRF-Token'] = csrf.getAttribute('content') || '';
        // The answer is swapped into this page: rendered with its nonce, like htmx's own requests.
        if (window.Flute && window.Flute.nonce) headers['X-Flute-Nonce'] = window.Flute.nonce;
        active += 1;
        recent.push(Date.now());
        var url = req.url;
        var key = req.key;
        /** @type {Entry} */
        var entry;
        var promise = fetch(url, /** @type {RequestInit} */ ({ credentials: 'same-origin', headers: headers, priority: 'low', signal: signal }))
            .then(function (r) {
                // Only a plain page answer is worth keeping: a redirect, an error or an htmx
                // instruction (HX-Redirect…) is left to the real click.
                if (r.status !== 200 || r.redirected || r.headers.get('HX-Redirect') || r.headers.get('HX-Location') || r.headers.get('HX-Refresh')) return null;
                if (!/text\/html/.test(r.headers.get('Content-Type') || '')) return null;
                return r.text().then(function (body) {
                    return { status: r.status, statusText: r.statusText, body: body, headers: r.headers, url: url };
                });
            })
            .catch(function () { return null; })
            .then(function (answer) {
                active -= 1;
                if (!answer && cache.get(key) === entry) cache.delete(key);
                return answer;
            });
        entry = { promise: promise, time: Date.now() };
        promise.then(function () { entry.done = true; });
        cache.set(key, entry);
    }

    /**
     * The real request takes the kept answer: htmx's XHR is answered from memory and the rest of
     * htmx (swap, history, head, events) runs exactly as for a network answer.
     * @param {Event} event
     */
    function serve(event) {
        var d = /** @type {CustomEvent} */ (event).detail;
        var rc = d && d.requestConfig;
        if (!rc || String(rc.verb).toLowerCase() !== 'get' || !d.xhr || !d.pathInfo) return;
        var url;
        try {
            url = new URL(d.pathInfo.finalRequestPath || d.pathInfo.requestPath, location.href);
        } catch (e) {
            return;
        }
        url.hash = '';
        var key = keyOf(url.href, rc.headers['HX-Target'] || '', rc.headers['HX-Boosted'] === 'true');
        var found = fresh(key);
        if (!found) return;
        var entry = found;
        cache.delete(key);

        var xhr = /** @type {XMLHttpRequest & Record<string, any>} */ (d.xhr);
        var send = xhr.send;
        var aborted = false;
        // Aborts like a real XHR: after the answer was handed over an abort does nothing; after a network fallback it aborts that request.
        var delivered = false;
        var networked = false;
        /** @param {string} name @param {unknown} value */
        var own = function (name, value) { Object.defineProperty(xhr, name, { value: value, configurable: true }); };
        own('abort', function () {
            if (delivered || aborted) return;
            if (networked) {
                XMLHttpRequest.prototype.abort.call(xhr);
                return;
            }
            aborted = true;
            if (typeof xhr.onabort === 'function') xhr.onabort(new ProgressEvent('abort'));
        });
        own('send', function (/** @type {any} */ body) {
            var ready = entry.done === true;
            entry.promise.then(function (answer) {
                if (aborted) return;
                if (!answer) {
                    networked = true;
                    send.call(xhr, body);
                    return;
                }
                own('readyState', 4);
                own('status', answer.status);
                own('statusText', answer.statusText);
                own('responseText', answer.body);
                own('response', answer.body);
                own('responseURL', answer.url);
                own('getResponseHeader', function (/** @type {string} */ name) { return answer.headers.get(name); });
                own('getAllResponseHeaders', function () {
                    var out = '';
                    answer.headers.forEach(function (v, k) { out += k + ': ' + v + '\r\n'; });
                    return out;
                });
                // An answer already in memory would draw the new page inside the click's own task: the
                // pressed link could not paint first and the click would wait for the whole swap.
                var draw = function () {
                    if (aborted) return;
                    delivered = true;
                    if (typeof xhr.onload === 'function') xhr.onload(new ProgressEvent('load'));
                };
                // The first frame callback still runs before the pressed state is painted; the swap
                // goes in the next one, so the new page shows one frame after the press.
                if (ready && config.paintFirst) requestAnimationFrame(function () { requestAnimationFrame(draw); });
                else draw();
            });
        });
    }

    /** @param {EventTarget | null} node */
    function linkOf(node) {
        return node instanceof Element ? node.closest('a[href],[hx-get],[data-hx-get]') : null;
    }

    document.addEventListener('pointerover', function (e) {
        var link = linkOf(e.target);
        if (!link || link === hovered) return;
        hovered = link;
        clearTimeout(hoverTimer);
        var link0 = link;
        hoverTimer = setTimeout(function () { if (hovered === link0) prefetch(link0); }, config.hoverDelay);
    }, true);
    document.addEventListener('pointerout', function (e) {
        if (!hovered || (e.relatedTarget instanceof Node && hovered.contains(e.relatedTarget))) return;
        hovered = null;
        clearTimeout(hoverTimer);
    }, true);
    /** @type {AbortController | null} */
    var touch = null;
    document.addEventListener('pointerdown', function (e) {
        var link = linkOf(e.target);
        if (!link) return;
        // The press reads ahead now: a hover timer still pending would ask a second time once the click
        // has taken this answer.
        clearTimeout(hoverTimer);
        if (e.pointerType !== 'touch' || typeof AbortController === 'undefined') {
            prefetch(link);
            return;
        }
        touch = new AbortController();
        prefetch(link, touch.signal);
    }, { capture: true, passive: true });
    document.addEventListener('pointercancel', function () {
        if (touch) touch.abort();
        touch = null;
    }, { capture: true, passive: true });
    document.addEventListener('pointerup', function () { touch = null; }, { capture: true, passive: true });
    document.addEventListener('focusin', function (e) {
        var link = linkOf(e.target);
        if (link && link.matches(':focus-visible')) prefetch(link);
    }, true);
    document.addEventListener('htmx:beforeSend', serve);
    // Anything that writes may change what a kept page shows.
    document.addEventListener('htmx:beforeRequest', function (e) {
        var rc = /** @type {CustomEvent} */ (e).detail && /** @type {CustomEvent} */ (e).detail.requestConfig;
        if (rc && String(rc.verb).toLowerCase() !== 'get') invalidate();
    });
    document.addEventListener('submit', invalidate, true);
    if (navigator.serviceWorker) {
        navigator.serviceWorker.addEventListener('message', function (e) {
            if (e.data && e.data.type === 'flute-prefetch-cleared') invalidate();
        });
    }

    w.FlutePrefetch = {
        __ready: true,
        /** @param {{ hoverDelay?: number, ttl?: number, maxEntries?: number, maxConcurrent?: number, perMinute?: number, paintFirst?: boolean }} options */
        configure: function (options) { Object.assign(config, options || {}); },
        prefetch: prefetch,
        invalidate: invalidate,
        stats: function () { return { entries: cache.size, active: active }; },
    };
    (w.FlutePrefetchConfig || []).forEach(w.FlutePrefetch.configure);
    w.FlutePrefetchConfig = { push: w.FlutePrefetch.configure };
})();
