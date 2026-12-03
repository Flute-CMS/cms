// @ts-check
/**
 * Admin reactive table glue: a thin admin layer over flute-ui that sends data-flute-* interactions to the admin endpoints with the admin CSRF token.
 * boot() registers listeners in a fixed order: the row dispatcher first; console echo before the form submit (both read defaultPrevented).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({});

    function boot() {
        ns.initRowDispatch();
        ns.initSelection();
        ns.initUploads();
        ns.initCopyButtons();
        ns.initReactive();
        ns.initListNav();
        ns.initCopyText();
        ns.initConsoleEcho();
        ns.initFormSubmit();
        ns.initToasts();
        ns.initComponentReload();
        ns.initSurfaceEvents();
        ns.initShellNav();
        ns.initSurfaceDismiss();
        ns.initTabs();
        ns.initStrips();
        ns.initGroups();
        ns.initChrome();
        ns.initResize();

        // Initial reactive pass for any full-page forms present on load.
        ns.applyReactive(doc);
        ns.hydrateLiveMetrics(doc);
        ns.hydrateScanZones(doc);
        ns.hydrateConsoles(doc);
        ns.safe(
            global.fluteRichTextEditor
                && global.fluteRichTextEditor.initialize
                && global.fluteRichTextEditor.initialize.bind(global.fluteRichTextEditor),
            doc,
        );
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    global.FluteAdminTables = {
        __version: 3,
        confirm: ns.fluteConfirm,
        postAction: ns.postAction,
        openSurface: ns.openSurface,
        openAdminSurface: ns.openAdminSurface,
        closeAdminSurface: ns.closeAdminSurface,
        reloadComponent: ns.reloadComponent,
        enhance: ns.enhance,
    };
})(window);
