// @ts-check
// Writes the CSS from the Look controls; the first line is a marker the server reads back to restore them. "Own CSS" is never touched.
(function () {
    'use strict';

    var host = /** @type {Window & { __fluteNickCompose?: boolean }} */ (window);
    if (host.__fluteNickCompose) return;
    host.__fluteNickCompose = true;

    var HEX = /^#[0-9a-f]{3,8}$/i;
    var MARKER = /^\s*\/\*\s*flute:/;
    var NAMES = ['look', 'solid_color', 'grad_from', 'grad_to', 'grad_dir', 'anim', 'anim_color', 'anim_color2'];
    var CLIP = '  background-clip: text;\n  -webkit-background-clip: text;\n  -webkit-text-fill-color: transparent;\n';
    var CALM = '\n@media (prefers-reduced-motion: reduce) {\n  & { animation: none; }\n}';

    /** @param {HTMLFormElement} form @param {string} name @param {string} fallback */
    function pick(form, name, fallback) {
        var el = /** @type {HTMLInputElement|null} */ (
            form.querySelector('[name="' + name + '"]:checked') || form.querySelector('[name="' + name + '"]:not([type="radio"])')
        );
        return el && el.value ? el.value.trim() : fallback;
    }

    /** @param {HTMLFormElement} form @param {string} name @param {string} fallback */
    function hex(form, name, fallback) {
        var value = pick(form, name, fallback).toLowerCase();
        return HEX.test(value) ? value : fallback;
    }

    /** @param {HTMLFormElement} form @returns {string|null} null = own CSS, leave the field alone */
    function compose(form) {
        var look = pick(form, 'look', 'custom');

        if (look === 'color') {
            var c = hex(form, 'solid_color', '#8b5cf6');
            return '/* flute:color ' + c + ' */\n& {\n  color: ' + c + ';\n  -webkit-text-fill-color: ' + c + ';\n}';
        }

        if (look === 'gradient') {
            var from = hex(form, 'grad_from', '#f97316');
            var to = hex(form, 'grad_to', '#d946ef');
            var dir = pick(form, 'grad_dir', '90');
            if (['90', '180', '135'].indexOf(dir) === -1) dir = '90';
            return '/* flute:gradient ' + from + ' ' + to + ' ' + dir + ' */\n& {\n'
                + '  background-image: linear-gradient(' + dir + 'deg, ' + from + ', ' + to + ');\n' + CLIP + '}';
        }

        if (look !== 'animation') return null;

        var anim = pick(form, 'anim', 'shimmer');
        var a = hex(form, 'anim_color', '#d97706');
        var b = hex(form, 'anim_color2', '#fbbf24');

        if (anim === 'pulse') {
            return '/* flute:pulse ' + a + ' */\n& {\n  color: ' + a + ';\n  -webkit-text-fill-color: ' + a + ';\n'
                + '  animation: pulse 2.4s ease-in-out infinite;\n}\n'
                + '@keyframes pulse {\n  from, to { text-shadow: 0 0 2px ' + a + '; }\n'
                + '  50% { text-shadow: 0 0 8px ' + a + ', 0 0 16px ' + a + '; }\n}' + CALM;
        }

        if (anim === 'rainbow') {
            return '/* flute:rainbow */\n& {\n'
                + '  background-image: linear-gradient(90deg, #ef4444, #f97316, #16a34a, #0891b2, #6366f1, #c026d3, #ef4444);\n'
                + '  background-size: 300% 100%;\n' + CLIP + '  animation: rainbow 6s linear infinite;\n}\n'
                + '@keyframes rainbow {\n  to { background-position: 300% 0; }\n}' + CALM;
        }

        return '/* flute:shimmer ' + a + ' ' + b + ' */\n& {\n'
            + '  background-image: linear-gradient(110deg, ' + a + ' 0%, ' + a + ' 35%, ' + b + ' 50%, ' + a + ' 65%, ' + a + ' 100%);\n'
            + '  background-size: 250% 100%;\n' + CLIP + '  animation: shimmer 3s linear infinite;\n}\n'
            + '@keyframes shimmer {\n  from { background-position: 100% 0; }\n  to { background-position: -150% 0; }\n}' + CALM;
    }

    /** @param {HTMLFormElement} form */
    function area(form) {
        return /** @type {HTMLTextAreaElement|null} */ (form.querySelector('textarea[name="css"]'));
    }

    /** @param {HTMLFormElement} form */
    function write(form) {
        var field = area(form);
        var css = compose(form);
        if (!field || css === null || field.value === css) return;
        // Hand-written CSS is kept aside, so trying a ready look never loses it.
        if (field.value.trim() !== '' && !MARKER.test(field.value)) field.setAttribute('data-own-css', field.value);
        put(field, css);
    }

    /** @param {HTMLTextAreaElement} field @param {string} css */
    function put(field, css) {
        field.value = css;
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /** @param {Event} e */
    function onEdit(e) {
        var t = /** @type {HTMLInputElement} */ (e.target);
        if (!(t instanceof HTMLInputElement) || NAMES.indexOf(t.name) === -1 || !t.form || !area(t.form)) return;
        if (t.name === 'look' && t.value === 'custom' && t.checked) {
            var field = /** @type {HTMLTextAreaElement} */ (area(t.form));
            var own = field.getAttribute('data-own-css');
            if (own !== null) put(field, own);
            var fold = field.closest('details');
            if (fold) {
                fold.open = true;
                fold.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }
        write(t.form);
    }

    // A new style opens with a look already chosen and nothing typed: build it once.
    function scan() {
        document.querySelectorAll('[data-nick-preview]:not([data-nick-composed])').forEach(function (box) {
            box.setAttribute('data-nick-composed', '');
            var form = box.closest('form');
            var field = form && area(form);
            if (form && field && field.value.trim() === '') write(form);
        });
    }

    document.addEventListener('input', onEdit);
    document.addEventListener('change', onEdit);
    new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    scan();
})();
