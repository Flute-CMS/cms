// @ts-check
/**
 * The owner's own blocks on a page Studio does not own: the `inserts` layer, read as ONE document `insert:page`
 * so the tree, the inspector, the picker and the canvas toolbar treat them like page blocks. The canvas reports
 * the places a block can go (`@<n>`: before the first part of the content, then after each part); `S.ops`
 * routes this document's ops here. Every write is one `inserts` layer step in the undo stack, and the canvas
 * reloads once the writes are done (inserts are spliced into the finished page, there is no fragment to repaint).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.foreignInserts) return;

    var KEY = 'insert:page';
    var SURFACE = 'studio.inserts';
    var EVENT = 'studio:inserts.state';
    var path = String((S.boot.foreign && S.boot.foreign.path) || '/');
    /** @type {{ anchor: any, position: string }[]} */
    var points = [];
    /** Insert id → the place it sits at now. @type {Record<string, number>} */
    var at = {};
    /** Insert id of each top block. @type {Record<string, string>} */
    var owners = {};
    var reloading = false;

    /** @param {any} data the canvas `foreign` message */
    function take(data) {
        points = Array.isArray(data.points) ? data.points.filter(function (/** @type {any} */ p) { return p && p.anchor && typeof p.position === 'string'; }) : [];
        at = data.at && typeof data.at === 'object' ? data.at : {};
    }

    /** What `S.palette.open` gets for a place: `before` the first part, `after` every other. @param {number} n */
    function place(n) {
        return { doc: KEY, parent: '', after: n > 0 ? '@' + n : '', before: n === 0 ? '@0' : '' };
    }

    /** @param {any} state */
    function put(state) {
        if (!state || typeof state.revision !== 'number') return null;
        owners = state.owners && typeof state.owners === 'object' ? state.owners : {};
        S.store.putDoc(KEY, state);

        return state;
    }

    function load() {
        return S.wire.call(SURFACE, 'state', { path: path }).then(function (answer) {
            var event = answer.events[EVENT];

            return put(event && event.state);
        });
    }

    function inspect(/** @type {string} */ id) {
        return S.wire.fragment(SURFACE, 'block', { path: path, section: id }).then(function (text) {
            var answer = JSON.parse(text);

            return answer && answer.block ? answer.block : null;
        }).catch(function () { return null; });
    }

    /**
     * One write against the layer; a stale answer is sent once more on the revision it carries.
     * @param {string} action @param {Record<string, unknown>} data @param {boolean} [again] @returns {Promise<any>}
     */
    function write(action, data, again) {
        var record = S.store.doc(KEY);
        var before = record ? record.revision : 0;

        return S.sync.deliver(function () {
            return S.wire.call(SURFACE, action, Object.assign({ path: path, revision: before }, data), { hush: ['stale'] });
        }).then(function (answer) {
            var event = answer.events[EVENT] || {};

            if (answer.status === 'stale' && !again) {
                return load().then(function () { return write(action, data, true); });
            }
            // A refused write repaints too: the inspector and the canvas may already show it.
            reload();
            if (!answer.ok || event.status !== 'draft') {
                if (answer.status === 'stale') S.wire.toast(S.t('status.stale'), 'warning');

                return { ok: false, status: answer.status || event.status, message: event.message || '' };
            }
            put(event.state);
            S.ops.layer('inserts', before, event.revision);

            return { ok: true, status: 'ok', revision: event.revision, added: event.node || null, from: before };
        });
    }

    /** One canvas reload once the queued writes are done, not one per write (a field sends one at every typing pause). */
    function reload() {
        if (reloading) return;
        reloading = true;
        S.ops.idle().then(function () {
            reloading = false;
            S.app.reloadCanvas();
        });
    }

    /** Up / down: the place before or after the one the insert sits at. @param {string} owner @param {number} step */
    function shift(owner, step) {
        var to = (typeof at[owner] === 'number' ? at[owner] : -1) + step;
        var point = points[to];

        return point ? write('move', { id: owner, position: point.position, anchor: JSON.stringify(point.anchor) }) : Promise.resolve({ ok: false, status: 'noop' });
    }

    /**
     * `S.ops.apply` for this document (inside its queue). The layer stores settings, place, visibility and removal;
     * looks, variants, code and copies stay with page blocks.
     * @param {string} op @param {Record<string, any>} data @returns {Promise<any>}
     */
    function apply(op, data) {
        var section = String(data.section || '');
        var top = topOf(section);
        var owner = owners[top] || '';

        if (op === 'add') {
            // `@<n>` is a place; a block id ("+" on an inserted block) means the place that block sits at.
            var near = String(data.after || '');
            var point = /^@\d+$/.test(near) ? points[Number(near.slice(1))] : owners[near] ? points[at[owners[near]]] : null;

            // Inside a container of an own block there is no place the layer can name.
            if (!point || data.parent) return refuse();
            return write('add', { type: String(data.type || ''), anchor: JSON.stringify(point.anchor), position: point.position, scope: '' }).then(function (result) {
                if (result.ok) S.island.say({ text: S.t('foreign.added'), key: 'foreign.added' });

                return result;
            });
        }
        if (op === 'settings' && owner) return write('update', { id: owner, node: section, settings: JSON.stringify(data.settings || {}) });
        if ((op === 'toggle' || op === 'remove') && owner && top === section) return write(op, { id: owner });
        if (op === 'move' && owner && top === section) {
            var list = S.ops.siblings(KEY, '');
            var from = list.findIndex(function (/** @type {any} */ row) { return row.id === section; });

            return shift(owner, Number(data.index) < from ? -1 : 1);
        }
        return refuse();
    }

    function refuse() {
        S.wire.toast(S.t('foreign.refused'), 'warning');

        return Promise.resolve({ ok: false, status: 'refused' });
    }

    /** The top block a block sits in: the layer stores, shows and moves whole inserts. @param {string} id */
    function topOf(id) {
        var row = S.store.block(KEY, id);

        while (row && row.parent) row = S.store.block(KEY, row.parent);

        return row ? row.id : id;
    }

    /**
     * The picker's line for a place, as a person sees the page: by the heading of the part beside it, else by where
     * it is in the section. Null for a target that is not a place (an own block's «+»).
     * @param {{ after?: string, before?: string }} target @returns {string | null}
     */
    function where(target) {
        var near = String(target.after || target.before || '');
        var labels = S.store.get().labels || {};

        if (!/^@\d+$/.test(near)) return null;
        var n = Number(near.slice(1));
        var next = labels['@' + (n === 0 ? 0 : n + 1)];

        if (n > 0 && labels[near]) return S.t('palette.where_after', { name: labels[near] });
        if (n === 0 && !next) return S.t('palette.where_page_top');
        if (next) return S.t('palette.where_before', { name: next });

        return S.t(n >= points.length - 1 ? 'foreign.below' : 'foreign.between');
    }

    /** The place nearest to a target the page no longer has (blocks changed while the picker was open). @param {{ after?: string, before?: string }} target */
    function nearest(target) {
        var near = String(target.after || target.before || '');
        var n = /^@\d+$/.test(near) ? Number(near.slice(1)) : typeof at[owners[near]] === 'number' ? at[owners[near]] : points.length - 1;

        return points.length ? place(Math.max(0, Math.min(n, points.length - 1))) : null;
    }

    /** A target still on the page: a place that exists, or an own top block. @param {{ after?: string, before?: string }} target */
    function holds(target) {
        var near = String(target.after || target.before || '');

        return /^@\d+$/.test(near) ? Number(near.slice(1)) < points.length : !!S.store.block(KEY, near);
    }

    S.foreignInserts = {
        key: KEY,
        take: take,
        place: place,
        where: where,
        nearest: nearest,
        holds: holds,
        points: function () { return points; },
        load: load,
        inspect: inspect,
        apply: apply,
        mine: function (/** @type {StudioDocKey} */ key) { return key === KEY; },
    };
})(window);
