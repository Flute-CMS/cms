// @ts-check
(function (window) {
    "use strict";
    var loaded = window.__fluteOverlayKit,
        kit = window.OverlayKit;
    if (!loaded || !kit || loaded.popover) return;
    loaded.popover = true;
    var motion = kit.motion,
        byId = kit.byId;

    /** @type {HTMLElement | null} */
    var popover = null;
    /** @type {HTMLElement | null} */
    var popoverTrigger = null;
    /** @type {(() => void) | null} */
    var popoverCleanup = null;

    /** @param {FluteAnchor} trigger @param {HTMLElement} surface @param {string} wanted */
    var place = function (trigger, surface, wanted) {
        var anchor = trigger.getBoundingClientRect(),
            box = surface.getBoundingClientRect(),
            gap = 8,
            placement = wanted || "bottom";
        var top =
            placement.indexOf("top") === 0
                ? anchor.top - box.height - gap
                : anchor.bottom + gap;
        if (top < gap) {
            top = anchor.bottom + gap;
            placement = placement.replace("top", "bottom");
        }
        if (top + box.height > window.innerHeight - gap) {
            top = Math.max(gap, anchor.top - box.height - gap);
            placement = placement.replace("bottom", "top");
        }
        var left = Math.max(
            gap,
            Math.min(
                anchor.left + (anchor.width - box.width) / 2,
                window.innerWidth - box.width - gap,
            ),
        );
        Object.assign(surface.style, {
            position: "fixed",
            left: left + "px",
            top: top + "px",
        });
        surface.setAttribute("data-placement", placement);
    };
    // Vendor keys popover keyframes on the .popover surface: stamp it. hidden must drop before the run and return only after the exit.
    /** @type {FluteOverlayKit["closePopover"]} */
    var closePopover = function (restore) {
        if (!popover) return;
        var old = popover,
            trigger = popoverTrigger;
        if (popoverCleanup) {
            popoverCleanup();
            popoverCleanup = null;
        }
        if (trigger) trigger.setAttribute("aria-expanded", "false");
        popover = popoverTrigger = null;
        old.removeAttribute("data-entering");
        motion([old], "data-exiting", function () {
            old.hidden = true;
        });
        if (restore && trigger && trigger.focus) trigger.focus();
    };
    // Focus lands before the enter run, not in its done(): unlike <dialog>, a popover gets
    // no native focus move, so deferring it would leave a Tab-sized a11y hole mid-enter.
    /** @type {FluteOverlayKit["openPopover"]} */
    var openPopover = function (trigger) {
        var id = trigger.getAttribute("data-popover-open"),
            surface = byId(id);
        if (!surface) return;
        closePopover(false);
        popover = surface;
        popoverTrigger = trigger;
        surface.hidden = false;
        surface.removeAttribute("data-exiting");
        trigger.setAttribute("aria-expanded", "true");
        // data-popover-align: a virtual reference with the aligned box's x/width and the
        // trigger's y/height, so the surface opens under the trigger but spans the box.
        var alignSel = surface.getAttribute("data-popover-align"),
            alignBox = alignSel && trigger.closest ? trigger.closest(alignSel) : null;
        /** @type {FluteAnchor} */
        var reference = trigger;
        if (alignBox) {
            var box = alignBox;
            surface.style.width = box.getBoundingClientRect().width + "px";
            reference = {
                contextElement: trigger,
                getBoundingClientRect: function () {
                    var t = trigger.getBoundingClientRect(),
                        b = box.getBoundingClientRect();
                    return { x: b.left, y: t.top, left: b.left, top: t.top, right: b.right, bottom: t.bottom, width: b.width, height: t.height };
                },
            };
        }
        place(
            reference,
            surface,
            surface.getAttribute("data-placement") || "bottom",
        );
        if (window.FlutePosition) {
            if (popoverCleanup) popoverCleanup();
            popoverCleanup = window.FlutePosition.anchor(reference, surface, {
                placement: surface.getAttribute("data-placement") || "bottom",
                offset: 8,
                setPlacement: false,
            });
        }
        var focus = /** @type {HTMLElement | null} */ (
            surface.querySelector(
                '[autofocus], button, [href], input, [tabindex]:not([tabindex="-1"])',
            )
        );
        if (focus) focus.focus();
        motion([surface], "data-entering");
    };

    kit.openPopover = openPopover;
    kit.closePopover = closePopover;
    kit.popover = function () {
        return popover;
    };
})(window);
