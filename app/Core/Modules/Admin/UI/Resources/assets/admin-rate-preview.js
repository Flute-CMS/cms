// @ts-check
/**
 * Currency form: the rate help line says what the typed rate means in money while the admin types.
 * Markup: `[data-flute-rate-preview]` with `data-template` ({code} {rate} {unit} {price}), `data-empty`, `data-unit`,
 * `data-nocode`; reads `input[name=exchange_rate]` and `input[name=code]` of the same form.
 * Document-level delegation — survives lazy modal bodies and fragment reloads.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc) {
        return;
    }

    /** @param {number} value @param {number} decimals */
    function number(value, decimals) {
        return String(Number(value.toFixed(decimals)));
    }

    /** @param {HTMLFormElement} form */
    function render(form) {
        var out = /** @type {HTMLElement|null} */ (form.querySelector('[data-flute-rate-preview]'));
        var rateInput = /** @type {HTMLInputElement|null} */ (form.querySelector('input[name="exchange_rate"]'));
        if (!out || !rateInput) {
            return;
        }

        var rate = parseFloat(rateInput.value.replace(',', '.'));
        if (!(rate > 0)) {
            out.textContent = out.dataset.empty || '';
            return;
        }

        var codeInput = /** @type {HTMLInputElement|null} */ (form.querySelector('input[name="code"]'));
        var code = ((codeInput && codeInput.value) || '').trim().toUpperCase() || out.dataset.nocode || '';
        var unit = out.dataset.unit || '';

        out.textContent = (out.dataset.template || '')
            .split('{code}').join(code)
            .split('{unit}').join(unit)
            .split('{rate}').join(number(rate, 4))
            .split('{price}').join(number(100 / rate, 2));
    }

    doc.addEventListener('input', function (event) {
        var target = /** @type {HTMLInputElement} */ (event.target);
        if (!target || (target.name !== 'exchange_rate' && target.name !== 'code') || !target.form) {
            return;
        }
        var unit = target.name === 'code'
            ? target.form.querySelector('[data-field="minimum_value"] [data-field-suffix]')
            : null;
        if (unit && target.value.trim()) {
            unit.textContent = target.value.trim().toUpperCase();
        }
        render(target.form);
    });
})(window);
