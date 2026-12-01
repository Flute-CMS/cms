// @ts-check
/** Style tab, colours: a typed colour the picker cannot read says so under the field. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.style || S.style.typedCheck) return;

    var doc = global.document;

    /** A typed value the picker can't read gets a line under the field instead of silently snapping back. @param {HTMLElement} panel */
    function typedCheck(panel) {
        var found = /** @type {HTMLInputElement | null} */ (panel.querySelector('[data-color-text]'));
        var error = doc.createElement('p');

        error.className = 'studio-token__error';

        if (!found) return;
        var text = found;

        error.id = 'studio-color-error-' + Math.random().toString(36).slice(2, 8);
        error.setAttribute('role', 'alert');
        error.hidden = true;
        (text.closest('.color-picker__field, label, div') || text).after(error);
        text.addEventListener('change', function () {
            var v = text.value.trim();
            var bad = v !== '' && !global.CSS.supports('color', v.charAt(0) === '#' || !/^[0-9a-f]{3,8}$/i.test(v) ? v : '#' + v);

            error.textContent = bad ? S.t('style.color_invalid', { value: v }) : '';
            error.hidden = !bad;
            text.toggleAttribute('aria-invalid', bad);
            if (bad) text.setAttribute('aria-describedby', error.id);
            else text.removeAttribute('aria-describedby');
        });
        text.addEventListener('input', function () {
            error.hidden = true;
            text.removeAttribute('aria-invalid');
        });
    }

    S.style.typedCheck = typedCheck;
})(window);
