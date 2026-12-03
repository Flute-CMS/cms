// @ts-check

(function () {
    'use strict';

    /** @param {Event} event */
    function togglePassword(event) {
        var button = /** @type {HTMLElement} */ (event.currentTarget);
        var group = button.closest('.input-group, .text-field__group');
        if (!group) return;

        var input = group.querySelector('input[type="password"], input[type="text"]');
        if (!input) return;

        var isVisible = input.getAttribute('type') === 'password';
        input.setAttribute('type', isVisible ? 'text' : 'password');

        // The translated label rendered by the server stays: a toggle button announces its state through aria-pressed.
        button.setAttribute('aria-pressed', isVisible.toString());

        var iconEye = /** @type {HTMLElement | null} */ (button.querySelector('.icon-eye'));
        var iconEyeSlash = /** @type {HTMLElement | null} */ (button.querySelector('.icon-eye-slash'));
        if (!iconEye || !iconEyeSlash) return;

        iconEye.style.display = isVisible ? 'none' : 'block';
        iconEyeSlash.style.display = isVisible ? 'block' : 'none';
    }

    window.togglePassword = togglePassword;
})();
