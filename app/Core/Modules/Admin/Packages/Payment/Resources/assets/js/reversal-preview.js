// @ts-check
/**
 * Refund modal of the invoice page: recomputes the 'after' balance as the amount changes. Display only: the server decides.
 * RefundService's rule: the refunded share of what the invoice credited, capped by what is still on the balance;
 * refunding everything left takes exactly the remaining credit.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    if (doc.documentElement.hasAttribute('data-pay-preview-js')) {
        return;
    }
    doc.documentElement.setAttribute('data-pay-preview-js', '');

    /** @param {HTMLElement} box @param {string} k */
    function num(box, k) {
        return parseFloat(box.getAttribute('data-' + k) || '0') || 0;
    }

    /** @param {Event} e */
    function onInput(e) {
        var input = /** @type {HTMLInputElement|null} */ (e.target instanceof HTMLInputElement ? e.target : null);
        if (!input || input.name !== 'amount') {
            return;
        }
        var scope = input.closest('.flute-admin-overlay__body') || input.closest('form')?.parentElement;
        var box = /** @type {HTMLElement|null} */ (scope && scope.querySelector('[data-pay-preview][data-paid]'));
        var after = box && box.querySelector('[data-pay-after]');
        if (!box || !after) {
            return;
        }

        var requested = Math.round((parseFloat(input.value.replace(',', '.')) || 0) * Math.pow(10, num(box, 'places')));
        var left = num(box, 'left');
        var remaining = num(box, 'remaining');
        var debit = requested >= left
            ? remaining
            : Math.min(remaining, Math.round((num(box, 'credited') * requested / num(box, 'paid')) * 100) / 100);
        var result = num(box, 'before') - Math.max(0, debit);

        after.textContent = result.toLocaleString(doc.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (box.getAttribute('data-unit') || '');
        after.classList.toggle('is-negative', result < 0);
    }

    doc.addEventListener('input', onInput);
})(window);
