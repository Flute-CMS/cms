// @ts-check
/**
 * Flute AI — conversation scrolling.
 * `stick` ports the rules of use-stick-to-bottom (stackblitz-labs, MIT,
 * © 2024 StackBlitz, src/useStickToBottom.ts): follow while within 70 px of
 * the end; any upward scroll — or an upward wheel over the thread, which the
 * browser would otherwise cancel under a programmatic scroll — or a text
 * selection inside it lets go; scrolling back into the 70 px zone locks on
 * again. Growth is followed from a ResizeObserver on the content, with the
 * scroll event it causes ignored (it can arrive before the observer).
 *
 * `lock` ports useScrollLock (assistant-ui, MIT, © 2025 AgentbaseAI Inc.,
 * packages/react/src/primitives/reasoning/useScrollLock.ts): collapsing a
 * block above the viewport must not drag the reader along.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIScroll) {
        return;
    }

    var NEAR = 70;

    /**
     * @param {HTMLElement} scroller
     * @param {HTMLElement} content
     * @param {(atBottom: boolean) => void} [onChange]
     */
    function stick(scroller, content, onChange) {
        var locked = true;
        var lastTop = scroller.scrollTop;
        var resizing = 0;
        var ignoreTop = -1;

        function near() {
            return scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight <= NEAR;
        }
        /** @param {boolean} next */
        function set(next) {
            if (next === locked) { return; }
            locked = next;
            if (onChange) { onChange(locked); }
        }
        function selecting() {
            var sel = global.getSelection && global.getSelection();
            if (!sel || sel.isCollapsed || !sel.rangeCount) { return false; }
            return content.contains(sel.getRangeAt(0).commonAncestorContainer);
        }
        function jump() {
            ignoreTop = scroller.scrollHeight - scroller.clientHeight;
            scroller.scrollTop = scroller.scrollHeight;
        }

        function onScroll() {
            var top = scroller.scrollTop;
            var prev = lastTop;
            var ignored = ignoreTop;
            lastTop = top;
            ignoreTop = -1;
            // Scroll can fire before the ResizeObserver callback (WICG
            // resize-observer #25), so decide on the next task.
            global.setTimeout(function () {
                if (resizing || (ignored >= 0 && Math.abs(top - ignored) < 2)) { return; }
                if (top < prev) { set(false); return; }
                if (near() && !selecting()) { set(true); }
            }, 1);
        }
        /** @param {WheelEvent} e */
        function onWheel(e) {
            // A wheel over a scrolling code block or table scrolls that, not the thread.
            if (e.deltaY >= 0 || scrollParent(/** @type {Element} */ (e.target)) !== scroller) { return; }
            if (scroller.scrollHeight > scroller.clientHeight) { set(false); }
        }
        function onSelect() {
            if (locked && selecting()) { set(false); }
        }

        var prevHeight = -1;
        var ro = new global.ResizeObserver(function (entries) {
            var h = entries[0].contentRect.height;
            var diff = prevHeight < 0 ? 0 : h - prevHeight;
            prevHeight = h;
            resizing = diff || resizing;
            if (diff >= 0) {
                if (locked) { jump(); }
            } else if (near()) {
                set(true);
            }
            global.requestAnimationFrame(function () {
                global.setTimeout(function () { resizing = 0; }, 1);
            });
        });
        ro.observe(content);

        scroller.addEventListener('scroll', onScroll, { passive: true });
        scroller.addEventListener('wheel', onWheel, { passive: true });
        doc.addEventListener('selectionchange', onSelect);

        return {
            atBottom: function () { return locked; },
            /** Re-lock and go to the end (send, the jump button). */
            toBottom: function (/** @type {boolean} [smooth] */ smooth) {
                set(true);
                if (smooth && scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight > NEAR) {
                    ignoreTop = scroller.scrollHeight - scroller.clientHeight;
                    scroller.scrollTo({ top: scroller.scrollHeight, behavior: 'smooth' });
                } else {
                    jump();
                }
            },
            destroy: function () {
                ro.disconnect();
                scroller.removeEventListener('scroll', onScroll);
                scroller.removeEventListener('wheel', onWheel);
                doc.removeEventListener('selectionchange', onSelect);
            },
        };
    }

    /** @param {Element|null} el */
    function scrollParent(el) {
        for (var p = el; p; p = p.parentElement) {
            var y = global.getComputedStyle(p).overflowY;
            if (y === 'auto' || y === 'scroll') { return p; }
        }
        return null;
    }

    /** @param {Element} el @param {number} ms */
    function lock(el, ms) {
        const box = scrollParent(el);
        if (!box || !ms) { return; }
        var top = box.scrollTop;
        var hold = function () { box.scrollTop = top; };
        box.addEventListener('scroll', hold);
        global.setTimeout(function () { box.removeEventListener('scroll', hold); }, ms);
    }

    global.FluteAIScroll = { stick: stick, lock: lock };
})(window);
