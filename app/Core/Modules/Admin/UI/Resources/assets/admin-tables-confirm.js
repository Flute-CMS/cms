// @ts-check
/**
 * Admin tables runtime — the styled confirmation dialog (fluteConfirm).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /**
     * Replaces window.confirm. A null or empty message resolves true at once, so data-confirm can be passed through unconditionally.
     */
    /** @type {((value: boolean) => void)|null} */
    var confirmResolve = null;
    var openedAt = 0;

    // The second click of a double click lands on the dialog that the first one opened: it is not an answer.
    /**
     * @param {boolean} value
     * @param {MouseEvent} event
     */
    function answer(value, event) {
        if (event.detail < 2 || Date.now() - openedAt > 400) {
            settleConfirm(value);
        }
    }

    function ensureConfirm() {
        var el = doc.getElementById('flute-admin-confirm');
        if (el) {
            return el;
        }
        el = doc.createElement('div');
        el.id = 'flute-admin-confirm';
        el.className = 'flute-confirm';
        var backdrop = doc.createElement('div');
        backdrop.className = 'flute-confirm__backdrop';
        var panel = doc.createElement('div');
        panel.className = 'flute-confirm__panel';
        panel.setAttribute('role', 'alertdialog');
        panel.setAttribute('aria-modal', 'true');
        var title = doc.createElement('h3');
        title.className = 'flute-confirm__title';
        title.textContent = ns.l10n('confirm', 'Confirm action');
        var message = doc.createElement('p');
        message.className = 'flute-confirm__message';
        var actions = doc.createElement('div');
        actions.className = 'flute-confirm__actions';
        var cancel = doc.createElement('button');
        cancel.type = 'button';
        cancel.className = 'flute-confirm__btn flute-confirm__btn--cancel';
        cancel.setAttribute('data-confirm-cancel', '');
        cancel.textContent = ns.l10n('cancel', 'Cancel');
        var ok = doc.createElement('button');
        ok.type = 'button';
        ok.className = 'flute-confirm__btn flute-confirm__btn--ok';
        ok.setAttribute('data-confirm-ok', '');
        ok.textContent = ns.l10n('yes', 'Yes');
        actions.appendChild(cancel);
        actions.appendChild(ok);
        panel.appendChild(title);
        panel.appendChild(message);
        panel.appendChild(actions);
        el.appendChild(backdrop);
        el.appendChild(panel);
        backdrop.addEventListener('click', function (event) {
            answer(false, event);
        });
        cancel.addEventListener('click', function (event) {
            answer(false, event);
        });
        ok.addEventListener('click', function (event) {
            answer(true, event);
        });
        doc.body.appendChild(el);
        return el;
    }

    /** @param {boolean} value */
    function settleConfirm(value) {
        var el = doc.getElementById('flute-admin-confirm');
        if (el) {
            el.classList.remove('is-open');
        }
        if (confirmResolve) {
            var resolve = confirmResolve;
            confirmResolve = null;
            resolve(value);
        }
    }

    /**
     * @param {string|null} message
     * @param {string|null} [okLabel] verb for the confirm button; defaults to «Yes».
     * @param {string|null} [tone] 'primary' for an action that takes nothing away; red otherwise.
     * @param {string|null} [title] names the action and its record; defaults to «Confirm action».
     * @param {string|null} [cancelLabel] names what declining keeps; defaults to «Cancel».
     */
    function fluteConfirm(message, okLabel, tone, title, cancelLabel) {
        if (!message) {
            return global.Promise.resolve(true);
        }
        var el = ensureConfirm();
        settleConfirm(false);
        /** @type {HTMLElement} */ (el.querySelector('.flute-confirm__title')).textContent = title || ns.l10n('confirm', 'Confirm action');
        /** @type {HTMLElement} */ (el.querySelector('.flute-confirm__message')).textContent = message;
        el.classList.add('is-open');
        openedAt = Date.now();
        var ok = /** @type {HTMLElement|null} */ (el.querySelector('[data-confirm-ok]'));
        if (ok) {
            ok.textContent = okLabel || ns.l10n('yes', 'Yes');
            ok.classList.toggle('flute-confirm__btn--primary', tone === 'primary');
        }
        var cancel = /** @type {HTMLElement|null} */ (el.querySelector('[data-confirm-cancel]'));
        if (cancel) {
            cancel.textContent = cancelLabel || ns.l10n('cancel', 'Cancel');
        }
        setTimeout(function () {
            if (ok && el.classList.contains('is-open')) {
                ok.focus();
            }
        }, 30);
        return new global.Promise(function (resolve) {
            confirmResolve = resolve;
        });
    }

    ns.settleConfirm = settleConfirm;
    ns.fluteConfirm = fluteConfirm;
})(window);
