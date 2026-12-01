// @ts-check
/** Admin tables runtime: tab deep links. #<tabId> opens a data-flute-tab, #<tabId>~<inputName> also scrolls to the field and flashes it. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    // Deep links from the admin palette: #<tabId> activates a data-flute-tab,
    // #<tabId>~<inputName> additionally scrolls to the field and flashes it.
    function activateTabFromHash() {
        var raw = global.location.hash ? global.location.hash.slice(1) : '';
        if (!raw) {
            return;
        }
        var hash;
        try {
            hash = decodeURIComponent(raw);
        } catch (err) {
            hash = raw;
        }
        var parts = hash.split('~');
        // `#tab-2` == `#2`: the prefixed form is a valid CSS id, which htmx's
        // anchor scroll after a boosted navigation needs (`#2` throws).
        var tabId = parts[0].replace(/^tab-/, '');
        var field = parts[1] || '';
        if (!tabId || !global.CSS || !CSS.escape) {
            return;
        }
        var tab = /** @type {HTMLElement|null} */ (doc.querySelector('[data-flute-tabs] [data-flute-tab="' + CSS.escape(tabId) + '"]'));
        // Every settle replays the hash (a poll too): an already open tab is not clicked and scrolled to again.
        if (!tab || (!field && tab.classList.contains('is-active'))) {
            return;
        }
        tab.click();
        if (!field) {
            tab.scrollIntoView({ block: 'nearest' });
            return;
        }
        var panel = doc.querySelector('[data-flute-tab-panel="' + CSS.escape(tabId) + '"]');
        var input = panel
            && panel.querySelector('[name="' + CSS.escape(field) + '"], [name^="' + CSS.escape(field) + '["]');
        if (!input) {
            return;
        }
        var details = input.closest('details');
        if (details) {
            details.open = true;
        }
        var row = input.closest('.flute-field') || input;
        global.setTimeout(function () {
            row.scrollIntoView({ block: 'center', behavior: 'smooth' });
            row.classList.add('is-search-hit');
            global.setTimeout(function () {
                row.classList.remove('is-search-hit');
            }, 2400);
        }, 80);
    }

    ns.activateTabFromHash = activateTabFromHash;
})(window);
