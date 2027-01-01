// @ts-check
/**
 * Content ops per document (`page:<id>` / `zone:<key>`): one serial queue per document so
 * revisions chain, the answer goes to the store, the canvas repaints, history gets the
 * revision pair. Also the inspector's `block` reads and the publish badge refresh.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.ops) return;

    // Ops that leave every other block's inspector payload as it was (only `section` changes).
    var LOCAL = ['toggle', 'settings', 'axis', 'axis-reset', 'variant', 'preset', 'visibility', 'css', 'motion', 'remove', 'duplicate', 'add', 'meta'];
    var PENDING_DELAY = 800;
    /** @type {Record<string, Promise<any>>} */
    var queues = {};
    /** @type {ReturnType<typeof setTimeout> | null} */
    var pendingTimer = null;

    /** @param {StudioDocKey} key @returns {StudioTarget} */
    function targetOf(key) {
        return key.indexOf('zone:') === 0 ? { zone: key.slice(5) } : { page: Number(key.slice(5)) };
    }

    /** @param {StudioTarget} target @returns {StudioDocKey} */
    function keyOf(target) {
        return target.zone ? 'zone:' + target.zone : 'page:' + target.page;
    }

    /** @template T @param {StudioDocKey} key @param {() => Promise<T>} job @returns {Promise<T>} */
    function enqueue(key, job) {
        var next = (queues[key] || Promise.resolve()).then(job, job);

        queues[key] = next.catch(function () {});

        return next;
    }

    /** An edit counts as unsent from its queueing to its answer, so «offline» can say how many wait. @template T @param {Promise<T>} work */
    function counted(work) {
        S.store.set({ unsent: S.store.get().unsent + 1 });

        return work.finally(function () { S.store.set({ unsent: S.store.get().unsent - 1 }); });
    }

    /** Includes ops queued while waiting. @returns {Promise<void>} */
    function idle() {
        var tails = Object.keys(queues).map(function (key) { return queues[key]; });

        return Promise.all(tails).then(function () {
            var moved = Object.keys(queues).some(function (key, index) { return queues[key] !== tails[index]; }) || Object.keys(queues).length !== tails.length;

            return moved ? idle() : undefined;
        });
    }

    /** First block id the new outline has and the old one did not (add, duplicate, paste). */
    function added(/** @type {any} */ before, /** @type {any} */ state) {
        var known = ((before && before.blocks) || []).map(function (/** @type {any} */ row) { return row.id; });
        var fresh = ((state && state.blocks) || []).find(function (/** @type {any} */ row) { return known.indexOf(row.id) === -1; });

        return fresh ? fresh.id : null;
    }

    /** The owner's blocks on a page Studio does not own: a layer, not a document (studio-foreign-inserts.js). @param {StudioDocKey} key */
    function foreign(key) {
        return !!S.foreignInserts && S.foreignInserts.mine(key);
    }

    function repaint(/** @type {StudioDocKey} */ key) {
        var canvas = S.app && S.app.canvas ? S.app.canvas() : null;

        if (foreign(key)) return;
        if (canvas) canvas.send('repaint', { doc: key });
    }

    /** @param {string} [only] a CSS selector: only the documents showing a match repaint (what a template or a component changed) */
    function repaintAll(only) {
        var canvas = S.app && S.app.canvas ? S.app.canvas() : null;
        var docs = S.store.get().order.filter(function (/** @type {StudioDocKey} */ key) { return !foreign(key); });

        if (canvas && docs.length) canvas.send('repaint', only ? { docs: docs, only: only } : { docs: docs });
    }

    /** Publish badge: the server counts layers + pages, only the shell knows its dirty zones. */
    function refreshPending() {
        if (pendingTimer) clearTimeout(pendingTimer);
        pendingTimer = setTimeout(function () {
            var docs = S.store.get().docs;
            var extra = Object.keys(docs).filter(function (key) { return key.indexOf('zone:') === 0 && docs[key].dirty; }).length;

            pendingTimer = null;
            S.wire.call('studio.site', 'status', { extra: extra }).then(function (answer) {
                var state = answer.events['studio:site.state'];

                if (state && typeof state.count === 'number') {
                    S.store.set({ pending: { count: state.count, label: state.label || '' }, layers: Object.assign({}, S.store.get().layers, state.revisions || {}) });
                }
            });
        }, PENDING_DELAY);
    }

    /**
     * A content answer: store the state (also the fresh one a stale/failed op carries), repaint.
     * @param {StudioDocKey} key @param {StudioWireAnswer} answer
     */
    function absorb(key, answer) {
        var state = answer.events['studio:content.state'];

        if (state && typeof state.revision === 'number') S.store.putDoc(key, state);
        if (answer.ok || answer.status === 'stale') repaint(key);
        if (answer.ok) refreshPending();

        return state || null;
    }

    /** Client toast only when the server sent none for this answer. @param {StudioWireAnswer} answer @param {string} text */
    function warn(answer, text) {
        if (!answer.events['flute:toast']) S.wire.toast(S.t(text), 'warning');
    }

    /**
     * One op against the document as it stands; runs inside the document's queue. An op refused as stale
     * is sent once more on the fresh revision: a field patch merges with what the other editor saved.
     * @param {StudioDocKey} key @param {string} op @param {Record<string, unknown> | undefined} data @param {boolean} record @param {boolean} [again]
     * @returns {Promise<any>}
     */
    function send(key, op, data, record, again) {
        var before = S.store.doc(key);
        var from = before ? before.revision : 0;
        var section = String((data && data.section) || '');

        if (S.pageDelete && S.pageDelete.gone(key)) return Promise.resolve({ ok: false, status: 'gone' });

        return S.sync.deliver(function () {
            return S.wire.call('studio.content', 'op', Object.assign({ op: op, revision: from }, targetOf(key), data || {}), { hush: ['stale', 'failed'] });
        }).then(function (answer) {
            var state = absorb(key, answer);

            if (answer.ok && state) {
                if (LOCAL.indexOf(op) !== -1) S.store.carry(key, from, state.revision, section);
                if (record) S.history.push({ kind: 'doc', doc: key, before: from, after: state.revision });
            }
            if (answer.status === 'stale' || answer.status === 'failed') {
                var kept = !section || !state || !!S.store.block(key, section);

                if (answer.status === 'stale' && !again && state && kept) return send(key, op, data, record, true);
                if (!kept) repaint(key);
                if (!kept) S.wire.toast(S.t('status.block_gone'), 'warning');
                else if (answer.status === 'stale') S.wire.toast(S.t('status.stale'), 'warning');
                else S.wire.toast(String((state && state.message) || S.t('status.failed')), 'error');
            }

            return Object.assign({}, state || {}, { ok: answer.ok, status: answer.status, from: from, added: answer.ok ? added(before, state) : null });
        });
    }

    /** While AI works, or while the canvas shows a translation (an op would write its words into the original). */
    function refused() {
        var why = S.store.get().aiBusy ? 'ai.busy' : S.translate && S.translate.locale ? 'lang.locked' : '';

        if (why) warn({ ok: false, status: 'busy', events: {} }, why);

        return why !== '';
    }

    /** @param {StudioDocKey} key @param {string} op @param {Record<string, unknown>} [data] @param {{record?: boolean}} [opts] */
    function apply(key, op, data, opts) {
        if (refused()) return Promise.resolve({ ok: false, status: 'busy', events: {} });
        var record = !opts || opts.record !== false;

        if (foreign(key)) return counted(enqueue(key, function () { return S.foreignInserts.apply(op, data || {}); }));

        return counted(enqueue(key, function () { return send(key, op, data, record); }));
    }

    /**
     * Several ops, ONE history entry: the journal holds every revision in between. A step's `data`
     * may be a function of the previous result (e.g. `variant` on the block `add` just created).
     * The steps hold the document's queue together, so no other edit lands inside the entry.
     * @param {StudioDocKey} key @param {StudioOpStep[]} steps
     */
    function batch(key, steps) {
        if (refused()) return Promise.resolve({ ok: false, status: 'busy', events: {} });
        // An insert takes the add only: a forked look or a region is not something the layer stores.
        if (foreign(key)) return apply(key, steps[0].op, /** @type {Record<string, unknown>} */ (steps[0].data));

        return counted(enqueue(key, function () {
            /** @type {any} */
            var first = null;
            /** @type {any} */
            var done = null;

            return steps.reduce(function (chain, item) {
                return chain.then(function (/** @type {any} */ last) {
                    if (last && !last.ok) return last;

                    var data = typeof item.data === 'function' ? item.data(last) : item.data;

                    return send(key, item.op, data, false).then(function (result) {
                        if (result.ok) {
                            first = first || result;
                            done = result;
                        }

                        return result;
                    });
                });
            }, Promise.resolve(/** @type {any} */ (null))).then(function (/** @type {any} */ last) {
                if (first) S.history.push({ kind: 'doc', doc: key, before: first.from, after: done.revision });

                return last;
            });
        }));
    }

    function load(/** @type {StudioDocKey} */ key) {
        if (foreign(key)) return enqueue(key, S.foreignInserts.load);

        return enqueue(key, function () {
            if (S.pageDelete && S.pageDelete.gone(key)) return Promise.resolve(null);

            return S.wire.call('studio.content', 'state', targetOf(key)).then(function (answer) {
                var state = answer.events['studio:content.state'];

                if (state && typeof state.revision === 'number') S.store.putDoc(key, state);
                else if (!S.store.doc(key)) S.store.unread(key, true);

                return state || null;
            });
        });
    }

    /** What a panel shows in place of a document that was not read. @param {StudioDocKey} key @param {string} cls */
    function unread(key, cls) {
        var text = global.document.createElement('p');
        var again = global.document.createElement('button');

        text.className = cls;
        text.textContent = S.t('common.error');
        again.type = 'button';
        again.className = 'button button--secondary button--sm';
        again.textContent = S.t('status.retry');
        again.addEventListener('click', function () {
            again.disabled = true;
            load(key).finally(function () { again.disabled = false; });
        });

        return [text, again];
    }

    /** The server writes back revision `to` only if the draft is still at `from`. @returns {Promise<StudioWireAnswer>} */
    function rewind(/** @type {StudioDocKey} */ key, /** @type {number} */ to, /** @type {number} */ from) {
        return enqueue(key, function () {
            return S.wire.call('studio.content', 'rewind', Object.assign({ to: to, revision: from }, targetOf(key)))
                .then(function (answer) {
                    absorb(key, answer);

                    return answer;
                });
        });
    }

    /** Inspector payload of one block, from the store while the document's revision holds; queued behind ops in flight. */
    function inspect(/** @type {StudioDocKey} */ key, /** @type {string} */ id) {
        return enqueue(key, function () {
            var hit = S.store.cached(key, id);

            if (hit) return Promise.resolve(hit);
            if (foreign(key)) return S.foreignInserts.inspect(id);
            // An op queued before this read (an undo) may have taken the block out: nothing to ask for.
            if (S.store.doc(key) && !S.store.block(key, id)) return Promise.resolve(null);

            // A body, not HX-Trigger: one FAQ or rich-text block can outgrow a proxy's header buffer.
            return S.wire.fragment('studio.content', 'block', Object.assign({ section: id }, targetOf(key)))
                .then(function (/** @type {string} */ text) {
                    var answer = JSON.parse(text);

                    if (!answer || !answer.block) return null;
                    S.store.remember(key, id, answer.revision, answer.block);

                    return answer.block;
                })
                .catch(function () { return null; });
        });
    }

    /** In document order (the outline is pre-order). @param {StudioDocKey} key @param {string | null} parent */
    function siblings(key, parent) {
        var record = S.store.doc(key);

        return ((record && record.blocks) || []).filter(function (/** @type {any} */ row) { return (row.parent || '') === (parent || ''); });
    }

    /**
     * Where an `add` lands, from the canvas "+" / palette target: `after` wins (the server reads its
     * parent), else the slot `before` holds among its siblings (hidden ones count), else the end of `parent`.
     * @param {StudioDocKey} key @param {{ after?: string, before?: string, parent?: string }} at
     * @returns {Record<string, unknown>}
     */
    function place(key, at) {
        if (foreign(key)) return { after: at.after || at.before, parent: at.parent || '' };
        var row = at.before ? S.store.block(key, at.before) : null;

        if (at.after) return { after: at.after };
        if (row) return { parent: row.parent || '', index: siblings(key, row.parent).indexOf(row) };

        return { parent: at.parent || '' };
    }

    /** Style / Код saved a layer: one history entry, fresh revision in the store. */
    function layer(/** @type {string} */ name, /** @type {number} */ before, /** @type {number} */ after) {
        var layers = Object.assign({}, S.store.get().layers);

        layers[name] = after;
        S.history.push({ kind: 'layer', layer: name, before: before, after: after });
        S.store.set({ layers: layers });
        if (name === 'blocks') S.store.forget();
        refreshPending();
    }

    S.ops = {
        apply: apply,
        batch: batch,
        load: load,
        unread: unread,
        rewind: rewind,
        idle: idle,
        inspect: inspect,
        repaint: repaint,
        repaintAll: repaintAll,
        targetOf: targetOf,
        keyOf: keyOf,
        siblings: siblings,
        place: place,
        layer: layer,
        warn: warn,
    };
})(window);
