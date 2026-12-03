// @ts-check
/**
 * Frame blocks (`shell.*`) in the inspector: «Место» as a picture of the places, «Показывать» as the theme's frame
 * settings in words, and above them a card with what the block shows that is kept elsewhere and where to change it.
 * The stored values stay the server's (`region`, `show` = `<frame key>=<value>`); only their controls change.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.fields || S.shellFields) return;

    var doc = global.document;
    var C = S.controls;
    var base = S.fields.control;
    var SHOW = /^([a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)*)(!?=)([A-Za-z0-9_-]*)$/;
    /** @type {Record<string, Promise<any>>} */
    var asked = {};
    /** @type {Record<string, string>} */
    var said = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** The selected frame block, else null: other blocks keep their plain fields. */
    function selected() {
        var sel = S.store.get().selection;
        var row = sel && S.store.block(sel.doc, sel.id);

        return row && /^shell\./.test(row.type) ? { doc: sel ? sel.doc : '', type: String(row.type), slot: String((row.settings || {}).slot || '') } : null;
    }

    /** @param {string} text */
    function lower(text) {
        return text ? text.charAt(0).toLocaleLowerCase() + text.slice(1) : text;
    }

    /** @param {HTMLElement} el @param {string} key */
    function own(el, key) {
        var error = h('p', 'description studio-field__error');

        error.hidden = true;
        error.id = 'studio-shell-' + key + '-error';
        error.setAttribute('role', 'alert');
        error.setAttribute('data-studio-field-error', '');
        el.classList.add('studio-field');
        el.setAttribute('data-studio-field', key);
        el.appendChild(error);

        return el;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @param {string} zone */
    function place(field, value, onChange, zone) {
        var current = String(value || 'start');
        var side = zone === 'zone:shell.sidebar';
        var names = side ? ['top', 'middle', 'bottom'] : ['start', 'center', 'end'];
        var options = ['start', 'center', 'end'].map(function (v, i) {
            return { value: v, icon: 'place-' + names[i], label: S.t('groups.place.' + (side ? names[i] : v)) };
        });

        // The last slot after the end is offered only to a block already there.
        if (current === 'controls') options.push({ value: 'controls', icon: 'place-' + names[2], label: S.t('groups.place.controls') });

        // Four labels do not fit the panel's width as a segment.
        if (options.length > 3) return C.select({ label: field.label, value: current, options: options, onChange: onChange });

        return C.segment({ label: field.label, value: current, options: options, onChange: onChange });
    }

    /** One option per value of each frame setting the theme offers, in its own words. */
    function conditions() {
        var schema = (S.boot.frame && S.boot.frame.schema) || {};
        /** @type {{ value: string, label: string }[]} */
        var out = [{ value: '', label: S.t('groups.show_always') }];

        Object.keys(schema).forEach(function (key) {
            var f = schema[key] || {};

            if (f.type === 'toggle') {
                out.push({ value: key + '=on', label: S.t('groups.show_is', { field: f.label, value: S.t('groups.show_on') }) });
                out.push({ value: key + '=off', label: S.t('groups.show_is', { field: f.label, value: S.t('groups.show_off') }) });
            } else if (Array.isArray(f.options)) {
                f.options.forEach(function (/** @type {unknown} */ v) {
                    out.push({ value: key + '=' + v, label: S.t('groups.show_is', { field: f.label, value: lower(String((f.labels || {})[String(v)] || v)) }) });
                });
            }
        });

        return out;
    }

    /** A stored condition the list lacks (`!=`, another theme's key) is named in words where it can be. @param {string} value */
    function named(value) {
        var m = SHOW.exec(value);
        var f = m && ((S.boot.frame && S.boot.frame.schema) || {})[m[1]];
        var word = m && f ? lower(String((f.labels || {})[m[3]] || (m[3] === 'on' ? S.t('groups.show_on') : m[3] === 'off' ? S.t('groups.show_off') : m[3]))) : '';

        return m && f ? S.t(m[2] === '=' ? 'groups.show_is' : 'groups.show_not', { field: f.label, value: word }) : value;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange */
    function show(field, value, onChange) {
        var current = String(value || '');
        var options = conditions();

        if (!options.some(function (o) { return o.value === current; })) options.push({ value: current, label: named(current) });

        return C.select({ label: S.t('groups.show'), value: current, options: options, onChange: onChange });
    }

    /** @param {string} type @param {string} slot */
    function about(type, slot) {
        var key = type + ':' + slot;

        if (!asked[key]) {
            asked[key] = S.wire.call('studio.frame', 'read', { type: type, slot: slot }).then(function (answer) {
                var info = (answer.events['studio:frame.about'] || {}).about || null;

                if (info && info.removed) said[key] = String(info.removed);

                return info;
            }).catch(function () { delete asked[key]; return null; });
        }

        return asked[key];
    }

    /** The logo shows the site brand, which the Style tab edits. */
    function brandCard() {
        var card = h('div', 'studio-shell-about');
        var go = /** @type {HTMLButtonElement} */ (h('button', 'button button--secondary button--sm'));

        go.type = 'button';
        go.append(S.icon('brand'), h('span', '', S.t('groups.brand_open')));
        go.addEventListener('click', function () {
            var tab = doc.getElementById('studio-tab-style');

            if (tab) tab.click();
            if (S.styleFrame) S.styleFrame.reveal('brand');
        });
        card.append(h('p', 'studio-shell-about__note', S.t('groups.brand_note')), go);

        return card;
    }

    /** @param {any} info */
    function keptCard(info) {
        var card = h('div', 'studio-shell-about');

        card.appendChild(h('p', 'studio-shell-about__note', String(info.note || '')));
        if (Array.isArray(info.lines) && info.lines.length) {
            var list = h('ul', 'studio-shell-about__lines');

            info.lines.forEach(function (/** @type {string} */ line) { list.appendChild(h('li', '', line)); });
            card.appendChild(list);
        }
        if (info.warn) card.appendChild(h('p', 'studio-shell-about__note', String(info.warn)));
        (Array.isArray(info.links) ? info.links : info.edit ? [info.edit] : []).forEach(function (/** @type {any} */ edit) {
            var link = /** @type {HTMLAnchorElement} */ (h('a', 'button button--secondary button--sm'));

            if (!edit || !edit.url) return;
            link.href = edit.url;
            link.target = '_blank';
            link.rel = 'noopener';
            link.setAttribute('data-tooltip', S.t('groups.opens_tab'));
            link.append(h('span', '', edit.label), S.icon('external'));
            card.appendChild(link);
        });

        return card;
    }

    /** Filled when the answer lands; nothing for a block whose data is all here. @param {string} type @param {string} slot */
    function card(type, slot) {
        var box = h('div', 'studio-shell-about__slot');

        if (type === 'shell.logo') {
            box.appendChild(brandCard());

            return box;
        }
        box.hidden = true;
        about(type, slot).then(function (info) {
            if (!info) return;
            box.appendChild(keptCard(info));
            box.hidden = false;
        });

        return box;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @returns {HTMLElement} */
    function control(field, value, onChange) {
        var block = field && (field.key === 'region' || field.key === 'show') ? selected() : null;

        if (!block) return base(field, value, onChange);
        if (field.key === 'show') return own(show(field, value, onChange), 'show');
        var box = own(h('div', 'studio-shell-place'), 'region');

        box.prepend(card(block.type, block.slot), place(field, value, onChange, block.doc));

        return box;
    }

    S.fields.control = control;
    /** What the removal toast says for a shell block whose card warned that header items go with it; '' otherwise. @param {any} row */
    function removedText(row) {
        var key = row && /^shell\./.test(row.type) ? row.type + ':' + String((row.settings || {}).slot || '') : '';

        return (key && said[key]) || '';
    }

    S.shellFields = { conditions: conditions, removedText: removedText };
})(window);
