// @ts-check
/**
 * Structure panel: one group per document, each a block tree. The Page tab lists the page's documents; the Site tab
 * lists the shell zones and the site code layers, and a zone opens into its blocks grouped by region. Documents, order and labels rebuild the tree;
 * selection and hover only re-mark rows, so a hovered row is never replaced.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.structure) return;

    var X = S.structureSite;

    var doc = global.document;
    /** @type {HTMLElement | null} */
    var root = null;
    /** `doc|id` → true; survives rebuilds. @type {Record<string, boolean>} */
    var collapsed = {};
    /** Per document: the treeitem holding tabindex 0 (roving), `doc|id`. @type {Record<string, string>} */
    var current = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {any} row @param {Record<string, any>} byId */
    function titleOf(row, byId) {
        var type = S.boot.types && S.boot.types[row.type];
        var holder = row.type === 'layout.stack' ? byId[row.parent] : null;
        var title = S.store.get().labels[row.id] || (type && type.label) || row.type;
        var variant = row.variant && row.variant !== 'default' && type && type.variants ? type.variants[row.variant] : '';
        var twin = Object.keys(byId).some(function (id) { return byId[id] !== row && byId[id].type === row.type && X.onScreen(byId[id]); });

        // A stack right under a row is what the user made by dropping a block beside another.
        if (holder && holder.type === 'layout.row') return S.t('groups.column');

        // Two blocks of one type in a zone (a balance for members and one for guests) differ by their variant.
        return variant && twin ? title + ' · ' + variant : title;
    }

    /**
     * `li[role=treeitem]` owns its row and its child `ul[role=group]`; the eye is a pointer shortcut
     * for the row's `H` key, so it stays out of the tab order and the accessibility tree.
     * @param {StudioDocKey} key @param {any} row @param {number} level @param {Record<string, any>} byId
     */
    function node(key, row, level, byId) {
        var item = h('li', 'studio-tree__node');
        var line = h('div', 'studio-tree__row');
        var label = h('span', 'studio-tree__item');
        var title = h('span', 'studio-tree__title', titleOf(row, byId));
        var caret = h('span', 'studio-tree__caret');
        var eye = h('button', 'studio-tree__eye');
        var kids = (row.children || []).map(function (/** @type {string} */ id) { return byId[id]; }).filter(Boolean);
        var name = key + '|' + row.id;
        var open = !collapsed[name];

        title.id = 'studio-tree-' + (key + '-' + row.id).replace(/[^a-z0-9_-]/gi, '-');
        item.setAttribute('role', 'treeitem');
        item.setAttribute('aria-level', String(level));
        item.setAttribute('aria-labelledby', title.id);
        item.setAttribute('aria-keyshortcuts', 'H');
        item.setAttribute('tabindex', '-1');
        item.dataset.doc = key;
        item.dataset.id = row.id;
        if (kids.length) item.setAttribute('aria-expanded', open ? 'true' : 'false');
        line.style.setProperty('--level', String(level - 1));
        line.dataset.id = row.id;
        line.draggable = !row.system;
        if (!row.system) line.appendChild(S.icon('drag')).classList.add('studio-tree__grip');
        caret.setAttribute('aria-hidden', 'true');
        if (kids.length) caret.appendChild(S.icon('chevron'));
        line.appendChild(caret);

        label.appendChild(S.icon('type:' + row.type)).classList.add('studio-tree__icon');
        label.appendChild(title);
        if (row.hidden) {
            var muted = h('span', 'chip chip--soft chip--default chip--sm studio-tree__muted');

            muted.appendChild(h('span', 'chip__label', S.t('groups.hidden')));
            muted.id = title.id + '-hidden';
            label.appendChild(muted);
            item.setAttribute('aria-labelledby', title.id + ' ' + muted.id);
        }
        line.appendChild(label);

        eye.setAttribute('type', 'button');
        eye.setAttribute('tabindex', '-1');
        eye.setAttribute('aria-hidden', 'true');
        eye.setAttribute('data-tooltip', S.controls.keys(S.t(row.hidden ? 'tip.show' : 'tip.hide')));
        eye.dataset.action = 'toggle';
        eye.appendChild(S.icon(row.hidden ? 'hide' : 'show'));
        if (row.hidden) line.classList.add('is-hidden');
        line.appendChild(eye);

        item.appendChild(line);
        if (kids.length) {
            var group = list(key, row.id, kids, level + 1, byId);

            group.setAttribute('role', 'group');
            group.hidden = !open;
            item.appendChild(group);
        }

        return item;
    }

    /** @param {StudioDocKey} key @param {string} parent @param {any[]} rows @param {number} level @param {Record<string, any>} byId */
    function list(key, parent, rows, level, byId) {
        var ul = h('ul', 'studio-tree__list');

        rows.forEach(function (row) { ul.appendChild(node(key, row, level, byId)); });
        if (S.boot.can && S.boot.can.edit && S.structureDrag) S.structureDrag.bind(ul, key, parent);

        return ul;
    }

    /** @param {StudioDocKey} key @param {boolean} [opened] a zone opened from the Site tab: its head leads back */
    function group(key, opened) {
        var record = S.store.doc(key);
        var blocks = record ? record.blocks.filter(X.onScreen) : [];
        var section = h('section', 'studio-tree__group');
        var head = h('header', 'studio-tree__head');
        var heading = h('h3', 'studio-tree__heading', X.label(key));
        var page = key.indexOf('page:') === 0;
        var top = X.roots(blocks);
        /** @type {Record<string, any>} */
        var byId = {};

        heading.id = 'studio-tree-' + key.replace(/[^a-z0-9_-]/gi, '-');
        if (opened) {
            var back = h('button', 'button button--ghost button--sm button--icon-only studio-tree__back');

            back.setAttribute('type', 'button');
            back.setAttribute('aria-label', S.t('groups.back'));
            back.dataset.back = '';
            back.appendChild(S.icon('back'));
            head.append(back, heading);
        } else head.append(S.icon(page || S.foreignInserts.mine(key) ? 'page' : 'frame'), heading);
        if (blocks.length) head.appendChild(h('span', 'studio-tree__count', String(blocks.length)));
        section.appendChild(head);
        blocks.forEach(function (/** @type {any} */ row) { byId[row.id] = row; });
        if (!record) {
            if (S.store.get().unread[key]) section.append.apply(section, S.ops.unread(key, 'studio-tree__empty'));

            return section;
        }
        if (top.length) {
            var tree = list(key, '', top, 1, byId);

            if (top.some(function (row) { return row.region; })) X.captions(tree);
            tree.setAttribute('role', 'tree');
            tree.dataset.doc = key;
            tree.setAttribute('aria-labelledby', heading.id);
            section.appendChild(tree);
        } else {
            section.appendChild(h('p', 'studio-tree__empty', S.t(page ? 'groups.empty_page' : 'groups.empty')));
            section.classList.toggle('is-empty-page', page);
        }
        if (S.boot.can && S.boot.can.edit && (!S.foreignInserts.mine(key) || S.foreignInserts.points().length)) {
            var add = h('button', 'button button--sm studio-tree__add ' + (page && !blocks.length ? 'button--secondary' : 'button--ghost'));

            add.setAttribute('type', 'button');
            add.dataset.add = key;
            add.appendChild(S.icon('plus'));
            add.appendChild(h('span', '', S.t('groups.add')));
            section.appendChild(add);
        }

        return section;
    }

    /** @param {Element | null} scope @param {boolean} [shown] @returns {HTMLElement[]} */
    function items(scope, shown) {
        var all = scope ? Array.prototype.slice.call(scope.querySelectorAll('[role="treeitem"]')) : [];

        // By aria-expanded, not [hidden]: a group is still visible while it animates closed.
        return shown ? all.filter(function (/** @type {HTMLElement} */ el) { return !(el.parentElement && el.parentElement.closest('[aria-expanded="false"]')); }) : all;
    }

    /** `doc|id` of a treeitem itself, or of the row under a pointer/click target. @param {Element} el */
    function nameOf(el) {
        var row = el.closest('.studio-tree__row');
        var item = /** @type {HTMLElement | null} */ (el.getAttribute('role') === 'treeitem' ? el : row && row.parentElement);

        return item ? item.dataset.doc + '|' + item.dataset.id : '';
    }

    /** Selection, hover and one roving tab stop per tree: attributes only. */
    function mark() {
        var state = S.store.get();
        var sel = state.selection ? state.selection.doc + '|' + state.selection.id : '';
        var hov = state.hover ? state.hover.doc + '|' + state.hover.id : '';

        if (!root) return;
        root.querySelectorAll('.studio-tree__site').forEach(function (row) { row.classList.toggle('is-selected', sel === row.getAttribute('data-studio-node') + '|'); });
        root.querySelectorAll('[role="tree"]').forEach(function (tree) {
            var key = /** @type {HTMLElement} */ (tree).dataset.doc || '';
            var shown = items(tree, true);
            var has = function (/** @type {string} */ name) { return shown.some(function (el) { return nameOf(el) === name; }); };

            if (!has(current[key])) current[key] = has(sel) ? sel : shown[0] ? nameOf(shown[0]) : '';
            items(tree).forEach(function (el) {
                var name = nameOf(el);
                var line = /** @type {HTMLElement} */ (el.firstElementChild);

                el.setAttribute('aria-selected', name === sel ? 'true' : 'false');
                el.setAttribute('tabindex', name === current[key] ? '0' : '-1');
                line.classList.toggle('is-selected', name === sel);
                line.classList.toggle('is-hover', name === hov);
            });
        });
    }

    /** The block selected last: its row comes into view when the list is back. @type {{ doc: StudioDocKey, id: string } | null} */
    var last = null;
    /** The tab the tree shows; any other panel keeps the last one. */
    var scope = S.store.get().panel === 'site' ? 'site' : 'structure';
    /** The zone opened on the Site tab ('' = the zone list). @type {StudioDocKey | ''} */
    var opened = '';

    /**
     * Documents of the open tab. The theme renders the sidebar zone in both layouts; with top navigation it is not on screen.
     * @param {StudioDocKey} key
     */
    function shown(key) {
        if (S.foreign.pageScoped(key) !== (scope === 'structure')) return false;

        return key !== 'zone:shell.sidebar' || X.frame()['header.layout'] !== 'top';
    }

    /** Documents loaded at the last render: a newly loaded one is first paint, not a move. */
    var loaded = '';

    /** @param {boolean} [moved] a document changed (reorder, insert, remove): rows travel to their new place */
    function render(moved) {
        var active = doc.activeElement;
        var focused = root && active && root.contains(active) ? nameOf(active) : '';
        var docs = S.store.get().order.filter(function (/** @type {StudioDocKey} */ key) { return !!S.store.doc(key); }).join();
        if (!root) return;
        var tree = root;

        var paint = function () {
            var keys = S.store.get().order.filter(shown);
            var parts = scope !== 'site' ? (S.foreign.active && !S.boot.page ? [S.foreign.explainer()] : []).concat(keys.map(function (/** @type {StudioDocKey} */ key) { return group(key); }))
                : opened && keys.indexOf(opened) !== -1 ? [group(opened, true)]
                : [X.zones(keys)].concat(X.code());

            tree.replaceChildren.apply(tree, parts);
            mark();
        };

        if (moved && docs === loaded) S.motion.flip(tree, 'li[role="treeitem"]', nameOf, paint);
        else paint();
        loaded = docs;
        items(root).forEach(function (el) { if (focused && nameOf(el) === focused) el.focus(); });
    }

    /** @param {string} name */
    function split(name) {
        var at = name.lastIndexOf('|');

        return { doc: name.slice(0, at), id: name.slice(at + 1) };
    }

    /** @param {Event} event */
    function onClick(event) {
        var target = /** @type {HTMLElement} */ (event.target);
        var add = /** @type {HTMLElement | null} */ (target.closest('[data-add]'));
        var name = nameOf(target);

        var zone = /** @type {HTMLElement | null} */ (target.closest('[data-open]'));

        if (add && S.palette) {
            var into = S.foreignInserts.mine(add.dataset.add || '') ? S.foreignInserts.place(S.foreignInserts.points().length - 1) : { doc: add.dataset.add || '', parent: '' };

            return S.palette.open(into);
        }
        if (zone) return open(/** @type {StudioDocKey} */ (zone.dataset.open || ''));
        if (target.closest('[data-back]')) return open('');
        if (!name) return;
        var at = split(name);

        if (target.closest('[data-action="toggle"]')) return void S.app.act(at.doc, at.id, 'toggle');
        if (target.closest('.studio-tree__caret')) return toggle(name);
        current[at.doc] = name;
        S.app.select(at.doc, at.id, true);
    }

    /** Into a zone or back to the zone list; keyboard focus lands on the back button or on the zone left. @param {StudioDocKey | ''} key */
    function open(key) {
        var from = opened;
        var had = !!root && root.contains(doc.activeElement);

        opened = key;
        render();
        if (!root) return;
        S.motion.stagger(root.querySelectorAll('.studio-tree__row, .studio-tree__site'));
        var focus = /** @type {HTMLElement | null} */ (key ? root.querySelector('[data-back]') : root.querySelector('[data-open="' + CSS.escape(from) + '"]'));

        if (had && focus) focus.focus({ preventScroll: true });
    }

    /** @param {string} name @param {boolean} [open] */
    function toggle(name, open) {
        var at = split(name);
        var item = root && root.querySelector('[role="treeitem"][data-doc="' + CSS.escape(at.doc) + '"][data-id="' + CSS.escape(at.id) + '"]');
        var kids = item && /** @type {HTMLElement | null} */ (item.querySelector(':scope > [role="group"]'));

        collapsed[name] = open === undefined ? !collapsed[name] : !open;
        if (!item || !kids) return render();
        item.setAttribute('aria-expanded', collapsed[name] ? 'false' : 'true');
        S.motion.toggle(kids, !collapsed[name]);
        mark();
    }

    /** @param {HTMLElement} el */
    function focusItem(el) {
        current[el.dataset.doc || ''] = nameOf(el);
        mark();
        el.focus();
    }

    /** @param {Event} event */
    function onHover(event) {
        var name = event.type === 'pointerover' ? nameOf(/** @type {HTMLElement} */ (event.target)) : '';
        var hov = S.store.get().hover;
        var related = /** @type {PointerEvent} */ (event).relatedTarget;

        if (event.type === 'pointerout' && related instanceof Element && root && root.contains(related) && nameOf(related)) return;
        if ((hov ? hov.doc + '|' + hov.id : '') === name) return;
        S.store.set({ hover: name ? split(name) : null });
    }

    /** @param {HTMLElement} host */
    function mount(host) {
        root = h('div', 'studio-tree');
        host.replaceChildren(root);
        root.addEventListener('click', onClick);
        S.structureKeys.bind(root, { items: items, nameOf: nameOf, split: split, toggle: toggle, focusItem: focusItem });
        root.addEventListener('pointerover', onHover);
        root.addEventListener('pointerout', onHover);
        S.store.on('docs', function () { render(true); });
        ['order', 'labels', 'frame', 'unread'].forEach(function (name) { S.store.on(name, function () { render(); }); });
        // A zone block selected on the canvas: back from the inspector lands inside that zone.
        S.store.on('selection', function (state) {
            var sel = state.selection;

            if (sel && sel.id) last = sel;

            if (!sel || sel.doc.indexOf('zone:') !== 0 || sel.doc === opened) return;
            opened = sel.doc;
            if (scope === 'site') render();
        });
        ['selection', 'hover'].forEach(function (name) { S.store.on(name, mark); });
        S.store.on('panel', function (state) {
            if (state.panel !== 'structure' && state.panel !== 'site') return;
            if (state.panel !== scope) {
                scope = state.panel;
                render();
            }
            // Back from a block's settings: its row is on screen, wherever the list was scrolled.
            var row = last && root ? root.querySelector('[role="treeitem"][data-doc="' + CSS.escape(last.doc) + '"][data-id="' + CSS.escape(last.id) + '"] > .studio-tree__row') : null;
            // After the panel route has shown the list.
            if (row) global.requestAnimationFrame(function () { /** @type {Element} */ (row).scrollIntoView({ block: 'nearest' }); });
        });
        render();
    }

    /** @param {StudioDocKey} key @param {string} id */
    function focus(key, id) {
        var item = /** @type {HTMLElement | null} */ (root && root.querySelector('[role="treeitem"][data-doc="' + CSS.escape(key) + '"][data-id="' + CSS.escape(id) + '"]'));

        if (item) focusItem(item);

        // A row inside a collapsed group cannot take focus.
        return !!item && doc.activeElement === item;
    }

    S.structure = { mount: mount, focus: focus };
})(window);
