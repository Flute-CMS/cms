// @ts-check
/* global htmx */
// Entity picker: chips and a top-layer popover; keeps the hidden name[] inputs in sync so the form posts like a multiple select.
(function () {
    'use strict';

    var Picker = /** @type {AdminPickerNs} */ (window.__fluteAdminPicker).Picker;

    // Emoji chips: the value must match Discussion\Reactions::emojiKey() (u + hex code points).
    document.addEventListener('keydown', function (e) {
        var box = /** @type {HTMLInputElement | null} */ (e.target instanceof HTMLInputElement ? e.target : null);
        if (!box || !box.matches('[data-chips-add]') || e.key !== 'Enter') return;
        e.preventDefault();
        var group = /** @type {HTMLElement | null} */ (box.closest('[data-chips-emoji]'));
        var text = box.value.trim();
        if (!group || !/^(\p{Extended_Pictographic}|\p{Regional_Indicator})[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\uFE0F\u200D]*$/u.test(text)) return;
        var value = 'u' + Array.from(text).map(function (c) { return (c.codePointAt(0) || 0).toString(16); }).join('_');
        if (value.length > 32) return;
        var existing = /** @type {HTMLInputElement | null} */ (group.querySelector('input[type=checkbox][value="' + value + '"]'));
        if (existing) {
            existing.checked = true;
        } else {
            var chip = document.createElement('label');
            chip.className = 'flute-chips__chip flute-chips__chip--emoji';
            var input = document.createElement('input');
            input.type = 'checkbox';
            input.className = 'flute-chips__input';
            input.name = group.dataset.chipsEmoji + '[]';
            input.value = value;
            input.checked = true;
            var glyph = document.createElement('span');
            glyph.textContent = text;
            chip.append(input, glyph);
            group.insertBefore(chip, box);
            existing = input;
        }
        box.value = '';
        existing.dispatchEvent(new Event('change', { bubbles: true }));
    });

    function init(/** @type {ParentNode} */ scope) {
        (scope || document).querySelectorAll('[data-picker]:not([data-picker-ready])').forEach(function (el) {
            el.setAttribute('data-picker-ready', '');
            // Instance kept for page scripts (`el.flutePicker.selected`).
            /** @type {AdminPickerHost} */ (el).flutePicker = new Picker(/** @type {HTMLElement} */ (el));
        });
    }

    document.addEventListener('DOMContentLoaded', function () { init(document); });
    document.addEventListener('htmx:afterSettle', function (e) { init(/** @type {any} */ (e).target || document); });
    // Surfaces and fragments inserted without htmx call this themselves.
    window.FlutePicker = { init: init };
    if (document.readyState !== 'loading') init(document);
})();
