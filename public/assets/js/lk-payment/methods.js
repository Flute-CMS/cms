// @ts-check
(function () {
    'use strict';

    var P = window.FlutePayment;
    if (!P) return;

    /**
     * Mutes methods the typed sum does not fit; a muted method stays clickable and the error moves to the amount field.
     *
     * @param {Element | null} group the current currency's method list
     * @param {number} amount 0 — nothing typed yet, nothing muted
     * @param {number} floor the currency's own minimum
     * @param {(value: number) => string} money
     * @param {{ from: string, upTo: string }} words templates with :amount
     */
    function markMethods(group, amount, floor, money, words) {
        if (!group) return;
        group.querySelectorAll('input[name="gateway"]').forEach(function (input) {
            var min = Math.max(Number(input.getAttribute('data-lk-min')) || 0, floor);
            var max = Number(input.getAttribute('data-lk-max')) || 0;
            var why = '';
            if (amount > 0 && min > 0 && amount < min) why = words.from.replace(':amount', money(min));
            else if (amount > 0 && max > 0 && amount > max) why = words.upTo.replace(':amount', money(max));

            var tile = input.closest('.lk-method');
            if (!tile) return;
            tile.classList.toggle('is-out', why !== '');
            var slot = tile.querySelector('[data-lk-method-why]');
            if (slot) slot.textContent = why;
        });
    }

    P.markMethods = markMethods;
})();
