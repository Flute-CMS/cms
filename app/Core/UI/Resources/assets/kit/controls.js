// @ts-check
// Entrypoint: the families live in controls-*.js, loaded before this file in the order
// core, groups, fields, states, disclosure, menu, calendar, date-picker, table, data.
(function (window, document) {
    "use strict";
    var K = window.__fluteUiKitControls;
    if (K && K.ready) return;
    if (!K || !K.core) throw new Error("kit/controls.js: load kit/controls-core.js and the family chunks first");
    // A shell may load some of the families only (ui::partials.controls-scripts `families`):
    // one that is not there claims no event.
    const groups = K.groups,
        fields = K.fields,
        states = K.states,
        disclosure = K.disclosure,
        menu = K.menu,
        calendar = K.calendar,
        datePicker = K.datePicker,
        data = K.data;
    K.ready = true;

    // One listener per event, in this order: a click a family claims never reaches the
    // «dismiss what is open» tail, and an open date picker closes before a menu toggles.
    document.addEventListener("click", function (event) {
        if (
            (data && data.click(event)) ||
            (groups && groups.removeClick(event)) ||
            (disclosure && disclosure.blockedClick(event)) ||
            (groups && groups.click(event)) ||
            (menu && menu.itemClick(event)) ||
            (calendar && calendar.navClick(event)) ||
            (datePicker && datePicker.triggerClick(event))
        )
            return;
        var picked = calendar && calendar.cellClick(event);
        if (picked) {
            if (datePicker) datePicker.sync(picked);
            return;
        }
        if (datePicker) datePicker.dismiss(event.target);
        if (menu && !menu.triggerClick(event)) menu.dismiss(event.target);
    });
    document.addEventListener("keydown", function (event) {
        if (
            (disclosure && disclosure.blockedKey(event)) ||
            (datePicker && datePicker.escape(event)) ||
            (calendar && calendar.yearKeydown(event)) ||
            (groups && groups.keydown(event)) ||
            (menu && menu.keydown(event))
        )
            return;
        var picked = calendar && calendar.cellKeydown(event);
        if (picked && datePicker) datePicker.sync(picked);
    });

    /** @param {ParentNode|null} [root] */
    var init = function (root) {
        [groups, fields, states, disclosure, data].forEach(function (family) {
            if (family) family.init(root);
        });
    };
    init(document);
    /** @param {Event} event */
    var initSwap = function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail;
        init(/** @type {ParentNode|null} */ ((detail && detail.target) || event.target));
    };
    document.addEventListener("htmx:afterSwap", initSwap);
    document.addEventListener("htmx:afterSettle", initSwap);

    window.UIKitControls = {
        init: init,
        selectToggle: groups && groups.selectToggle,
        selectTag: groups && groups.selectTag,
        selectCalendar: calendar && calendar.selectCalendar,
        selectRange: calendar && calendar.selectRange,
        openMenu: menu && menu.open,
        closeMenu: menu && menu.close,
    };
})(window, document);
