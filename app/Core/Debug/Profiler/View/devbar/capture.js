// @ts-check
// Background-request capture (fetch, XHR, htmx boost) read from X-Debug-* headers: nothing is re-fetched.
// Installed once per window; survives body swaps.
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;
    if (NS.patched) return;
    NS.patched = true;

    function now() { return window.performance ? performance.now() : Date.now(); }

    /** @param {string} url */
    function path(url) {
        try {
            var u = new URL(url, location.href);
            return u.pathname + u.search;
        } catch (e) {
            return String(url || '');
        }
    }

    /**
     * @param {(name: string) => string|null} header
     * @param {string} method @param {string} url @param {number} status
     * @param {number} started @param {string} kind
     */
    function entry(header, method, url, status, started, kind) {
        var t = header('X-Debug-Token');
        if (!t) return null;
        var server = parseFloat(header('X-Debug-Time') || '');
        var p = path(url);
        return {
            t: t,
            m: String(method || 'GET').toUpperCase(),
            u: p,
            s: status,
            ms: isNaN(server) ? Math.round(now() - started) : server,
            i: parseInt(header('X-Debug-Issues') || '0', 10) || 0,
            l: header('X-Debug-Level') || 'ok',
            k: p.indexOf('/wire') === 0 ? 'wire' : kind,
            at: Date.now(),
        };
    }

    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var started = now();
            var req = /** @type {any} */ (input);
            var url = req && req.url ? req.url : String(input);
            var method = (init && init.method) || (req && req.method) || 'GET';
            return nativeFetch.apply(this, /** @type {any} */ (arguments)).then(function (r) {
                try {
                    var e = entry(function (h) { return r.headers.get(h); }, method, url, r.status, started, 'fetch');
                    // Live reload refetches the page to swap <body>: that is the new page.
                    var h = init && init.headers ? /** @type {any} */ (init.headers) : {};
                    // A link warmed in advance that leads nowhere is not a problem of the page on screen.
                    if (e && r.status >= 400 && r.status < 500 && (h['X-Flute-Prefetch'] || (h.get && h.get('X-Flute-Prefetch')))) {
                        e.i = 0;
                        e.l = 'ok';
                    }
                    if (e && (h['X-Flute-Hot-Reload'] || (h.get && h.get('X-Flute-Hot-Reload')))) NS.setPage(e);
                    else if (e) NS.addSub(e);
                } catch (err) { /* never break the caller */ }
                return r;
            });
        };
    }

    var X = XMLHttpRequest.prototype;
    var open = X.open;
    var send = X.send;
    var setHeader = X.setRequestHeader;
    /** @this {any} */
    X.open = function (method, url) {
        this.__devbar = { m: method, u: String(url), k: 'xhr' };
        return open.apply(this, /** @type {any} */ (arguments));
    };
    /** @this {any} @param {string} name @param {string} value */
    X.setRequestHeader = function (name, value) {
        if (this.__devbar && String(name).toLowerCase() === 'hx-request') this.__devbar.k = 'htmx';
        return setHeader.call(this, name, value);
    };
    /** @this {any} */
    X.send = function () {
        var xhr = this;
        var started = now();
        xhr.addEventListener('load', function () {
            try {
                var d = xhr.__devbar || { m: 'GET', u: xhr.responseURL, k: 'xhr' };
                var e = entry(function (h) { return xhr.getResponseHeader(h); }, d.m, d.u, xhr.status, started, d.k);
                if (!e) return;
                if (d.boosted) NS.setPage(e);
                else NS.addSub(e);
            } catch (err) { /* never break the caller */ }
        });
        return send.apply(this, /** @type {any} */ (arguments));
    };

    // A boosted GET replaces the page: it becomes the new "page", not a background call.
    document.addEventListener('htmx:beforeSend', function (ev) {
        var d = /** @type {any} */ (ev).detail || {};
        var cfg = d.requestConfig || {};
        if (d.xhr && d.xhr.__devbar && (d.boosted || cfg.boosted) && String(cfg.verb || 'get').toLowerCase() === 'get') {
            d.xhr.__devbar.boosted = true;
        }
    });
})();
