// @ts-check

/**
 * Profile-effect player for [data-pfx] layer lists. Under prefers-reduced-motion the effect stays visible as its loop
 * layers only, without the intro and without replays.
 * A layer is {src, loop, start, duration, loop_delay, z, x, y, w} on Discord's 450px reference card. An intro (loop=false)
 * shows at `start` for `duration` ms once; a loop layer with loop_delay hides after `duration` and returns after the delay
 * as a fresh <img>, so the APNG restarts. Any change of data-pfx or a new [data-pfx] replays from 0.
 */
(function () {
    'use strict';

    var reduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    /** @type {WeakMap<Element, number[]>} */
    var timers = new WeakMap();

    /**
     * @typedef {{ src?: unknown, loop?: unknown, start?: unknown, duration?: unknown, loop_delay?: unknown, z?: unknown, x?: unknown, y?: unknown, w?: unknown }} FxLayer
     */

    /** @param {Element} el */
    function clear(el) {
        (timers.get(el) || []).forEach(function (t) { clearTimeout(t); });
        timers.set(el, []);
        el.replaceChildren();
    }

    /**
     * @param {Element} el
     * @param {number} ms
     * @param {() => void} fn
     */
    function later(el, ms, fn) {
        var list = timers.get(el) || [];
        list.push(window.setTimeout(function () { if (el.isConnected) fn(); }, Math.max(0, ms)));
        timers.set(el, list);
    }

    /** @param {unknown} v */
    function num(v) { return typeof v === 'number' && isFinite(v) ? v : 0; }

    /**
     * @param {Element} el
     * @param {FxLayer} layer
     */
    function show(el, layer) {
        var img = document.createElement('img');
        img.className = 'pfx__layer';
        img.alt = '';
        img.decoding = 'async';
        img.style.setProperty('--pfx-x', String(num(layer.x)));
        img.style.setProperty('--pfx-y', String(num(layer.y)));
        img.style.setProperty('--pfx-w', String(num(layer.w) || 450));
        img.style.zIndex = String(num(layer.z));
        img.src = String(layer.src || '');
        el.appendChild(img);
        return img;
    }

    /**
     * @param {Element} el
     * @param {FxLayer} layer
     */
    function run(el, layer) {
        var img = show(el, layer);
        var dur = num(layer.duration);
        var gap = num(layer.loop_delay);
        if (!layer.loop) {
            if (dur > 0) later(el, dur, function () { img.remove(); });
            return;
        }
        if (dur > 0 && gap > 0) {
            later(el, dur, function () { img.remove(); });
            later(el, dur + gap, function () { run(el, layer); });
        }
    }

    /**
     * (Re)start the effect in a [data-pfx] container.
     * @param {Element} el
     */
    function play(el) {
        clear(el);
        var layers;
        try { layers = JSON.parse(el.getAttribute('data-pfx') || '[]'); } catch (e) { layers = []; }
        if (!Array.isArray(layers)) return;
        if (reduce && reduce.matches) {
            var valid = layers.filter(function (/** @type {FxLayer | null} */ l) { return !!(l && l.src); });
            var still = valid.filter(function (/** @type {FxLayer} */ l) { return !!l.loop; });
            (still.length ? still : valid.slice(-1)).forEach(function (/** @type {FxLayer} */ l) { show(el, l); });
            return;
        }
        layers.forEach(function (/** @type {FxLayer | null} */ layer) {
            if (!layer || !layer.src) return;
            var start = num(layer.start);
            if (start > 0) later(el, start, function () { run(el, layer); });
            else run(el, layer);
        });
    }

    /** @param {Node} root */
    function scan(root) {
        if (root instanceof Element && root.hasAttribute('data-pfx')) play(root);
        if (root instanceof Element || root instanceof Document) root.querySelectorAll('[data-pfx]').forEach(play);
    }

    /**
     * Put (or with an empty spec remove) the effect overlay `.pfx.<cls>` directly inside `host`.
     * Setting data-pfx — even to the same value — replays it through the observer below.
     * @param {Element} host
     * @param {string} cls
     * @param {string} spec JSON layer list ('' / '[]' = no effect)
     */
    function set(host, cls, spec) {
        var el = host.querySelector(':scope > .' + cls);
        if (!spec || spec === '[]') {
            if (el) el.remove();
            return;
        }
        if (el) {
            el.setAttribute('data-pfx', spec);
            return;
        }
        el = document.createElement('div');
        el.className = 'pfx ' + cls;
        el.setAttribute('aria-hidden', 'true');
        el.setAttribute('data-pfx', spec);
        host.appendChild(el);
    }

    window.FluteFx = { play: play, set: set };

    new MutationObserver(function (records) {
        records.forEach(function (r) {
            if (r.type === 'attributes') {
                if (r.target instanceof Element) play(r.target);
                return;
            }
            r.addedNodes.forEach(function (n) {
                // Layer <img>s this player appends are not containers; skip them cheaply.
                if (n instanceof Element && !n.classList.contains('pfx__layer')) scan(n);
            });
        });
    }).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-pfx'] });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(document); });
    else scan(document);
})();
