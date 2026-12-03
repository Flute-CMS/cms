// @ts-check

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
 * Fallback URL builder used until flute-bridge installs its own `window.u`.
 *
 * @param {string|URL=} path
 * @returns {string}
 */
function legacyUrl(path) {
    var meta = document.querySelector('[name="site_url"]');
    var base = meta ? meta.getAttribute('content') || '/' : '/';

    if (path === undefined || path === null || path === '') {
        return base;
    }

    var value = String(path);
    if (value.startsWith('//') || /^[a-z][a-z0-9+.-]*:/i.test(value)) {
        return value;
    }

    return base.replace(/\/+$/, '') + '/' + value.replace(/^\/+/, '');
}

window.u = window.u || legacyUrl;

/**
 * @param {string|URL=} path
 * @returns {string}
 */
function appUrl(path) {
    if (window.Flute && typeof window.Flute.url === 'function') {
        return window.Flute.url(path);
    }

    return u(path);
}

/**
 * @param {string} name
 * @param {string} value
 * @param {number=} days
 * @returns {void}
 */
function setCookie(name, value, days) {
    var parts = [
        encodeURIComponent(name) + '=' + encodeURIComponent(value == null ? '' : value),
        'path=/',
        'SameSite=Lax',
    ];

    if (days) {
        parts.push('expires=' + new Date(Date.now() + days * 86400000).toUTCString());
    }

    if (location.protocol === 'https:') {
        parts.push('Secure');
    }

    document.cookie = parts.join('; ');
}

/**
 * @param {string} cname
 * @returns {string}
 */
function getCookie(cname) {
    // Split first, decode after: decoding the whole header up front turns an
    // encoded `;` inside a value into a separator and corrupts the parse.
    var target = encodeURIComponent(cname);
    var pairs = document.cookie ? document.cookie.split(';') : [];

    for (var i = 0; i < pairs.length; i++) {
        var separator = pairs[i].indexOf('=');
        if (separator === -1) continue;

        if (pairs[i].slice(0, separator).trim() !== target) continue;

        var raw = pairs[i].slice(separator + 1).trim();
        try {
            return decodeURIComponent(raw);
        } catch (_) {
            return raw;
        }
    }

    return '';
}

/**
 * @param {string} name
 * @returns {void}
 */
function eraseCookie(name) {
    document.cookie =
        encodeURIComponent(name) +
        '=; Path=/; Expires=Thu, 01 Jan 1970 00:00:01 GMT; SameSite=Lax' +
        (location.protocol === 'https:' ? '; Secure' : '');
}

/**
 * @template {(...args: any[]) => any} T
 * @param {T} func
 * @param {number} delay
 * @returns {(...args: Parameters<T>) => void}
 */
function debounce(func, delay) {
    /** @type {number|undefined} */
    var debounceTimer;

    return /** @this {unknown} */ function () {
        var context = this;
        var args = /** @type {Parameters<T>} */ (/** @type {unknown} */ (arguments));
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            func.apply(context, args);
        }, delay);
    };
}

window.csrfToken = csrfToken;
window.appUrl = appUrl;
window.setCookie = setCookie;
window.getCookie = getCookie;
window.eraseCookie = eraseCookie;
window.debounce = debounce;
