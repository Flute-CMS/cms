// @ts-check
/**
 * One control per block field type, in kit markup. `control(field, value, onChange)` returns the
 * field's element; `onChange` gets the value the server stores (toggle '1'/'', number as a string),
 * and only values that pass the field's own checks. Text controls report 400 ms after the last
 * keystroke, discrete ones on `change`. `invalid(el, message)` marks a field ('' clears it).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.fields) return;

    var doc = global.document;
    var DELAY = 400;
    var HEX = /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i;
    var seq = 0;
    /** @type {Record<string, Promise<Array<{value: string, label: string}>>>} */
    var lists = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    function id() {
        return 'studio-field-' + ++seq;
    }

    /** @param {unknown} value */
    function str(value) {
        return value === null || value === undefined ? '' : String(value);
    }

    /** Only checks the server would refuse anyway: '' = fine, else the message. @param {any} field @param {string} v @param {HTMLInputElement | HTMLTextAreaElement} [input] */
    function check(field, v, input) {
        if (input && input.validity && input.validity.badInput) return S.t('fields.number');
        if (v === '') return field.required ? S.t('fields.required') : '';
        if (field.type === 'number') {
            if (!/^-?\d+$/.test(v)) return S.t('fields.number');
            if (field.min !== undefined && Number(v) < field.min) return S.t('fields.min', { min: field.min });
            if (field.bound !== undefined && Number(v) > field.bound) return S.t('fields.max', { max: field.bound });
        }
        if (field.type === 'color' && !HEX.test(v)) return S.t('fields.color');
        if (field.type === 'link' && S.linkField) return S.linkField.check(v);

        return '';
    }

    /** @param {Element} el @param {string} name @param {string} value '' removes */
    function mark(el, name, value) {
        if (value) el.setAttribute(name, value);
        else el.removeAttribute(name);
    }

    /** @param {Element | null} el @param {string} message */
    function invalid(el, message) {
        var box = el && el.querySelector(':scope > [data-studio-field-error]');
        var boxId = box ? box.id : '';

        if (!el || !box) return;
        el.querySelectorAll('input:not([type=hidden]), textarea, [data-choice-trigger], [data-color-picker-trigger], button.studio-field__pick').forEach(function (c) {
            if (c.closest('[data-studio-field]') !== el) return;
            mark(c, 'aria-invalid', message && 'true');
            mark(c, 'aria-describedby', message && boxId);
        });
        mark(el, 'data-invalid', message && 'true');
        box.textContent = message;
        /** @type {HTMLElement} */ (box).hidden = !message;
    }

    /** @param {any} field @param {HTMLElement} control @param {HTMLElement} [target] the labelled element */
    function shell(field, control, target) {
        var root = node('div', 'textfield studio-field');
        var label = /** @type {HTMLLabelElement} */ (node('label', 'label', field.label || field.key));

        (target || control).id = (target || control).id || id();
        label.htmlFor = (target || control).id;
        root.append(label, control);

        return root;
    }

    /**
     * «12 / 80» under a box with a length cap, from 80 % of it; a paste that did not fit says it was cut. The cap is
     * the box's `maxLength` once set (a dialog learns it later). With `advised` the count always shows and warns past it.
     * @param {HTMLInputElement | HTMLTextAreaElement} box @param {number} max @param {HTMLElement} root
     * @param {{ advised?: number, before?: Element | null }} [opts]
     */
    function counter(box, max, root, opts) {
        var line = node('p', 'description studio-field__count');
        var advised = (opts && opts.advised) || 0;
        var cut = false;

        if (max > 0) box.maxLength = max;
        line.setAttribute('aria-live', 'polite');
        function paint() {
            var n = box.value.length;

            max = box.maxLength > 0 ? box.maxLength : max;
            line.hidden = advised ? n === 0 : n < max * 0.8;
            line.toggleAttribute('data-full', n >= (advised ? advised + 1 : max));
            if (cut) line.textContent = S.t('fields.cut', { max: max });
            else if (advised) line.textContent = S.t(n > advised ? 'pages.advised_over' : 'pages.advised', { n: n, max: advised });
            else line.textContent = n >= max ? S.t('fields.at_max', { max: max }) : S.t('fields.count', { n: n, max: max });
        }
        box.addEventListener('paste', function (e) {
            var clip = /** @type {ClipboardEvent} */ (e).clipboardData;
            var data = clip ? clip.getData('text/plain') : '';

            cut = data.length > max - box.value.length + ((box.selectionEnd || 0) - (box.selectionStart || 0));
        });
        // A cut is said once: the next keystroke goes back to the count.
        box.addEventListener('input', function () { paint(); cut = false; });
        root.insertBefore(line, (opts && opts.before) || null);
        paint();
    }

    /** Text-like input: debounced on input, flushed on change; never reports the same or a refused value. */
    function typed(/** @type {HTMLInputElement | HTMLTextAreaElement} */ input, /** @type {any} */ field, /** @type {(v: unknown) => void} */ onChange) {
        var last = input.value;
        /** @type {ReturnType<typeof setTimeout> | null} */
        var timer = null;

        /** @param {number} by */
        function hold(by) {
            if (S.store) S.store.set({ typing: S.store.get().typing + by });
        }

        function flush() {
            var message = check(field, input.value, input);

            if (timer) {
                clearTimeout(timer);
                hold(-1);
            }
            timer = null;
            invalid(input.closest('[data-studio-field]'), message);
            if (input.value === last || message) return;
            last = input.value;
            onChange(last);
        }
        input.addEventListener('input', function () {
            if (timer) clearTimeout(timer);
            else hold(1);
            timer = setTimeout(flush, DELAY);
        });
        input.addEventListener('change', flush);
    }

    /** @param {any} field @param {unknown} value */
    function input(field, value) {
        var el = /** @type {HTMLInputElement} */ (node('input', 'input'));

        el.type = 'text';
        el.value = str(value);
        el.setAttribute('data-slot', 'input');
        if (field.required) el.required = true;
        if (field.max) el.maxLength = field.max;

        return el;
    }

    /** @param {any} field @param {unknown} value */
    function area(field, value) {
        var el = /** @type {HTMLTextAreaElement} */ (node('textarea', 'textarea textarea--primary textarea--full-width'));

        el.value = str(value);
        el.rows = field.type === 'richtext' ? 6 : 3;
        el.setAttribute('data-slot', 'textarea');
        if (field.max) el.maxLength = field.max;
        if (field.required) el.required = true;

        return el;
    }

    /** Servers for a server field, asked once per session. */
    function servers() {
        if (!lists.server) {
            lists.server = S.wire.call('studio.pickers', 'servers', {}).then(function (answer) {
                return ((answer.events['studio:pickers.result'] || {}).items || []).map(function (/** @type {any} */ s) { return { value: String(s.id), label: s.name }; });
            }).catch(function () { delete lists.server; return []; });
        }

        return lists.server;
    }

    /** @param {any} field @param {HTMLElement} control @param {HTMLButtonElement} [reset] */
    function prop(field, control, reset) {
        var el = S.controls.row(field.label || field.key, control, reset);

        el.classList.add('studio-field');

        return el;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange */
    function select(field, value, onChange) {
        var options = field.options || {};
        var current = str(value);
        var base = Object.keys(options).map(function (key) { return { value: key, label: String(options[key]) }; });
        var known = current === '' || Object.prototype.hasOwnProperty.call(options, current);
        var ctl = S.controls.select({
            options: known ? base : base.concat([{ value: current, label: current }]),
            value: current,
            allowEmpty: !field.required || current === '',
            onChange: function (v) {
                var message = check(field, v);

                invalid(el, message);
                if (!message) onChange(v);
            },
        });
        // A server's name is long: like a text field, the label goes above and the select takes the full width.
        var trigger = /** @type {HTMLElement | null} */ (ctl.querySelector('[data-choice-trigger]'));
        var el = field.type === 'server' ? shell(field, ctl, trigger || undefined) : prop(field, ctl);

        if (field.type === 'server') {
            servers().then(function (items) {
                var taken = items.map(function (item) { return item.value; });
                var kept = base.filter(function (item) { return taken.indexOf(item.value) === -1; });
                var all = kept.concat(items);

                if (current && taken.indexOf(current) === -1 && !known) all.push({ value: current, label: current });
                ctl.setOptions(all);
            });
        }

        return el;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange */
    function toggle(field, value, onChange) {
        var on = value === true || value === 1 || value === '1' || value === 'true' || value === 'on';

        return prop(field, S.controls.toggle({ label: '', checked: on, onChange: function (next) { onChange(next ? '1' : ''); } }));
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange */
    function color(field, value, onChange) {
        var current = str(value);
        var clear = field.required ? undefined : S.controls.iconButton({ icon: 'close', tip: S.t('tip.clear'), onClick: function () { set(''); } });
        var picker = S.controls.color({ label: field.label || field.key, value: current, onChange: function (hex) { set(hex); } });
        var el = prop(field, picker, clear);

        function paint() {
            if (clear) clear.toggleAttribute('data-off', !current);
            if (!current) picker.setValue('');
        }
        function set(/** @type {string} */ next) {
            var message = check(field, next);

            invalid(el, message);
            if (message || next === current) return;
            current = next;
            paint();
            onChange(current);
        }
        paint();

        return el;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange */
    function number(field, value, onChange) {
        var box = /** @type {HTMLInputElement} */ (S.controls.number({ value: str(value), min: field.min, max: field.bound, onChange: function () {} }));

        if (field.required) box.required = true;
        typed(box, field, onChange);

        return prop(field, box);
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @returns {HTMLElement} */
    function build(field, value, onChange) {
        var type = field.type;

        if (type === 'repeater') return S.repeater.control(field, value, onChange);
        if (type === 'select' || type === 'server') return select(field, value, onChange);
        if (type === 'toggle') return toggle(field, value, onChange);
        if (type === 'color') return color(field, value, onChange);
        if (type === 'image' || type === 'icon') return S.picked.control(field, value, onChange, type);
        if (type === 'file') return S.picked.file(field, value, onChange);
        if (type === 'textarea' && field.code) {
            // Source code: the code editor; its textarea keeps the text, so the usual debounce and checks apply.
            var holder = node('div', 'studio-field__code');
            var code = S.codeEditor.create(holder, { lang: field.code === 'css' ? 'css' : 'html', value: str(value), label: field.label || field.key, readonly: !!field.readonly });
            var source = /** @type {HTMLTextAreaElement} */ (holder.querySelector('textarea'));
            var labelled = shell(field, holder, source);

            if (field.max) source.maxLength = field.max;
            typed(source, field, onChange);
            // The label points at the textarea, hidden once CodeMirror takes over.
            /** @type {HTMLElement} */ (labelled.querySelector('label')).addEventListener('click', function (e) { e.preventDefault(); code.focus(); });

            return labelled;
        }
        if (type === 'richtext' && S.richText) return S.richText.control(field, value, onChange);
        if (type === 'link' && S.linkField) return S.linkField.control(field, value, onChange);
        if (type === 'number') return number(field, value, onChange);
        var box = type === 'textarea' || type === 'richtext' ? area(field, value) : input(field, value);
        var el = shell(field, box);

        typed(box, field, onChange);
        if (field.max && type !== 'richtext') counter(box, field.max, el);

        return el;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @returns {HTMLElement} */
    function control(field, value, onChange) {
        var el = build(field, value, function (next) {
            invalid(el, '');
            onChange(next);
        });
        var error = node('p', 'description studio-field__error');

        error.id = id();
        error.hidden = true;
        error.setAttribute('data-studio-field-error', '');
        error.setAttribute('role', 'alert');
        el.setAttribute('data-studio-field', field.key);
        if (field.required) el.setAttribute('data-required', 'true');
        el.appendChild(error);
        if (field.readonly) el.querySelectorAll('input, textarea, select, button').forEach(function (c) { /** @type {HTMLInputElement} */ (c).disabled = true; });

        return el;
    }

    S.fields = { control: control, invalid: invalid, check: check, shell: shell, typed: typed, counter: counter };
})(window);
