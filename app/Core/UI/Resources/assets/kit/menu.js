// @ts-check
// Entrypoint: menu-core.js, menu-submenu.js and menu-popover.js load before this file.
(function (window, document) {
    "use strict";
    var K = window.__fluteUiKitMenu;
    if (!K || !K.core || !K.submenu || !K.popover) throw new Error("kit/menu.js: load every kit/menu-*.js chunk first");
    var C = K.core, Sub = K.submenu;
    var closest = C.closest, items = C.items, init = C.init, isShown = C.isShown, isOpen = C.isOpen, focus = C.focus, rove = C.rove, typeahead = C.typeahead,
        menuFor = C.menuFor, triggerFor = C.triggerFor;
    var openSubs = Sub.openSubs, subOf = Sub.subOf, subTrigger = Sub.subTrigger, subItems = Sub.subItems, closeSubmenu = Sub.closeSubmenu,
        openSubmenu = Sub.openSubmenu;
    var open = K.popover.open, close = K.popover.close;
    /** @param {HTMLElement} trigger */
    var toggle = function (trigger) {
        var menu = menuFor(trigger);
        if (menu && isOpen(menu)) close(menu);
        else open(trigger);
    };
    var pressed = C.press("[data-dropdown-open]", toggle);
    document.addEventListener("click", function (event) {
        var trigger = closest(event, "[data-dropdown-open]");
        if (trigger) event.preventDefault();
        if (pressed()) return;
        if (trigger) {
            toggle(trigger);
            return;
        }
        if (
            !closest(event, "[data-dropdown]") &&
            !closest(event, "[data-menu-submenu]")
        ) {
            openSubs.slice().forEach(closeSubmenu);
            /** @type {NodeListOf<FluteMenuEl>} */ (document
                .querySelectorAll("[data-dropdown]:not([hidden])"))
                .forEach(function (menu) {
                    close(menu);
                });
        }
    });
    document.addEventListener("keydown", function (event) {
        var trigger = closest(event, "[data-dropdown-open]");
        if (trigger && event.key === "Escape") {
            var opened = menuFor(trigger);
            if (opened && isOpen(opened)) {
                // Escape closes the menu alone, not the dialog it is in.
                event.preventDefault();
                close(opened);
            }
            return;
        }
        if (trigger && ["Enter", " ", "ArrowDown"].indexOf(event.key) >= 0) {
            event.preventDefault();
            open(trigger);
            var menu = menuFor(trigger);
            if (menu) focus(menu, 0);
            return;
        }
        var menu = /** @type {FluteMenuEl|null} */ (closest(event, "[data-dropdown]"));
        if (!menu) return;
        if (event.key === "Escape") {
            event.preventDefault();
            close(menu);
            var opener = triggerFor(menu);
            if (opener) opener.focus();
            return;
        }
        if (["ArrowDown", "ArrowUp", "Home", "End"].indexOf(event.key) >= 0) {
            event.preventDefault();
            rove(menu, event.key);
        } else if (event.key.length === 1) typeahead(menu, event.key);
    });
    document.addEventListener("pointerover", function (event) {
        var trigger = closest(event, '[data-dropdown-open][data-dropdown-hover="true"]');
        if (
            trigger &&
            window.matchMedia("(hover: hover) and (pointer: fine)").matches
        )
            open(trigger);
    });
    document.addEventListener("pointerout", function (event) {
        var trigger = closest(event, '[data-dropdown-open][data-dropdown-hover="true"]');
        if (!trigger) return;
        var menu = menuFor(trigger);
        if (
            menu &&
            !(
                event.relatedTarget &&
                (trigger.contains(/** @type {Node} */ (event.relatedTarget)) ||
                    menu.contains(/** @type {Node} */ (event.relatedTarget)))
            )
        )
            close(menu);
    });
    // submenu: hover/click opens it beside the item; leaving the wrap closes it
    document.addEventListener("pointerover", function (event) {
        var t = closest(event, "[data-has-submenu]");
        if (
            t &&
            window.matchMedia("(hover: hover) and (pointer: fine)").matches
        )
            openSubmenu(t);
    });
    document.addEventListener("pointerout", function (event) {
        var wrap = closest(event, "[data-menu-submenu-wrap]");
        if (
            !wrap ||
            (event.relatedTarget && wrap.contains(/** @type {Node} */ (event.relatedTarget)))
        )
            return;
        var sub = /** @type {FluteSubmenuEl|null} */ (wrap.querySelector("[data-menu-submenu]"));
        if (sub) closeSubmenu(sub);
    });
    document.addEventListener(
        "click",
        function (event) {
            var t = closest(event, "[data-has-submenu]");
            if (!t) return;
            event.preventDefault();
            event.stopPropagation();
            var sub = subOf(t);
            if (sub && isShown(sub)) closeSubmenu(sub);
            else {
                var opened = openSubmenu(t);
                var first = opened && subItems(opened)[0];
                if (first) first.focus();
            }
        },
        true,
    );
    document.addEventListener(
        "keydown",
        function (event) {
            var t = closest(event, "[data-has-submenu]");
            if (t && event.key === "ArrowRight") {
                event.preventDefault();
                event.stopPropagation();
                var opened = openSubmenu(t);
                var first = opened && subItems(opened)[0];
                if (first) first.focus();
                return;
            }
            var sub = closest(event, "[data-menu-submenu]");
            if (!sub) return;
            var list = subItems(sub),
                idx = list.indexOf(/** @type {HTMLElement} */ (document.activeElement));
            if (event.key === "ArrowLeft" || event.key === "Escape") {
                event.preventDefault();
                event.stopPropagation();
                var trg = subTrigger(sub);
                closeSubmenu(sub);
                if (trg) trg.focus();
            } else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                event.stopPropagation();
                if (list.length)
                    list[
                        ((idx < 0 ? 0 : idx) +
                            (event.key === "ArrowDown" ? 1 : -1) +
                            list.length) %
                            list.length
                    ].focus();
            }
        },
        true,
    );
    document.addEventListener("htmx:beforeSwap", function (event) {
        // A menu filling its own items as it opens stays open.
        var into = event.target instanceof Element ? event.target : null;
        if (into && into.closest("[data-dropdown]:not([hidden])")) return;
        // A page change closes every menu; a part of the page redrawn in the background (a tab read
        // ahead, a lazy block) closes only the menus inside it.
        var target = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.target;
        var page = !(target instanceof Element) || target === document.body || target.matches("main, #main");
        /** @type {NodeListOf<FluteMenuEl>} */ (document
            .querySelectorAll("[data-dropdown]:not([hidden])"))
            .forEach(function (menu) {
                if (page || target.contains(menu) || (menu._homeParent && target.contains(menu._homeParent))) close(menu, true);
            });
        if (page) document.body.classList.remove("no-scroll");
    });
    // A menu item that opens a dialog would otherwise leave its menu drawn under the backdrop.
    // Capture: the dialog raises the event on body without bubbling.
    document.addEventListener("modalOpened", function (event) {
        var dialog = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.modalElement;
        /** @type {NodeListOf<FluteMenuEl>} */ (document
            .querySelectorAll("[data-dropdown]:not([hidden])"))
            .forEach(function (menu) {
                var home = menu._homeParent || menu;
                if (!(dialog instanceof Element && dialog.contains(home))) close(menu, true);
            });
    }, true);
    document.addEventListener("htmx:afterSettle", function () {
        // detail.target of an outerHTML swap is the detached old node: scope init to the live one, or fresh menus read as open.
        init(document);
    });
    init(document);
    window.MenuKit = {
        open: open,
        close: close,
        rove: rove,
        typeahead: typeahead,
        init: init,
        items: items,
        press: C.press,
    };
})(window, document);
