// @ts-check
// Submenus: open beside their item, portaled to <body>, closed with their parent.
(function (window, document) {
    "use strict";
    /** @type {FluteKitMenuParts} */
    var K = (window.__fluteUiKitMenu = window.__fluteUiKitMenu || {});
    if (K.submenu || !K.core) return;
    var C = K.core;
    var motion = C.motion, clearMotion = C.clearMotion, isShown = C.isShown;
    // A submenu is a [data-menu-submenu] popover beside its [data-has-submenu] trigger inside a
    // [data-menu-submenu-wrap] (right-start placement); not a [data-dropdown], so it needs its own open/close.
    // Portaled to <body> on open: the parent .dropdown__menu's overflow and contain would clip an in-place submenu.
    /** @type {FluteSubmenuEl[]} */
    var openSubs = [];
    /** @param {Element} trigger @returns {FluteSubmenuEl|null} */
    var subOf = function (trigger) {
        var wrap = /** @type {FluteSubmenuWrap|null} */ (
            trigger.closest && trigger.closest("[data-menu-submenu-wrap]"));
        return wrap
            ? wrap._sub || wrap.querySelector("[data-menu-submenu]")
            : null;
    };
    /** @param {FluteSubmenuEl} sub @returns {HTMLElement|null} */
    var subTrigger = function (sub) {
        return sub._wrap ? sub._wrap.querySelector("[data-has-submenu]") : null;
    };
    /** @param {FluteSubmenuEl} sub @returns {HTMLElement[]} */
    var subItems = function (sub) {
        return sub.querySelectorAll
            ? Array.prototype.filter.call(
                  sub.querySelectorAll('[role="menuitem"]'),
                  function (/** @type {HTMLElement} */ i) {
                      return (
                          i.closest("[data-menu-submenu]") === sub &&
                          !i.hidden &&
                          i.getAttribute("aria-disabled") !== "true"
                      );
                  },
              )
            : [];
    };
    /** @param {FluteSubmenuEl|null} sub */
    var closeSubmenu = function (sub) {
        if (!sub || sub.hidden) return;
        closeSubmenusIn(sub);
        if (sub._pos) {
            sub._pos();
            sub._pos = null;
        }
        clearMotion(sub);
        var t = subTrigger(sub);
        if (t) t.setAttribute("aria-expanded", "false");
        var i = openSubs.indexOf(sub);
        if (i >= 0) openSubs.splice(i, 1);
        motion([sub], "data-exiting", function () {
            sub.hidden = true;
        });
    };
    /** @param {Element|null} scope */
    var closeSubmenusIn = function (scope) {
        openSubs.slice().forEach(function (sub) {
            if (
                sub._wrap &&
                scope &&
                scope.contains &&
                scope.contains(sub._wrap)
            )
                closeSubmenu(sub);
        });
        if (scope && scope.querySelectorAll)
            /** @type {NodeListOf<FluteSubmenuEl>} */ (scope
                .querySelectorAll("[data-menu-submenu]:not([hidden])"))
                .forEach(closeSubmenu);
    };
    /** @param {Element} trigger @returns {FluteSubmenuEl|null} */
    var openSubmenu = function (trigger) {
        var sub = subOf(trigger);
        if (!sub || isShown(sub)) return sub;
        var wrap = /** @type {FluteSubmenuWrap|null} */ (trigger.closest("[data-menu-submenu-wrap]"));
        if (wrap) {
            wrap._sub = sub;
            sub._wrap = wrap;
        }
        var siblings = trigger.closest("[data-dropdown], [data-menu-submenu]");
        if (siblings) closeSubmenusIn(siblings);
        if (document.body && sub.parentNode !== document.body)
            document.body.appendChild(sub);
        clearMotion(sub);
        sub.hidden = false;
        trigger.setAttribute("aria-expanded", "true");
        if (openSubs.indexOf(sub) < 0) openSubs.push(sub);
        if (window.FlutePosition) {
            if (sub._pos) sub._pos();
            sub._pos = window.FlutePosition.anchor(trigger, sub, {
                placement: "right-start",
                offset: 2,
                setPlacement: false,
            });
        }
        motion([sub], "data-entering");
        return sub;
    };

    K.submenu = { openSubs: openSubs, subOf: subOf, subTrigger: subTrigger, subItems: subItems, closeSubmenu: closeSubmenu,
        closeSubmenusIn: closeSubmenusIn, openSubmenu: openSubmenu };
})(window, document);
