// @ts-check
/**
 * Stateless pieces of the Код tab: the contract hook check, the model-key insert chips, the
 * template syntax help and the raw-HTML block's pointer to its field.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.codeParts) return;

    var doc = global.document;

    /** @param {string} tag @param {string} [cls] @param {string} [text] @returns {HTMLElement} */
    function h(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /**
     * Required `#id` / `[hook]` rows, `ok` when the markup has it (BlockContract::missing on the parsed DOM).
     * @param {any} contract @param {string} markup @returns {{label: string, ok: boolean}[]}
     */
    function missing(contract, markup) {
        var parsed = /** @type {HTMLTemplateElement} */ (h('template'));
        /** @type {Record<string, boolean>} */ var ids = {};
        /** @type {Record<string, boolean>} */ var names = {};

        parsed.innerHTML = markup; // inert: template content never loads or runs anything
        parsed.content.querySelectorAll('*').forEach(function (el) {
            Array.prototype.forEach.call(el.attributes, function (/** @type {Attr} */ attr) {
                names[attr.name.toLowerCase()] = true;
                if (attr.name.toLowerCase() === 'id') ids[attr.value] = true;
            });
        });

        return ((contract && contract.ids) || []).map(function (/** @type {string} */ id) { return { label: '#' + id, ok: !!ids[id] }; })
            .concat(((contract && contract.hooks) || []).map(function (/** @type {string} */ hook) { return { label: '[' + hook + ']', ok: !!names[hook.toLowerCase()] }; }));
    }

    /** `{{key}}` per model key, then `{{&part}}` per declared part. @param {any} from @returns {string[]} */
    function keys(from) {
        return (Array.isArray(from.model) ? from.model : []).map(function (/** @type {string} */ k) { return '{{' + k + '}}'; })
            .concat((Array.isArray(from.parts) ? from.parts : []).map(function (/** @type {string} */ p) { return '{{&' + p + '}}'; }));
    }

    /** @param {any} from @param {{insert(text: string): void}} into */
    function inserts(from, into) {
        var box = h('section', 'studio-code__inserts');
        var list = h('div', 'studio-code__chips');
        var texts = keys(from);

        box.hidden = !texts.length;
        box.append(h('h3', 'studio-code__label', S.t('code.keys')), h('p', 'studio-code__hint', S.t('code.keys_hint')), list);
        texts.forEach(function (/** @type {string} */ text) {
            // Kit chip anatomy (as the contract chips), as a button: it inserts the key.
            var chip = /** @type {HTMLButtonElement} */ (h('button', 'chip chip--soft chip--sm chip--default studio-code__key'));

            chip.type = 'button';
            chip.appendChild(h('span', 'chip__label', text));
            chip.setAttribute('data-studio-code-key', text);
            chip.addEventListener('click', function () { into.insert(text); });
            list.appendChild(chip);
        });

        return box;
    }

    /**
     * «Свой вид с нуля»: shown while the template still has a class the base sheet styles.
     * @param {() => void} run @returns {{el: HTMLElement, button: HTMLButtonElement, show(template: string): void}}
     */
    function fresh(run) {
        var box = h('section', 'studio-code__inserts');
        var go = /** @type {HTMLButtonElement} */ (h('button', 'button button--secondary button--sm', S.t('code.fresh_run')));

        go.type = 'button';
        go.setAttribute('data-studio-code-fresh', '');
        go.addEventListener('click', run);
        box.append(h('h3', 'studio-code__label', S.t('code.fresh')), h('p', 'studio-code__hint', S.t('code.fresh_hint')), go);

        return { el: box, button: go, show: function (template) { box.hidden = !/\sclass\s*=\s*["'][^"']*\bfs-/.test(template); } };
    }

    function help() {
        var box = h('details', 'studio-code__help');
        var list = h('ul', 'studio-code__rules');

        ['value', 'list', 'empty', 'part', 'attr', 'hooks', 'css'].forEach(function (name) { list.appendChild(h('li', '', S.t('code.help_' + name))); });
        box.append(h('summary', '', S.t('code.help')), list);

        return box;
    }

    /** A raw-HTML block prints its code field; point there instead of an empty template. @param {HTMLElement} host @param {any} field */
    function raw(host, field) {
        var go = /** @type {HTMLButtonElement} */ (h('button', 'button button--secondary button--sm', S.t('code.raw_open')));
        var tries = 30;

        go.type = 'button';
        go.setAttribute('data-studio-code-raw', '');
        go.addEventListener('click', function () {
            S.inspector.open('settings');
            // The tab renders when the store says so (a read may be in flight): focus the field once it is there.
            (function focus() {
                var editor = S.codeEditor.of(doc.querySelector('[data-studio-inspector] [data-studio-field="' + CSS.escape(field.key) + '"] .studio-code-editor'));

                if (editor) editor.focus();
                else if (tries-- > 0) global.setTimeout(focus, 50);
            })();
        });
        var box = h('div', 'studio-code__raw');

        box.append(h('p', 'studio-code__note', S.t('code.raw', { field: field.label || field.key })), go);
        host.replaceChildren(box);
        // Nothing to edit here: the panel keeps its usual width.
        doc.body.removeAttribute('data-studio-wide-panel');
    }

    S.codeParts = { missing: missing, keys: keys, inserts: inserts, fresh: fresh, help: help, raw: raw };
})(window);
