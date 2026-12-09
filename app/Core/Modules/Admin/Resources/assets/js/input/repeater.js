// @ts-check
// Fields\Repeater: the rows post as they are (the no-JS control); this adds a row from the template,
// removes and moves rows, and keeps the hidden position boxes in the order shown. The server checks again.
(function () {
    /** @param {HTMLElement} field */
    function enhance(field) {
        field.setAttribute('data-repeater-ready', '');
        var rows = /** @type {HTMLElement | null} */ (field.querySelector('[data-repeater-rows]'));
        var tpl = field.querySelector('template[data-repeater-template]');
        var add = /** @type {HTMLButtonElement | null} */ (field.querySelector('[data-repeater-add]'));
        var empty = /** @type {HTMLElement | null} */ (field.querySelector('[data-repeater-empty]'));
        if (!rows || !(tpl instanceof HTMLTemplateElement) || !add) return;
        var list = rows;
        var template = tpl;
        var addButton = add;
        var max = field.dataset.repeaterMax !== undefined ? Number(field.dataset.repeaterMax) : null;
        // Names of new rows never collide with posted ones.
        var next = list.children.length;

        list.querySelectorAll('[data-repeater-spare]').forEach(function (row) { row.remove(); });
        // Removed, not hidden: an overlay's own help style would show it beside the add button it contradicts.
        var hint = field.querySelector('[data-repeater-nojs]');
        if (hint) hint.remove();
        addButton.hidden = false;

        function changed() {
            var all = list.querySelectorAll('[data-repeater-row]');
            all.forEach(function (row, i) {
                var order = /** @type {HTMLInputElement | null} */ (row.querySelector('[data-repeater-order]'));
                if (order) order.value = String(i + 1);
                var up = /** @type {HTMLButtonElement | null} */ (row.querySelector('[data-repeater-up]'));
                var down = /** @type {HTMLButtonElement | null} */ (row.querySelector('[data-repeater-down]'));
                if (up) up.disabled = i === 0;
                if (down) down.disabled = i === all.length - 1;
            });
            if (empty) empty.hidden = all.length > 0;
            addButton.disabled = max !== null && all.length >= max;
        }

        /** @param {Element} at */
        function touched(at) {
            changed();
            at.dispatchEvent(new Event('input', { bubbles: true }));
            at.dispatchEvent(new Event('change', { bubbles: true }));
        }

        addButton.addEventListener('click', function () {
            var html = template.innerHTML.replace(/__i__/g, String(next++));
            list.insertAdjacentHTML('beforeend', html);
            var row = /** @type {Element} */ (list.lastElementChild);
            if (window.Select) window.Select.init(row);
            touched(row);
            var first = /** @type {HTMLElement | null} */ (row.querySelector('input:not([type=hidden]):not([data-repeater-order]), .flute-sel__trigger, select:not(.flute-sel__native)'));
            if (first) first.focus();
        });

        list.addEventListener('click', function (e) {
            var button = e.target instanceof Element ? e.target.closest('button') : null;
            var row = button ? button.closest('[data-repeater-row]') : null;
            if (!button || !row) return;
            if (button.hasAttribute('data-repeater-remove')) {
                var focus = row.nextElementSibling || row.previousElementSibling;
                var picker = window.Select;
                if (picker) {
                    var kit = picker;
                    row.querySelectorAll('select[data-select]').forEach(function (select) { kit.destroyInstance(select); });
                }
                row.remove();
                touched(list);
                var target = focus ? focus.querySelector('[data-repeater-remove]') : addButton;
                if (target instanceof HTMLElement) target.focus();
            } else if (button.hasAttribute('data-repeater-up') && row.previousElementSibling) {
                list.insertBefore(row, row.previousElementSibling);
                touched(row);
                button.focus();
            } else if (button.hasAttribute('data-repeater-down') && row.nextElementSibling) {
                list.insertBefore(row.nextElementSibling, row);
                touched(row);
                button.focus();
            }
        });

        changed();
    }

    /** @param {ParentNode} scope */
    function init(scope) {
        scope.querySelectorAll('[data-repeater]:not([data-repeater-ready])').forEach(function (el) {
            enhance(/** @type {HTMLElement} */ (el));
        });
    }

    // Content a surface (a modal) mounts by hand is enhanced through the shell's own pass.
    window.FluteRepeater = { init: init };
    document.addEventListener('DOMContentLoaded', function () { init(document); });
    document.addEventListener('htmx:afterSettle', function (e) {
        var target = /** @type {CustomEvent} */ (e).target;
        init(target instanceof Element ? target : document);
    });
    if (document.readyState !== 'loading') init(document);
})();
