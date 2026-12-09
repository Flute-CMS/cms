// @ts-check
(function (window, document) {
    "use strict";
    var loaded = window.__fluteOverlayKit,
        kit = window.OverlayKit;
    if (!loaded || !kit || loaded.tooltip) return;
    loaded.tooltip = true;
    var motion = kit.motion,
        parseDelay = kit.parseDelay,
        closest = kit.closest;

    /** @type {HTMLElement | null} */
    var tooltip = null;
    /** @type {HTMLElement | null} */
    var tooltipTrigger = null;
    /** @type {number | undefined} */
    var tooltipTimer;
    /** @type {(() => void) | null} */
    var tooltipCleanup = null;
    // Tooltip intent: the trigger being shown, when the last tip closed (a quick neighbour move skips delay and animation), and one just pressed.
    /** @type {HTMLElement | null} */
    var tooltipFor = null;
    var tooltipHiddenAt = 0;
    /** @type {HTMLElement | null} */
    var tooltipPressed = null;
    var TOOLTIP_WARM_MS = 400;

    /** @type {FluteOverlayKit["hideTooltip"]} */
    var hideTooltip = function (immediate) {
        if (!tooltip) return;
        if (tooltipFor === tooltipTrigger) tooltipFor = null;
        var el = tooltip,
            cleanup = tooltipCleanup;
        if (tooltipTrigger) tooltipTrigger.removeAttribute("aria-describedby");
        tooltip = tooltipTrigger = null;
        tooltipHiddenAt = Date.now();
        tooltipCleanup = null;
        var finish = function () {
            if (cleanup) cleanup();
            el.remove();
        };
        if (immediate === true) finish();
        else motion([el], "data-exiting", finish);
    };
    // Drop the tip and any pending one (user moved on: press, scroll, resize).
    var cancelTooltip = function () {
        window.clearTimeout(tooltipTimer);
        tooltipFor = null;
        hideTooltip(true);
    };
    /** @param {HTMLElement} tip @param {number} left @param {number} top */
    var pin = function (tip, left, top) {
        // !important so UA popover cannot pin the tip to the viewport corner.
        if (tip.style.setProperty) {
            tip.style.setProperty("position", "fixed", "important");
            tip.style.setProperty("left", left + "px", "important");
            tip.style.setProperty("top", top + "px", "important");
            tip.style.setProperty("margin", "0", "important");
            tip.style.setProperty("inset", "auto", "important");
        } else {
            Object.assign(tip.style, {
                position: "fixed",
                left: left + "px",
                top: top + "px",
                margin: "0",
                inset: "auto",
            });
        }
    };
    /** @type {FluteOverlayKit["showTooltip"]} */
    var showTooltip = function (trigger, instant) {
        // Already showing for this trigger: nothing to redo.
        if (tooltip && tooltipTrigger === trigger) return;
        hideTooltip(true);
        // Tips still playing their exit go now: tabbing fast left one per control stacked on screen.
        document.querySelectorAll('[id="flute-tooltip"]').forEach(function (old) {
            old.remove();
        });
        tooltipFor = trigger;
        // Rich user-card owns hover for profile links — kit tooltip would
        // fight it and often pin top-left after popover promotion.
        if (
            (typeof trigger.hasAttribute === "function" &&
                trigger.hasAttribute("data-user-card")) ||
            (trigger.getAttribute &&
                trigger.getAttribute("data-user-card") != null) ||
            (trigger.closest && trigger.closest("[data-user-card]"))
        )
            return;
        var raw = trigger.getAttribute("data-tooltip");
        if (!raw) return;
        /** @type {Element | null} */
        var source = null;
        // Markup from another element only when the author asks for it: a tooltip is often
        // somebody's nickname, and "#some-form" as a name must stay plain text.
        if (trigger.getAttribute?.("data-tooltip-rich") != null) {
            try {
                source = document.querySelector(raw);
            } catch (_) {}
        }
        var tip = (tooltip = document.createElement("div"));
        tip.className = "tooltip";
        tip.id = "flute-tooltip";
        tip.setAttribute("role", "tooltip");
        if (source) {
            // Move the clone's children through a fragment: appending straight off a
            // live childNodes list skips every other node (the list shrinks mid-loop).
            var template = /** @type {HTMLTemplateElement} */ (source),
                clone = template.content
                    ? template.content.cloneNode(true)
                    : source.cloneNode(true),
                content = document.createDocumentFragment();
            while (clone.firstChild) content.appendChild(clone.firstChild);
            tip.appendChild(content);
            tip.setAttribute("data-rich", "true");
            var richClass = trigger.getAttribute("data-tooltip-class");
            if (richClass) tip.className += " " + richClass;
        } else tip.textContent = raw;
        if (trigger.getAttribute("data-tooltip-arrow") != null) {
            var arrow = document.createElement("span");
            arrow.className = "tooltip__arrow";
            arrow.setAttribute("data-slot", "tooltip-arrow");
            arrow.setAttribute("aria-hidden", "true");
            tip.appendChild(arrow);
        }
        tooltipTrigger = trigger;
        trigger.setAttribute("aria-describedby", tip.id);
        // Promote only while a modal dialog is open (top-layer beats z-index).
        // Always-on popover breaks left/top on plain pages (top-left pin).
        var modalOpen = false;
        try {
            modalOpen = !!document.querySelector("dialog:modal");
        } catch (_) {
            modalOpen = !!document.querySelector("dialog[open]");
        }
        if (modalOpen) {
            tip.setAttribute("popover", "manual");
        }
        document.body.appendChild(tip);
        if (modalOpen && typeof tip.showPopover === "function") {
            try {
                tip.showPopover();
            } catch (_) {
                /* already open / unsupported */
            }
        }
        var offsetAttr = parseFloat(
                trigger.getAttribute("data-tooltip-offset") || "",
            ),
            gap = Number.isFinite(offsetAttr) ? offsetAttr : 8;
        var anchor = trigger.getBoundingClientRect();
        // A trigger redrawn away under the pointer has no box: a tip for it would sit in the corner.
        if (trigger.isConnected === false || (!anchor.width && !anchor.height)) {
            hideTooltip(true);
            return;
        }
        var box = tip.getBoundingClientRect(),
            placement =
                trigger.getAttribute("data-tooltip-placement") ||
                trigger.getAttribute("data-tooltip-position") ||
                trigger.getAttribute("data-tooltip-pos") ||
                "top";
        var top =
            placement.indexOf("bottom") === 0
                ? anchor.bottom + gap
                : anchor.top - box.height - gap;
        if (top < gap) {
            top = anchor.bottom + gap;
            placement = "bottom";
        } else if (top + box.height > window.innerHeight - gap) {
            top = Math.max(gap, anchor.top - box.height - gap);
            placement = "top";
        }
        var left = Math.max(
            gap,
            Math.min(
                anchor.left + (anchor.width - box.width) / 2,
                window.innerWidth - box.width - gap,
            ),
        );
        pin(tip, left, top);
        tip.setAttribute("data-placement", placement);
        if (window.FlutePosition) {
            if (tooltipCleanup) tooltipCleanup();
            tooltipCleanup = window.FlutePosition.anchor(trigger, tip, {
                placement: placement,
                offset: gap,
                keepPosition: true,
                important: modalOpen,
                onDetach: function () {
                    hideTooltip(true);
                },
            });
        }
        // Warm (moving between neighbours): appear in place, no enter motion.
        if (instant) tip.setAttribute("data-instant", "true");
        else motion([tip], "data-entering", null);
    };
    /** @param {HTMLElement} trigger */
    var tooltipDelay = function (trigger) {
        var delayAttr = trigger.getAttribute("data-tooltip-delay");
        return parseDelay(
            delayAttr != null
                ? delayAttr
                : window.getComputedStyle
                  ? window
                        .getComputedStyle(trigger)
                        .getPropertyValue("--tooltip-delay")
                  : "",
        );
    };
    document.addEventListener("pointerover", function (event) {
        // Rich tooltips hold links/buttons: keep the tip alive while the pointer
        // is inside it, the close timer covers the gap between it and the trigger.
        if (tooltip && closest(event, ".tooltip")) {
            window.clearTimeout(tooltipTimer);
            return;
        }
        var trigger = closest(event, "[data-tooltip]");
        if (
            !trigger ||
            trigger.getAttribute("data-tooltip-trigger") === "focus" ||
            event.pointerType === "touch" ||
            trigger === tooltipPressed
        )
            return;
        // Moving across the trigger's own children fires pointerover again.
        if (trigger === tooltipFor) {
            if (tooltip) window.clearTimeout(tooltipTimer);
            return;
        }
        window.clearTimeout(tooltipTimer);
        var warm = !!tooltip || Date.now() - tooltipHiddenAt < TOOLTIP_WARM_MS,
            target = trigger;
        tooltipFor = target;
        if (warm) {
            showTooltip(target, true);
            return;
        }
        tooltipTimer = window.setTimeout(function () {
            if (tooltipFor === target) showTooltip(target, false);
        }, tooltipDelay(target));
    });
    document.addEventListener("pointerout", function (event) {
        var related = /** @type {Node | null} */ (event.relatedTarget);
        if (tooltip && closest(event, ".tooltip")) {
            if (related && tooltip.contains(related)) return;
            window.clearTimeout(tooltipTimer);
            tooltipTimer = window.setTimeout(hideTooltip, 120);
            return;
        }
        var trigger = closest(event, "[data-tooltip]");
        if (!trigger || trigger.getAttribute("data-tooltip-trigger") === "focus")
            return;
        // Still inside the same trigger (moved onto a child).
        if (related && trigger.contains(related)) return;
        if (trigger === tooltipPressed) tooltipPressed = null;
        window.clearTimeout(tooltipTimer);
        if (!tooltip) {
            tooltipFor = null;
            return;
        }
        // Rich tips get a grace period to reach them; plain ones go at once.
        var closeAttr = trigger.getAttribute("data-tooltip-close-delay"),
            closeDelay =
                closeAttr != null
                    ? parseDelay(closeAttr)
                    : tooltip.getAttribute("data-rich")
                      ? 120
                      : 0;
        if (closeDelay === 0) hideTooltip();
        else tooltipTimer = window.setTimeout(hideTooltip, closeDelay);
    });
    // A press means "act", not "explain": drop the tip and keep it down until
    // the pointer leaves that trigger.
    document.addEventListener(
        "pointerdown",
        function (event) {
            var trigger = closest(event, "[data-tooltip]");
            if (tooltip && closest(event, ".tooltip")) return;
            tooltipPressed = trigger || null;
            cancelTooltip();
        },
        true,
    );
    window.addEventListener(
        "scroll",
        function () {
            if (tooltip || tooltipFor) cancelTooltip();
        },
        { capture: true, passive: true },
    );
    window.addEventListener("resize", cancelTooltip);
    document.addEventListener("focusin", function (event) {
        var trigger = closest(event, "[data-tooltip]");
        if (!trigger || trigger === tooltipPressed) return;
        // Keyboard focus only; a mouse click focusing a button is not a request.
        var visible = true;
        try {
            visible = /** @type {Element} */ (event.target).matches(":focus-visible");
        } catch (_) {}
        if (visible)
            showTooltip(
                trigger,
                Date.now() - tooltipHiddenAt < TOOLTIP_WARM_MS,
            );
    });
    document.addEventListener("focusout", function (event) {
        if (closest(event, "[data-tooltip]")) hideTooltip();
    });

    kit.showTooltip = showTooltip;
    kit.hideTooltip = hideTooltip;
})(window, document);
