// @ts-check
/**
 * Drag and drop for the modules.upload modal; a drop anywhere on an Extensions hub page opens it.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var api = global.__fluteArchiveUpload;

    if (!doc || !api || global.__fluteArchiveDrop) {
        return;
    }
    global.__fluteArchiveDrop = true;

    var SURFACE = 'modules.upload';
    var setFile = api.setFile;
    var currentForm = api.currentForm;
    var i18n = api.i18n;

    var depth = 0;
    /** @type {HTMLElement|null} */
    var pageVeil = null;

    /** @param {DragEvent} e */
    function hasFiles(e) {
        var types = e.dataTransfer ? Array.prototype.slice.call(e.dataTransfer.types || []) : [];
        return types.indexOf('Files') !== -1;
    }

    function onHubPage() {
        return !!doc.querySelector('[data-flute-component="extensions-hub-tabs"]');
    }

    /** @param {boolean} on */
    function dragging(on) {
        var form = currentForm();
        if (form) {
            form.classList.toggle('is-dragover', on);
            var title = form.querySelector('[data-archive-drop-title]');
            var t = i18n(form);
            if (title) title.textContent = (on ? t.drop_release : t.drop) || title.textContent;
            return;
        }
        if (!onHubPage()) return;
        if (on && !pageVeil) {
            pageVeil = doc.createElement('div');
            pageVeil.className = 'flute-archive-veil';
            var box = doc.createElement('p');
            box.className = 'flute-archive-veil__text';
            box.textContent = (/** @type {any} */ (global).FluteAdminL10n || {}).archive_drop || '';
            pageVeil.appendChild(box);
            doc.body.appendChild(pageVeil);
        }
        if (pageVeil) pageVeil.classList.toggle('is-on', on);
    }

    function accepting() {
        var form = currentForm();
        return form ? form.getAttribute('data-state') !== 'busy' : onHubPage();
    }

    doc.addEventListener('dragenter', function (e) {
        if (!hasFiles(e) || !accepting()) return;
        e.preventDefault();
        if (depth++ === 0) dragging(true);
    });
    doc.addEventListener('dragover', function (e) {
        if (!hasFiles(e) || !accepting()) return;
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
    });
    doc.addEventListener('dragleave', function (e) {
        if (!hasFiles(e) || depth === 0) return;
        if (--depth === 0) dragging(false);
    });
    doc.addEventListener('drop', function (e) {
        if (!hasFiles(e)) return;
        var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
        var wasAccepting = accepting();
        depth = 0;
        dragging(false);
        if (!wasAccepting || !file) return;
        e.preventDefault();
        var form = currentForm();
        if (form) {
            setFile(form, file);
            return;
        }
        var tables = /** @type {any} */ (global.FluteAdminTables);
        if (!tables || !tables.openAdminSurface) return;
        var opened = tables.openAdminSurface({ id: SURFACE });
        Promise.resolve(opened).then(function () {
            var f = currentForm();
            if (f) setFile(f, file);
        });
    });
})(window);
