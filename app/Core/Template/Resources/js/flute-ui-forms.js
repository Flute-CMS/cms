// @ts-check
/**
 * flute-ui chunk: field and form errors (`flute:form.errors`) painted onto `[data-field-error]` / `[data-form-error]` slots.
 */
(function (global) {
    'use strict';

    if (global.FluteUI && global.FluteUI.__version) {
        return;
    }

    var ui = (global.__fluteUiParts = global.__fluteUiParts || /** @type {FluteUiParts} */ ({}));
    var doc = global.document;
    var cssEscape = ui.cssEscape;
    var ToastManager = ui.toasts;

    var errorSlotSeq = 0;

    /**
     * @param {Element | null} fieldEl
     * @param {Element | null} slot
     * @param {boolean} invalid
     */
    function setFieldInvalid(fieldEl, slot, invalid) {
        if (!fieldEl) return;
        var root = fieldEl.closest && fieldEl.closest('[data-field-root]');
        var targets = [fieldEl, root, root && root.querySelector('[data-field-group]')];
        for (var i = 0; i < targets.length; i++) {
            var target = targets[i];
            if (!target) continue;
            invalid ? target.setAttribute('data-invalid', 'true') : target.removeAttribute('data-invalid');
        }
        var control = fieldEl.matches('input, select, textarea')
            ? fieldEl
            : fieldEl.querySelector('input:not([type="hidden"]), select, textarea') || fieldEl;
        if (invalid) {
            control.setAttribute('aria-invalid', 'true');
            if (slot && !slot.id) slot.id = 'field-error-' + (++errorSlotSeq);
            if (slot) {
                control.setAttribute('aria-errormessage', slot.id);
                var describedBy = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
                if (describedBy.indexOf(slot.id) === -1) describedBy.push(slot.id);
                control.setAttribute('aria-describedby', describedBy.join(' '));
            }
        } else {
            control.removeAttribute('aria-invalid');
            var errorId = control.getAttribute('aria-errormessage');
            control.removeAttribute('aria-errormessage');
            if (errorId) {
                var remaining = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) { return id && id !== errorId; });
                remaining.length ? control.setAttribute('aria-describedby', remaining.join(' ')) : control.removeAttribute('aria-describedby');
            }
        }
    }

    /** @type {HTMLFormElement|null} the wire form submitted last: its own slots take its errors */
    var lastWireForm = null;

    /** @param {HTMLFormElement} form */
    function rememberForm(form) {
        lastWireForm = form;
    }

    /**
     * Apply `flute:form.errors` `{errors}` onto `[data-field-error]` slots.
     * Messages are written via textContent (XSS-safe). Mirrors admin-ui.js.
     * `tone: 'warning'` is a soft stop the same submit passes on the second try: the field is not marked invalid.
     * @param {{errors?: Record<string, string|string[]>, tone?: string}} payload
     * @param {Event=} event
     */
    function applyFormErrors(payload, event) {
        clearFormErrors(doc);
        var errors = (payload && payload.errors) || {};
        var warning = !!payload && payload.tone === 'warning';
        var formMsg = errors._form;
        if (formMsg != null) {
            var message = Array.isArray(formMsg) ? String(formMsg[0]) : String(formMsg);
            // The event is dispatched on <body> (see applyTriggerHeader), so the
            // scope comes from the DOM, not from the target: an open admin
            // overlay owns the message, otherwise the form the submit came from.
            var origin = event ? /** @type {EventTarget & Partial<Element>} */ (event.target) : null;
            var node = origin && origin.closest ? /** @type {Element} */ (origin) : null;
            var scope = doc.querySelector('.flute-admin-overlay.is-open')
                || (node && node.closest('form'))
                || doc;
            var formSlot = /** @type {HTMLElement | null} */ (scope.querySelector('[data-form-error]'));
            if (formSlot) {
                formSlot.textContent = message;
                formSlot.setAttribute('data-has-error', 'true');
                formSlot.hidden = false;
            } else {
                // Not every screen renders a slot (settings sections do not).
                // A save that failed must never look like a save that did nothing.
                ToastManager.show({ message: message, type: 'error' });
            }
        }
        // Two forms on one screen may share a field name (the password asked by an e-mail change, by a password
        // change, by account deletion; a role's name in the editor and in the "new role" overlay): the form that
        // was submitted owns the error, and an open admin overlay holds the form that was submitted.
        var wire = lastWireForm && lastWireForm.isConnected ? lastWireForm : null;
        var overlay = doc.querySelector('.flute-admin-overlay.is-open');
        var own = overlay && !(wire && overlay.contains(wire)) ? overlay : wire;
        Object.keys(errors).forEach(function (field) {
            if (field === '_form') return;
            var val = errors[field];
            var msg = Array.isArray(val) ? val[0] : val;
            if (msg == null) return;
            var slot = /** @type {HTMLElement | null} */ ((own && own.querySelector('[data-field-error="' + cssEscape(field) + '"]'))
                || doc.querySelector('[data-field-error="' + cssEscape(field) + '"]'));
            if (slot) {
                slot.textContent = String(msg);
                slot.setAttribute('data-has-error', 'true');
                slot.setAttribute('data-visible', '');
                if (warning) slot.setAttribute('data-tone', 'warning');
                // Admin slots ship `hidden` (field-*.blade) and are styled
                // display:none !important by it — writing the text alone left
                // every validation error invisible there.
                slot.hidden = false;
            }
            var fieldEl = (own && own.querySelector('[data-field="' + cssEscape(field) + '"]'))
                || doc.querySelector('[data-field="' + cssEscape(field) + '"]');
            if (!warning) setFieldInvalid(fieldEl, slot, true);
            revealFolded(slot || fieldEl);
        });
        focusFirstFormError();
    }

    /**
     * Open every folded <details> ("More options") around a field with an error: an error
     * behind a closed summary is an error nobody sees.
     * @param {Element|null} node
     */
    function revealFolded(node) {
        var folded = node && node.closest ? node.closest('details:not([open])') : null;
        while (folded) {
            /** @type {HTMLDetailsElement} */ (folded).open = true;
            folded = folded.parentElement ? folded.parentElement.closest('details:not([open])') : null;
        }
    }

    /**
     * Move focus to the first invalid control in document order (not payload
     * order) and bring it into view, so a rejected submit visibly lands
     * somewhere. Motion follows the `data-reduce-motion` flag flute-ui.js owns.
     */
    function focusFirstFormError() {
        var target = /** @type {HTMLElement | null} */ (doc.querySelector(
            // The field name sits on the control in one kit and on its wrapper in the other.
            '[data-field][aria-invalid="true"], [data-field][data-invalid="true"] [aria-invalid="true"], [data-field][data-invalid="true"]',
        ));
        if (!target) return;
        if (target.scrollIntoView) {
            target.scrollIntoView({
                behavior: doc.documentElement.getAttribute('data-reduce-motion') === 'true' ? 'auto' : 'smooth',
                block: 'center',
            });
        }
        if (target.focus) target.focus({ preventScroll: true });
    }

    /**
     * Clear a single field's error slot + aria-invalid, scoped to `root`
     * (defaults to the document). Used by the live `input` handler so a message
     * disappears the moment the user starts fixing that field.
     * @param {string} field
     * @param {Element|Document=} root
     */
    function clearFieldError(field, root) {
        var scope = root || doc;
        var slot = /** @type {HTMLElement | null} */ (scope.querySelector('[data-field-error="' + cssEscape(field) + '"]'));
        if (slot) {
            slot.textContent = '';
            slot.removeAttribute('data-has-error');
            slot.removeAttribute('data-visible');
            slot.removeAttribute('data-tone');
            slot.hidden = true;
        }
        var fieldEl = scope.querySelector('[data-field="' + cssEscape(field) + '"]');
        setFieldInvalid(fieldEl, slot, false);
    }

    /**
     * Wipe every error slot + aria-invalid within `root` (a form, or the
     * document). Called when a wire form is (re)submitted: a SUCCESSFUL save
     * returns success ops (toast/reload) but NO `flute:form.errors` event, so
     * without this the previous attempt's messages would linger after the save.
     * It also gives every re-submit a clean slate before the server's verdict.
     * @param {Element|Document=} root
     */
    function clearFormErrors(root) {
        var scope = root || doc;
        var slots = /** @type {NodeListOf<HTMLElement>} */ (scope.querySelectorAll('[data-field-error]'));
        for (var i = 0; i < slots.length; i++) {
            slots[i].textContent = '';
            slots[i].removeAttribute('data-has-error');
            slots[i].removeAttribute('data-visible');
            slots[i].removeAttribute('data-tone');
            slots[i].hidden = true;
        }
        var invalidFields = scope.querySelectorAll('[aria-invalid="true"]');
        for (var j = 0; j < invalidFields.length; j++) setFieldInvalid(invalidFields[j], null, false);
        var invalid = scope.querySelectorAll('[data-invalid="true"]');
        for (var k = 0; k < invalid.length; k++) invalid[k].removeAttribute('data-invalid');
        var formSlots = /** @type {NodeListOf<HTMLElement>} */ (scope.querySelectorAll('[data-form-error]'));
        for (var f = 0; f < formSlots.length; f++) {
            formSlots[f].textContent = '';
            formSlots[f].removeAttribute('data-has-error');
            formSlots[f].hidden = true;
        }
    }

    /**
     * Words a failed constraint in the site's language: the browser's own message follows the browser's.
     * @param {HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement} control
     * @returns {Promise<string>}
     */
    function validityMessage(control) {
        var say = global.asyncTranslate;
        var validity = control.validity;
        if (validity.customError) return Promise.resolve(control.validationMessage);
        var pattern = validity.patternMismatch ? control.getAttribute('data-msg-pattern') : null;
        if (pattern) return Promise.resolve(pattern);
        // The admin shell loads no client translations: its forms carry the wording in data-msg-*.
        var form = control.form;
        var bound = validity.rangeUnderflow ? 'min' : validity.rangeOverflow ? 'max' : '';
        var kind = validity.valueMissing ? 'required' : bound || (validity.typeMismatch ? control.type : 'invalid');
        var given = form && (form.getAttribute('data-msg-' + kind) || form.getAttribute('data-msg-invalid'));
        if (given) return Promise.resolve(bound ? given.replace(':' + bound, control.getAttribute(bound) || '') : given);
        if (typeof say !== 'function') return Promise.resolve(control.validationMessage);
        if (validity.valueMissing) return say('validator.required');
        if (validity.rangeUnderflow && 'min' in control) return say('validator.at_least', { min: control.min });
        if (validity.rangeOverflow && 'max' in control) return say('validator.at_most', { max: control.max });
        if (validity.tooShort && 'minLength' in control) return say('validator.too_short', { min: String(control.minLength) });
        if (validity.typeMismatch && control.type === 'email') return say('validator.type_email');
        if (validity.typeMismatch && control.type === 'url') return say('validator.type_url');
        return say('validator.invalid');
    }

    /** @type {Map<string, HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>} */
    var failed = new Map();

    function paintFailed() {
        var entries = Array.from(failed);
        failed.clear();
        Promise.all(entries.map(function (entry) { return validityMessage(entry[1]); })).then(function (messages) {
            /** @type {Record<string, string>} */
            var errors = {};
            entries.forEach(function (entry, i) { errors[entry[0]] = messages[i]; });
            var form = entries[0][1].form;
            if (form) rememberForm(form);
            applyFormErrors({ errors: errors });
        });
    }

    // A submit the constraints stop is shown in the kit's own invalid state instead of the browser's bubble.
    // A control without an error slot keeps the bubble: hiding it there would leave no message at all.
    doc.addEventListener('invalid', function (event) {
        var control = event.target;
        if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement || control instanceof HTMLSelectElement)) return;
        var field = control.closest('[data-field]');
        var key = (field && field.getAttribute('data-field')) || control.name;
        var scope = control.form || doc;
        if (!key || !scope.querySelector('[data-field-error="' + cssEscape(key) + '"]')) return;
        event.preventDefault();
        if (failed.has(key)) return;
        if (!failed.size) setTimeout(paintFailed, 0);
        failed.set(key, control);
    }, true);

    // A value out of its bounds says why as soon as the field is left, not only once the form is saved.
    doc.addEventListener('change', function (event) {
        var control = event.target;
        if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement)) return;
        if (control.willValidate && !control.validity.valid) control.checkValidity();
    });

    ui.applyFormErrors = applyFormErrors;
    ui.clearFieldError = clearFieldError;
    ui.clearFormErrors = clearFormErrors;
    ui.rememberForm = rememberForm;
})(window);
