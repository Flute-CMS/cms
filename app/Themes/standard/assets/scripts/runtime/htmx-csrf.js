// @ts-check

(function () {
    'use strict';

    if (!htmx) return;

    /** @type {WeakSet<Element>} */
    var retried = new WeakSet();

    /** @param {string|null|undefined} token */
    function storeToken(token) {
        if (!token) return;

        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', token);
    }

    window.addEventListener('htmx:configRequest', function (evt) {
        var token = /** @type {FluteThemeUtils} */ (window.FluteTheme).csrfToken();
        if (token) /** @type {CustomEvent<{ headers: Record<string, string> }>} */ (evt).detail.headers['X-CSRF-Token'] = token;
    });

    htmx.on('htmx:afterOnLoad', function (evt) {
        storeToken(/** @type {FluteThemeHtmxEvent} */ (evt).detail.xhr?.getResponseHeader('X-CSRF-Token'));
    });

    // Token expiry answers 403 with a fresh token — replay the request once.
    htmx.on('htmx:beforeOnLoad', function (event) {
        var evt = /** @type {FluteThemeHtmxEvent} */ (event);
        var xhr = evt.detail.xhr;
        if (xhr?.status !== 403 || xhr.getResponseHeader('X-Elevation-Required')) return;

        var token = xhr.getResponseHeader('X-CSRF-Token');
        const elt = evt.detail.requestConfig?.elt;
        if (!token || !elt || retried.has(elt)) return;

        retried.add(elt);
        storeToken(token);
        evt.preventDefault();

        var config = /** @type {FluteThemeHtmxRequestConfig} */ (evt.detail.requestConfig);
        htmx.ajax(config.verb, config.path, {
            source: elt,
            target: config.target,
            swap: config.swap,
            values: config.parameters,
        }).finally(function () { retried.delete(elt); });
    });
})();
