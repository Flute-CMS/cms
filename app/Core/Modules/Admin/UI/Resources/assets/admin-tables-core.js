// @ts-check
/**
 * Admin tables runtime: shared core (CSRF/url helpers, l10n, error toast, fetch with timeout, enhance/teardown).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    function ui() {
        return global.FluteUI || null;
    }

    function csrf() {
        var el = doc.querySelector('meta[name="csrf-token"]');
        return el ? el.getAttribute('content') || '' : '';
    }

    // Every htmx request in the admin carries the CSRF token (hx-post on sortable
    // lists, hx-get fragments are harmless). The admin fetch helpers set it
    // themselves; this covers raw hx-* attributes. A rotated token from any
    // response is written back so the next request uses it.
    if (!global.__fluteAdminCsrfHook) {
        global.__fluteAdminCsrfHook = true;
        doc.addEventListener('htmx:configRequest', function (evt) {
            var detail = /** @type {CustomEvent} */ (evt).detail;
            var headers = detail && detail.headers;
            var token = csrf();
            if (headers && token && !headers['X-CSRF-Token']) {
                headers['X-CSRF-Token'] = token;
            }
        });
        doc.addEventListener('htmx:afterOnLoad', function (evt) {
            var detail = /** @type {CustomEvent} */ (evt).detail;
            var xhr = detail && detail.xhr;
            var fresh = xhr && xhr.getResponseHeader ? xhr.getResponseHeader('X-CSRF-Token') : null;
            var meta = doc.querySelector('meta[name="csrf-token"]');
            if (fresh && meta) {
                meta.setAttribute('content', fresh);
            }
        });
    }

    /** @param {string} path */
    function base(path) {
        if (global.FluteBridge && typeof global.FluteBridge.url === 'function') {
            return global.FluteBridge.url(path);
        }
        if (typeof global.u === 'function') {
            return global.u(path);
        }
        return path;
    }

    /**
     * Call fn(root) if fn is a function, swallowing errors (best-effort).
     * @param {unknown} fn
     * @param {unknown} [root]
     */
    function safe(fn, root) {
        if (typeof fn === 'function') {
            try {
                fn(root);
            } catch (e) {
                /* an enhancer failure must not break the surface */
            }
        }
    }

    /**
     * Re-runs the shared enhancers on an injected root. No synthesized htmx:* events: they would trip htmx's own listeners and throw.
     * @param {Element|Document|DocumentFragment|null|undefined} root
     */
    function enhance(root) {
        if (!root) {
            return;
        }
        // Table styles are written for the page scope; a table in a modal or a drawer gets one of its own.
        /** @type {Element[]} */
        var tables = Array.prototype.slice.call(root.querySelectorAll ? root.querySelectorAll('.flute-table') : []);
        var host = /** @type {Element} */ (root);
        if (host.matches && host.matches('.flute-table')) {
            tables.push(host);
        }
        tables.forEach(function (table) {
            if (!table.parentNode || table.closest('.flute-ui-page')) {
                return;
            }
            var scope = doc.createElement('div');
            scope.className = 'flute-ui-page';
            table.parentNode.insertBefore(scope, table);
            scope.appendChild(table);
        });
        // Open when-groups before Select mounts — closed groups are
        // display:none and zero-size triggers break dropdown positioning.
        ns.applyReactive(root);
        // Rows first: the repeater drops its spare rows, then their lists are mounted once.
        safe(global.FluteRepeater && global.FluteRepeater.init, root);
        safe(global.FluteValueList && global.FluteValueList.init, root);
        safe(global.Select && global.Select.init && global.Select.init.bind(global.Select), root);
        safe(global.FlutePicker && global.FlutePicker.init, root);
        safe(global.initDatePickers, root);
        // Kit families the shell loads (the term field's presets) start hidden until their init runs.
        safe(global.UIKitControls && global.UIKitControls.init, root);
        // hx-* in an injected surface (a cell redrawn as its input changes) work only once htmx has seen them.
        safe(global.htmx && global.htmx.process && global.htmx.process.bind(global.htmx), root);
        safe(global.initColorPickers, root);
        safe(
            global.fluteRichTextEditor
                && global.fluteRichTextEditor.initialize
                && global.fluteRichTextEditor.initialize.bind(global.fluteRichTextEditor),
            root,
        );
        safe(global.initializeSortables, root);
        safe(global.refreshCharts, root);
        var dirty = global.FluteAdminUI && global.FluteAdminUI.dirty;
        if (dirty && typeof dirty.init === 'function') {
            safe(dirty.init.bind(dirty));
        }
        // Second pass after widgets mount — enable/disable native + .fs triggers.
        ns.applyReactive(root);
        safe(ns.hydrateLiveMetrics, root);
        safe(ns.hydrateScanZones, root);
        safe(ns.hydrateConsoles, root);
    }

    /**
     * Cleanup before a node is removed, so enhancers can destroy their instances and not leak across swaps.
     * @param {Element|Document|DocumentFragment|null|undefined} root
     */
    function teardown(root) {
        if (!root) {
            return;
        }
        safe(global.destroySortablesIn, root);
    }

    /**
     * Show an error toast (falls back to a re-dispatched event if no toaster).
     * @param {string|null} [message]
     */
    function toastError(message) {
        var u = ui();
        var text = message || l10n('action_failed', 'Could not complete the action. Please try again.');
        if (u && u.toasts && typeof u.toasts.show === 'function') {
            u.toasts.show({ message: text, type: 'error' });
            return;
        }
        try {
            doc.body.dispatchEvent(
                new global.CustomEvent('flute:toast', { detail: { message: text, type: 'error' }, bubbles: true })
            );
        } catch (e) {
            /* no CustomEvent — nothing else we can do to surface it */
        }
    }

    /**
     * fetch with a hard timeout, so a hung request cannot leave a skeleton or aria-busy fragment up forever.
     * @param {string} url
     * @param {RequestInit} [options]
     * @param {number} [ms]
     */
    function fetchWithTimeout(url, options, ms) {
        options = options || {};
        // A server that puts a lifetime on every answer (`expires max`) would have a reload shown from the browser's cache.
        options.cache = options.cache || 'no-store';
        if (typeof AbortController === 'undefined') {
            return global.fetch(url, options);
        }
        var controller = new AbortController();
        // A caller's own signal (a newer reload superseding this one) aborts it too.
        if (options.signal) {
            options.signal.addEventListener('abort', function () {
                controller.abort();
            });
        }
        options.signal = controller.signal;
        var timer = global.setTimeout(function () {
            controller.abort();
        }, ms || 20000);
        return global.fetch(url, options).finally(function () {
            global.clearTimeout(timer);
        });
    }

    /** @param {Response} response */
    function headerHasToast(response) {
        var trigger = response.headers.get('HX-Trigger') || '';
        return trigger.indexOf('flute:toast') !== -1 || trigger.indexOf('toast') !== -1;
    }

    /**
     * Localized UI strings exposed by shell-chrome (window.FluteAdminL10n).
     * @param {string} key
     * @param {string} fallback
     */
    function l10n(key, fallback) {
        var map = global.FluteAdminL10n || {};
        return typeof map[key] === 'string' && map[key] !== '' ? map[key] : fallback;
    }

    var boostCount = 0;

    // Raw-fetch work reports through the shell's page loader, same as htmx
    // navigation — a second bar of its own read as two competing loaders.
    /** @param {number} delta */
    function boostBar(delta) {
        var running = boostCount > 0;
        boostCount = Math.max(0, boostCount + delta);

        var progress = global.FluteShellProgress;
        if (!progress) return;

        if (!running && boostCount > 0) {
            progress.start();
        } else if (running && boostCount === 0) {
            progress.finish();
        }
    }

    ns.ui = ui;
    ns.csrf = csrf;
    ns.base = base;
    ns.safe = safe;
    ns.enhance = enhance;
    ns.teardown = teardown;
    ns.toastError = toastError;
    ns.fetchWithTimeout = fetchWithTimeout;
    ns.headerHasToast = headerHasToast;
    ns.l10n = l10n;
    ns.boostBar = boostBar;
})(window);
