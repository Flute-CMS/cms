// @ts-check

(function () {
    'use strict';

    var MOBILE_MAX_WIDTH = 768;

    function isMobileDevice() {
        return window.innerWidth <= MOBILE_MAX_WIDTH;
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? meta.getAttribute('content') : null;
    }

    /**
     * @param {(...args: any[]) => void} fn
     * @param {number} wait
     * @returns {(this: unknown, ...args: any[]) => void}
     */
    function debounce(fn, wait) {
        /** @type {ReturnType<typeof setTimeout> | null} */
        var timer = null;

        return function () {
            var args = /** @type {any} */ (arguments);
            var self = this;

            if (timer) clearTimeout(timer);
            timer = setTimeout(function () {
                timer = null;
                fn.apply(self, args);
            }, wait);
        };
    }

    /** @param {unknown} value */
    function escapeHtml(value) {
        var probe = document.createElement('div');
        probe.textContent = value === null || value === undefined ? '' : String(value);

        return probe.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /** @param {(root: ParentNode) => void} fn */
    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () { fn(document); });

            return;
        }

        fn(document);
    }

    /**
     * Runs on first paint and on every htmx-loaded fragment, scoped to that fragment.
     * @param {(root: ParentNode) => void} fn
     */
    function onMount(fn) {
        onReady(fn);
        document.body.addEventListener('htmx:load', function (event) {
            var detail = /** @type {CustomEvent<{ elt?: Element } | null>} */ (event).detail;
            fn((detail && detail.elt) || document);
        });
    }

    /**
     * Matches inside a fragment root, including the root itself.
     * @param {Partial<ParentNode> | null | undefined} root
     * @param {string} selector
     * @returns {Element[]}
     */
    function findAll(root, selector) {
        var scope = /** @type {ParentNode & Partial<Pick<Element, 'matches'>>} */ (root && root.querySelectorAll ? root : document);
        /** @type {Element[]} */
        var found = [];

        if (scope.matches && scope.matches(selector)) found.push(/** @type {Element} */ (scope));
        scope.querySelectorAll(selector).forEach(function (el) { found.push(el); });

        return found;
    }

    window.FluteTheme = Object.assign(window.FluteTheme || {}, {
        isMobileDevice: isMobileDevice,
        csrfToken: csrfToken,
        debounce: debounce,
        escapeHtml: escapeHtml,
        onReady: onReady,
        onMount: onMount,
        findAll: findAll,
    });

    window.isMobileDevice = isMobileDevice;
})();
