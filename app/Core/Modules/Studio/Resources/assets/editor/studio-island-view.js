// @ts-check
/** Island view: the black shape's spring morphs, ticker, result flash, the detached bubble. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;
    var doc = global.document;
    var island = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-island]'));

    if (!S || S.islandView || !island) return;

    var root = island;

    /** @param {string} name */
    var part = function (name) { return /** @type {HTMLElement} */ (root.querySelector('[data-studio-island-' + name + ']')); };
    var shape = part('shape');
    var card = part('card');
    var bubbleEl = part('bubble');
    var act = part('act');
    var mark = part('glyph');
    var meta = part('meta');
    var action = part('action');
    var line = /** @type {HTMLElement} */ (root.querySelector('[data-studio-status]'));
    var live = part('live');
    // In-place changes narrower than this keep the box still.
    var SAME = 4;
    var leaving = false;

    /**
     * A spring (stiffness 300, mass 1) sampled into `linear()` stops. Damping 26 overshoots a little;
     * critical damping settles without one. `at70` = share of the time until 70% of the travel.
     * @param {number} damping
     */
    function spring(damping) {
        var w = Math.sqrt(300);
        var z = damping / (2 * w);
        var wd = w * Math.sqrt(Math.max(0, 1 - z * z));
        var end = z < 1 ? 6.2 / (z * w) : 9 / w;
        var stops = [];
        var at70 = 1;

        for (var i = 0; i <= 24; i++) {
            var t = end * i / 24;
            var x = z < 1
                ? 1 - Math.exp(-z * w * t) * (Math.cos(wd * t) + z * w / wd * Math.sin(wd * t))
                : 1 - Math.exp(-w * t) * (1 + w * t);

            if (i === 24) x = 1;
            if (x >= 0.7 && at70 === 1) at70 = i / 24;
            stops.push(Math.round(x * 1000) / 1000);
        }
        var css = CSS.supports('animation-timing-function', 'linear(0, 1)') ? 'linear(' + stops.join(', ') + ')' : token('--studio-ease-spring');

        return { css: css, at70: at70 };
    }

    /** @param {string} name */
    function token(name) {
        return getComputedStyle(doc.documentElement).getPropertyValue(name).trim();
    }

    var GROW = spring(26);
    var SHRINK = spring(2 * Math.sqrt(300));

    function still() {
        return S.motion.reduced() || !shape.animate;
    }

    function shown() {
        return /** @type {HTMLElement | null} */ (Array.from(shape.children).find(function (node) {
            return !(/** @type {HTMLElement} */ (node).hidden) && !node.classList.contains('studio-island__ghost');
        }) || null);
    }

    /** A picture of old content: no hooks, ids, live region or focusable controls. @param {HTMLElement} node */
    function picture(node) {
        var copy = /** @type {HTMLElement} */ (node.cloneNode(true));

        [copy].concat(Array.from(copy.querySelectorAll('*'))).forEach(function (el) {
            Array.from(el.attributes).forEach(function (a) {
                if (a.name.indexOf('data-') === 0 || a.name === 'id' || a.name === 'role' || a.name === 'aria-live') el.removeAttribute(a.name);
            });
        });
        copy.setAttribute('aria-hidden', 'true');
        copy.setAttribute('inert', '');

        return copy;
    }

    /**
     * Runs `change`, then springs the shape from its box on screen (mid-flight included) to the new one.
     * Old content fades out as a ghost pinned to the old box; the new content rises in (the card once 70% grown).
     * @param {() => void} change @param {{ inPlace?: boolean }} [o]
     */
    function morph(change, o) {
        var inPlace = !!(o && o.inPlace);
        // Layout size, not the rect: a press or breath scale must not leak into the first keyframe.
        var from = { width: shape.offsetWidth, height: shape.offsetHeight };
        var radius = getComputedStyle(shape).borderRadius;
        var was = shown();

        shape.getAnimations().forEach(function (a) { if (a.id === 'morph') a.cancel(); });
        var ghost = still() || inPlace || !was ? null : picture(was);

        change();
        if (still()) return;
        var to = { width: shape.offsetWidth, height: shape.offsetHeight };
        var now = shown();

        if (inPlace && Math.abs(to.width - from.width) < SAME && Math.abs(to.height - from.height) < 1) return;
        var grow = to.width * to.height >= from.width * from.height;
        var spr = grow ? GROW : SHRINK;
        var duration = S.motion.ms('--studio-dur-island');

        shape.animate([
            { width: from.width + 'px', height: from.height + 'px', borderRadius: radius },
            { width: to.width + 'px', height: to.height + 'px', borderRadius: getComputedStyle(shape).borderRadius },
        ], { id: 'morph', duration: duration, easing: spr.css });
        if (!ghost || now === was) return;
        var shade = ghost;

        shape.querySelectorAll('.studio-island__ghost').forEach(function (old) { old.remove(); });
        ghost.classList.add('studio-island__ghost');
        ghost.style.width = from.width + 'px';
        ghost.style.height = from.height + 'px';
        shape.append(ghost);
        ghost.animate([{ opacity: 1 }, { opacity: 0 }], { duration: S.motion.ms('--studio-island-out'), easing: token('--studio-ease-exit'), fill: 'forwards' })
            .onfinish = function () { shade.remove(); };
        if (now) now.animate([{ opacity: 0, translate: '0 2px' }, { opacity: 1, translate: '0 0' }], {
            duration: S.motion.ms('--studio-dur-swap'),
            delay: now === card ? spr.at70 * duration : S.motion.ms('--studio-island-in-delay'),
            easing: token('--studio-ease-enter'),
            fill: 'backwards',
        });
    }

    /** @param {HTMLElement} line @param {string} text */
    function ticker(line, text) {
        if (still() || line.offsetParent === null) {
            line.textContent = text;
            return;
        }
        var old = picture(line);

        old.classList.add('studio-island__tick');
        /** @type {HTMLElement} */ (line.parentElement).append(old);
        line.textContent = text;
        var spr = token('--studio-ease-spring');

        old.animate([{ translate: '0 0', opacity: 1 }, { translate: '0 -100%', opacity: 0 }], { duration: S.motion.ms('--studio-island-tick-out'), easing: spr, fill: 'forwards' })
            .onfinish = function () { old.remove(); };
        line.animate([{ translate: '0 100%', opacity: 0 }, { translate: '0 0', opacity: 1 }], { duration: S.motion.ms('--studio-island-tick-in'), easing: spr });
    }

    /** @param {HTMLElement} mark */
    function flash(mark) {
        if (still()) return;
        mark.animate([{ scale: 0.6 }, { scale: 1 }], { duration: S.motion.ms('--studio-dur-island'), easing: GROW.css });
        shape.animate([{ scale: 1 }, { scale: 1.04 }, { scale: 1 }], { duration: S.motion.ms('--studio-island-breath'), easing: token('--studio-ease-move') });
    }

    /** @param {StudioIslandOpts} o */
    function glyph(o) {
        if (o.busy) {
            var ring = doc.createElement('span');

            ring.className = 'studio-island__ring';
            return ring;
        }
        return o.glyph || o.tone === 'success' ? S.icon(o.glyph || 'check') : null;
    }

    /**
     * The detached bubble: splits off the shape's right edge, holds one mark, merges back when given null.
     * @param {StudioIslandOpts | null} o @param {boolean} [done] the activity just finished
     */
    function bubble(o, done) {
        var b = bubbleEl;
        var tucked = 'calc(-100% - ' + token('--studio-island-gap') + ') 0';

        if (o) {
            var mark = glyph(o);

            b.replaceChildren();
            if (mark) b.append(mark);
            b.setAttribute('aria-label', o.text);
            live.textContent = o.text;
            b.setAttribute('data-tooltip', o.text);
            b.setAttribute('data-tone', o.tone || 'default');
            if (done && mark) flash(/** @type {HTMLElement} */ (mark));
            if (!b.hidden && !leaving) return;
            b.getAnimations().forEach(function (a) { a.cancel(); });
            leaving = false;
            b.hidden = false;
            if (!still()) b.animate([{ translate: tucked, scale: 0.6 }, { translate: '0 0', scale: 1 }], { duration: S.motion.ms('--studio-dur-island'), easing: GROW.css });
            return;
        }
        if (b.hidden || leaving) return;
        if (still()) {
            b.hidden = true;
            return;
        }
        leaving = true;
        b.animate([{ translate: '0 0', scale: 1 }, { translate: tucked, scale: 0.6 }], { duration: S.motion.ms('--studio-dur-island'), easing: SHRINK.css, fill: 'forwards' })
            .onfinish = function () {
                if (!leaving) return;
                leaving = false;
                b.hidden = true;
                b.getAnimations().forEach(function (a) { a.cancel(); });
            };
    }

    /** @param {StudioIslandOpts} o @param {StudioIslandOpts | null} prev */
    function fill(o, prev) {
        act.setAttribute('data-tone', o.tone || 'default');
        if (!prev || prev.busy !== o.busy || prev.glyph !== o.glyph || prev.tone !== o.tone) {
            var node = glyph(o);

            mark.replaceChildren();
            if (node) mark.append(node);
            mark.hidden = !node;
            if (node && prev && prev.busy && !o.busy && o.tone === 'success') flash(/** @type {HTMLElement} */ (node));
        }
        if (prev && prev.text !== o.text) ticker(line, o.text);
        else line.textContent = o.text;
        if (live.textContent !== o.text) live.textContent = o.text;
        meta.textContent = o.meta || '';
        meta.hidden = !o.meta;
        action.hidden = !o.action;
        action.textContent = o.action ? o.action.label : '';

        return o;
    }

    /** The compact accessory: unpublished count as a badge, else the draft/published dot. */
    function pending() {
        var n = (S.store.get().pending || { count: 0 }).count || 0;
        var count = /** @type {HTMLElement} */ (root.querySelector('[data-studio-island-count]'));
        var dot = /** @type {HTMLElement | null} */ (root.querySelector('[data-studio-page-state]'));

        morph(function () {
            count.textContent = String(n);
            count.hidden = !n;
            if (dot) dot.hidden = !!n;
        }, { inPlace: true });
    }

    var expanded = false;

    /**
     * Opens/closes the page card (toggles without `open`); `repaint` morphs the shape into the new form.
     * Focus goes into the card, and back to the island when focus was inside it.
     * @param {boolean | undefined} open @param {() => void} repaint
     */
    function expand(open, repaint) {
        var want = open === undefined ? !expanded : !!open;
        var inside = shape.contains(doc.activeElement);
        var pages = /** @type {HTMLElement} */ (root.querySelector('[data-studio-pages]'));

        if (want === expanded) return;
        expanded = want;
        var focus = want ? S.pagesMenu.card(card) : null;

        repaint();
        root.querySelectorAll('[aria-controls="studio-island-card"]').forEach(function (b) { b.setAttribute('aria-expanded', String(want)); });
        if (focus) focus.focus({ preventScroll: true });
        else if (!want && inside) (pages.offsetParent ? pages : shape).focus({ preventScroll: true });
    }

    function watch() {
        if (!S.store) return;
        S.store.on('pending', pending);
        pending();
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', watch);
    else global.setTimeout(watch);

    S.islandView = { morph: morph, ticker: ticker, flash: flash, glyph: glyph, bubble: bubble, fill: fill, expand: expand, expanded: function () { return expanded; } };
})(window);
