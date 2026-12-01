// @ts-check
// Bottom-sheet behaviour for kit dialogs on phones: drag to dismiss, the on-screen keyboard, and a shared host sheet for anchored popovers.
(function (window, document) {
    "use strict";
    if (window.FluteSheet) return;

    var QUERY = "(max-width: 768px)";
    var PANEL = ".modal__dialog, .alert-dialog__dialog";
    var HOST_ID = "flute-sheet";
    var SLOP = 8;
    var FLING = 0.4; // px/ms
    var kit = function () {
        return /** @type {any} */ (window.OverlayKit);
    };
    /** @param {number} v @param {number} min @param {number} max */
    var clamp = function (v, min, max) {
        return Math.max(min, Math.min(max, v));
    };
    // The further past the edge, the less it moves; settles around 64px.
    /** @param {number} distance */
    var rubber = function (distance) {
        return distance / (1 + distance / 64);
    };

    /** @type {any} */
    var gesture = null;

    // Always from the grabber/header; from content only when nothing between the
    // finger and the sheet can still scroll that way (no fight with inner scroll).
    /** @param {{ fromHandle: boolean, target: Element, panel: Element }} g @param {number} dy */
    var canDrag = function (g, dy) {
        if (g.fromHandle) return true;
        for (var el = /** @type {Element|null} */ (g.target); el && el !== g.panel.parentNode; el = el.parentElement) {
            if (el.scrollHeight <= el.clientHeight + 1) continue;
            var flow = window.getComputedStyle(el).overflowY;
            if (flow !== "auto" && flow !== "scroll") continue;
            if (dy > 0 ? el.scrollTop > 0 : el.scrollTop + el.clientHeight < el.scrollHeight - 1)
                return false;
        }
        return true;
    };
    var paint = function () {
        var g = gesture;
        if (!g || !g.active) return;
        g.frame = 0;
        g.panel.style.translate = "0 " + g.offset + "px";
        // On the scrim itself (a colour, no inherited variable): nothing inside restyles.
        if (g.backdrop)
            g.backdrop.style.backgroundColor =
                "color-mix(in srgb, var(--backdrop) " +
                Math.round((1 - clamp(g.offset / g.height, 0, 1)) * 100) +
                "%, transparent)";
    };
    /** @param {number} x @param {number} y */
    var track = function (x, y) {
        var g = gesture;
        if (!g) return;
        var dy = y - g.y;
        if (!g.active) {
            var dx = x - g.x;
            if (Math.abs(dy) < SLOP && Math.abs(dx) < SLOP) return;
            if (Math.abs(dx) > Math.abs(dy) || !canDrag(g, dy)) {
                stop();
                return;
            }
            // Picked up wherever the running enter/snap transition has it.
            var rest = g.panel.parentNode.getBoundingClientRect().bottom;
            var box = g.panel.getBoundingClientRect();
            g.base = Math.max(0, box.bottom - rest);
            g.height = box.height || 1;
            g.y = y;
            dy = 0;
            g.active = true;
            g.backdrop = g.dialog.querySelector("[data-overlay-backdrop]");
            g.dialog.classList.add("is-dragging");
            try {
                g.panel.setPointerCapture(g.id);
            } catch (_) {}
        }
        var offset = g.base + dy;
        if (offset < 0) offset = -rubber(-offset);
        else if (!g.dismissible) offset = rubber(offset);
        g.offset = offset;
        var now = performance.now();
        g.samples.push({ t: now, o: offset });
        while (g.samples.length > 2 && now - g.samples[0].t > 100) g.samples.shift();
        if (!g.frame) g.frame = window.requestAnimationFrame(paint);
    };
    /** @param {PointerEvent} event */
    var onPointerMove = function (event) {
        if (gesture && event.pointerId === gesture.id) track(event.clientX, event.clientY);
    };
    // The one non-passive listener, alive only between touch down and up: without
    // preventDefault the browser takes the touch for a scroll and cancels the pointer.
    /** @param {TouchEvent} event */
    var onTouchMove = function (event) {
        if (!gesture) return;
        var touch = event.touches[0];
        if (touch && !gesture.active) track(touch.clientX, touch.clientY);
        // From the grabber the very first move is claimed: Safari commits to a native
        // pan on the first uncancelled touchmove and never hands the touch back.
        if (gesture && (gesture.active || gesture.fromHandle) && event.cancelable) event.preventDefault();
    };
    /** @param {Event} event */
    var swallowClick = function (event) {
        event.stopPropagation();
        event.preventDefault();
    };
    var stop = function () {
        var g = gesture;
        gesture = null;
        document.removeEventListener("pointermove", onPointerMove);
        document.removeEventListener("pointerup", onPointerEnd);
        document.removeEventListener("pointercancel", onPointerEnd);
        document.removeEventListener("touchmove", onTouchMove);
        if (g && g.frame) window.cancelAnimationFrame(g.frame);
        return g;
    };
    /** @param {PointerEvent} event */
    var onPointerEnd = function (event) {
        if (!gesture || event.pointerId !== gesture.id) return;
        var g = stop();
        if (!g.active) return;
        // Speed of the last 100 ms before the finger lifted; a finger that rested has none.
        var now = performance.now();
        var recent = g.samples.filter(function (/** @type {{ t: number, o: number }} */ sample) {
            return now - sample.t <= 100;
        });
        var first = recent[0];
        var last = recent[recent.length - 1];
        var velocity = recent.length > 1 && last.t > first.t ? (last.o - first.o) / (last.t - first.t) : 0;
        var dismiss =
            g.dismissible &&
            g.offset > 0 &&
            (velocity > FLING || (g.offset > g.height * 0.4 && velocity > -0.1));
        // Same frame: the transition comes back and retargets from the dragged
        // offset — to rest, or (close() stamps [data-exiting]) off the bottom edge.
        g.dialog.classList.remove("is-dragging");
        g.panel.style.translate = "";
        if (g.backdrop) g.backdrop.style.backgroundColor = "";
        // A drag is not a tap on whatever was under the finger.
        window.addEventListener("click", swallowClick, { capture: true, once: true });
        window.setTimeout(function () {
            window.removeEventListener("click", swallowClick, true);
        }, 60);
        if (!dismiss) return;
        var remaining = Math.max(0, g.height - g.offset);
        g.dialog.style.setProperty(
            "--sheet-exit",
            Math.round(clamp((remaining / Math.max(velocity, 0.6)) * 1.5, 120, 260)) + "ms",
        );
        kit().close(g.dialog);
    };
    document.addEventListener(
        "pointerdown",
        function (event) {
            if (gesture || !event.isPrimary || event.pointerType === "mouse") return;
            var target = /** @type {Element} */ (event.target);
            var dialog = target.closest ? target.closest("dialog.bottom-sheet[open]") : null;
            if (!dialog || /** @type {HTMLElement} */ (dialog).dataset.exiting) return;
            var panel = dialog.querySelector(PANEL);
            if (!panel || !panel.contains(target)) return;
            if (target.closest('input[type="range"], [role="slider"], [data-sheet-no-drag]')) return;
            gesture = {
                dialog: dialog,
                panel: panel,
                target: target,
                id: event.pointerId,
                x: event.clientX,
                y: event.clientY,
                active: false,
                fromHandle:
                    event.clientY - panel.getBoundingClientRect().top < 36 ||
                    !!target.closest(".modal__header, .alert-dialog__header, [data-sheet-handle]"),
                offset: 0,
                samples: [],
                // an alert that must be answered rubber-bands but never leaves
                dismissible: dialog.getAttribute("data-keyboard-dismiss") !== "false",
            };
            document.addEventListener("pointermove", onPointerMove, { passive: true });
            document.addEventListener("pointerup", onPointerEnd);
            document.addEventListener("pointercancel", onPointerEnd);
            document.addEventListener("touchmove", onTouchMove, { passive: false });
        },
        { passive: true },
    );
    // A row tapped in a sheet navigates: the sheet leaves at once, the page swaps beneath.
    document.addEventListener("click", function (event) {
        var target = /** @type {Element} */ (event.target);
        var link = target.closest ? target.closest("a[href]") : null;
        var dialog = link && link.closest("dialog.bottom-sheet[open]");
        if (!link || !dialog || event.defaultPrevented || link.getAttribute("target") === "_blank") return;
        var boost = link.closest("[hx-boost]");
        if (boost && boost.getAttribute("hx-boost") === "true") kit().close(dialog);
    });

    // The on-screen keyboard shrinks the VISUAL viewport only; the sheet follows
    // it (overlay.css reads both properties) so a form stays above the keys.
    var viewport = window.visualViewport;
    var syncViewport = function () {
        if (!viewport) return;
        var height = viewport.height + "px";
        var top = viewport.offsetTop + "px";
        document.querySelectorAll("dialog.bottom-sheet[open]").forEach(function (node) {
            var dialog = /** @type {HTMLElement} */ (node);
            dialog.style.setProperty("--visual-viewport-height", height);
            dialog.style.setProperty("--sheet-top", top);
            var focused = document.activeElement;
            if (focused && focused !== dialog && dialog.contains(focused) && focused.scrollIntoView)
                focused.scrollIntoView({ block: "nearest" });
        });
    };
    if (viewport) {
        viewport.addEventListener("resize", syncViewport);
        viewport.addEventListener("scroll", syncViewport);
    }
    // overlay.js announces an opened dialog on <body>; the event does not bubble.
    if (document.body) document.body.addEventListener("modalOpened", syncViewport);

    /** @type {{ el: HTMLElement, home: Node|null, next: Node|null, onClose?: () => void }|null} */
    var held = null;
    var host = function () {
        return document.getElementById(HOST_ID);
    };
    var restore = function () {
        var h = held;
        if (!h) return;
        held = null;
        if (h.home && h.home.isConnected)
            h.home.insertBefore(h.el, h.next && h.next.parentNode === h.home ? h.next : null);
        else h.el.remove();
        if (h.onClose) h.onClose();
    };
    /**
     * Show an anchored popover as the bottom sheet instead. Returns false off
     * phones (or without a host in the layout): the caller then opens it its own way.
     * @param {HTMLElement} el
     * @param {{ trigger?: Element|null, title?: string, label?: string, onClose?: () => void }} [opts]
     */
    var present = function (el, opts) {
        var dialog = host();
        var slot = dialog && dialog.querySelector("[data-sheet-slot]");
        if (!dialog || !slot || !kit() || !window.matchMedia(QUERY).matches) return false;
        if (held && held.el === el) return true;
        restore();
        opts = opts || {};
        held = { el: el, home: el.parentNode, next: el.nextSibling, onClose: opts.onClose };
        slot.appendChild(el);
        var name = opts.title || opts.label || (opts.trigger && opts.trigger.getAttribute("aria-label")) || "";
        var header = /** @type {HTMLElement|null} */ (dialog.querySelector(".modal__header"));
        var heading = dialog.querySelector(".modal__heading");
        if (heading) heading.textContent = name;
        if (header) header.hidden = !opts.title;
        kit().open(HOST_ID, opts.trigger);
        return true;
    };
    /** @param {Element} el */
    var holds = function (el) {
        return !!(held && held.el === el);
    };
    /** @param {Element} el */
    var dismiss = function (el) {
        if (holds(el)) kit().close(host());
    };
    document.addEventListener(
        "close",
        function (event) {
            var dialog = /** @type {HTMLDialogElement} */ (event.target);
            if (!dialog || !dialog.style) return;
            dialog.style.removeProperty("--sheet-exit");
            dialog.style.removeProperty("--visual-viewport-height");
            dialog.style.removeProperty("--sheet-top");
            if (dialog.id === HOST_ID && !dialog.open) restore();
        },
        true,
    );

    window.FluteSheet = { present: present, dismiss: dismiss, holds: holds };
})(window, document);
