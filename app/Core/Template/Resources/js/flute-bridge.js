// @ts-check
(function () {
    if (window.Flute && window.Flute.__bridgeVersion) {
        return;
    }

    var existing = window.Flute || {};

    // The page's script nonce: a browser blanks the attribute once parsed, only the property keeps it.
    var anyScript = /** @type {HTMLScriptElement|null} */ (document.querySelector('script[nonce]'));
    var pageNonce = (document.currentScript && document.currentScript.nonce) || (anyScript && anyScript.nonce) || '';

    /**
     * @param {string} name
     * @returns {string}
     */
    function meta(name) {
        var element = document.querySelector('meta[name="' + name + '"]');
        return element ? element.getAttribute('content') || '' : '';
    }

    /**
     * @param {string|URL=} path
     * @returns {string}
     */
    function url(path) {
        if (typeof window.u === 'function' && window.u !== url) {
            return window.u(path);
        }

        var base = meta('site_url') || window.location.origin;
        if (!path) {
            return base;
        }

        var value = String(path);
        if (/^(?:[a-z][a-z0-9+.-]*:)?\/\//i.test(value) || value.charAt(0) === '#') {
            return value;
        }

        return base.replace(/\/+$/, '') + '/' + value.replace(/^\/+/, '');
    }

    /**
     * @returns {string}
     */
    function csrf() {
        return meta('csrf-token');
    }

    /**
     * @param {HeadersInit|Record<string, string>=} extra
     * @returns {Record<string, string>}
     */
    function headers(extra) {
        /** @type {Record<string, string>} */
        var out = {
            Accept: 'application/json, text/html, */*;q=0.9',
        };
        var token = csrf();

        if (token) {
            out['X-CSRF-Token'] = token;
        }
        if (pageNonce) {
            out['X-Flute-Nonce'] = pageNonce;
        }

        if (extra instanceof Headers) {
            extra.forEach(function (value, key) {
                out[key] = value;
            });
        } else if (Array.isArray(extra)) {
            extra.forEach(function (entry) {
                out[entry[0]] = entry[1];
            });
        } else if (extra) {
            var record = /** @type {Record<string, string>} */ (extra);
            Object.keys(record).forEach(function (key) {
                out[key] = record[key];
            });
        }

        return out;
    }

    /**
     * @param {unknown} body
     * @returns {body is BodyInit}
     */
    function isNativeBody(body) {
        return body instanceof FormData ||
            body instanceof URLSearchParams ||
            body instanceof Blob ||
            body instanceof ArrayBuffer;
    }

    /**
     * @template T
     * @param {string|URL} path
     * @param {FluteRequestOptions=} options
     * @returns {Promise<T>}
     */
    async function request(path, options) {
        var opts = options || {};
        var method = String(opts.method || 'GET').toUpperCase();
        var requestHeaders = headers(opts.headers);
        /** @type {BodyInit|undefined} */
        var body = undefined;

        if (opts.body && typeof opts.body === 'object' && !isNativeBody(opts.body)) {
            body = JSON.stringify(opts.body);
            requestHeaders['Content-Type'] = requestHeaders['Content-Type'] || 'application/json';
        } else {
            body = /** @type {BodyInit|undefined} */ (opts.body);
        }

        var response = await fetch(url(path), {
            method: method,
            cache: opts.cache || 'default',
            credentials: opts.credentials || 'same-origin',
            headers: requestHeaders,
            body: method === 'GET' || method === 'HEAD' ? undefined : body,
            signal: opts.signal,
        });

        if (opts.parse === 'response') {
            return /** @type {T} */ (response);
        }

        var contentType = response.headers.get('content-type') || '';
        var payload = opts.parse === 'text' || !contentType.includes('application/json')
            ? await response.text()
            : await response.json();

        if (!response.ok) {
            /** @type {Error & {status?: number, payload?: unknown}} */
            var error = new Error('Flute request failed: ' + response.status);
            error.status = response.status;
            error.payload = payload;
            throw error;
        }

        return /** @type {T} */ (payload);
    }

    /**
     * @param {(root: Document) => void} callback
     * @returns {void}
     */
    function onReady(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () {
                callback(document);
            }, { once: true });
            return;
        }

        callback(document);
    }

    /**
     * @template {(...args: any[]) => void} T
     * @param {T} fn
     * @param {number} wait
     * @returns {(...args: Parameters<T>) => void}
     */
    function debounce(fn, wait) {
        /** @type {ReturnType<typeof setTimeout> | undefined} */
        var timer;
        return /** @this {unknown} @param {Parameters<T>} args */ function (...args) {
            var context = this;
            clearTimeout(timer);
            timer = setTimeout(function () {
                fn.apply(context, args);
            }, wait);
        };
    }

    /**
     * @param {Element} host
     * @returns {number}
     */
    function zoomIn(host) {
        var probe = document.createElement('i');
        probe.style.cssText = 'position:absolute;width:100px;height:0;visibility:hidden';
        host.appendChild(probe);
        var zoom = probe.getBoundingClientRect().width / 100;
        probe.remove();

        return zoom || 1;
    }

    /** @type {Map<Element, AbortController>} */
    var lives = new Map();

    /**
     * @param {Element} element
     * @returns {AbortSignal}
     */
    function lifetime(element) {
        var life = lives.get(element);
        if (!life) {
            life = new AbortController();
            lives.set(element, life);
        }

        return life.signal;
    }

    function sweep() {
        lives.forEach(function (life, element) {
            if (!element.isConnected) {
                lives.delete(element);
                life.abort();
            }
        });
    }

    document.addEventListener('htmx:beforeCleanupElement', function (event) {
        var element = /** @type {Element} */ (event.target);
        var life = lives.get(element);
        if (life) {
            lives.delete(element);
            life.abort();
        }
    });
    document.addEventListener('htmx:afterSettle', sweep);
    document.addEventListener('htmx:historyRestore', sweep);

    // Chromium keeps an <img> swapped out inside a <picture> with <source>s registered for viewport changes, and with it the whole old page.
    document.addEventListener('htmx:beforeSwap', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        var target = detail.target;
        if (detail.shouldSwap && target instanceof Element) {
            target.querySelectorAll('picture > source').forEach(function (source) {
                source.remove();
            });
        }
    });

    // A fragment is rendered with the page's own nonce, so its scripts run in this page and its head matches.
    document.addEventListener('htmx:configRequest', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail;
        if (pageNonce && detail && detail.headers) {
            detail.headers['X-Flute-Nonce'] = pageNonce;
        }
    });
    document.addEventListener('htmx:historyCacheMiss', function (event) {
        var xhr = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.xhr;
        if (pageNonce && xhr instanceof XMLHttpRequest) {
            xhr.setRequestHeader('X-Flute-Nonce', pageNonce);
        }
    });
    onReady(function () {
        if (pageNonce && window.htmx) {
            window.htmx.config.inlineScriptNonce = pageNonce;
        }
    });

    /** @param {(script: HTMLScriptElement) => void} each */
    function headScripts(each) {
        document.head.querySelectorAll('script[nonce]').forEach(function (node) {
            each(/** @type {HTMLScriptElement} */ (node));
        });
    }
    // The head merge compares markup: with the attribute blanked every script would look new and run twice.
    document.addEventListener('htmx:beforeHeadMerge', function () {
        headScripts(function (script) {
            script.setAttribute('nonce', script.nonce || '');
        });
    });
    document.addEventListener('htmx:afterHeadMerge', function () {
        headScripts(function (script) {
            var value = script.nonce || '';
            script.setAttribute('nonce', '');
            script.nonce = value;
        });
    });

    /** @param {Element} element */
    function awake(element) {
        var modes = (element.getAttribute('data-poll-awake') || '').split(/\s+/);
        var box = modes.indexOf('parent') !== -1 ? element.parentElement : element;
        return document.visibilityState === 'visible' &&
            !window.matchMedia('(prefers-reduced-data: reduce)').matches &&
            (modes.indexOf('seen') === -1 && modes.indexOf('parent') === -1 || !box || !box.checkVisibility || box.checkVisibility()) &&
            (modes.indexOf('idle') === -1 || !element.contains(document.activeElement)) &&
            (modes.indexOf('view') === -1 || inView(element));
    }

    // On screen, and not in the visitor's hands: a swap would drop the hover or the menu they opened.
    /** @param {Element} element */
    function inView(element) {
        var box = element.getBoundingClientRect();
        return box.top < window.innerHeight && box.bottom > 0 &&
            !element.matches(':hover') && !element.querySelector('[aria-expanded=true]');
    }

    // htmx announces every trigger but a poll's turn: what follows it without an announcement is the poll.
    /** @type {EventTarget | null} */
    var announced = null;
    document.addEventListener('htmx:trigger', function (event) {
        announced = event.target;
    });

    // Trigger filters (`every 5s [cond]`, `change[cond]`) are code the script policy does not run: these two attributes stand in.
    document.addEventListener('htmx:confirm', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        var element = detail.elt;
        var trigger = detail.triggeringEvent;
        var poll = !trigger && announced !== element;
        announced = null;
        if (!(element instanceof Element)) {
            return;
        }
        if ((poll || (trigger && trigger.type === 'visibilitychange')) && element.hasAttribute('data-poll-awake') && !awake(element)) {
            event.preventDefault();
            return;
        }
        var ignore = element.getAttribute('data-change-ignore');
        if (ignore && trigger && trigger.type === 'change' && trigger.target instanceof Element && trigger.target.matches(ignore)) {
            event.preventDefault();
        }
    });

    /**
     * @param {unknown} value
     * @returns {string}
     */
    function escapeHtml(value) {
        if (!value) {
            return '';
        }

        var div = document.createElement('div');
        div.textContent = String(value);
        return div.innerHTML;
    }

    window.Flute = Object.assign(existing, {
        __bridgeVersion: 1,
        meta: meta,
        url: url,
        csrf: csrf,
        headers: headers,
        request: request,
        onReady: onReady,
        debounce: debounce,
        escapeHtml: escapeHtml,
        lifetime: lifetime,
        zoomIn: zoomIn,
        nonce: pageNonce,
    });

    window.u = window.u || url;
    window.dispatchEvent(new CustomEvent('flute:bridge-ready', { detail: window.Flute }));
})();
