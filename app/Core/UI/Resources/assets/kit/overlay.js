// @ts-check
// Entry point of the overlay kit. Load order: overlay-motion.js, overlay-dialog.js,
// overlay-tooltip.js, overlay-popover.js, then this file (ui::partials.overlay-scripts).
(function (window, document) {
    "use strict";
    var loaded = window.__fluteOverlayKit,
        kit = window.OverlayKit;
    if (!loaded || !kit) {
        console.warn("overlay.js needs its overlay-*.js chunks first: include ui::partials.overlay-scripts");
        return;
    }
    if (loaded.entry) return;
    loaded.entry = true;
    var byId = kit.byId,
        closest = kit.closest,
        open = kit.open,
        close = kit.close,
        isSheet = kit.isSheet,
        popStack = kit.popStack,
        activeDialog = kit.active,
        openDialogs = kit.stack,
        hideTooltip = kit.hideTooltip,
        openPopover = kit.openPopover,
        closePopover = kit.closePopover,
        openedPopover = kit.popover;

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            hideTooltip();
            if (openedPopover()) {
                event.preventDefault();
                closePopover(true);
            }
        }
    });
    // One listener on purpose: a trigger or closer returns before the outside-click
    // branches, so a click that opens a modal never also dismisses the popover.
    document.addEventListener("click", function (event) {
        var target = /** @type {Element} */ (event.target),
            popover = openedPopover(),
            trigger = closest(event, "[data-popover-open]");
        if (trigger) {
            event.preventDefault();
            if (popover && popover === byId(trigger.getAttribute("data-popover-open")))
                closePopover(true);
            else openPopover(trigger);
            return;
        }
        trigger = closest(event, "[data-modal-open]");
        if (trigger) {
            event.preventDefault();
            var id = trigger.getAttribute("data-modal-open") || "",
                skeleton = byId(id + "-skeleton"),
                body = byId(id + "-content");
            // The last content would show until the new one arrives.
            if (skeleton instanceof HTMLTemplateElement && body && trigger.hasAttribute("hx-get"))
                body.replaceChildren(skeleton.content.cloneNode(true));
            open(id, trigger);
            return;
        }
        var closer = closest(event, "[data-modal-close], [data-a11y-dialog-hide]");
        if (closer) {
            event.preventDefault();
            close(
                closer.closest("dialog") ||
                    byId(closer.getAttribute("data-modal-close")),
            );
            return;
        }
        if (popover && !closest(event, '[data-overlay="popover"]'))
            closePopover(false);
        var dialog = closest(event, "dialog[data-overlay]");
        // The container is pointer-events:none and nested in the backdrop, so a real outside click targets the backdrop itself.
        if (
            dialog &&
            target.hasAttribute &&
            target.hasAttribute("data-overlay-backdrop") &&
            dialog.getAttribute("data-close-on-overlay") !== "false"
        )
            close(dialog);
    });
    // Close open overlays on page navigation or when a swap replaces their host; unrelated background swaps must not close a dialog.
    document.addEventListener("htmx:beforeSwap", function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        var swapTarget = /** @type {Node | null} */ (detail.target || event.target);
        /** @param {Node | null} host */
        var inside = function (host) {
            return !!(
                host &&
                swapTarget &&
                host.contains &&
                host.contains(swapTarget)
            );
        };
        /** @param {Node | null} host */
        var replaces = function (host) {
            return !!(
                host &&
                swapTarget &&
                swapTarget.contains &&
                swapTarget.contains(host)
            );
        };
        var boosted = !!(
            detail.boosted ||
            (detail.requestConfig && detail.requestConfig.boosted)
        );
        var active = activeDialog(),
            popover = openedPopover();
        // Boosted nav / host replace: tear down the whole nest (not only the top)
        // so a parent dialog cannot survive a page swap under a closed child.
        if (active && !inside(active) && (boosted || replaces(active))) {
            // dialog.close() fires "close" (→ popStack) as a queued task, so the stack
            // must not be drained with a while loop: it spun forever and froze the tab.
            openDialogs().reverse().forEach(function (d) {
                close(d, !(isSheet(d) && !replaces(d)));
                popStack(d);
            });
        }
        if (popover && !inside(popover) && (boosted || replaces(popover)))
            closePopover(false);
        hideTooltip(true);
    });
    // The only owner of these globals. An id that is not a kit dialog belongs to someone
    // else (a theme's own drawer): announce it on the element instead of dropping the call.
    /** @param {string} id @param {string} type */
    var foreign = function (id, type) {
        var el = byId(id);
        if (!el || el.nodeName === "DIALOG") return false;
        el.dispatchEvent(new CustomEvent(type, { bubbles: true }));
        return true;
    };
    window.openModal = function (id, trigger) {
        if (!foreign(id, "overlay:open")) open(id, trigger);
    };
    window.closeModal = function (id) {
        if (!foreign(id, "overlay:close")) close(byId(id));
    };
})(window, document);
