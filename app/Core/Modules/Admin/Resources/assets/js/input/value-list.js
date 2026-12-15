// @ts-check
// Chip editor over the comma-separated text box (the no-JS control, the one that posts).
(function () {
    var SPLIT = /[,;\n]+/;

    /** @param {string} text */
    function parts(text) {
        return text.split(SPLIT).map(function (s) { return s.trim(); }).filter(Boolean);
    }

    /** @param {HTMLInputElement} text */
    function enhance(text) {
        text.setAttribute('data-value-list-ready', '');
        var field = /** @type {HTMLElement | null} */ (text.closest('.flute-field'));
        var tpl = field ? field.querySelector('template[data-list-chip]') : null;
        if (!field || !(tpl instanceof HTMLTemplateElement)) return;
        var chipTpl = /** @type {Element} */ (tpl.content.firstElementChild);
        var d = text.dataset;
        var numbers = 'listNumbers' in d;
        var urls = 'listUrl' in d;
        var min = d.listMin !== undefined ? Number(d.listMin) : null;
        var max = d.listMax !== undefined ? Number(d.listMax) : null;
        var limit = d.listMaxitems !== undefined ? Number(d.listMaxitems) : null;
        var error = /** @type {HTMLElement | null} */ (field.querySelector('[data-field-error]'));

        var box = document.createElement('div');
        box.className = 'flute-picker__field flute-value-list';
        var chips = document.createElement('span');
        chips.className = 'flute-picker__chips';
        var add = document.createElement('input');
        add.type = 'text';
        add.className = 'flute-picker__trigger flute-value-list__add';
        add.id = text.id + '-add';
        add.placeholder = d.listAdd || '';
        add.autocomplete = 'off';
        if (numbers) add.inputMode = 'decimal';
        box.append(chips, add);
        text.hidden = true;
        text.after(box);
        var label = field.querySelector('label[for="' + text.id + '"]');
        if (label instanceof HTMLLabelElement) {
            label.htmlFor = add.id;
            label.id = label.id || add.id + '-label';
            add.setAttribute('aria-labelledby', label.id);
        }

        function values() { return parts(text.value); }

        /** @param {string} message */
        function say(message) {
            add.setAttribute('aria-invalid', message ? 'true' : 'false');
            // A save with the rejected text still in the box reports this, not "required".
            text.setCustomValidity(message);
            if (!error) return;
            error.textContent = message;
            error.hidden = message === '';
        }

        /** @param {string[]} list */
        function write(list) {
            text.value = list.join(', ');
            render();
            text.dispatchEvent(new Event('input', { bubbles: true }));
            text.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function render() {
            var nodes = document.createDocumentFragment();
            values().forEach(function (v, i) {
                var chip = /** @type {HTMLElement} */ (chipTpl.cloneNode(true));
                /** @type {HTMLElement} */ (chip.querySelector('.flute-picker__chip-label')).textContent = v;
                var x = /** @type {HTMLElement} */ (chip.querySelector('[data-list-remove]'));
                x.setAttribute('aria-label', (d.listRemove || '') + ' ' + v);
                x.addEventListener('click', function () {
                    var list = values();
                    list.splice(i, 1);
                    say('');
                    write(list);
                    add.focus();
                });
                nodes.appendChild(chip);
            });
            chips.replaceChildren(nodes);
        }

        function commit() {
            var list = values();
            var typed = parts(add.value);
            for (var i = 0; i < typed.length; i++) {
                var v = typed[i];
                if (numbers) {
                    var n = Number(v);
                    if (!isFinite(n)) return say((d.listErrNumber || '').replace('%s', v)), false;
                    if ((min !== null && n < min) || (max !== null && n > max)) {
                        return say((d.listErrRange || '').replace('%s', v)), false;
                    }
                    v = String(n);
                }
                if (urls && !/^[a-z][a-z0-9+.-]*:\/\/\S+$/i.test(v)) return say((d.listErrUrl || '').replace('%s', v)), false;
                if (list.indexOf(v) !== -1) continue;
                if (limit !== null && list.length >= limit) return say(d.listErrCount || ''), false;
                list.push(v);
            }
            add.value = '';
            say('');
            if (typed.length) write(list);

            return true;
        }

        add.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ',' || e.key === ';') {
                e.preventDefault();
                commit();
            } else if (e.key === 'Backspace' && add.value === '' && values().length) {
                write(values().slice(0, -1));
            }
        });
        // Typed but not entered is not lost on save.
        add.addEventListener('blur', commit);
        box.addEventListener('click', function (e) { if (e.target === box || e.target === chips) add.focus(); });
        render();
    }

    /** @param {ParentNode} scope */
    function init(scope) {
        scope.querySelectorAll('input[data-value-list]:not([data-value-list-ready])').forEach(function (el) {
            enhance(/** @type {HTMLInputElement} */ (el));
        });
    }

    // A surface (a modal) mounts its content by hand and enhances it through the shell's own pass.
    window.FluteValueList = { init: init };
    document.addEventListener('DOMContentLoaded', function () { init(document); });
    document.addEventListener('htmx:afterSettle', function (e) {
        var target = /** @type {CustomEvent} */ (e).target;
        init(target instanceof Element ? target : document);
    });
    if (document.readyState !== 'loading') init(document);
})();
