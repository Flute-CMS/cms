// @ts-check
/**
 * Kit control factory for JS-built panels. Every control is a clone of a Blade-rendered kit prototype
 * (`<template data-studio-control>` in views/editor/controls.blade.php): cloned, re-id'd, filled, then
 * handed to the kit's own behaviour (choice.js / color.js / controls.js). No kit anatomy is written here.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.controls) return;

    var doc = global.document;
    var nav = /** @type {any} */ (global.navigator);
    var MAC = /mac|iphone|ipad/i.test((nav.userAgentData && nav.userAgentData.platform) || nav.platform || '');
    var COLOR_DELAY = 250;
    var seq = 0;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {string} kind */
    function clone(kind) {
        var tpl = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('template[data-studio-control="' + kind + '"]'));
        var first = tpl && tpl.content.firstElementChild;
        var el = /** @type {HTMLElement} */ (first ? first.cloneNode(true) : node('div'));
        /** @type {Record<string, string>} */
        var map = {};

        [el].concat(Array.prototype.slice.call(el.querySelectorAll('[id]'))).forEach(function (n) {
            if (!n.id) return;
            var fresh = 'studio-c' + ++seq + '-' + n.id.replace(/[^a-z0-9_-]/gi, '').slice(-24);

            map[n.id] = fresh;
            n.id = fresh;
        });
        ['for', 'aria-controls', 'aria-labelledby', 'aria-describedby', 'aria-errormessage'].forEach(function (attr) {
            el.querySelectorAll('[' + attr + ']').forEach(function (n) {
                n.setAttribute(attr, String(n.getAttribute(attr)).split(' ').map(function (id) { return map[id] || id; }).join(' '));
            });
        });
        ['name', 'data-field', 'data-field-error'].forEach(function (a) {
            el.querySelectorAll('[' + a + '="studio-proto"]').forEach(function (n) { n.removeAttribute(a); });
        });

        return el;
    }

    /** @param {string} label @param {HTMLElement} control @param {HTMLButtonElement} [reset] */
    function row(label, control, reset) {
        var el = node('div', 'studio-prop');
        var text = /** @type {HTMLLabelElement} */ (node('label', 'studio-prop__label', label));
        var group = control.matches('[data-ui-toggle-group]') ? control : control.querySelector('[data-ui-toggle-group]');
        var target = /** @type {HTMLElement | null} */ (control.matches('button, input:not([type=hidden])') ? control
            : control.querySelector('[data-choice-trigger], [data-color-picker-trigger], input:not([type=hidden]), textarea, button'));

        text.id = 'studio-c' + ++seq + '-label';
        if (group) group.setAttribute('aria-labelledby', text.id);
        else if (target) {
            if (!target.id) target.id = 'studio-c' + ++seq + '-control';
            text.htmlFor = target.id;
        }
        el.append(text, control);
        if (reset) el.appendChild(reset).classList.add('studio-fade');

        return el;
    }

    /** @param {string | undefined} label @param {HTMLElement} control */
    function wrap(label, control) {
        return label ? row(label, control) : control;
    }

    /** @param {{ label: string, checked: boolean, onChange(on: boolean): void }} o */
    function toggle(o) {
        var root = clone('switch');
        var box = /** @type {HTMLInputElement} */ (root.querySelector('input[type=checkbox]'));
        var text = root.querySelector('[data-slot="label"]');

        if (text) text.textContent = o.label;

        /** @param {boolean} on */
        function setValue(on) {
            box.checked = on;
            root.setAttribute('data-selected', on ? 'true' : 'false');
            root.setAttribute('aria-checked', on ? 'true' : 'false');
        }

        box.addEventListener('change', function () { setValue(box.checked); o.onChange(box.checked); });
        setValue(o.checked);

        return Object.assign(root, { setValue: setValue });
    }

    /**
     * Kit colour picker (swatch + hex trigger, area/hue/hex popover). Reports a normalised `#rrggbb`
     * 250 ms after the last change and at once when the popover closes. An empty value shows «—» and an
     * empty swatch; only a colour the user picks is reported. `flush()` reports a pending edit now.
     * @param {{ label: string, value: string, onChange(hex: string): void }} o
     */
    function color(o) {
        var root = clone('color');
        var text = /** @type {HTMLInputElement} */ (root.querySelector('[data-color-text]'));
        var native = /** @type {HTMLInputElement} */ (root.querySelector('[data-color-native]'));
        var pop = root.querySelector('[data-color-picker-popover]');
        var slot = root.querySelector('[data-slot="label"]');
        var kit = global.UIKitColor;
        var sent = '';
        var touched = false;
        /** @type {number | undefined} */
        var timer;

        root.setAttribute('data-label', o.label);
        if (slot) slot.textContent = o.label;
        if (pop) pop.setAttribute('aria-label', o.label);
        text.setAttribute('aria-label', o.label);

        function flush() {
            var hex = kit && kit.normalizeHex(text.value);

            global.clearTimeout(timer);
            if (!touched || !hex || hex === sent) return;
            touched = false;
            sent = hex;
            o.onChange(hex);
        }

        /** @param {string} hex */
        function setValue(hex) {
            var given = (kit && kit.normalizeHex(hex)) || '';
            // The kit needs a colour to position its area; black stays internal while the value is empty.
            var v = given || '#000000';
            var scope = root.parentNode || doc.createDocumentFragment();

            sent = given;
            touched = false;
            root.setAttribute('data-value', v);
            native.value = v;
            text.value = v;
            if (!root.parentNode) scope.appendChild(root);
            // The kit's init skips the scope node itself, so it runs over the picker's parent.
            if (kit) kit.init(scope);
            if (given) return;
            text.value = '';
            root.querySelectorAll('[data-color-hex]').forEach(function (n) { n.textContent = '—'; });
            root.querySelectorAll('[data-color-preview]').forEach(function (n) { /** @type {HTMLElement} */ (n).style.setProperty('--color-swatch-current', 'transparent'); });
        }

        // The kit portals the popover out of the root: user edits there reach only the popover.
        [root, pop].forEach(function (host) {
            if (!host) return;
            host.addEventListener('input', function () {
                touched = true;
                global.clearTimeout(timer);
                timer = global.setTimeout(flush, COLOR_DELAY);
            });
            // After the kit's own document handler has normalised and painted the value.
            host.addEventListener('change', function () {
                touched = true;
                global.clearTimeout(timer);
                timer = global.setTimeout(flush, 0);
            });
        });
        if (pop) pop.addEventListener('toggle', function (event) { if (/** @type {any} */ (event).newState === 'closed') flush(); });
        setValue(o.value);

        return Object.assign(root, { setValue: setValue, flush: flush });
    }

    /** Native input: the kit number-field steppers are inline handlers. @param {{ label?: string, value: string, min?: number, max?: number, onChange(v: string): void }} o */
    function number(o) {
        var el = /** @type {HTMLInputElement} */ (node('input', 'input studio-number'));

        el.type = 'number';
        el.value = o.value;
        el.setAttribute('data-slot', 'input');
        if (o.min !== undefined) el.min = String(o.min);
        if (o.max !== undefined) el.max = String(o.max);
        el.addEventListener('change', function () { o.onChange(el.value); });

        return wrap(o.label, el);
    }

    /** `tip` is also its accessible name. @param {{ icon: string, tip: string, onClick(): void, danger?: boolean }} o */
    function iconButton(o) {
        var el = /** @type {HTMLButtonElement} */ (node('button', 'button button--ghost button--sm button--icon-only studio-icon-btn'));

        el.type = 'button';
        el.appendChild(S.icon(o.icon));
        el.setAttribute('aria-label', o.tip.split(' · ')[0]);
        el.setAttribute('data-tooltip', keys(o.tip));
        if (o.danger) el.setAttribute('data-danger', '');
        el.addEventListener('click', function () { o.onClick(); });

        return el;
    }

    /**
     * Panel section: 16px glyph + title + optional trailing action; collapsible = kit disclosure.
     * @param {{ icon?: string, title: string, action?: HTMLElement, collapsible?: boolean, open?: boolean }} o
     */
    function section(o) {
        /** @type {Node[]} */
        var parts = [];

        if (o.icon) parts.push(S.icon(o.icon));
        parts.push(node('h3', 'studio-sec__title', o.title));
        if (o.action) parts.push(o.action);
        if (!o.collapsible) {
            var plain = node('section', 'studio-sec');
            var header = node('header', 'studio-sec__head');
            var body = node('div', 'studio-sec__body');

            header.append.apply(header, parts);
            plain.append(header, body);

            return { root: plain, body: body };
        }
        var root = clone('disclosure');
        var summary = /** @type {HTMLElement} */ (root.querySelector('summary'));
        var head = node('span', 'studio-sec__head');

        head.append.apply(head, parts);
        root.classList.add('studio-sec');
        /** @type {Element} */ (summary.firstElementChild).replaceWith(head);
        // An action in the summary must not fold it: neither natively nor via the kit's document-level collapse.
        if (o.action) o.action.addEventListener('click', function (event) { event.preventDefault(); event.stopPropagation(); });
        if (o.open) {
            root.setAttribute('open', '');
            [root].concat(Array.prototype.slice.call(root.querySelectorAll('[data-expanded]'))).forEach(function (n) { n.setAttribute('data-expanded', 'true'); });
            summary.setAttribute('aria-expanded', 'true');
        }

        return { root: root, body: /** @type {HTMLElement} */ (root.querySelector('.disclosure__body-inner')) };
    }

    /**
     * While an AI run holds the draft: the button reads disabled (aria-disabled, still hoverable for its
     * tooltip) and says why; clicks are swallowed below. `on` false restores its own tooltip.
     * @param {HTMLElement | null} button @param {boolean} on
     */
    function lock(button, on) {
        if (!button || on === button.hasAttribute('data-studio-locked')) return;
        if (on) {
            button.setAttribute('data-studio-locked', button.getAttribute('data-tooltip') || '');
            button.setAttribute('aria-disabled', 'true');
            button.setAttribute('data-tooltip', S.t('ai.busy'));
            return;
        }
        var tip = button.getAttribute('data-studio-locked') || '';

        if (tip) button.setAttribute('data-tooltip', tip);
        else button.removeAttribute('data-tooltip');
        button.removeAttribute('data-studio-locked');
        button.removeAttribute('aria-disabled');
    }

    doc.addEventListener('click', function (event) {
        if (!(event.target instanceof Element) || !event.target.closest('[data-studio-locked]')) return;
        event.preventDefault();
        event.stopPropagation();
    }, true);

    /** @param {string} text */
    function keys(text) {
        if (MAC) return text;

        return text.replace(/[⌘⇧⌥]+\S*/g, function (combo) {
            var out = [];

            if (combo.indexOf('⌘') !== -1) out.push('Ctrl');
            if (combo.indexOf('⇧') !== -1) out.push('Shift');
            if (combo.indexOf('⌥') !== -1) out.push('Alt');
            out.push(combo.replace(/[⌘⇧⌥]/g, ''));

            return out.join('+');
        });
    }

    /** @type {StudioControlsCore} */
    var core = {
        clone: clone,
        toggle: toggle,
        color: color,
        number: number,
        iconButton: iconButton,
        section: section,
        row: row,
        keys: keys,
        lock: lock,
    };

    // select / segment / choice join from studio-controls-choice.js, loaded right after this file.
    S.controls = /** @type {StudioControlsCore & StudioControlsChoice} */ (core);
})(window);
