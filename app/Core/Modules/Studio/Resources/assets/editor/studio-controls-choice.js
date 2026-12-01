// @ts-check
/** Choice controls of S.controls: kit listbox select, segmented control, and `choice` picking between them. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.controls) return;

    var C = S.controls;
    var clone = C.clone;
    var keys = C.keys;

    /** @typedef {{ value: string, label: string, group?: string, font?: string }} SelectOption */
    /** @typedef {{ label?: string, options: {value: string, label?: string, icon?: string, tip?: string}[], value: string, onChange(v: string): void }} ChoiceOpts */

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = global.document.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {string | undefined} label @param {HTMLElement} control */
    function wrap(label, control) {
        return label ? C.row(label, control) : control;
    }

    /**
     * Kit listbox select. The prototype's single option row is the row template; `group` opens a kit
     * list-box section; `font` renders the option in that face (font picker).
     * @param {{ label?: string, options: SelectOption[], value: string, allowEmpty?: boolean, onChange(v: string): void }} o
     */
    function select(o) {
        var root = clone('select');
        var listbox = /** @type {HTMLElement} */ (root.querySelector('[data-choice-listbox]'));
        var proto = /** @type {HTMLElement} */ (listbox.querySelector('[data-choice-option]'));
        var input = /** @type {HTMLInputElement} */ (root.querySelector('[data-choice-input]'));
        var shown = /** @type {HTMLElement} */ (root.querySelector('[data-choice-value]'));

        proto.remove();
        listbox.setAttribute('aria-label', o.label || '');

        /** @param {SelectOption[]} list */
        function setOptions(list) {
            /** @type {Record<string, HTMLElement>} */
            var sections = {};
            /** @type {SelectOption[]} */
            var all = o.allowEmpty ? [{ value: '', label: S.t('common.none') }].concat(list) : list;

            listbox.replaceChildren();
            all.forEach(function (item, i) {
                var opt = /** @type {HTMLElement} */ (proto.cloneNode(true));
                var text = /** @type {HTMLElement} */ (opt.querySelector('[data-slot="label"]'));

                opt.id = listbox.id + '-o' + i;
                opt.setAttribute('data-value', item.value);
                opt.setAttribute('data-search', item.label);
                text.textContent = item.label;
                if (item.font) text.style.fontFamily = item.font;
                if (item.group && !sections[item.group]) {
                    sections[item.group] = listbox.appendChild(clone('select-section'));
                    sections[item.group].setAttribute('aria-label', item.group);
                    /** @type {HTMLElement} */ (sections[item.group].querySelector('[data-slot="heading"]')).textContent = item.group;
                }
                (item.group ? sections[item.group] : listbox).appendChild(opt);
            });
            setValue(input.value);
            if (global.UIKitChoice) global.UIKitChoice.init(root);
        }

        /** @param {string} v */
        function setValue(v) {
            var label = /** @type {HTMLElement | null} */ (null);

            input.value = v;
            listbox.querySelectorAll('[data-choice-option]').forEach(function (opt) {
                var on = opt.getAttribute('data-value') === v;

                opt.setAttribute('aria-selected', on ? 'true' : 'false');
                if (on) {
                    opt.setAttribute('data-selected', 'true');
                    label = opt.querySelector('[data-slot="label"]');
                } else opt.removeAttribute('data-selected');
            });

            shown.textContent = label ? label.textContent : '';
            shown.style.fontFamily = label ? label.style.fontFamily : '';
        }

        input.addEventListener('change', function () { o.onChange(input.value); });
        input.value = o.value;
        setOptions(o.options);

        return Object.assign(wrap(o.label, root), { setOptions: setOptions, setValue: setValue });
    }

    /**
     * Segmented control: kit toggle-button group + a Studio thumb that travels to the selected button.
     * An option with `icon` and no `label` is icon-only (its `tip` is the name and the tooltip).
     * @param {ChoiceOpts} o
     */
    function segment(o) {
        var group = clone('segment');
        var proto = /** @type {HTMLElement} */ (group.querySelector('[data-ui-toggle]'));
        var thumb = node('span', 'studio-seg__thumb');
        var current = o.value;
        var cut = /** @type {HTMLElement[]} */ ([]);

        proto.remove();
        thumb.setAttribute('aria-hidden', 'true');
        o.options.forEach(function (item) {
            var button = /** @type {HTMLElement} */ (proto.cloneNode(true));
            var sep = button.querySelector('.toggle-button-group__separator');
            var name = item.label || item.tip || item.value;

            button.replaceChildren();
            if (sep) button.appendChild(sep);
            button.setAttribute('data-value', item.value);
            if (item.icon) button.appendChild(S.icon(item.icon));
            var label = item.label ? button.appendChild(node('span', 'studio-seg__label', item.label)) : null;
            if (label && !item.tip) cut.push(label);
            if (!label) { button.classList.add('toggle-button--icon-only'); button.setAttribute('aria-label', name); }
            if (item.tip || !item.label) button.setAttribute('data-tooltip', keys(item.tip || name));
            group.appendChild(button);
        });
        group.appendChild(thumb);

        /** @param {string} v */
        function setValue(v) {
            /** @type {HTMLElement | null} */
            var hit = null;

            current = v;
            group.querySelectorAll('[data-ui-toggle]').forEach(function (b) {
                var on = b.getAttribute('data-value') === v;

                b.setAttribute('data-selected', on ? 'true' : 'false');
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                if (on) hit = /** @type {HTMLElement} */ (b);
            });
            S.motion.slide(thumb, hit);
        }

        // Runs before the kit's document handler, which then keeps this button pressed (single mode).
        group.addEventListener('click', function (event) {
            var b = /** @type {Element} */ (event.target).closest('[data-ui-toggle]');
            var v = b && b.getAttribute('data-value');

            if (v === null || v === current) return;
            setValue(v);
            o.onChange(v);
        });
        if (global.ResizeObserver) new ResizeObserver(function () {
            setValue(current);
            // A label cut by the ellipsis gets its full text as a tooltip.
            cut.forEach(function (l) { var b = /** @type {HTMLElement} */ (l.parentElement); if (l.scrollWidth > l.clientWidth) b.setAttribute('data-tooltip', l.textContent || ''); else b.removeAttribute('data-tooltip'); });
        }).observe(group);
        setValue(o.value);

        return Object.assign(wrap(o.label, group), { setValue: setValue });
    }

    /** @param {ChoiceOpts} o */
    function choice(o) {
        if (o.options.length <= 5 && o.options.reduce(function (n, item) { return n + (item.icon ? 2 : String(item.label || item.value).length); }, 0) <= 24) return segment(o);

        return select({ label: o.label, value: o.value, onChange: o.onChange, options: o.options.map(function (item) {
            return { value: item.value, label: item.label || item.tip || item.value };
        }) });
    }

    /** @type {StudioControlsChoice} */
    var choices = { select: select, segment: segment, choice: choice };

    Object.assign(C, choices);
})(window);
