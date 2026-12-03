// @ts-check
/**
 * Palette search words, insert limits, the words for where a block lands and the recently added rows,
 * as `FluteStudio.paletteFind`; studio-palette.js asks, the server still decides.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.paletteFind) return;

    var RECENT = 'flute.studio.palette.recent';
    var KEEP = 4;
    var NAME = 36;

    /** @param {string} text */
    function fold(text) {
        return String(text || '').toLowerCase().replace(/ё/g, 'е').trim();
    }

    /** Every word of the query starts a word of the row (or sits inside a long one). @param {string} words @param {string} query */
    function matches(words, query) {
        var hay = fold(words);

        return fold(query).split(/\s+/).every(function (part) {
            return !part || hay.indexOf(part) === 0 || hay.indexOf(' ' + part) !== -1 || (part.length > 2 && hay.indexOf(part) !== -1);
        });
    }

    /** @param {{ doc: StudioDocKey, after?: string, before?: string, parent?: string }} at */
    function parentOf(at) {
        var near = at.after || at.before ? S.store.block(at.doc, at.after || at.before || '') : null;

        return near ? near.parent || '' : at.parent || '';
    }

    /** @param {{ doc: StudioDocKey, after?: string, before?: string, parent?: string }} at */
    function full(at) {
        var record = S.store.doc(at.doc);
        var limits = (S.boot && S.boot.limits) || {};

        if (!record || !limits.page) return '';
        var parent = parentOf(at);
        var blocks = /** @type {any[]} */ (record.blocks);
        var inside = blocks.filter(function (row) { return (row.parent || '') === parent; }).length;
        var holder = parent ? S.store.block(at.doc, parent) : null;
        var cap = holder ? Number(((S.boot.types || {})[holder.type] || {}).max) || 0
            : at.doc.indexOf('zone:') === 0 ? limits.zone : limits.page;

        if (blocks.length >= limits.nodes) return S.t('palette.limit_nodes', { max: limits.nodes });
        if (cap && inside >= cap) {
            return S.t(holder ? 'palette.limit_children' : at.doc.indexOf('zone:') === 0 ? 'palette.limit_zone' : 'palette.limit_page', { max: cap });
        }

        return '';
    }

    /** @param {StudioDocKey} doc @param {string} id */
    function nameOf(doc, id) {
        var row = S.store.block(doc, id);
        var type = row && (S.boot.types || {})[row.type];

        var own = S.store.get().labels[id] || '';

        // The canvas names a block by its text: a heading reads well, a paragraph does not.
        return (own.length <= NAME ? own : '') || (type && type.label) || (row && row.type) || own;
    }

    /** One line on where the block lands: «После „Частые вопросы“», «В колонку 2», «В конец страницы». @param {{ doc: StudioDocKey, after?: string, before?: string, parent?: string }} at */
    function where(at) {
        var parent = parentOf(at);
        var holder = parent ? S.store.block(at.doc, parent) : null;
        var first = at.before ? S.ops.siblings(at.doc, parent)[0] : null;
        var place = S.foreignInserts.mine(at.doc) ? S.foreignInserts.where(at) : null;

        if (place) return place;
        if (at.after) return S.t('palette.where_after', { name: nameOf(at.doc, at.after) });
        if (at.before && !(first && first.id === at.before)) return S.t('palette.where_before', { name: nameOf(at.doc, at.before) });
        if (holder && holder.type === 'layout.stack') {
            var column = S.ops.siblings(at.doc, holder.parent || '').indexOf(holder) + 1;

            return S.t(at.before ? 'palette.where_column_top' : 'palette.where_column', { n: column });
        }
        if (holder) return S.t('palette.where_inside', { name: nameOf(at.doc, holder.id) });
        if (at.doc.indexOf('page:') === 0) return S.t(at.before ? 'palette.where_page_top' : 'palette.where_page_end');
        var zone = (S.boot.zones || []).find(function (/** @type {any} */ z) { return 'zone:' + z.key === at.doc; });

        return S.t('palette.where_zone', { name: zone ? zone.label : at.doc.slice(5) });
    }

    /** Keys of the rows added last, newest first; per browser, empty when storage is off. @returns {string[]} */
    function recent() {
        try {
            var list = JSON.parse(global.localStorage.getItem(RECENT) || '[]');

            return Array.isArray(list) ? list.filter(function (k) { return typeof k === 'string'; }).slice(0, KEEP) : [];
        } catch (e) {
            return [];
        }
    }

    /** @param {string} key */
    function remember(key) {
        var list = [key].concat(recent().filter(function (k) { return k !== key; })).slice(0, KEEP);

        try {
            global.localStorage.setItem(RECENT, JSON.stringify(list));
        } catch (e) {
            // Private window: the list simply starts empty next time.
        }
    }

    S.paletteFind = { matches: matches, full: full, where: where, nameOf: nameOf, recent: recent, remember: remember };
})(window);
