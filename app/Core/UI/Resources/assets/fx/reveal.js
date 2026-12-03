// @ts-check
/* FluteEffects.reveal: text that has just arrived from AI comes in word by word, out of a blur, through a colour band.
 * It only paints CSS highlights over text already in place, so a field value, an editor document, the caret and undo stay untouched. */
(function () {
    'use strict';

    var fx = window.FluteEffects;
    if (!fx || fx.reveal) return;

    var MIST = 150, BAND = 130, SPREAD = 700, STEP = 34, MAX_WORDS = 400;
    var NAMES = ['fx-reveal-hide', 'fx-reveal-mist', 'fx-reveal-a', 'fx-reveal-b', 'fx-reveal-c'];
    var LIFE = MIST + BAND * 3;

    /** @typedef {{measure: () => () => void, done: () => void, node: HTMLElement}} Cover */
    /** @typedef {{words: Range[], t0: number, step: number, key: Node, cover: Cover | null, end: () => void}} Run */
    /** @type {Run[]} */ var runs = [];
    /** @type {Highlight[]} */ var lights = [];
    var raf = 0;

    function still() {
        return matchMedia('(prefers-reduced-motion: reduce)').matches
            || !!document.querySelector('[data-reduced-motion="true"]');
    }

    /** @param {Element} el */
    function onScreen(el) {
        var r = el.getBoundingClientRect();
        return r.width > 0 && r.bottom > 0 && r.top < innerHeight && r.right > 0 && r.left < innerWidth;
    }

    /** @param {Range} range @returns {Range[]} */
    function wordsOf(range) {
        var root = range.commonAncestorContainer;
        var walk = document.createTreeWalker(root.nodeType === 3 ? /** @type {Node} */ (root.parentNode) : root, NodeFilter.SHOW_TEXT);
        /** @type {Range[]} */ var out = [];
        for (var n = walk.nextNode(); n && out.length < MAX_WORDS; n = walk.nextNode()) {
            if (!range.intersectsNode(n)) continue;
            var text = n.nodeValue || '';
            var from = n === range.startContainer ? range.startOffset : 0;
            var to = n === range.endContainer ? range.endOffset : text.length;
            var re = /\S+/g, m;
            while ((m = re.exec(text)) && out.length < MAX_WORDS) {
                var a = Math.max(from, m.index), b = Math.min(to, m.index + m[0].length);
                if (a >= b) continue;
                var w = document.createRange();
                w.setStart(n, a);
                w.setEnd(n, b);
                out.push(w);
            }
        }
        return out;
    }

    /** @param {number} now */
    function tick(now) {
        raf = 0;
        lights.forEach(function (h) { h.clear(); });
        runs.map(function (run) { return run.cover ? run.cover.measure() : null; })
            .forEach(function (place) { if (place) place(); });
        runs.slice().forEach(function (run) {
            var age = now - run.t0;
            if (age > run.words.length * run.step + LIFE) { run.end(); return; }
            run.words.forEach(function (w, i) {
                var t = age - i * run.step;
                if (t >= LIFE) return;
                lights[t < 0 ? 0 : t < MIST ? 1 : 2 + Math.min(2, Math.floor((t - MIST) / BAND))].add(w);
            });
        });
        if (runs.length) raf = requestAnimationFrame(tick);
        else NAMES.forEach(function (name) { CSS.highlights.delete(name); });
    }

    /** A copy of the field's text laid exactly over it; the field's own glyphs go transparent meanwhile. @param {HTMLInputElement | HTMLTextAreaElement} field */
    function cover(field) {
        var cs = getComputedStyle(field);
        var o = document.createElement('div');
        o.className = 'fx-reveal-cover' + (field.tagName === 'TEXTAREA' ? '' : ' fx-reveal-cover--line');
        o.setAttribute('aria-hidden', 'true');
        ['font', 'letterSpacing', 'wordSpacing', 'textTransform', 'textIndent', 'textAlign', 'lineHeight', 'direction', 'tabSize',
            'overflowWrap', 'wordBreak', 'fontFeatureSettings', 'fontVariationSettings', 'color', 'boxSizing',
            'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
            'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth'].forEach(function (p) {
            /** @type {any} */ (o.style)[p] = /** @type {any} */ (cs)[p];
        });
        var bars = field.offsetWidth - field.clientWidth - parseFloat(cs.borderLeftWidth) - parseFloat(cs.borderRightWidth);
        if (bars > 0) o.style.paddingRight = parseFloat(cs.paddingRight) + bars + 'px';
        o.textContent = field.value;
        o.style.left = o.style.top = '0px';
        field.after(o);
        var x = 0, y = 0;
        var fill = field.style.getPropertyValue('-webkit-text-fill-color');
        field.style.setProperty('-webkit-text-fill-color', 'transparent');
        return {
            node: o,
            // Neighbours keep landing and growing while it plays: re-anchor every frame, all reads before all writes.
            measure: function () {
                var at = field.getBoundingClientRect(), now = o.getBoundingClientRect();
                var w = field.offsetWidth, h = field.offsetHeight, top = field.scrollTop, left = field.scrollLeft;
                x += at.left - now.left;
                y += at.top - now.top;
                return function () {
                    o.style.left = x + 'px';
                    o.style.top = y + 'px';
                    o.style.width = w + 'px';
                    o.style.height = h + 'px';
                    o.scrollTop = top;
                    o.scrollLeft = left;
                };
            },
            done: function () {
                o.remove();
                if (fill) field.style.setProperty('-webkit-text-fill-color', fill);
                else field.style.removeProperty('-webkit-text-fill-color');
            },
        };
    }

    /**
     * Plays over a field (input, textarea), an element's text, or a Range (text an editor just inserted). Call it after the value is set.
     * @param {Element | Range} target
     */
    function reveal(target) {
        if (still() || !window.CSS || !CSS.highlights || !window.Highlight) return;
        var isRange = target instanceof Range;
        var box = isRange ? /** @type {Range} */ (target).commonAncestorContainer : /** @type {Element} */ (target);
        var el = /** @type {Element | null} */ (box.nodeType === 1 ? box : box.parentElement);
        if (!el || !el.isConnected || !onScreen(el)) return;
        runs.filter(function (r) { return r.key === box; }).forEach(function (r) { r.end(); });

        var isField = !isRange && /^(INPUT|TEXTAREA)$/.test(el.tagName);
        var lay = isField ? cover(/** @type {HTMLInputElement} */ (el)) : null;
        if (lay) lay.measure()();
        var range = document.createRange();
        if (isRange) range = /** @type {Range} */ (target);
        else range.selectNodeContents(lay ? lay.node : el);
        var words = wordsOf(range);
        if (!words.length) { if (lay) lay.done(); return; }

        var host = /** @type {HTMLElement} */ (el.closest('[contenteditable="true"]') || el);
        /** @type {Run} */
        var run = {
            words: words, t0: performance.now(), step: Math.min(STEP, SPREAD / words.length), key: box, cover: lay,
            end: function () {
                var i = runs.indexOf(run);
                if (i < 0) return;
                runs.splice(i, 1);
                if (lay) lay.done();
                host.removeEventListener('keydown', run.end);
                host.removeEventListener('pointerdown', run.end);
                host.removeEventListener('input', run.end);
            },
        };
        host.addEventListener('keydown', run.end);
        host.addEventListener('pointerdown', run.end);
        host.addEventListener('input', run.end);
        if (!lights.length) lights = NAMES.map(function () { return new Highlight(); });
        NAMES.forEach(function (name, i) { CSS.highlights.set(name, lights[i]); });
        runs.push(run);
        if (!raf) raf = requestAnimationFrame(tick);
    }

    fx.reveal = reveal;
})();
