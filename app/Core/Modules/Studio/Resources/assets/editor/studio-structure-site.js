// @ts-check
/**
 * Structure panel, Site tab parts: the zone list, region order and captions, the frame's `show` filter,
 * and the site code layer rows. `studio-structure.js` builds the trees with them.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.structureSite) return;

    var doc = global.document;
    /** @type {Record<string, string>} */
    var GROUPS = { 'zone:shell.header': 'groups.header', 'zone:shell.sidebar': 'groups.sidebar', 'zone:shell.footer': 'groups.footer' };
    var REGIONS = ['start', 'center', 'end', 'controls'];
    // A frame block's `show` condition, as the server reads it (ShellPlacement::shows).
    var SHOW = /^([a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)*)(!?=)([A-Za-z0-9_-]*)$/;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {StudioDocKey} key */
    function label(key) {
        var record = S.store.doc(key);

        if (GROUPS[key]) return S.t(GROUPS[key]);
        if (key.indexOf('page:') === 0) return S.t('groups.page');

        return record ? record.label : key.slice(5);
    }

    /** @returns {Record<string, any>} */
    function frame() {
        return S.store.get().frame || (S.boot.frame && S.boot.frame.values) || {};
    }

    /** Whether the current frame shows a block: no condition = always, a malformed one = never. @param {any} row */
    function onScreen(row) {
        var show = String(row.show || '').trim();
        var m = SHOW.exec(show);
        var value = m ? frame()[m[1]] : null;
        var actual = typeof value === 'boolean' ? (value ? 'on' : 'off') : typeof value === 'string' || typeof value === 'number' ? String(value) : null;

        if (!show) return true;

        return !!m && actual !== null && (actual === m[3]) === (m[2] === '=');
    }

    /** @param {any} row */
    function rank(row) {
        return Math.max(0, REGIONS.indexOf(row.region || 'start'));
    }

    /** Top-level blocks on screen, in region order when the zone places its blocks in regions. @param {any[]} blocks */
    function roots(blocks) {
        var top = blocks.filter(function (row) { return !row.parent && onScreen(row); });

        return top.some(function (row) { return row.region; }) ? top.slice().sort(function (a, b) { return rank(a) - rank(b); }) : top;
    }

    /** Region captions between the top-level rows; they stay out of the tree's items and of drag slots. @param {HTMLElement} tree */
    function captions(tree) {
        var last = '';

        Array.prototype.slice.call(tree.children).forEach(function (/** @type {HTMLElement} */ item) {
            var row = S.store.block(/** @type {StudioDocKey} */ (item.dataset.doc || ''), item.dataset.id || '');
            var region = row ? REGIONS[rank(row)] : '';

            if (!region || region === last) return;
            last = region;
            tree.insertBefore(h('li', 'studio-tree__region', S.t('groups.regions.' + region)), item).setAttribute('role', 'none');
        });
    }

    /** Site layer nodes under the zones: Site template (a theme with a skeleton contract, an author who may write it), Site scripts (the owner). */
    function site() {
        var can = S.boot.can || {};
        var on = /** @type {Record<string, any>} */ ({
            skeleton: S.boot.skeleton && S.boot.skeleton.available && can.css && can.theme,
            scripts: S.boot.scripts && S.boot.scripts.available,
        });

        return Object.keys(on).filter(function (key) { return on[key] && S.layerCode.panels[key]; }).map(function (key) {
            var row = /** @type {HTMLButtonElement} */ (h('button', 'studio-tree__site'));

            row.type = 'button';
            row.setAttribute('data-studio-' + key, '');
            row.setAttribute('data-studio-node', key);
            row.appendChild(S.icon(key === 'scripts' ? 'script' : 'code')).classList.add('studio-tree__icon');
            row.appendChild(h('span', 'studio-tree__title', S.t(key + '.node')));
            row.addEventListener('click', function () { S.app.select(key, ''); });

            return row;
        });
    }

    /** The Site tab's first screen: one row per zone, opening into its blocks. @param {StudioDocKey[]} keys */
    function zones(keys) {
        var section = h('section', 'studio-tree__group');

        section.appendChild(h('h3', 'studio-tree__region', S.t('groups.shell')));
        keys.forEach(function (key) {
            var record = S.store.doc(key);
            var count = record ? record.blocks.filter(onScreen).length : 0;
            var row = /** @type {HTMLButtonElement} */ (h('button', 'studio-tree__site studio-tree__zone'));

            row.type = 'button';
            row.dataset.open = key;
            row.appendChild(S.icon('frame')).classList.add('studio-tree__icon');
            row.appendChild(h('span', 'studio-tree__title', label(key)));
            row.appendChild(h('span', 'studio-tree__count', count ? S.plural(count, 'groups.blocks') : S.t('groups.none')));
            row.appendChild(S.icon('chevron')).classList.add('studio-tree__more');
            section.appendChild(row);
        });

        return section;
    }

    /** @returns {HTMLElement[]} */
    function code() {
        var rows = site();
        var section = h('section', 'studio-tree__group studio-tree__group--dev');

        if (!rows.length) return [];
        section.append.apply(section, [h('h3', 'studio-tree__region', S.t('groups.dev')), h('p', 'studio-tree__note', S.t('groups.dev_note'))].concat(rows));

        return [section];
    }

    S.structureSite = { label: label, frame: frame, onScreen: onScreen, roots: roots, captions: captions, zones: zones, code: code };
})(window);
