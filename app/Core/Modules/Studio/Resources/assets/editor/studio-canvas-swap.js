// @ts-check
/**
 * A canvas reload the owner never sees blank: the new page loads first in a copy laid over the canvas (same box,
 * scroll and colour scheme, entry animations at rest), then the canvas reloads under it and the copy goes once the
 * canvas has painted. Reloads asked for meanwhile collapse into one more.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.canvasSwap) return;

    var doc = global.document;
    var SCROLL_KEY = 'flute-studio-canvas-scroll';
    var LOAD_MS = 10000;
    /** @type {Promise<void> | null} */
    var running = null;
    /** @type {string | null} */
    var queued = null;

    /** @param {number} n */
    function frames(n) {
        return new Promise(function (resolve) {
            (function step(k) {
                if (!k) resolve(undefined);
                else global.requestAnimationFrame(function () { step(k - 1); });
            })(n);
        });
    }

    /** @param {HTMLIFrameElement} frame @returns {Promise<void>} */
    function loaded(frame) {
        return new Promise(function (resolve) {
            var timer = global.setTimeout(resolve, LOAD_MS);

            frame.addEventListener('load', function () { global.clearTimeout(timer); resolve(); }, { once: true });
        });
    }

    /** A fresh page's entry animations, ended: the copy and the canvas show the page at rest. @param {Window | null} win */
    function rest(win) {
        try {
            /** @type {Animation[]} */ (win ? win.document.getAnimations() : []).forEach(function (a) {
                var t = a.effect ? a.effect.getComputedTiming() : null;

                if (t && t.endTime !== Infinity) a.finish();
            });
        } catch (e) { /* a foreign page: it plays its entry */ }
    }

    /** @param {HTMLIFrameElement} frame @param {string} src */
    function cover(frame, src) {
        var box = frame.getBoundingClientRect();
        var stage = (frame.parentElement || frame).getBoundingClientRect();
        var w = frame.offsetWidth || 1;
        var h = frame.offsetHeight || 1;
        var k = box.width / w || 1;
        var win = frame.contentWindow;
        var scroll = { x: win ? win.scrollX : 0, y: win ? win.scrollY : 0 };
        var scheme = '';
        var ghost = doc.createElement('iframe');
        var clip = [stage.top - box.top, box.right - stage.right, box.bottom - stage.bottom, stage.left - box.left].map(function (v) { return Math.max(0, v / k) + 'px'; }).join(' ');

        try { scheme = (frame.contentDocument && frame.contentDocument.documentElement.getAttribute('data-theme')) || ''; } catch (e) { /* foreign */ }
        ghost.setAttribute('aria-hidden', 'true');
        ghost.setAttribute('inert', '');
        ghost.tabIndex = -1;
        ghost.style.cssText = 'position:fixed;margin:0;border:0;pointer-events:none;visibility:hidden;transform-origin:0 0;z-index:1'
            + ';left:' + box.left + 'px;top:' + box.top + 'px;width:' + w + 'px;height:' + h + 'px;transform:scale(' + k + ');clip-path:inset(' + clip + ')';
        ghost.src = src;
        doc.body.appendChild(ghost);

        return loaded(ghost).then(function () {
            var gw = ghost.contentWindow;

            try {
                if (gw && scheme) gw.document.documentElement.setAttribute('data-theme', scheme);
                rest(gw);
                if (gw) gw.scrollTo({ left: scroll.x, top: scroll.y, behavior: 'instant' });
            } catch (e) { /* foreign */ }

            return frames(2);
        }).then(function () {
            ghost.style.visibility = 'visible';

            return { ghost: ghost, scroll: scroll };
        });
    }

    /** @param {HTMLIFrameElement} frame @param {string} src @returns {Promise<void>} */
    function swap(frame, src) {
        return cover(frame, src).then(function (c) {
            try {
                global.sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ path: new URL(src, global.location.href).pathname, x: c.scroll.x, y: c.scroll.y }));
            } catch (e) { /* no storage: the canvas starts at the top, the copy hides it */ }
            var done = loaded(frame);

            frame.src = src;

            return done.then(function () {
                rest(frame.contentWindow);

                return frames(2);
            }).then(function () { c.ghost.remove(); });
        });
    }

    /** @param {HTMLIFrameElement} frame @param {string} src @returns {Promise<void>} */
    function reload(frame, src) {
        if (running) {
            queued = src;

            return running;
        }
        running = swap(frame, src).catch(function () { frame.src = src; }).then(function () {
            var next = queued;

            running = null;
            queued = null;
            if (next !== null) return reload(frame, next);
        });

        return running;
    }

    S.canvasSwap = { reload: reload };
})(window);
