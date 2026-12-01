// @ts-check
/**
 * flute-ui, first chunk: CSRF, the wire address, trusted swaps, toasts and the dev exception overlay.
 * Chunks load in `ui::partials.flute-ui-scripts` order before flute-ui.js, sharing window.__fluteUiParts.
 */
(function (global) {
    'use strict';

    if (global.FluteUI && global.FluteUI.__version) {
        return;
    }

    var ui = (global.__fluteUiParts = global.__fluteUiParts || /** @type {FluteUiParts} */ ({}));
    var doc = global.document;
    var bridge = global.Flute || null;

    /** @returns {string} */
    function csrfToken() {
        if (bridge && typeof bridge.csrf === 'function') {
            return bridge.csrf();
        }
        var el = doc.querySelector('meta[name="csrf-token"]');
        return el ? el.getAttribute('content') || '' : '';
    }

    /**
     * Adopts the rotated CSRF token /wire returns on every async response; the page-load token goes stale and the next action would 403.
     * @param {Response} response
     */
    function absorbCsrfToken(response) {
        var fresh =
            response && response.headers ? response.headers.get('X-CSRF-Token') : null;
        if (!fresh) return;
        var meta = doc.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', fresh);
        var inputs = /** @type {NodeListOf<HTMLInputElement>} */ (doc.querySelectorAll('input[name="_csrf_token"]'));
        for (var i = 0; i < inputs.length; i++) {
            inputs[i].value = fresh;
        }
    }

    /** @type {string} */
    var lastDebugHtml = '';

    /**
     * Last-resort feedback so a failed swap is NEVER silent: if the debug document
     * can't be turned into an overlay we still say something out loud.
     * @param {string} reason
     * @param {*} [detail]
     */
    function debugExceptionFallback(reason, detail) {
        if (typeof console !== 'undefined' && console.error) {
            console.error('[Flute] ' + reason, detail);
        }
        ToastManager.show({ message: 'Server error — ' + reason, type: 'error' });
    }

    /**
     * @param {string} html
     */
    function showDebugException(html) {
        if (!html) {
            debugExceptionFallback('empty debug response');
            return;
        }
        // The same document can arrive twice (a surface-level htmx:beforeSwap handler
        // plus the global guard below both react to it) — rebuilding the overlay for
        // an identical payload only makes it flicker.
        if (html === lastDebugHtml && doc.getElementById('flute-exception-overlay')) {
            return;
        }
        lastDebugHtml = html;
        try {
            var parser = new DOMParser();
            var docParsed = parser.parseFromString(html, 'text/html');
            var body = docParsed.body;
            if (!body) {
                debugExceptionFallback('unparsable debug response', html.slice(0, 400));
                return;
            }

            var existing = doc.getElementById('flute-exception-overlay');
            if (existing) existing.remove();

            var overlay = doc.createElement('div');
            overlay.id = 'flute-exception-overlay';
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.setAttribute('aria-label', 'Exception');
            try {
                var t = localStorage.getItem('flute-exception-theme');
                if (t !== 'light' && t !== 'dark') {
                    t = global.matchMedia('(prefers-color-scheme: dark)').matches
                        ? 'dark'
                        : 'light';
                }
                overlay.setAttribute('data-theme', t);
            } catch (e) {
                overlay.setAttribute('data-theme', 'light');
            }

            var fontLinks = docParsed.querySelectorAll('link[rel="stylesheet"]');
            for (var fi = 0; fi < fontLinks.length; fi++) {
                var href = fontLinks[fi].getAttribute('href') || '';
                if (href.indexOf('/assets/fonts/') === -1) {
                    continue;
                }
                if (!doc.querySelector('link[href="' + href + '"]')) {
                    overlay.appendChild(fontLinks[fi].cloneNode(true));
                }
            }

            var styles = docParsed.querySelectorAll('style');
            for (var i = 0; i < styles.length; i++) {
                overlay.appendChild(styles[i].cloneNode(true));
            }
            while (body.firstChild) {
                overlay.appendChild(body.firstChild);
            }

            doc.documentElement.classList.add('fx-overlay-open');
            doc.body.appendChild(overlay);

            // Scripts moved via appendChild do not execute — re-create them.
            var moved = overlay.querySelectorAll('script');
            for (var s = 0; s < moved.length; s++) {
                var oldScript = moved[s];
                var neu = doc.createElement('script');
                neu.nonce = oldScript.nonce || (window.Flute && window.Flute.nonce) || '';
                if (oldScript.src) {
                    neu.src = oldScript.src;
                } else {
                    neu.text = oldScript.text || oldScript.textContent || '';
                }
                if (oldScript.parentNode) oldScript.parentNode.replaceChild(neu, oldScript);
            }
        } catch (err) {
            debugExceptionFallback('failed to open exception overlay', err);
        }
    }

    /**
     * htmx does not swap non-2xx responses, so this guard shows the debug exception document that would otherwise be dropped silently.
     */
    function bindDebugExceptionGuard() {
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var detail = e && /** @type {CustomEvent<FluteUiHtmxDetail>} */ (e).detail;
            var xhr = detail && detail.xhr;
            if (!xhr || typeof xhr.getResponseHeader !== 'function') return;
            if (xhr.getResponseHeader('X-Flute-Debug-Exception') !== '1') return;

            // Never swap an exception document into the triggering component.
            detail.shouldSwap = false;
            detail.isError = false;
            showDebugException(xhr.responseText || '');
        });
    }

    /**
     * Surface a dev-mode exception from a wire/fetch response.
     * @param {Response} response
     * @returns {Promise<Response>}
     */
    function maybeShowDebugException(response) {
        if (!response || response.status < 500) {
            return Promise.resolve(response);
        }

        var debugHeader =
            response.headers && response.headers.get('X-Flute-Debug-Exception');
        if (debugHeader === '1') {
            return response.clone().text().then(function (html) {
                showDebugException(html);
                return response;
            });
        }

        var contentType =
            (response.headers && response.headers.get('Content-Type')) || '';
        if (contentType.indexOf('application/json') === -1) {
            return Promise.resolve(response);
        }

        return response
            .clone()
            .json()
            .then(function (payload) {
                if (payload && payload.debug && payload.debug.html) {
                    showDebugException(payload.debug.html);
                }
                return response;
            })
            .catch(function () {
                return response;
            });
    }

    /**
     * @param {string} path
     * @returns {string}
     */
    function url(path) {
        if (bridge && typeof bridge.url === 'function') {
            return bridge.url(path);
        }
        return path;
    }

    /**
     * The wire endpoint as the page names it — `<meta name="wire_url">`, the route
     * `wire.action` — and `/wire` on a page that does not.
     * @returns {string}
     */
    function wireUrl() {
        var named = doc.querySelector('meta[name="wire_url"]');
        return (named && named.getAttribute('content')) || url('/wire');
    }

    /**
     * Swap server-rendered, same-origin HTML into a node. Prefers htmx's own
     * swap pipeline (which processes nested hx-* attributes); falls back to a
     * direct assignment only for our trusted /wire fragment HTML.
     * @param {Element} node
     * @param {string} html
     * @param {'inner'|'outer'|'morph'} mode
     */
    function swapTrustedHtml(node, html, mode) {
        var hx = global.htmx;
        if (hx && typeof hx.swap === 'function') {
            // The body is the context: the morph extension is declared there, not on a node htmx would find from the target.
            hx.swap(node, html, {
                swapStyle: mode === 'morph' ? 'morph:outerHTML' : mode === 'outer' ? 'outerHTML' : 'innerHTML',
            }, mode === 'morph' ? { contextElement: doc.body } : undefined);
            return;
        }
        if (mode !== 'inner') {
            node.outerHTML = html; // trusted: same-origin /wire fragment
        } else {
            node.innerHTML = html; // trusted: same-origin /wire fragment
            if (global.htmx && typeof global.htmx.process === 'function') {
                global.htmx.process(node);
            }
        }
    }

    var ToastManager = {
        /**
         * @param {FluteUiToast} payload
         */
        show: function (payload) {
            var message = payload && payload.message;
            var title = payload && payload.title;
            if (!message && !title) return;
            var type = (payload && payload.type) || 'success';

            // Forward the payload whole — title/action/duration must not be
            // dropped on the way to the kit or to theme listeners.
            /** @type {Record<string, unknown>} */
            var detail = {};
            for (var key in payload) {
                if (Object.prototype.hasOwnProperty.call(payload, key)) detail[key] = /** @type {Record<string, unknown>} */ (payload)[key];
            }
            if (message) detail.message = String(message);
            detail.type = type;

            if (global.ToastKit && typeof global.ToastKit.show === 'function') {
                global.ToastKit.show(detail);
                return;
            }
            // The kit module has not run yet: its queue is flushed when it does.
            (global.__fluteToasts = global.__fluteToasts || []).push(detail);
        },
    };

    /**
     * @param {string} value
     * @returns {string}
     */
    function cssEscape(value) {
        return String(value).replace(/["\\\]]/g, '\\$&');
    }

    ui.csrfToken = csrfToken;
    ui.absorbCsrfToken = absorbCsrfToken;
    ui.showDebugException = showDebugException;
    ui.bindDebugExceptionGuard = bindDebugExceptionGuard;
    ui.maybeShowDebugException = maybeShowDebugException;
    ui.url = url;
    ui.wireUrl = wireUrl;
    ui.swapTrustedHtml = swapTrustedHtml;
    ui.toasts = ToastManager;
    ui.cssEscape = cssEscape;
})(window);
