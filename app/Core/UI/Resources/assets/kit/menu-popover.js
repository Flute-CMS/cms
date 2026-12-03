// @ts-check
// Opening and closing a dropdown: portal, placement, the phone sheet, the enter / exit motion.
(function (window, document) {
    "use strict";
    /** @type {FluteKitMenuParts} */
    var K = (window.__fluteUiKitMenu = window.__fluteUiKitMenu || {});
    if (K.popover || !K.core || !K.submenu) return;
    var C = K.core;
    var motion = C.motion, clearMotion = C.clearMotion, isOpen = C.isOpen, lockScroll = C.lockScroll, menuFor = C.menuFor, triggerFor = C.triggerFor;
    var closeSubmenusIn = K.submenu.closeSubmenusIn;
    // Portal to <body> while open: blur/filter hosts clip position:fixed, and inside a modal <dialog> the host is that dialog.
    /** @param {FluteMenuEl} menu @param {Element} trigger */
    var portal = function (menu, trigger) {
        var host = (trigger && trigger.closest("dialog[open]")) || document.body;
        if (!host || !menu || menu.parentNode === host) return;
        menu._homeParent = menu.parentNode;
        menu._homeNext = menu.nextSibling;
        host.appendChild(menu);
        menu.setAttribute("data-portal", "1");
    };
    /** @param {FluteMenuEl} menu */
    var unportal = function (menu) {
        if (!menu || menu.getAttribute("data-portal") !== "1") return;
        var parent = menu._homeParent;
        var next = menu._homeNext;
        menu._homeParent = null;
        menu._homeNext = null;
        menu.removeAttribute("data-portal");
        if (!parent || (document.body && !document.body.contains(parent))) {
            menu.remove();
            return;
        }
        try {
            if (next && next.parentNode === parent) parent.insertBefore(menu, next);
            else parent.appendChild(menu);
        } catch (_) {
            /* parent detached mid-swap */
        }
    };
    /** @param {Element} trigger @param {HTMLElement} menu */
    var place = function (trigger, menu) {
        var wanted =
            trigger.getAttribute("data-dropdown-placement") ||
            menu.getAttribute("data-dropdown-placement") ||
            "bottom-start";
        var anchor = trigger.getBoundingClientRect(),
            box = menu.getBoundingClientRect(),
            gap = 8;
        var top =
            wanted.indexOf("top") === 0
                ? anchor.top - box.height - gap
                : anchor.bottom + gap;
        var placement = wanted;
        if (top < gap) {
            top = anchor.bottom + gap;
            placement = wanted.replace("top", "bottom");
        }
        if (top + box.height > window.innerHeight - gap) {
            top = Math.max(gap, anchor.top - box.height - gap);
            placement = wanted.replace("bottom", "top");
        }
        var left = wanted.endsWith("end")
            ? anchor.right - box.width
            : anchor.left;
        left = Math.max(
            gap,
            Math.min(left, window.innerWidth - box.width - gap),
        );
    // Keep the surface inside the viewport after flip.
        top = Math.max(
            gap,
            Math.min(top, window.innerHeight - box.height - gap),
        );
        Object.assign(menu.style, {
            position: "fixed",
            left: left + "px",
            top: top + "px",
        });
        // The vendor enter-slide keys on the axis-only form (.dropdown__popover[data-placement="bottom"]);
        // theme popovers (profile/notifications) key on the full form (="bottom-start") — keep each its own.
        menu.setAttribute(
            "data-placement",
            menu.classList.contains("dropdown__popover")
                ? placement.split("-")[0]
                : placement,
        );
    };
    // `.active` is the THEME dropdown contract (navbar/lang skins key display+animation
    // on it); the kit's own popovers key on [hidden] + data-entering/exiting instead.
    /** @param {FluteMenuEl|null} menu @param {boolean} [immediate] */
    var close = function (menu, immediate) {
        if (
            !menu ||
            menu.hidden ||
            (menu.hasAttribute("data-exiting") && !immediate)
        )
            return;
        // Lent to the phone sheet: the sheet slides away first, then calls back here.
        if (window.FluteSheet && window.FluteSheet.holds(menu)) {
            window.FluteSheet.dismiss(menu);
            return;
        }
        clearMotion(menu);
        menu.classList.remove("active");
        var trigger = triggerFor(menu);
        if (trigger) trigger.setAttribute("aria-expanded", "false");
        // The hide lands at the exit animation's own end — vendor leaves animation-fill-mode
        // at `none`, so hiding early (or late, on a timer) shows the popover snapped back.
        if (menu._pos) {
            menu._pos();
            menu._pos = null;
        }
        closeSubmenusIn(menu);
        var finish = function () {
            menu.hidden = true;
            menu.style.removeProperty("position");
            menu.style.removeProperty("left");
            menu.style.removeProperty("top");
            unportal(menu);
            lockScroll();
        };
        if (immediate) finish();
        else motion([menu], "data-exiting", finish);
    };
    /** @param {HTMLElement} trigger */
    var open = function (trigger) {
        const menu = menuFor(trigger);
        if (!menu) return;
        if (isOpen(menu)) return; // hover/keyboard re-fire open() on an open menu — never restart the enter
        /** @type {NodeListOf<FluteMenuEl>} */ (document
            .querySelectorAll("[data-dropdown]:not([hidden])"))
            .forEach(function (other) {
                if (
                    other !== menu &&
                    !other.contains(menu) &&
                    !menu.contains(other)
                )
                    close(other);
            });
        clearMotion(menu);
        // On a phone a top-level menu is the bottom sheet, not an anchored popover.
        if (
            window.FluteSheet &&
            window.FluteSheet.present(menu, {
                trigger: trigger,
                title: trigger.getAttribute("data-sheet-title") || trigger.getAttribute("aria-label") || "",
                onClose: function () {
                    close(menu, true);
                },
            })
        ) {
            menu.hidden = false;
            menu.classList.add("active");
            trigger.setAttribute("aria-expanded", "true");
            return;
        }
        portal(menu, trigger);
        menu.hidden = false;
        menu.classList.add("active");
        trigger.setAttribute("aria-expanded", "true");
        trigger.setAttribute("aria-controls", menu.id || "");
        if (menu.getAttribute("data-dropdown-lock-scroll") === "true")
            document.body.classList.add("no-scroll");
        place(trigger, menu); // sync initial position (no flash) + data-placement for the enter offset
        // Floating-UI then owns left/top continuously (flip/shift, follows scroll); it keeps
        // place()'s data-placement (setPlacement:false) so the vendor enter-slide axis form stands.
        if (window.FlutePosition) {
            if (menu._pos) menu._pos();
            menu._pos = window.FlutePosition.anchor(trigger, menu, {
                placement:
                    trigger.getAttribute("data-dropdown-placement") ||
                    menu.getAttribute("data-dropdown-placement") ||
                    "bottom-start",
                offset: 8,
                setPlacement: false,
            });
        }
        motion([menu], "data-entering");
    };

    K.popover = { open: open, close: close };
})(window, document);
