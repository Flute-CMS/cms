// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitColor,
        model = K && K.model;
    if (!K || !model || K.popover) return;
    var closest = model.closest,
        one = model.one,
        ROOT = "[data-ui-color-picker]",
        POPOVER = "[data-color-picker-popover]",
        TRIGGER = "[data-color-picker-trigger]";

    /** @param {Element[]} parts @param {string} attr @param {() => void} [done] */
    var motion = function (parts, attr, done) {
        if (window.FluteMotion) window.FluteMotion.run(parts, attr, done);
        else if (done) done();
    };
    // Anchored fixed to the trigger here (the vendor framework does it at runtime); data-placement drives the vendor slide keyframes.
    /** @param {Element} t @param {HTMLElement} s @param {string} wanted */
    var place = function (t, s, wanted) {
        s.style.position = "fixed";
        s.style.margin = "0";
        s.style.inset = "auto";
        // Not laid out yet: measure it off-screen and invisible.
        if (!s.offsetWidth) {
            s.style.left = "0px";
            s.style.top = "0px";
            s.style.visibility = "hidden";
        }
        var a = t.getBoundingClientRect(),
            b = s.getBoundingClientRect(),
            gap = 8,
            pl = wanted || "bottom",
            top = pl.indexOf("top") === 0 ? a.top - b.height - gap : a.bottom + gap;
        if (top < gap) {
            top = a.bottom + gap;
            pl = "bottom";
        }
        if (top + b.height > window.innerHeight - gap) {
            top = Math.max(gap, a.top - b.height - gap);
            pl = "top";
        }
        s.style.visibility = "";
        s.style.left = Math.max(gap, Math.min(a.left, window.innerWidth - b.width - gap)) + "px";
        s.style.top = top + "px";
        s.setAttribute("data-placement", pl);
    };
    /** @param {Element} p */
    var inTopLayer = function (p) {
        try {
            return !!p.matches && p.matches(":popover-open");
        } catch (e) {
            return false;
        }
    };
    /** @param {Element|null|undefined} p */
    var isOpen = function (p) {
        return !!p && (inTopLayer(p) || p.getAttribute("data-open") === "true");
    };
    // Native Popover API → top layer (above <dialog>). Fallback: fixed on body.
    /** @param {HTMLElement} p */
    var showSurface = function (p) {
        p.removeAttribute("hidden");
        p.setAttribute("data-open", "true");
        if (!p.hasAttribute("popover")) p.setAttribute("popover", "manual");
        if (typeof p.showPopover === "function") {
            try {
                // Ask the top layer, not isOpen(): data-open was set just above, so
                // isOpen() is always true here and the popover never left the flow.
                if (!p.matches(":popover-open")) p.showPopover();
                return;
            } catch (e) {}
        }
        p.style.display = "block";
    };
    /** @param {HTMLElement} p */
    var hideSurface = function (p) {
        p.removeAttribute("data-open");
        if (typeof p.hidePopover === "function") {
            try {
                if (inTopLayer(p)) p.hidePopover();
            } catch (e) {}
        }
        ["display", "position", "left", "top", "margin", "inset", "visibility"].forEach(function (property) {
            p.style.setProperty(property, "");
        });
        p.setAttribute("hidden", "");
    };
    /** @param {FluteKitAnchored|null} r @param {boolean} [restore] */
    var close = function (r, restore) {
        if (!r) return;
        var host = r,
            p = r._popoverEl || one(r, POPOVER),
            t = one(r, TRIGGER);
        if (!p || (!isOpen(p) && p.hidden && p.getAttribute("data-open") !== "true")) return;
        var surface = p;
        if (host._pos) {
            host._pos();
            host._pos = null;
        }
        if (t) t.setAttribute("aria-expanded", "false");
        surface.removeAttribute("data-entering");
        motion([surface], "data-exiting", function () {
            hideSurface(surface);
            host._popoverEl = null;
        });
        if (restore && t && t.focus) t.focus();
    };
    /** @param {Element} popover @returns {FluteKitAnchored|null} */
    var rootOf = function (popover) {
        var root = /** @type {FluteKitAnchored} */ (popover)._pickerRoot || closest(popover, ROOT);
        if (root || !popover.id) return root || null;
        return closest(document.querySelector(TRIGGER + '[aria-controls="' + popover.id + '"]'), ROOT);
    };
    /** @param {FluteKitAnchored} r */
    var open = function (r) {
        var p = /** @type {FluteKitAnchored|null} */ (one(r, POPOVER)),
            t = /** @type {HTMLButtonElement|null} */ (r.querySelector(TRIGGER));
        if (!p || !t || t.disabled || isOpen(p)) return;
        var surface = p,
            trigger = t;
        model.all(document, POPOVER).forEach(function (other) {
            if (other !== surface && isOpen(other)) close(rootOf(other), false);
        });
        surface._pickerRoot = r;
        r._popoverEl = surface;
        surface.removeAttribute("data-exiting");
        trigger.setAttribute("aria-expanded", "true");
        showSurface(surface);
        // Anchored before the first paint (the enter animation would otherwise start at
        // the top-layer origin); the rAF pass below refines it once the layer has settled.
        place(trigger, surface, surface.getAttribute("data-placement") || "bottom");
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                place(trigger, surface, surface.getAttribute("data-placement") || "bottom");
                if (!window.FlutePosition) return;
                if (r._pos) r._pos();
                r._pos = window.FlutePosition.anchor(trigger, surface, {
                    placement: "bottom-start",
                    offset: 8,
                    setPlacement: false,
                });
            });
        });
        (one(surface, 'input:not([type="hidden"]),button,[tabindex="0"]') || surface).focus();
        motion([surface], "data-entering");
    };

    document.addEventListener("click", function (e) {
        var t = closest(e.target, TRIGGER),
            r = t && closest(t, ROOT),
            p = r && one(r, POPOVER);
        if (!r || !p) return;
        e.preventDefault();
        isOpen(p) ? close(r, false) : open(r);
    });
    document.addEventListener("keydown", function (e) {
        if (e.key !== "Escape") return;
        var inPop = closest(e.target, POPOVER),
            root = closest(e.target, ROOT) || (inPop && rootOf(inPop));
        if (!root) return;
        e.preventDefault();
        close(root, true);
    });
    // Dismiss open pickers on pointerdown outside (popover is top-layer / may leave root).
    document.addEventListener("pointerdown", function (e) {
        var target = /** @type {Node|null} */ (e.target);
        model.all(document, ROOT).forEach(function (root) {
            var host = /** @type {FluteKitAnchored} */ (root),
                pop = host._popoverEl || one(host, POPOVER);
            if (!pop || !isOpen(pop) || host.contains(target) || pop.contains(target)) return;
            close(host, false);
        });
    });

    K.popover = true;
})(window, document);
