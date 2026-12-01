// @ts-check
/**
 * «Add block»: a mode of the left panel. A list of blocks for the target place (the canvas marks it), a preview
 * card for the highlighted row, insert by click / Enter (the list stays for the next one, Shift opens the new block's settings) or by dragging
 * a row onto the canvas.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.palette) return;

    var doc = global.document;
    var boot = /** @type {StudioBootData} */ (S.boot || {});
    var SHELL = 'zone:shell.';
    // A drop is posted by the canvas after the shell's `dragend`: the dragged row stays known this long.
    var DROP_MS = 2000;
    var LINGER = 220;

    /** @type {Array<{type: string, preset: string, variant: string, label: string, hint: string, category: string, search: string, el: HTMLElement}>} */
    var rows = [];
    var source = /** @type {any[] | null} */ (null);
    var size = -1;
    /** @type {{ doc: StudioDocKey, parent: string, after: string, before: string } | null} */
    var at = null;
    /** @type {string[] | null} child types the target parent accepts; null = no limit */
    var accepts = null;
    var waiting = false;
    var adding = false;
    /** The row just inserted by the pointer: its card stays away until the pointer leaves the row. */
    var quiet = /** @type {any} */ (null);
    var asked = 0;
    var active = /** @type {any} */ (null);
    var view = /** @type {any} */ (null);
    var back = '';
    /** @type {string[]} the recent rows as of opening: the list does not shuffle under the pointer between inserts */
    var recents = [];
    var blocked = '';
    var opener = /** @type {Element | null} */ (null);
    var dragged = /** @type {{ row: any, until: number } | null} */ (null);
    var hooked = false;

    function keyOf(/** @type {any} */ row) {
        return row.type + '|' + row.preset + '|' + row.variant;
    }

    /** Section::acceptsChild on the client: `*`, the exact type, or `prefix.*`. @param {string} type */
    function allowed(type) {
        return !accepts || accepts.some(function (pattern) {
            return pattern === '*' || pattern === type || (/\.\*$/.test(pattern) && type.indexOf(pattern.slice(0, -1)) === 0);
        });
    }

    /** @param {any} row @param {string} key */
    function zoned(row, key) {
        var shell = row.category === 'shell' || ((boot.types || {})[row.type] || {}).category === 'shell';

        return !shell || String(key).indexOf(SHELL) === 0;
    }

    /** @param {any} row */
    function fits(row) {
        return !!at && zoned(row, at.doc) && allowed(row.type);
    }

    function needle() {
        return view ? view.input.value.trim() : '';
    }

    function visible() {
        var text = needle();

        if (waiting) return [];
        var found = rows.filter(function (row) { return fits(row) && (!text || S.paletteFind.matches(row.search, text)); });
        /** @param {any} row */
        var named = function (row) { return S.paletteFind.matches(row.label, text); };

        // A block named by the query comes before one that only mentions it in its description.
        return text ? found.filter(named).concat(found.filter(function (row) { return !named(row); })) : found;
    }

    /** Search: one flat list. Otherwise recently added first, then the groups in BlockCatalog order. @param {any[]} list */
    function groupsOf(list) {
        var text = needle();

        if (text) return list.length ? [{ key: '', label: '', rows: list.map(function (row) { return row.el; }) }] : [];
        var recent = recents.map(function (key) { return list.find(function (row) { return keyOf(row) === key; }); }).filter(Boolean);
        var groups = recent.length ? [{ key: 'recent', label: S.t('palette.recent'), rows: recent }] : [];

        Object.keys(boot.categories || {}).forEach(function (key) {
            var own = list.filter(function (row) { return row.category === key && recent.indexOf(row) === -1; });

            if (own.length) groups.push({ key: key, label: (boot.categories || {})[key], rows: own });
        });

        return groups.map(function (group) { return { key: group.key, label: group.label, rows: group.rows.map(function (row) { return row.el; }) }; });
    }

    /** @param {any} row @param {'hover' | 'key' | 'list'} how */
    function highlight(row, how) {
        view.list.querySelectorAll('[aria-selected="true"]').forEach(function (/** @type {Element} */ el) { if (!row || el !== row.el) el.setAttribute('aria-selected', 'false'); });
        active = row;
        if (row) {
            row.el.setAttribute('aria-selected', 'true');
            view.input.setAttribute('aria-activedescendant', row.el.id);
            if (how === 'key') row.el.scrollIntoView({ block: 'nearest' });
        } else view.input.removeAttribute('aria-activedescendant');
        if (!row) S.palettePreview.hide(0);
        else if (how !== 'list' || S.palettePreview.isShown()) S.palettePreview.show(row, !!blocked);
    }

    function filter() {
        var list = visible();
        var text = needle();
        var bare = !waiting && !!at && !rows.some(function (row) { return zoned(row, /** @type {any} */ (at).doc); });
        var narrowed = !!accepts && accepts.indexOf('*') === -1;
        var holder = narrowed && at && at.parent ? S.store.block(at.doc, at.parent) : null;

        if (waiting) S.paletteView.skeleton();
        else S.paletteView.render(groupsOf(list), !text);
        rows.forEach(function (row) { row.el.setAttribute('aria-disabled', blocked || list.indexOf(row) === -1 ? 'true' : 'false'); });
        S.paletteView.empty(bare, !waiting && !bare && !list.length && text ? text : '');
        var none = narrowed && !waiting && !rows.some(fits);
        var name = holder && at ? S.paletteFind.nameOf(at.doc, at.parent) : '';

        S.paletteView.notices(bare ? '' : blocked, narrowed && !bare && !waiting ? S.t(none ? 'palette.only_none' : 'palette.only_some', { name: name }) : '');
        if (none) view.keys.hidden = true;
        highlight(active && list.indexOf(active) !== -1 ? active : list[0] || null, 'list');
    }

    /** @param {number} dir */
    function walk(dir) {
        var order = Array.prototype.map.call(view.list.querySelectorAll('.studio-palette__row'), function (/** @type {HTMLElement} */ el) {
            return rows[Number(el.id.split('-').pop())];
        });
        var next = order[Math.max(0, Math.min(order.length - 1, order.indexOf(active) + dir))];

        if (next) highlight(next, 'key');
    }

    /** @param {StudioDocKey} key @param {string} near */
    function regionNear(key, near) {
        if (key.indexOf(SHELL) !== 0 || !near) return Promise.resolve('');

        return S.ops.inspect(key, near).then(function (/** @type {any} */ block) { return String((block && block.settings && block.settings.region) || ''); });
    }

    function sendTarget() {
        var channel = S.app && S.app.canvas();

        if (!channel) return;
        channel.send('target', at && isOpen() && !blocked ? Object.assign({ label: S.t('palette.lands_here') }, at) : { doc: null, open: isOpen() });
    }

    /**
     * One undo step: the add, the forked variant and the neighbour's region. The list stays open and the target
     * moves after the new block, so the next one lands under it; `edit` leaves the list for the new block's settings.
     * @param {any} row @param {boolean} edit
     */
    function pick(row, edit) {
        var more = !edit;
        var target = at;
        var added = '';
        /** @param {any} prev */
        var id = function (prev) { added = added || prev.added; return added; };
        var to = after();

        if (!row || !target || adding || waiting || blocked || !zoned(row, target.doc)) return Promise.resolve(null);
        var place = target;
        adding = true;

        S.paletteFind.remember(keyOf(row));
        // The new block's settings take the panel; the list stays only if the add fails.
        if (!more) forget();

        return regionNear(place.doc, place.after || place.before || '').then(function (region) {
            var data = Object.assign({ type: row.type, preset: row.preset }, S.ops.place(place.doc, place));
            /** @type {StudioOpStep[]} */
            var steps = [{ op: 'add', data: data }];

            if (row.variant) steps.push({ op: 'variant', data: function (prev) { return { section: id(prev), variant: row.variant }; } });
            if (region) steps.push({ op: 'settings', data: function (prev) { return { section: id(prev), settings: { region: region } }; } });

            return steps.length > 1 ? S.ops.batch(place.doc, steps) : S.ops.apply(place.doc, 'add', data);
        }).then(function (/** @type {any} */ result) {
            var fresh = added || (result && result.added);

            if (!more && !(result && result.ok && fresh)) S.store.set({ panel: to });
            if (!result || !result.ok || !fresh) return result;
            if (more && isOpen()) {
                open({ doc: place.doc, after: fresh });
                quiet = row;
                S.palettePreview.hide(0);
                S.island.say({ text: S.t('palette.added', { name: row.label }), key: 'palette.added',
                    action: { label: S.t('palette.set_up'), run: function () { S.app.select(place.doc, fresh, true); } } });
            } else if (!more) S.app.select(place.doc, fresh, true);

            return result;
        }).finally(function () { adding = false; });
    }

    /** @param {string} name @param {boolean} shift */
    function key(name, shift) {
        if (name === 'Escape') close(true);
        else if (name === 'ArrowDown' || name === 'ArrowUp') walk(name === 'ArrowDown' ? 1 : -1);
        else if (name === 'Enter' && active) pick(active, shift);
        else return false;

        return true;
    }

    /** The view once, and the rows again whenever boot.palette changed since. */
    function ready() {
        view = view || S.paletteView.build({
            input: function () { active = null; filter(); },
            back: function () { close(true); },
            pick: function (/** @type {number} */ index, /** @type {boolean} */ edit) { pick(rows[index], edit); },
            hover: function (/** @type {number} */ index) {
                if (rows[index] === quiet) return;
                quiet = null;
                if (rows[index] !== active || !S.palettePreview.isShown()) highlight(rows[index], 'hover');
            },
            leave: function () { quiet = null; S.palettePreview.hide(LINGER); },
            drag: function (/** @type {number} */ index, /** @type {boolean} */ on) {
                dragged = { row: rows[index], until: on ? Infinity : Date.now() + DROP_MS };
                if (on) S.palettePreview.hide(0);
            },
        });
        var items = Array.isArray(boot.palette) ? boot.palette : [];

        if (!view || (items === source && items.length === size)) return !!view;
        source = items;
        size = items.length;
        active = null;
        var els = S.paletteView.rows(items.map(function (/** @type {any} */ item) {
            return { type: String(item.type || ''), label: String(item.label || item.type || ''), hint: String(item.hint || ''), own: item.type === 'studio.component' && !!item.preset && !!(boot.can && boot.can.css) };
        }));
        rows = items.map(function (/** @type {any} */ item, /** @type {number} */ index) {
            var row = {
                type: String(item.type || ''), preset: String(item.preset || ''), variant: String(item.variant || ''),
                label: String(item.label || item.type || ''), hint: String(item.hint || ''), category: String(item.category || ''), search: '', el: els[index],
            };

            row.search = [row.label, row.hint, row.type, String(item.keywords || '')].join(' ');

            return row;
        });

        return true;
    }

    /** Canvas messages: a reload forgets the marker; a row dropped on the page lands where it fell. */
    function hook() {
        var channel = S.app && S.app.canvas();

        if (hooked || !channel) return;
        hooked = true;
        channel.on('ready', sendTarget);
        channel.on('target-at', function (data) { S.palettePreview.line(!!data.below); });
        channel.on('target-drop', function (data) {
            var row = dragged && Date.now() < dragged.until ? dragged.row : null;

            dragged = null;
            if (!row || typeof data.doc !== 'string' || !zoned(row, data.doc)) return;
            accepts = null;
            waiting = false;
            at = { doc: data.doc, parent: String(data.parent || ''), after: String(data.after || ''), before: String(data.before || '') };
            blocked = S.paletteFind.full(at);
            if (blocked) return void filter();
            pick(row, false);
        });
    }

    function warm() {
        S.palettePreview.warm({
            pick: function (_k, edit) { pick(active, edit); },
            add: function (edit) { pick(active, edit); },
            ready: function () { if (active && S.palettePreview.isShown()) S.palettePreview.show(active, !!blocked); },
            key: function (name) { key(name, false); if (isOpen()) view.input.focus(); },
            text: function (text) {
                view.input.focus();
                view.input.value += text;
                view.input.dispatchEvent(new Event('input'));
            },
        });
    }

    /**
     * Opens the list for a place, or moves the place while it is open (the query stays).
     * @param {{ doc: StudioDocKey, after?: string, before?: string, parent?: string }} target
     */
    function open(target) {
        if (!ready() || !target || !target.doc) return;
        var was = isOpen();
        var near = target.after || target.before ? S.store.block(target.doc, target.after || target.before || '') : null;
        var parent = near ? near.parent || '' : target.parent || '';
        var ticket = ++asked;

        hook();
        warm();
        at = { doc: target.doc, parent: parent, after: target.after || '', before: target.before || '' };
        accepts = null;
        waiting = !!parent && rows.some(function (row) { return zoned(row, target.doc); });
        blocked = S.paletteFind.full(at);
        view.where.textContent = S.paletteFind.where(at);
        if (!was) {
            opener = doc.activeElement;
            back = S.store.get().panel;
            recents = S.paletteFind.recent();
            view.input.value = '';
            view.field.dataset.empty = 'true';
            active = null;
            S.store.set({ panel: 'palette' });
        }
        filter();
        sendTarget();
        (rows.some(function (row) { return zoned(row, target.doc); }) ? view.input : view.action).focus({ preventScroll: true });
        if (!waiting) return;
        S.ops.inspect(target.doc, parent).then(function (/** @type {any} */ block) {
            if (ticket !== asked) return;
            waiting = false;
            accepts = block && Array.isArray(block.accepts) ? block.accepts : [];
            filter();
        });
    }

    function isOpen() {
        return !!at && S.store.get().panel === 'palette';
    }

    /** Leaves the mode: the marker and the card go; `restore` puts focus back where the picker was opened from. */
    function forget() {
        at = null;
        asked++;
        S.palettePreview.hide(0);
        sendTarget();
    }

    /** The panel the picker was opened over (the inspector only while its block is still selected). */
    function after() {
        return back === 'inspector' && !S.store.get().selection ? (boot.page || boot.foreign ? 'structure' : 'site') : back || 'structure';
    }

    /** Idempotent: Esc reaches both this file and studio-keys.js. @param {boolean} [restore] */
    function close(restore) {
        if (!isOpen()) return;
        var to = after();

        forget();
        S.store.set({ panel: to });
        if (restore && opener instanceof HTMLElement && opener.isConnected && !opener.closest('[hidden]')) opener.focus({ preventScroll: true });
        opener = null;
    }

    // Another panel took over (a block picked on the canvas, a rail tab): the mode ends with it.
    S.store.on('panel', function (state) {
        if (at && state.panel !== 'palette') forget();
    });

    // An undo or a delete elsewhere may take the block the target names: fall back to the parent's end, or on a page
    // Studio does not own (no «end» there) to the nearest place the section still has.
    S.store.on('docs', function () {
        if (!isOpen() || !at) return;
        var own = S.foreignInserts.mine(at.doc);
        var gone = own ? !S.foreignInserts.holds(at) : (at.after && !S.store.block(at.doc, at.after)) || (at.before && !S.store.block(at.doc, at.before));
        var near = gone && own ? S.foreignInserts.nearest(at) : null;

        if (near) open(near);
        else if (gone && !own) open({ doc: at.doc, parent: at.parent && S.store.block(at.doc, at.parent) ? at.parent : '' });
        else if (S.paletteFind.full(at) !== blocked) {
            blocked = S.paletteFind.full(at);
            filter();
            sendTarget();
        }
    });

    doc.addEventListener('keydown', function (event) {
        var target = /** @type {HTMLElement} */ (event.target);

        if (!isOpen() || event.metaKey || event.ctrlKey || event.altKey || doc.querySelector('dialog[open], [popover]:popover-open:not([data-toast-region]):not([data-studio-hint-surface])')) return;
        if (target !== view.input && (/^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName) || target.isContentEditable)) return;
        if (event.key === 'Enter' && target !== view.input && target.closest('button, a')) return;
        if (key(event.key, event.shiftKey)) {
            event.preventDefault();
            event.stopPropagation();
        } else if (target !== view.input && event.key.length === 1 && event.key !== ' ') {
            // Typed anywhere in the shell: the letter goes on into the search field.
            view.input.focus();
        }
    }, true);

    ['pointerover', 'focusin'].forEach(function (name) {
        doc.addEventListener(name, function (event) {
            if (event.target instanceof Element && event.target.closest('[data-add]') && ready()) warm();
        }, { passive: true });
    });

    S.palette = { open: open, close: function () { close(true); }, isOpen: isOpen, refresh: function () { if (isOpen() && ready()) filter(); } };
})(window);
