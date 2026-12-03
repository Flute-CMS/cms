// @ts-check
/**
 * Code panels' shared states: the «Не сохранено · Сохранить ⌘S · Отменить» line while the text differs
 * from what is stored, the load failure with «Повторить», and the name asked for a forked variant.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.codeDraft) return;

    var doc = global.document;

    /** @param {string} tag @param {string} cls @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {string} text @param {() => void} run */
    function link(text, run) {
        var b = /** @type {HTMLButtonElement} */ (h('button', 'button button--ghost button--sm studio-code__draft-act', text));

        b.type = 'button';
        b.addEventListener('click', run);

        return b;
    }

    /** @param {() => void} save @param {() => void} discard */
    function line(save, discard) {
        var el = h('p', 'studio-code__draft');
        var mac = /Mac|iPhone|iPad/.test(global.navigator.platform || '');

        el.setAttribute('data-studio-code-draft', '');
        el.setAttribute('role', 'status');
        el.hidden = true;
        el.append(
            h('span', 'studio-code__draft-dot'),
            h('span', '', S.t('code.draft')),
            link(S.t('code.draft_save', { keys: mac ? '⌘S' : 'Ctrl+S' }), save),
            link(S.t('code.draft_discard'), discard),
        );

        return {
            el: el,
            /** @param {boolean} on */
            show: function (on) { el.hidden = !on; },
        };
    }

    /** @param {HTMLElement} host @param {string} text @param {() => void} retry */
    function failed(host, text, retry) {
        var again = link(S.t('status.retry'), retry);

        again.className = 'button button--secondary button--sm';
        host.replaceChildren(h('p', 'studio-code__note', text), again);
    }

    /** The name a forked variant goes by, asked in the variant dialog; null when the person cancels. @param {string} value @returns {Promise<string | null>} */
    function askLabel(value) {
        var field = h('label', 'studio-code__field');
        var input = /** @type {HTMLInputElement} */ (h('input', 'input'));

        input.maxLength = 40;
        input.value = value;
        input.setAttribute('data-studio-code-label', '');
        field.append(h('span', 'label', S.t('code.variant_label')), input);
        var asked = S.dialog.ask({ key: 'variant', content: field });
        input.select();

        return asked.then(function (yes) { return yes ? input.value.trim() : null; });
    }

    S.codeDraft = { line: line, failed: failed, askLabel: askLabel };
})(window);
