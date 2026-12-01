// @ts-check
/**
 * Live rail bindings for the settings archetype: rail previews mirror the form inputs as the user types.
 * data-live-text / -host (text follows a control's value / its host), data-live-check="a,b" (.is-ok while any is truthy),
 * -check-off (.is-ok while falsy), -https (.is-ok on https://), -enabled (.is-enabled); empty text uses data-live-fallback.
 * Document-level delegation — survives htmx swaps and fragment reloads.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteSettingsLive) {
        return;
    }

    /** @param {string|null} name */
    function controlValue(name) {
        var els = /** @type {NodeListOf<HTMLInputElement>} */ (doc.querySelectorAll('[name="' + name + '"]'));
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            var type = (el.type || '').toLowerCase();
            if (type === 'checkbox') {
                return el.checked ? el.value || '1' : '';
            }
            if (type === 'radio') {
                if (el.checked) {
                    return el.value;
                }
                continue;
            }
            if (type === 'hidden' && els.length > 1) {
                continue;
            }
            return el.value == null ? '' : String(el.value);
        }
        return '';
    }

    /** @param {string} name */
    function truthy(name) {
        var value = controlValue(name).trim();
        return value !== '' && value !== '0' && value !== 'false';
    }

    /** @param {string} names */
    function anyTruthy(names) {
        return names.split(',').some(function (name) {
            return truthy(name.trim());
        });
    }

    /** @param {string} value */
    function hostOf(value) {
        try {
            return new global.URL(value).host || value;
        } catch (e) {
            return value;
        }
    }

    function apply() {
        doc.querySelectorAll('[data-live-text]').forEach(function (node) {
            var value = controlValue(node.getAttribute('data-live-text')).trim();
            node.textContent = value !== '' ? value : (node.getAttribute('data-live-fallback') || '');
        });
        doc.querySelectorAll('[data-live-host]').forEach(function (node) {
            node.textContent = hostOf(controlValue(node.getAttribute('data-live-host')).trim());
        });
        doc.querySelectorAll('[data-live-check]').forEach(function (node) {
            node.classList.toggle('is-ok', anyTruthy(/** @type {string} */ (node.getAttribute('data-live-check'))));
        });
        doc.querySelectorAll('[data-live-check-off]').forEach(function (node) {
            node.classList.toggle('is-ok', !anyTruthy(/** @type {string} */ (node.getAttribute('data-live-check-off'))));
        });
        doc.querySelectorAll('[data-live-https]').forEach(function (node) {
            var url = controlValue(node.getAttribute('data-live-https')).trim();
            node.classList.toggle('is-ok', url.indexOf('https://') === 0);
        });
        doc.querySelectorAll('[data-live-enabled]').forEach(function (node) {
            node.classList.toggle('is-enabled', truthy(/** @type {string} */ (node.getAttribute('data-live-enabled'))));
        });
    }

    function boot() {
        doc.addEventListener('input', schedule);
        doc.addEventListener('change', schedule);
        doc.body.addEventListener('htmx:afterSettle', schedule);
        doc.body.addEventListener('flute:admin.component.reloaded', schedule);
        apply();
    }

    /** @type {number|null} */
    var pending = null;

    function schedule() {
        if (pending) {
            return;
        }
        pending = global.requestAnimationFrame(function () {
            pending = null;
            apply();
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    global.FluteSettingsLive = { apply: apply };
})(window);
