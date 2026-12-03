// @ts-check
// Dropdown menus: items, roving focus, typeahead, finding a menu and its trigger.
(function (window, document) {
    "use strict";
    /** @type {FluteKitMenuParts} */
    var K = (window.__fluteUiKitMenu = window.__fluteUiKitMenu || {});
    if (K.core) return;

    /** @param {Event} event @param {string} selector @returns {HTMLElement|null} */
    var closest = function (event, selector) {
        var t = /** @type {Element|null} */ (event.target);
        return t && t.closest ? /** @type {HTMLElement|null} */ (t.closest(selector)) : null;
    };
    /** @param {ParentNode} menu @returns {HTMLElement[]} */
    var items = function (menu) {
        return Array.prototype.filter.call(
            menu.querySelectorAll(
                'a[href], button:not([disabled]), [role="menuitem"]',
            ),
            function (/** @type {HTMLElement} */ item) {
                return (
                    item.closest("[data-dropdown]") === menu &&
                    !item.hidden &&
                    item.getAttribute("aria-disabled") !== "true"
                );
            },
        );
    };
    // A mouse opens a menu on the press, as native menus do. The returned test tells the click handler
    // that the press already acted: true for the click that ends it, wherever the button is released.
    /** @param {string} selector @param {(trigger: HTMLElement) => void} toggle @returns {() => boolean} */
    var press = function (selector, toggle) {
        var pressed = false;
        document.addEventListener("pointerdown", function (event) {
            if (event.pointerType !== "mouse" || event.button !== 0) return;
            var trigger = closest(event, selector);
            if (!trigger) return;
            pressed = true;
            toggle(trigger);
        });
        document.addEventListener("pointerup", function () {
            window.setTimeout(function () {
                pressed = false;
            }, 0);
        });
        return function () {
            var hit = pressed;
            pressed = false;
            return hit;
        };
    };
    /** @param {ParentNode|null} [root] */
    var init = function (root) {
        /** @type {NodeListOf<HTMLElement>} */ ((root || document)
            .querySelectorAll("[data-dropdown]"))
            .forEach(function (menu) {
                var list = items(menu);
                list.forEach(function (item, index) {
                    item.tabIndex = index === 0 ? 0 : -1;
                });
                if (!menu.classList.contains("active")) menu.hidden = true;
            });
    };
    /** @param {(Element|null)[]} parts @param {string} attr @param {() => void} [done] */
    var motion = function (parts, attr, done) {
        if (window.FluteMotion) window.FluteMotion.run(parts, attr, done);
        else if (done) done();
    };
    // Keyframes hang on the popover node itself: stamp the [data-dropdown] root, not its children.
    // A superseded FluteMotion run bails out of its OWN cleanup (token check), so the opposite
    // phase's attribute + fill-mode must be cleared here before a new phase is stamped.
    /** @param {HTMLElement} menu */
    var clearMotion = function (menu) {
        menu.removeAttribute("data-entering");
        menu.removeAttribute("data-exiting");
        menu.style.removeProperty("--tw-animation-fill-mode");
    };
    /** @param {HTMLElement} el */
    var isShown = function (el) {
        return !el.hidden && !el.hasAttribute("data-exiting");
    };
    // open() stamps .active, so requiring it keeps the toggle immune to markup init() has not hidden yet (view-transition swaps).
    /** @param {HTMLElement} menu */
    var isOpen = function (menu) {
        return isShown(menu) && menu.classList.contains("active");
    };
    var lockScroll = function () {
        document.body.classList.toggle(
            "no-scroll",
            !!document.querySelector(
                '[data-dropdown-lock-scroll="true"]:not([hidden])',
            ),
        );
    };
    /** @param {ParentNode} menu @param {number} index */
    var focus = function (menu, index) {
        var list = items(menu);
        if (!list.length) return;
        index = (index + list.length) % list.length;
        list.forEach(function (item, i) {
            item.tabIndex = i === index ? 0 : -1;
        });
        list[index].focus({ preventScroll: true });
        var position = /** @type {FluteKitPosition|undefined} */ (window.FlutePosition);
        if (position && position.reveal)
            position.reveal(/** @type {Element} */ (menu), list[index]);
    };
    /** @param {ParentNode} menu @param {string} key */
    var rove = function (menu, key) {
        var list = items(menu);
        if (!list.length) return;
        var index = list.indexOf(/** @type {HTMLElement} */ (document.activeElement));
        if (key === "Home") index = 0;
        else if (key === "End") index = list.length - 1;
        else index += key === "ArrowUp" ? -1 : 1;
        focus(menu, index);
    };
    /** @param {ParentNode} menu @param {string} key */
    var typeahead = function (menu, key) {
        var list = items(menu);
        var found = list.find(function (item) {
            return (
                (item.textContent || "")
                    .trim()
                    .toLocaleLowerCase()
                    .indexOf(key.toLocaleLowerCase()) === 0
            );
        });
        if (found) focus(menu, list.indexOf(found));
    };
    /** @param {Element} trigger @returns {FluteMenuEl|null} */
    var menuFor = function (trigger) {
        var id = trigger.getAttribute("data-dropdown-open");
        if (!id) return null;
        var scope = trigger.closest("[data-dropdown]") || document;
        return (
            Array.prototype.find.call(
                scope.querySelectorAll("[data-dropdown]"),
                function (/** @type {Element} */ menu) {
                    return menu.getAttribute("data-dropdown") === id;
                },
            ) ||
            Array.prototype.find.call(
                document.querySelectorAll("[data-dropdown]"),
                function (/** @type {Element} */ menu) {
                    return menu.getAttribute("data-dropdown") === id;
                },
            ) ||
            null
        );
    };
    /** @param {Element} menu @returns {HTMLElement|null} */
    var triggerFor = function (menu) {
        var id = menu.getAttribute("data-dropdown");
        return (
            Array.prototype.find.call(
                document.querySelectorAll("[data-dropdown-open]"),
                function (/** @type {Element} */ trigger) {
                    return trigger.getAttribute("data-dropdown-open") === id;
                },
            ) || null
        );
    };

    K.core = { closest: closest, items: items, init: init, press: press, motion: motion, clearMotion: clearMotion, isShown: isShown, isOpen: isOpen, lockScroll: lockScroll,
        focus: focus, rove: rove, typeahead: typeahead, menuFor: menuFor, triggerFor: triggerFor };
})(window, document);
