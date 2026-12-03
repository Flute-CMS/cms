// @ts-check
/**
 * Loads module stylesheets an htmx answer needs (X-Flute-Styles) before htmx swaps it in, so new markup never paints unstyled.
 */
(function () {
    if (/** @type {any} */ (window).__fluteScopedStyles) return;
    /** @type {any} */ (window).__fluteScopedStyles = true;

    var WAIT_MS = 3000;
    var RETRY_MS = 1000;
    var RETRIES = 20;

    function present() {
        /** @type {Record<string, true>} */
        var ids = {};
        document.querySelectorAll('link[data-scoped-style]').forEach(function (link) {
            String(link.getAttribute('data-scoped-style')).split(' ').forEach(function (id) { if (id) ids[id] = true; });
        });
        return ids;
    }

    /**
     * A sheet that failed (the site was restarting, the network blinked) is asked for again, also after the swap.
     *
     * @param {string} id @param {string} url @returns {Promise<void>}
     */
    function load(id, url) {
        return new Promise(function (resolve) {
            /** @param {number} left */
            function attempt(left) {
                var link = document.createElement('link');
                link.rel = 'stylesheet';
                link.href = url;
                link.setAttribute('data-scoped-style', id);
                link.onload = function () { resolve(); };
                link.onerror = function () {
                    link.remove();
                    if (left > 0 && !present()[id]) setTimeout(attempt, RETRY_MS, left - 1);
                };
                document.head.appendChild(link);
            }

            setTimeout(resolve, WAIT_MS);
            attempt(RETRIES);
        });
    }

    /** Starts loading the sheets an `X-Flute-Styles` value lists that the page lacks. @param {string | null} header */
    function missing(header) {
        var have = present();
        return String(header || '').split(' ').map(function (pair) {
            var at = pair.indexOf('=');
            var id = pair.slice(0, at);
            return at > 0 && !have[id] ? load(id, pair.slice(at + 1)) : null;
        }).filter(Boolean);
    }

    // A plain fetch that sent `X-Flute-Styles` itself waits on this before inserting the answer.
    /** @type {any} */ (window).FluteScopedStyles = {
        /** @param {string | null} header @returns {Promise<void>} */
        ensure: function (header) { return Promise.all(missing(header)).then(function () {}); },
    };

    /** @param {Event} event */
    function gate(event) {
        var xhr = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.xhr;
        if (!xhr || typeof xhr.onload !== 'function') return;

        var handle = xhr.onload;
        xhr.onload = function (/** @type {ProgressEvent} */ progress) {
            var self = this;
            var pending = missing(xhr.getResponseHeader('X-Flute-Styles'));
            if (!pending.length) return handle.call(self, progress);

            Promise.all(pending).then(function () { handle.call(self, progress); });
        };
    }

    document.addEventListener('htmx:beforeSend', gate);
    // Back/forward with no cached copy asks the server itself, without htmx:beforeSend.
    document.addEventListener('htmx:historyCacheMiss', gate);
})();
