// @ts-check
/**
 * Site template (the `skeleton` layer of `S.layerCode`); the canvas reloads on every write, a repaint cannot move regions.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.layerCode || S.layerCode.panels.skeleton) return;

    var h = S.layerCode.el;
    var HELP = ['skeleton.help_part', 'skeleton.help_value', 'code.help_list', 'code.help_empty', 'code.help_attr', 'skeleton.help_css'];

    /** @param {string} text @param {{insert(text: string): void}} into */
    function key(text, into) {
        var chip = /** @type {HTMLButtonElement} */ (h('button', 'chip chip--soft chip--sm chip--default studio-code__key'));

        chip.type = 'button';
        chip.appendChild(h('span', 'chip__label', text));
        chip.setAttribute('data-studio-code-key', text);
        chip.addEventListener('click', function () { into.insert(text); });

        return chip;
    }

    /** @param {string} title @param {HTMLElement[]} rows @param {string} [hint] */
    function section(title, rows, hint) {
        var box = h('section', 'studio-code__inserts');

        box.hidden = !rows.length;
        box.appendChild(h('h3', 'studio-code__label', title));
        if (hint) box.appendChild(h('p', 'studio-code__hint', hint));
        box.append.apply(box, rows);

        return box;
    }

    /** @param {HTMLElement[]} chips */
    function wrap(chips) {
        var list = h('div', 'studio-code__chips');

        list.append.apply(list, chips);

        return chips.length ? [list] : [];
    }

    /** @param {string} summary @param {HTMLElement[]} items */
    function details(summary, items) {
        var box = h('details', 'studio-code__help');
        var list = h('ul', 'studio-code__rules');

        list.append.apply(list, items);
        box.append(h('summary', '', summary), list);
        box.hidden = !items.length;

        return box;
    }

    /** `{{&part}}` and `{{&zone:key}}` tokens, then `{{key}}` per model key. @param {any} sheet @returns {{parts: string[], zones: string[], model: string[]}} */
    function tokens(sheet) {
        return {
            parts: (sheet.parts || []).map(function (/** @type {any} */ p) { return '{{&' + p.name + '}}'; }),
            zones: (sheet.zones || []).map(function (/** @type {any} */ z) { return '{{&zone:' + z.key + '}}'; }),
            model: Object.keys(sheet.model || {}).map(function (k) { return '{{' + k + '}}'; }),
        };
    }

    S.layerCode.register({
        layer: 'skeleton',
        icon: 'code',
        usable: function (sheet) { return !!sheet.available; },
        drafted: function (sheet) { return !!sheet.draft; },
        stored: function (sheet) {
            return sheet.draft
                ? { template: String(sheet.draft.template || ''), css: String(sheet.draft.css || '') }
                : { template: String(sheet.template || ''), css: '' };
        },
        build: function (ctx) {
            var sheet = ctx.sheet;
            var names = tokens(sheet);
            var markupBox = h('div', 'studio-code__block');
            var cssBox = h('div', 'studio-code__block');

            /** Both texts go along: a CSS rule is judged against what is placed. @param {'template' | 'css'} field */
            function linter(field) {
                return function (/** @type {string} */ text) {
                    var data = field === 'css' ? { template: ctx.values().template, css: text } : { template: text };

                    return S.wire.call('studio.skeleton', 'lint', data).then(function (answer) {
                        var rows = (answer.events['studio:skeleton.lint'] || {}).diagnostics;

                        return rows && Array.isArray(rows[field]) ? rows[field] : [];
                    });
                };
            }

            markupBox.append(h('h3', 'studio-code__label', S.t('skeleton.template')));
            cssBox.append(h('h3', 'studio-code__label', S.t('code.css')));
            ctx.host.replaceChildren(h('p', 'studio-code__scope', S.t('skeleton.scope', { theme: sheet.theme })), markupBox);

            var markup = ctx.editor('template', markupBox, {
                lang: 'html', label: S.t('skeleton.template'), keys: names.parts.concat(names.zones, names.model), lint: linter('template'),
            });

            ctx.editor('css', cssBox, { lang: 'css', label: S.t('code.css'), lint: linter('css') });
            ctx.host.append(
                section(S.t('skeleton.parts'), (sheet.parts || []).map(function (/** @type {any} */ part) {
                    var row = h('div', 'studio-code__part');

                    row.setAttribute('data-studio-skeleton-part', part.name);
                    row.append(key('{{&' + part.name + '}}', markup), h('span', '', String(part.about || '')));
                    if (part.required) row.appendChild(h('span', 'chip chip--soft chip--sm chip--default', S.t('skeleton.required')));

                    return row;
                }), S.t('code.keys_hint')),
                cssBox, ctx.alert, ctx.note, ctx.actions,
                section(S.t('skeleton.zones'), wrap(names.zones.map(function (text) { return key(text, markup); })), S.t('skeleton.zones_hint')),
                section(S.t('skeleton.model'), wrap(names.model.map(function (text) { return key(text, markup); }))),
                details(S.t('skeleton.layout'), Object.keys(sheet.layout || {}).map(function (name) {
                    var row = h('li');
                    var about = String(sheet.layout[name].about || '');

                    row.append(h('code', '', String(sheet.layout[name].selector || '')), ' — ' + (about || name));

                    return row;
                })),
                details(S.t('code.help'), HELP.map(function (name) { return h('li', '', S.t(name)); })),
            );
        },
    });
})(window);
