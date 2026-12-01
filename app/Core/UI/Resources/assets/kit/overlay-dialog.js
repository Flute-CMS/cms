// @ts-check
(function (window, document) {
    "use strict";
    var loaded = window.__fluteOverlayKit,
        kit = window.OverlayKit;
    if (!loaded || !kit || loaded.dialog) return;
    loaded.dialog = true;
    var byId = kit.byId,
        isOpen = kit.isOpen,
        runMotion = kit.runMotion,
        clearMotion = kit.clearMotion,
        arm = kit.arm;

    // Stack of open dialogs (top = last). Nested modals must stack: force-closing the parent kills its backdrop and re-runs the child's enter, flashing the overlay.
    /** @type {HTMLDialogElement[]} */
    var stack = [];
    /** @type {HTMLDialogElement | null} */
    var active = null;
    /** @type {WeakMap<Element, (event: KeyboardEvent) => void>} */
    var fallbackKeyHandlers = new WeakMap();
    /** @type {WeakMap<Element, HTMLElement | null>} */
    var returnFocus = new WeakMap();
    var FOCUSABLE =
        'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
    /** @param {HTMLDialogElement} dialog */
    var pushStack = function (dialog) {
        // A dialog a swap took away without closing it never comes back as the one to return to.
        stack = stack.filter(function (d) {
            return d !== dialog && d.isConnected !== false;
        });
        stack.push(dialog);
        active = dialog;
    };
    /** @type {FluteOverlayKit["popStack"]} */
    var popStack = function (dialog) {
        stack = stack.filter(function (d) {
            return d !== dialog && d.isConnected !== false;
        });
        active = stack.length ? stack[stack.length - 1] : null;
    };
    /** @param {HTMLDialogElement} dialog */
    var finishClose = function (dialog) {
        delete dialog.dataset.exiting;
        clearMotion(dialog, "data-exiting");
        clearMotion(dialog, "data-entering");
        var handler = fallbackKeyHandlers.get(dialog);
        if (handler) {
            dialog.removeEventListener("keydown", handler);
            fallbackKeyHandlers.delete(dialog);
        }
        popStack(dialog);
        if (dialog.classList) dialog.classList.remove("bottom-sheet");
        if (dialog.removeAttribute) {
            dialog.removeAttribute("data-sheet-motion");
            dialog.removeAttribute("aria-modal");
        }
        var focus = returnFocus.get(dialog);
        returnFocus.delete(dialog);
        // Restore focus only when nothing remains open, or focus jumps under a still-visible parent.
        if (!active && focus && focus.focus) focus.focus({ preventScroll: true });
    };
    /** @type {FluteOverlayKit["close"]} */
    var close = function (target, immediate) {
        if (!target || !isOpen(target)) return;
        var dialog = /** @type {HTMLDialogElement} */ (target);
        var finish = function () {
            // Re-opened while it was leaving (open() drops the flag): the exit is off.
            if (!immediate && dialog.dataset.exiting !== "true") return;
            if (typeof dialog.close === "function" && isOpen(dialog))
                dialog.close();
            else {
                dialog.removeAttribute("open");
                dialog.removeAttribute("aria-modal");
                finishClose(dialog);
            }
        };
        clearMotion(dialog, "data-entering");
        if (immediate) {
            finish();
            return;
        }
        // Close only once the exit keyframes end: they run fill-mode:none, so a longer timer shows the modal snapping back.
        dialog.dataset.exiting = "true";
        runMotion(dialog, "data-exiting", finish);
    };
    /** @param {HTMLDialogElement} dialog */
    // Tab stays inside an open dialog: a native modal lets it out to the browser's own controls
    // for one stop. Without showModal() the Escape key is handled here as well.
    var trapKeys = function (dialog) {
        var native = typeof dialog.showModal === "function";
        var oldHandler = fallbackKeyHandlers.get(dialog);
        if (oldHandler) dialog.removeEventListener("keydown", oldHandler);
        /** @param {KeyboardEvent} event */
        var handler = function (event) {
            if (event.key === "Escape") {
                // showModal() raises `cancel` for it.
                if (native) return;
                if (
                    !dialog.getAttribute ||
                    dialog.getAttribute("data-keyboard-dismiss") !== "false"
                ) {
                    event.preventDefault();
                    close(dialog, true);
                }
                return;
            }
            if (event.key !== "Tab") return;
            // Only what Tab can land on: a hidden input at either end would break the loop.
            var list = /** @type {HTMLElement[]} */ (
                Array.prototype.filter.call(
                    dialog.querySelectorAll(FOCUSABLE),
                    function (/** @type {HTMLInputElement} */ el) {
                        return !el.disabled && el.type !== "hidden" && el.getClientRects().length > 0;
                    },
                )
            );
            if (!list.length) return;
            var first = list[0],
                last = list[list.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };
        fallbackKeyHandlers.set(dialog, handler);
        dialog.addEventListener("keydown", handler);
    };
    /** @type {FluteOverlayKit["open"]} */
    var open = function (id, trigger) {
        var found = byId(id);
        if (!found || found.nodeName !== "DIALOG") return;
        var dialog = /** @type {HTMLDialogElement} */ (found);
        // Already open: never re-stamp data-entering (backdrop opacity 0→1 flash).
        // Bring to top of stack if a nested dialog had been opened over it.
        if (isOpen(dialog)) {
            delete dialog.dataset.exiting;
            clearMotion(dialog, "data-exiting");
            pushStack(dialog);
            return;
        }
        // Nested open keeps the parent open: force-closing it blinks the parent backdrop out before the child's enter fades it back.
        delete dialog.dataset.exiting;
        clearMotion(dialog, "data-exiting");
        returnFocus.set(
            dialog,
            /** @type {HTMLElement | null} */ (trigger || document.activeElement),
        );
        arm(dialog);
        try {
            if (typeof dialog.showModal === "function") dialog.showModal();
            else {
                dialog.setAttribute("open", "");
                dialog.setAttribute("aria-modal", "true");
            }
        } catch (_) {
            if (!dialog.open) dialog.setAttribute("open", "");
        }
        pushStack(dialog);
        dialog.setAttribute("aria-modal", "true");
        // The button may hand the dialog a value (a sum, an id) for whatever the dialog holds to pick up.
        var value = trigger ? trigger.getAttribute("data-modal-value") : null;
        if (value === null) delete dialog.dataset.modalValue;
        else dialog.dataset.modalValue = value;
        trapKeys(dialog);
        // Runs only once the dialog is shown: an earlier stamp would settle at display:none and drop the enter entirely.
        runMotion(dialog, "data-entering", function () {
            if (active !== dialog) return;
            // An explicit [autofocus] wins over document order (the close button comes first).
            var focus = /** @type {HTMLElement | null} */ (
                dialog.querySelector("[autofocus]") || dialog.querySelector(FOCUSABLE)
            );
            if (focus) focus.focus();
        });
        document.body.dispatchEvent(
            new CustomEvent("modalOpened", {
                detail: { modalId: dialog.id, modalElement: dialog, value: value },
            }),
        );
    };
    document.addEventListener("cancel", function (event) {
        var dialog = /** @type {HTMLDialogElement} */ (event.target);
        if (dialog.matches && dialog.matches("dialog[data-overlay]")) {
            event.preventDefault();
            if (
                !dialog.getAttribute ||
                dialog.getAttribute("data-keyboard-dismiss") !== "false"
            )
                close(dialog);
        }
    });
    document.addEventListener(
        "close",
        function (event) {
            finishClose(/** @type {HTMLDialogElement} */ (event.target));
        },
        true,
    );
    window.addEventListener("open-modal", function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        open(detail.value || detail.modalId);
    });
    window.addEventListener("close-modal", function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        close(byId(detail.value || detail.modalId));
    });
    window.addEventListener("open-right-sidebar", function () {
        open("right-sidebar");
    });

    kit.open = open;
    kit.close = close;
    kit.popStack = popStack;
    kit.stack = function () {
        return stack.slice();
    };
    kit.active = function () {
        return active;
    };
})(window, document);
