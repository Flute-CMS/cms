// @ts-check
(function () {
    'use strict';

    /**
     * @returns {string}
     */
    function csrfToken() {
        if (window.Flute && typeof window.Flute.csrf === 'function') {
            var bridgeToken = window.Flute.csrf();
            if (bridgeToken) return bridgeToken;
        }

        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /**
     * @param {string} path
     * @returns {string}
     */
    function resolveUrl(path) {
        if (window.Flute && typeof window.Flute.url === 'function') {
            return window.Flute.url(path);
        }

        if (typeof window.u === 'function') {
            return window.u(path);
        }

        var baseMeta = document.querySelector('meta[name="site_url"]');
        var base = baseMeta ? baseMeta.getAttribute('content') : window.location.origin;
        base = String(base || '').replace(/\/+$/, '');
        path = String(path || '').replace(/^\/+/, '');

        return base + '/' + path;
    }

    /**
     * @param {string} text
     * @returns {unknown}
     */
    function tryParseJson(text) {
        if (!text) {
            return {};
        }

        var normalized = String(text).replace(/^\uFEFF/, '').trim();
        if (!normalized) {
            return {};
        }

        return JSON.parse(normalized);
    }

    /**
     * @param {string} text
     * @returns {string}
     */
    function extractJsonCandidate(text) {
        var normalized = String(text || '').replace(/^\uFEFF/, '').trim();
        if (!normalized) {
            return '';
        }

        var start = normalized.search(/[\{\[]/);
        if (start === -1) {
            return '';
        }

        var openChar = normalized.charAt(start);
        var closeChar = openChar === '{' ? '}' : ']';
        var depth = 0;
        var inString = false;
        var isEscaped = false;

        for (var i = start; i < normalized.length; i++) {
            var ch = normalized.charAt(i);

            if (inString) {
                if (isEscaped) {
                    isEscaped = false;
                    continue;
                }

                if (ch === '\\') {
                    isEscaped = true;
                    continue;
                }

                if (ch === '"') {
                    inString = false;
                }

                continue;
            }

            if (ch === '"') {
                inString = true;
                continue;
            }

            if (ch === openChar) {
                depth++;
                continue;
            }

            if (ch === closeChar) {
                depth--;
                if (depth === 0) {
                    return normalized.slice(start, i + 1);
                }
            }
        }

        return '';
    }

    /**
     * @param {Response} response
     * @returns {Promise<{ok: boolean, status: number, data: any}>}
     */
    function parseJsonResponse(response) {
        return response.text().then(function (text) {
            /** @type {any} */
            var data = {};

            if (text) {
                try {
                    data = tryParseJson(text);
                } catch (e) {
                    var candidate = extractJsonCandidate(text);

                    if (candidate) {
                        try {
                            data = JSON.parse(candidate);

                            console.warn('Payment API response contained extra output after JSON payload.', {
                                status: response.status,
                                redirected: response.redirected,
                                url: response.url
                            });

                            return { ok: response.ok, status: response.status, data: data };
                        } catch (nestedError) {
                        }
                    }

                    var compactText = String(text || '').replace(/\s+/g, ' ').trim();
                    var preview = compactText.slice(0, 180);
                    if (preview) {
                        console.error('Payment API non-JSON response:', preview, {
                            status: response.status,
                            redirected: response.redirected,
                            url: response.url
                        });
                    }

                    var fallbackMessage = response.ok
                        ? ('Server returned invalid response' + (preview ? ': ' + preview : ''))
                        : ('HTTP ' + response.status);

                    throw new Error(fallbackMessage);
                }
            }

            return { ok: response.ok, status: response.status, data: data };
        });
    }

    /**
     * @param {number|string} n
     * @param {number=} decimals
     * @returns {string}
     */
    function formatNumber(n, decimals) {
        if (decimals === undefined) decimals = 2;
        // Same shape as the server's number_format($n, 2, '.', ' ') so both sides read alike.
        var parts = Number(n || 0).toFixed(decimals).split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '\u00A0');
        return parts.join('.');
    }

    /**
     * Money rounding for every fee, bonus and promo figure, so receipt and summary cannot drift.
     *
     * @param {number} value
     * @returns {number}
     */
    function round2(value) {
        return Math.round(value * 100) / 100;
    }

    /**
     * @param {number} amount
     * @param {number} percent
     * @returns {number}
     */
    function percentOf(amount, percent) {
        return percent > 0 ? round2((amount * percent) / 100) : 0;
    }

    /**
     * @param {string} type
     * @param {string} message
     * @returns {void}
     */
    function notify(type, message) {
        if (typeof window.notyf !== 'undefined' && window.notyf) {
            /** @type {FluteNotyf} */ (window.notyf).open({ type: type, message: message });

            return;
        }

        console.warn('[payment] ' + type + ': ' + message);
    }

    /**
     * @param {HTMLElement|null} el
     * @returns {void}
     */
    function show(el) { if (el) { el.hidden = false; el.style.display = ''; } }

    /**
     * @param {HTMLElement|null} el
     * @returns {void}
     */
    function hide(el) { if (el) el.hidden = true; }

    /**
     * @template {(...args: any[]) => any} T
     * @param {T} fn
     * @param {number} ms
     * @returns {(...args: Parameters<T>) => void}
     */
    function debounce(fn, ms) {
        /** @type {number|undefined} */
        var timer;
        return /** @this {unknown} */ function () {
            var args = /** @type {Parameters<T>} */ (/** @type {unknown} */ (arguments)), ctx = this;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, ms);
        };
    }

    /**
     * Posts one named action of the payment wire surface.
     *
     * @param {{nativeWire?: {endpoint?: string, surface?: string, actions?: Record<string, string>}}} cfg
     * @param {string} action
     * @param {Record<string, unknown>} data
     * @param {boolean=} retried
     * @returns {Promise<Response>}
     */
    function wireDispatch(cfg, action, data, retried) {
        var nw = cfg.nativeWire || {};
        var endpoint = nw.endpoint || resolveUrl('wire');
        var actionName = (nw.actions && nw.actions[action]) || action;
        var token = csrfToken();
        var body = new URLSearchParams();
        body.set('_surface', nw.surface || '');
        body.set('_action', actionName);
        body.set('_csrf_token', token);
        Object.keys(data || {}).forEach(function (k) {
            var v = data[k];
            body.set(k, typeof v === 'boolean' ? (v ? '1' : '0') : (v == null ? '' : String(v)));
        });

        return fetch(endpoint + '?_surface=' + encodeURIComponent(nw.surface || '') + '&_action=' + encodeURIComponent(actionName), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': token,
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded',
                'Accept': 'text/html, */*;q=0.9'
            },
            body: body.toString()
        }).then(function (response) {
            // Guest tokens are session-less: a 403 after login carries a fresh token, so retry once.
            var fresh = response.headers.get('X-CSRF-Token');
            var meta = document.querySelector('meta[name="csrf-token"]');
            if (fresh && meta) meta.setAttribute('content', fresh);
            if (response.status === 403 && fresh && !retried) {
                return wireDispatch(cfg, action, data, true);
            }

            return response;
        });
    }

    /**
     * @param {Response} response
     * @returns {Record<string, any>}
     */
    function parseTriggerHeader(response) {
        var header = response.headers.get('HX-Trigger');
        if (!header) return {};
        try { return JSON.parse(header); } catch (e) { return {}; }
    }

    /**
     * Intl money for ISO codes; the site's own balance unit (not ISO) falls back to '1 234.50 FC'.
     *
     * @param {number} value
     * @param {string} code
     * @param {string=} locale
     * @returns {string}
     */
    function formatMoney(value, code, locale) {
        var whole = Math.round(value * 100) % 100 === 0;
        try {
            return new Intl.NumberFormat(locale || undefined, {
                style: 'currency',
                currency: code,
                minimumFractionDigits: whole ? 0 : 2,
                maximumFractionDigits: 2
            }).format(value);
        } catch (e) {
            return formatNumber(value, whole ? 0 : 2) + ' ' + code;
        }
    }

    window.FlutePayment = Object.assign(window.FlutePayment || {}, {
        wireDispatch: wireDispatch,
        parseTriggerHeader: parseTriggerHeader,
        formatMoney: formatMoney,
        csrfToken: csrfToken,
        resolveUrl: resolveUrl,
        tryParseJson: tryParseJson,
        extractJsonCandidate: extractJsonCandidate,
        parseJsonResponse: parseJsonResponse,
        formatNumber: formatNumber,
        round2: round2,
        percentOf: percentOf,
        notify: notify,
        show: show,
        hide: hide,
        debounce: debounce,
    });
})();
