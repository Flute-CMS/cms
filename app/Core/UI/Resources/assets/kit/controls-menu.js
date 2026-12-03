// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.menu) return;
    var closest = core.closest,
        one = core.one,
        all = core.all,
        motion = core.motion;

    /** @param {ParentNode} menu */
    var menuItems = function (menu) {
        return core.enabled(menu, '[role="menuitem"]');
    };
    // Vendor hangs the keyframes on the popover node itself (`.popover[data-entering|data-exiting]`)
    // and on nothing inside it, so the [role="menu"] surface is the only part to stamp.
    // A superseded FluteMotion run bails out of its OWN cleanup (token check), so the opposite
    // phase's attribute + fill-mode must be cleared here before a new phase is stamped.
    /** @param {HTMLElement} popover */
    var clearMotion = function (popover) {
        popover.removeAttribute("data-entering");
        popover.removeAttribute("data-exiting");
        popover.style.removeProperty("--tw-animation-fill-mode");
    };
    // An exiting popover is still un-hidden, so openness can't be read off [hidden] alone.
    /** @param {HTMLElement} popover */
    var isOpen = function (popover) {
        return !popover.hidden && !popover.hasAttribute("data-exiting");
    };
    // The hide lands at the exit animation's own end — vendor leaves animation-fill-mode at
    // `none`, so hiding early (or late, on a timer) shows the popover snapped back to rest.
    /** @param {HTMLElement|null} menu @param {boolean} [restore] */
    var close = function (menu, restore) {
        if (!menu) return;
        var popover = one(menu, '[role="menu"]'),
            trigger = one(menu, '[aria-haspopup="menu"]');
        if (!popover || !trigger || !isOpen(popover)) return;
        var surface = popover;
        clearMotion(surface);
        trigger.setAttribute("aria-expanded", "false");
        motion([surface], "data-exiting", function () {
            surface.hidden = true;
        });
        if (restore) trigger.focus();
    };
    /** @param {HTMLElement|null} menu @param {boolean} [focusLast] */
    var open = function (menu, focusLast) {
        var popover = menu && one(menu, '[role="menu"]'),
            trigger = menu && one(menu, '[aria-haspopup="menu"]');
        if (!popover || !trigger) return;
        var items = menuItems(popover);
        if (!items.length || isOpen(popover)) return;
        clearMotion(popover);
        popover.hidden = false;
        trigger.setAttribute("aria-expanded", "true");
        items.forEach(function (item, i) {
            item.tabIndex = i === (focusLast ? items.length - 1 : 0) ? 0 : -1;
        });
        items[focusLast ? items.length - 1 : 0].focus();
        motion([popover], "data-entering");
    };
    /** @param {HTMLInputElement} input @param {string} [value] */
    var commit = function (input, value) {
        if (value !== undefined) input.value = value;
        input.dispatchEvent(new Event("change", { bubbles: true }));
    };
    // Menu group with selectionMode single/multiple keeps a persistent selected indicator;
    // items opting in carry data-selection-mode. Without it the item is a plain action (close on pick).
    /** @param {HTMLElement} item @param {HTMLElement} menu */
    var choose = function (item, menu) {
        var mode = item.dataset.selectionMode,
            input = /** @type {HTMLInputElement|null} */ (menu.querySelector("[data-menu-input]"));
        if (mode === "multiple") {
            var name = menu.dataset.name || (input && input.getAttribute("name")) || "";
            item.dataset.selected = item.dataset.selected === "true" ? "false" : "true";
            item.setAttribute("aria-selected", item.dataset.selected);
            // Multiple selection submits an array: mirror replaceInputs into a lazily made values box, since menu.blade renders no carrier.
            if (input) {
                input.removeAttribute("name");
                var box = menu.querySelector("[data-menu-values]");
                if (!box) {
                    box = document.createElement("span");
                    box.setAttribute("data-menu-values", "");
                    menu.appendChild(box);
                }
                core.replaceInputs(
                    box,
                    name,
                    all(menu, '[role="menuitem"][data-selection-mode="multiple"][data-selected="true"]').map(
                        function (selected) {
                            return selected.dataset.menuValue || "";
                        },
                    ),
                    true,
                );
                commit(input);
            }
            item.focus();
            return;
        }
        if (mode)
            all(menu, '[role="menuitem"][data-selection-mode]').forEach(function (other) {
                var on = other === item;
                other.dataset.selected = String(on);
                other.setAttribute("aria-selected", String(on));
            });
        if (input) commit(input, item.dataset.menuValue || "");
        close(menu, true);
    };

    K.menu = {
        itemClick: function (event) {
            var item = closest(event.target, '[role="menuitem"]'),
                menu = item && closest(item, "[data-ui-menu]");
            if (!item || !menu || item.getAttribute("aria-disabled") === "true") return false;
            choose(item, menu);
            return true;
        },
        triggerClick: function (event) {
            var trigger = closest(event.target, "[data-menu-trigger]"),
                menu = trigger && closest(trigger, "[data-ui-menu]");
            if (!menu) return false;
            var popover = one(menu, '[role="menu"]');
            if (popover) isOpen(popover) ? close(menu, false) : open(menu, false);
            return true;
        },
        dismiss: function (target) {
            all(document, "[data-ui-menu]").forEach(function (entry) {
                if (!entry.contains(/** @type {Node|null} */ (target))) close(entry, false);
            });
        },
        keydown: function (event) {
            var trigger = closest(event.target, "[data-menu-trigger]"),
                triggerMenu = trigger && closest(trigger, "[data-ui-menu]");
            if (triggerMenu && ["Enter", " ", "ArrowDown", "ArrowUp"].indexOf(event.key) >= 0) {
                event.preventDefault();
                open(triggerMenu, event.key === "ArrowUp");
                return true;
            }
            var item = closest(event.target, '[role="menuitem"]'),
                menu = item && closest(item, "[data-ui-menu]");
            if (!item || !menu) return false;
            var items = menuItems(menu),
                index = items.indexOf(item);
            if (event.key === "Escape") {
                event.preventDefault();
                close(menu, true);
                return true;
            }
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                choose(item, menu);
                return true;
            }
            if (event.key === "Home") index = 0;
            else if (event.key === "End") index = items.length - 1;
            else if (event.key === "ArrowDown") index = (index + 1) % items.length;
            else if (event.key === "ArrowUp") index = (index - 1 + items.length) % items.length;
            else if (event.key.length === 1) {
                var found = items.find(function (entry) {
                    return (
                        (entry.textContent || "").trim().toLocaleLowerCase().indexOf(event.key.toLocaleLowerCase()) ===
                        0
                    );
                });
                if (found) {
                    event.preventDefault();
                    found.focus();
                }
                return true;
            } else return true;
            event.preventDefault();
            items.forEach(function (entry, i) {
                entry.tabIndex = i === index ? 0 : -1;
            });
            items[index].focus();
            return true;
        },
        open: open,
        close: close,
    };
})(window, document);
