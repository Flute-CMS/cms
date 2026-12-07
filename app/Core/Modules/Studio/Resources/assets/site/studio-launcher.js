// @ts-check
/**
 * The live-site launcher: steps aside while scrolling down, returns on scroll up or after a pause, sits above fixed bottom bars.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    /**
     * The one launcher on the page. A boosted navigation injects the next page's copy: the one that opens
     * this page stays, the rest go. Listeners ask here rather than hold a node a swap may replace.
     *
     * @returns {HTMLElement | null}
     */
    function current() {
        var all = Array.prototype.slice.call(doc ? doc.querySelectorAll('[data-studio-launcher]') : []);
        var keep = all.filter(function (box) {
            var link = box.querySelector('a');

            return link instanceof HTMLAnchorElement && link.pathname === global.location.pathname;
        })[0] || all[all.length - 1] || null;

        all.forEach(function (box) { if (box !== keep) box.remove(); });

        return keep instanceof HTMLElement ? keep : null;
    }

    // The preview lives in the session: `?studio=preview|off` has done its job, the address stays clean.
    try {
        var address = new global.URL(global.location.href);
        var mode = address.searchParams.get('studio');

        if (mode === 'preview' || mode === 'off') {
            address.searchParams.delete('studio');
            global.history.replaceState(global.history.state, '', address.pathname + address.search + address.hash);
        }
    } catch (error) {
    }

    if (!current() || global.__fluteStudioLauncher) return;
    global.__fluteStudioLauncher = true;
    var IDLE = 600;
    var BASE = 20;
    var GAP = 12;
    var SETTLE = 600;
    var INTRO = 5000;
    var INTRO_KEY = 'flute.studio.launcher.intro';
    var lastY = global.scrollY;
    var timer = 0;

    /** @param {boolean} on */
    function away(on) {
        var launcher = current();

        if (launcher) launcher.classList.toggle('is-away', on);
    }

    /**
     * The part of a fixed bar to sit above. A bar that lets clicks through its own box (a dock whose folded
     * card waits above its pill) is measured by its clickable part, not by the empty box around it.
     * @param {Element} el @returns {Element | null}
     */
    function fixedAncestor(el) {
        var solid = el;

        for (var at = /** @type {Element | null} */ (el); at && at !== doc.body; at = at.parentElement) {
            var style = global.getComputedStyle(at);
            var fixed = style.position === 'fixed'
                // A column stuck to the top (an editor's side panel) is page content, not a bar to sit above.
                || ( style.position === 'sticky' && style.bottom !== 'auto' );

            if (style.pointerEvents !== 'none') solid = at;
            if (fixed) return solid;
        }

        return null;
    }

    /**
     * The highest top edge of a bar fixed near the bottom edge (a floating cookie notice keeps a margin),
     * probed on a small grid across the launcher's lane. A bar stacked on top of that one (a cookie notice
     * above a phone's bottom menu) is probed again above it, up to three deep.
     */
    function lift() {
        var launcher = current();
        if (!launcher) return;

        var height = global.innerHeight;
        var own = launcher.getBoundingClientRect();
        // The launcher's own lane in its corner: its width and a little more on each side.
        var left = own.width ? own.left : 20;
        var right = own.width ? own.right : 220;
        var top = height;

        for (var depth = 0, edge = height + 1; depth < 3 && top < edge; depth++) {
            var floor = top;

            edge = top;
            [3, 24, 48].forEach(function (offset) {
                [left, (left + right) / 2, right + 24].forEach(function (x) {
                    doc.elementsFromPoint(x, floor - offset).forEach(function (el) {
                        var bar = launcher && !launcher.contains(el) ? fixedAncestor(el) : null;

                        if (!bar) return;

                        var rect = bar.getBoundingClientRect();

                        if (rect.bottom >= floor - 64 && rect.top > height / 2) {
                            top = Math.min(top, rect.top);
                            watch(bar);
                        }
                    });
                });
            });
        }

        launcher.style.setProperty('--launcher-lift', ( top < height ? height - top + GAP : BASE ) + 'px');
    }

    /** A bar we sit above: when it resizes, hides or goes, place again (no polling). */
    /** @type {Element[]} */
    var watched = [];
    var sizes = typeof global.ResizeObserver === 'function' ? new global.ResizeObserver(schedule) : null;

    /** @param {Element} bar */
    function watch(bar) {
        if (sizes && watched.indexOf(bar) < 0) {
            watched.push(bar);
            sizes.observe(bar);
        }
    }

    var frame = 0;

    function schedule() {
        global.cancelAnimationFrame(frame);
        frame = global.requestAnimationFrame(lift);
    }

    function onScroll() {
        var y = global.scrollY;

        if (y > lastY + 4) away(true);
        else if (y < lastY - 4) away(false);
        lastY = y;

        global.clearTimeout(timer);
        timer = global.setTimeout(function () {
            away(false);
            lift();
        }, IDLE);
    }

    /** @param {EventTarget | null} target */
    function isTyping(target) {
        return target instanceof HTMLElement
            && ( /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName) || target.isContentEditable );
    }

    /** @param {KeyboardEvent} event */
    function onKey(event) {
        var typing = isTyping(event.target);
        var launcher = current();
        var link = launcher ? launcher.querySelector('a') : null;

        if (typing || event.repeat || event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey) return;
        // A frozen site's bar has no editor behind it: its link leaves the view, and a stray key must not.
        if (launcher && launcher.hasAttribute('data-studio-frozen')) return;
        if (( event.key === 'e' || event.key === 'E' ) && link) {
            event.preventDefault();
            global.location.assign(link.href);
        }
    }

    global.addEventListener('scroll', onScroll, { passive: true });
    global.addEventListener('resize', lift);
    doc.addEventListener('keydown', onKey);
    // Out of the way while the visitor types (a floating pill over a form field reads as noise).
    doc.addEventListener('focusin', function (event) {
        var launcher = current();

        if (launcher && isTyping(event.target)) launcher.classList.add('is-typing');
    });
    doc.addEventListener('focusout', function () {
        var launcher = current();

        if (launcher) launcher.classList.remove('is-typing');
    });
    /**
     * Placed first, shown second: the pill waits for the page to settle (fonts, a cookie notice sliding
     * in), takes its place there and only then fades in — it never appears over the notice and jumps.
     */
    var settling = 0;

    function settle() {
        global.clearTimeout(settling);
        settling = global.setTimeout(function () {
            lift();
            global.requestAnimationFrame(function () {
                var launcher = current();

                if (launcher) launcher.classList.add('is-ready');
                intro(launcher);
            });
        }, SETTLE);
    }

    /**
     * The first time in a session the pill says what it is for a few seconds; after that it is the round
     * button whose label unfolds on hover. @param {HTMLElement | null} launcher
     */
    function intro(launcher) {
        try {
            if (!launcher || global.sessionStorage.getItem(INTRO_KEY)) return;
            global.sessionStorage.setItem(INTRO_KEY, '1');
        } catch (error) {
            return;
        }
        launcher.classList.add('is-intro');
        global.setTimeout(function () { launcher.classList.remove('is-intro'); }, INTRO);
    }

    doc.addEventListener('htmx:afterSettle', settle);
    // A cookie notice can arrive (a new body child) or leave (resize to nothing, or slide out) at any time.
    new MutationObserver(schedule).observe(doc.body, { childList: true });
    /**
     * Only a bar that can cover the pill (fixed or sticky, or a body child such as a notice) is worth
     * measuring for; a hover transition of any button on the page is not.
     * @param {Event} event
     */
    function onMotionEnd(event) {
        var target = event.target;
        var launcher = current();

        if (!( target instanceof Element ) || ( launcher && launcher.contains(target) )) return;
        if (target.parentElement === doc.body || /^(fixed|sticky)$/.test(global.getComputedStyle(target).position)) schedule();
    }

    doc.addEventListener('transitionend', onMotionEnd, true);
    doc.addEventListener('animationend', onMotionEnd, true);
    // The preview bar is on screen from the first paint, so it takes its place above a notice already there now.
    lift();
    if (doc.readyState === 'complete') settle();
    else global.addEventListener('load', settle);
})(window);
