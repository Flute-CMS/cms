// @ts-check
/** Motion helpers for what CSS cannot do: push/rise of a swapped host, FLIP, height collapse, indicator travel. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.motion) return;

    var root = global.document.documentElement;
    var query = global.matchMedia ? global.matchMedia('(prefers-reduced-motion: reduce)') : null;

    /** Custom properties compute with var() substituted. @param {string} name */
    function token(name) {
        return getComputedStyle(root).getPropertyValue(name).trim();
    }

    /** @param {string} name */
    function ms(name) {
        var v = token(name);

        return v.endsWith('ms') ? parseFloat(v) : (parseFloat(v) || 0) * 1000;
    }

    function reduced() {
        return !!(query && query.matches) || ms('--studio-dur-move') === 0;
    }

    /**
     * A host that just became visible arrives: 'forward' from the right, 'back' from the left, 'rise' from below.
     * @param {Element} el @param {'forward' | 'back' | 'rise'} how
     */
    function enter(el, how) {
        if (reduced() || !el.animate) return;
        var from = Number(token('--studio-rise-from')) || 0.6;
        var dist = how === 'rise' ? token('--studio-rise') : token('--studio-push');
        var start = how === 'rise' ? '0 ' + dist : (how === 'back' ? '-' : '') + dist + ' 0';

        el.animate([{ opacity: from, translate: start }, { opacity: 1, translate: '0 0' }], {
            duration: ms(how === 'rise' ? '--studio-dur-swap' : '--studio-dur-move'),
            easing: token(how === 'rise' ? '--studio-ease-enter' : '--studio-ease-move'),
        });
    }

    /**
     * Rows of a list that just opened arrive one after another (the first few; the rest come with the last).
     * Never on first paint: callers run it on an action only.
     * @param {ArrayLike<Element>} items
     */
    function stagger(items) {
        if (reduced()) return;
        var step = ms('--studio-stagger');
        var dist = token('--studio-rise');
        var duration = ms('--studio-dur-move');
        var easing = token('--studio-ease-move');

        // Past the first screenful nothing is seen arriving: those rows are left alone.
        Array.prototype.slice.call(items, 0, 16).forEach(function (/** @type {Element} */ el, /** @type {number} */ i) {
            if (el.animate) el.animate([{ opacity: 0, translate: '0 ' + dist }, { opacity: 1, translate: '0 0' }], { duration: duration, delay: Math.min(i, 8) * step, easing: easing, fill: 'backwards' });
        });
    }

    /**
     * FLIP: measure items, run `mutate` (re-render), animate moved items from their old place.
     * @param {Element} list @param {string} selector @param {(el: Element) => string} keyOf @param {() => void} mutate
     */
    function flip(list, selector, keyOf, mutate) {
        var still = reduced();
        /** @type {Record<string, number>} */
        var before = {};

        if (!still) list.querySelectorAll(selector).forEach(function (el) { before[keyOf(el)] = el.getBoundingClientRect().top; });
        mutate();
        if (still) return;
        var duration = ms('--studio-dur-move');
        var easing = token('--studio-ease-move');

        list.querySelectorAll(selector).forEach(function (el) {
            var was = before[keyOf(el)];

            if (was === undefined) return;
            var dy = was - el.getBoundingClientRect().top;

            if (Math.abs(dy) >= 1) el.animate([{ translate: '0 ' + dy + 'px' }, { translate: '0 0' }], { duration: duration, easing: easing });
        });
    }

    /** @type {WeakMap<HTMLElement, Animation>} */
    var toggles = new WeakMap();

    /** @param {HTMLElement} el @param {boolean} open */
    function toggle(el, open) {
        var prev = toggles.get(el);

        // A quick close→open: the first run's end must not hide the group in the middle of the second.
        if (prev) {
            prev.onfinish = prev.oncancel = null;
            prev.cancel();
            toggles.delete(el);
            el.style.overflow = '';
        }
        if (reduced() || !el.animate) {
            el.hidden = !open;
            return;
        }
        el.hidden = false;
        var h = el.scrollHeight + 'px';
        var run = el.animate(
            open ? [{ height: '0px', opacity: 0 }, { height: h, opacity: 1 }] : [{ height: h, opacity: 1 }, { height: '0px', opacity: 0 }],
            { duration: ms('--studio-dur-move'), easing: token('--studio-ease-move') }
        );

        toggles.set(el, run);
        el.style.overflow = 'hidden';
        run.onfinish = run.oncancel = function () {
            toggles.delete(el);
            el.style.overflow = '';
            el.hidden = !open;
        };
    }

    /**
     * Moves an indicator/thumb over `target` (no transition on the first placement: first paint is still).
     * @param {HTMLElement} indicator @param {HTMLElement | null} target
     */
    function slide(indicator, target) {
        var host = indicator.parentElement;

        if (!target || !target.offsetWidth) {
            indicator.hidden = true;
            return;
        }
        indicator.hidden = false;
        indicator.style.width = target.offsetWidth + 'px';
        indicator.style.height = target.offsetHeight + 'px';
        indicator.style.translate = target.offsetLeft + 'px ' + target.offsetTop + 'px';
        if (host && !host.hasAttribute('data-thumb-ready')) global.requestAnimationFrame(function () { if (host) host.setAttribute('data-thumb-ready', ''); });
    }

    S.motion = { enter: enter, flip: flip, toggle: toggle, slide: slide, stagger: stagger, reduced: reduced, ms: ms, token: token };
})(window);
