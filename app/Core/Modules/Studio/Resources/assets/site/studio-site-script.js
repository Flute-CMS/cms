// @ts-check
/**
 * Prelude of the site script file (SiteScript::tag puts the author's code right after it):
 * `flute.site.ready(fn)` runs fn now and after every navigation without a reload; a throwing fn is reported, never rethrown.
 */
(function (global) {
    'use strict';

    var flute = global.flute || (global.flute = {});
    var tag = document.currentScript;
    var offset = Number(tag && tag.getAttribute('data-line')) || 0;
    /** @type {Array<() => void>} */
    var fns = [];
    /** @type {{ message: string, line: number }[]} */
    var errors = [];

    /** @param {unknown} e */
    function fail(e) {
        var err = /** @type {{ message?: unknown, stack?: unknown }} */ (e && typeof e === 'object' ? e : {});
        var at = /site-[a-f0-9]+\.js:(\d+)/.exec(String(err.stack || ''));

        errors.push({ message: String(err.message || e), line: at ? Number(at[1]) - offset : 0 });
        global.console.error('[site-script]', e);
    }

    /** @param {() => void} fn */
    function run(fn) {
        try { fn(); } catch (e) { fail(e); }
    }

    var queued = false;

    function all() {
        if (queued) return;
        queued = true;
        // After the swap has settled, once per navigation.
        global.setTimeout(function () {
            queued = false;
            fns.forEach(run);
        }, 0);
    }

    // The address changed without a reload: that is a navigation, whatever the theme targets (afterSettle fires per element).
    ['htmx:pushedIntoHistory', 'htmx:replacedInHistory', 'htmx:historyRestore'].forEach(function (name) {
        document.addEventListener(name, all);
    });

    flute.site = {
        ready: function (fn) {
            if (typeof fn !== 'function') return;
            fns.push(fn);
            run(fn);
        },
        fail: fail,
        errors: errors,
    };
})(window);
