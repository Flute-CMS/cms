// @ts-check
// Sticker files go up as multipart (the admin form runtime posts no files); an emoji hint saves when its field
// loses focus; a finished Telegram import, once its progress line shows it, is closed by one action.
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || /** @type {any} */ (global).__fluteStickersAdmin) {
        return;
    }
    /** @type {any} */ (global).__fluteStickersAdmin = true;

    /** @returns {any} */
    function tables() {
        return /** @type {any} */ (global).__fluteAdminTables;
    }

    /** @param {Response} response */
    function apply(response) {
        var ns = tables();
        var ui = /** @type {any} */ (global).FluteUI;
        if (ui && ui.applyTriggerHeader) {
            ui.applyTriggerHeader(response.headers.get('HX-Trigger'));
        }
        if (ui && ui.applyToastHeader) {
            ui.applyToastHeader(response.headers.get('X-Toasts'));
        }
        if (!response.ok && !ns.headerHasToast(response)) {
            ns.toastError(ns.l10n('action_failed', 'Could not complete the action. Please try again.'));
        }
    }

    /** @param {HTMLInputElement} input */
    function upload(input) {
        var ns = tables();
        var files = input.files;
        if (!ns || !files || files.length === 0) {
            return;
        }
        var token = ns.csrf();
        var body = new global.FormData();
        body.append('pack', input.getAttribute('data-sticker-upload') || '');
        body.append('_csrf_token', token);
        Array.prototype.forEach.call(files, function (/** @type {File} */ file) {
            body.append('files[]', file);
        });
        var tile = input.closest('.stk-add');
        if (tile) {
            tile.setAttribute('aria-busy', 'true');
        }
        input.disabled = true;
        ns.boostBar(1);
        global
            .fetch(global.location.pathname + '?_action=uploadStickers', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html, */*;q=0.9' },
                body: body,
            })
            .then(apply)
            .catch(function () {
                ns.toastError(ns.l10n('action_failed', 'Could not complete the action. Please try again.'));
            })
            .finally(function () {
                ns.boostBar(-1);
                input.value = '';
                input.disabled = false;
                if (tile) {
                    tile.removeAttribute('aria-busy');
                }
            });
    }

    function finishImport() {
        var ns = tables();
        var marker = doc.querySelector('[data-sticker-import-finish]:not([data-sent])');
        if (!ns || !marker) {
            return;
        }
        marker.setAttribute('data-sent', '');
        ns.postAction('finishStickerImport');
    }

    doc.addEventListener('change', function (e) {
        var el = e.target;
        if (!(el instanceof HTMLInputElement)) {
            return;
        }
        if (el.hasAttribute('data-sticker-upload')) {
            upload(el);
        } else if (el.hasAttribute('data-sticker-emoji') && el.form) {
            el.form.requestSubmit();
        }
    });

    doc.addEventListener('htmx:afterSwap', finishImport);
    doc.addEventListener('flute:admin.component.reloaded', finishImport);
    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', finishImport);
    } else {
        finishImport();
    }
})(window);
