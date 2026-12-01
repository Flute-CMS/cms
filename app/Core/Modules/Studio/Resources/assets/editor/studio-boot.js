// @ts-check
/** Studio shell entry: parses the boot JSON once and hosts the FluteStudio namespace every other shell file extends. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteStudio) return;

    var tag = doc.querySelector('script[data-studio-boot]');
    /** @type {any} */
    var boot = {};

    try {
        boot = JSON.parse((tag && tag.textContent) || '{}');
    } catch (e) {
        boot = {};
    }

    /**
     * @param {string} key
     * @param {Record<string, string | number>} [replace]
     */
    function t(key, replace) {
        var text = (boot.text && boot.text[key]) || key;

        Object.keys(replace || {}).forEach(function (name) {
            text = text.split(':' + name).join(String((replace || {})[name]));
        });

        return text;
    }

    /** «3 правки» from a text of forms 'one|few|many'. @param {number} n @param {string} key */
    function plural(n, key) {
        var list = t(key).split('|');
        var cat = 'other';

        try { cat = new Intl.PluralRules(doc.documentElement.lang || 'en').select(n); } catch (e) { cat = n === 1 ? 'one' : 'other'; }

        return n + ' ' + (list[cat === 'one' ? 0 : cat === 'few' ? 1 : list.length - 1] || '');
    }

    /** @param {string} name */
    function icon(name) {
        var template = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('template[data-studio-icon="' + name + '"]'));
        var node = template && template.content.firstElementChild;

        return node ? /** @type {Element} */ (node.cloneNode(true)) : doc.createElement('span');
    }

    global.FluteStudio = /** @type {any} */ ({ boot: boot, t: t, plural: plural, icon: icon });
})(window);
