// @ts-check
/**
 * Editor state and named subscriptions. Replace objects to notify, never mutate them in place.
 * Inspector payloads are stamped with the document revision they were read at; a stale stamp is a miss.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.store) return;

    var boot = S.boot || {};
    var zones = Array.isArray(boot.zones) ? boot.zones : [];

    /** @type {StudioStoreState} */
    var state = {
        docs: {},
        // A page Studio does not own keeps the Page tab: its own blocks are the `insert:page` document.
        order: zones.map(function (/** @type {any} */ zone) { return 'zone:' + zone.key; }).concat(boot.page ? ['page:' + boot.page.id] : boot.foreign ? ['insert:page'] : []),
        selection: null,
        hover: null,
        panel: boot.page || boot.foreign ? 'structure' : 'site',
        tab: 'settings',
        device: (boot.devices || [])[0] || 0,
        layers: Object.assign({}, boot.revisions || {}),
        pending: boot.pending || { count: 0, label: '' },
        status: 'idle',
        // Text fields whose edit still waits for its debounce.
        typing: 0,
        // Code drafts typed but not saved, by panel.
        drafts: {},
        history: { undo: 0, redo: 0 },
        // Instance titles by block id, read from the canvas DOM (bridge `labels`).
        labels: {},
        mode: 'manual',
        aiBusy: false,
        // Document edits queued or parked, not yet answered by the server.
        unsent: 0,
        // Documents whose last read brought nothing, by key.
        unread: {},
    };
    /** @type {Record<string, Array<(state: any) => void>>} */
    var subs = {};
    /** @type {Record<string, { revision: number, block: any }>} */
    var cache = {};

    /** @param {string} name */
    function emit(name) {
        (subs[name] || []).slice().forEach(function (fn) { fn(state); });
    }

    /** @param {Record<string, unknown>} patch */
    function set(patch) {
        var changed = Object.keys(patch).filter(function (key) { return state[key] !== patch[key]; });

        if (!changed.length) return;
        Object.assign(state, patch);
        changed.forEach(emit);
        emit('*');
    }

    /** @param {string} name @param {(state: any) => void} fn */
    function on(name, fn) {
        (subs[name] = subs[name] || []).push(fn);

        return function () {
            subs[name] = (subs[name] || []).filter(function (other) { return other !== fn; });
        };
    }

    /** @param {StudioDocKey} key */
    function doc(key) {
        return state.docs[key] || null;
    }

    /** @param {StudioDocKey} key */
    function labelOf(key) {
        var zone = key.indexOf('zone:') === 0 ? zones.find(function (/** @type {any} */ z) { return 'zone:' + z.key === key; }) : null;

        if (key.indexOf('zone:') === 0) return zone ? zone.label : key.slice(5);
        if (key.indexOf('insert:') === 0) return S.t('foreign.yours');

        return S.t('groups.page');
    }

    /** @param {StudioDocKey} key @param {any} payload */
    function putDoc(key, payload) {
        var zone = key.indexOf('zone:') === 0 ? key.slice(5) : '';
        var docs = Object.assign({}, state.docs);

        docs[key] = {
            key: key,
            target: zone ? { zone: zone } : { page: Number(key.slice(5)) },
            label: labelOf(key),
            name: payload.name || '',
            revision: payload.revision,
            dirty: !!payload.dirty,
            published: !!payload.published,
            changes: payload.changes || null,
            time: payload.time || '',
            blocks: Array.isArray(payload.blocks) ? payload.blocks : [],
        };
        set({ docs: docs });
        unread(key, false);
    }

    /** @param {string} name @param {string} key @param {boolean} on */
    function flag(name, key, on) {
        if (!!state[name][key] === on) return;
        var next = Object.assign({}, state[name]);

        if (on) next[key] = true;
        else delete next[key];
        set({ [name]: next });
    }

    /** @param {StudioDocKey} key @param {boolean} on */
    function unread(key, on) {
        flag('unread', key, on);
    }

    /** @param {StudioDocKey} key @param {string} id */
    function block(key, id) {
        var record = doc(key);

        return (record && record.blocks.find(function (/** @type {any} */ row) { return row.id === id; })) || null;
    }

    /** @param {StudioDocKey} key @param {string} id */
    function cached(key, id) {
        var hit = cache[key + '/' + id];
        var record = doc(key);

        return hit && record && hit.revision === record.revision ? hit.block : null;
    }

    /** @param {StudioDocKey} key @param {string} id @param {number} revision @param {any} payload */
    function remember(key, id, revision, payload) {
        cache[key + '/' + id] = { revision: revision, block: payload };
    }

    /**
     * After an op that touched one block, the other payloads of that document are still true:
     * restamp them to the new revision, drop the touched one.
     * @param {StudioDocKey} key @param {number} from @param {number} to @param {string} touched
     */
    function carry(key, from, to, touched) {
        Object.keys(cache).forEach(function (name) {
            if (name.indexOf(key + '/') !== 0) return;
            if (name === key + '/' + touched || cache[name].revision !== from) delete cache[name];
            else cache[name].revision = to;
        });
    }

    /** Drop every payload, e.g. after the blocks layer (variants, templates) changed. */
    function forget() {
        cache = {};
    }

    S.store = {
        get: function () { return state; },
        set: set,
        on: on,
        doc: doc,
        putDoc: putDoc,
        block: block,
        cached: cached,
        remember: remember,
        carry: carry,
        forget: forget,
        draft: function (/** @type {string} */ name, /** @type {boolean} */ on) { flag('drafts', name, on); },
        unread: unread,
    };
})(window);
