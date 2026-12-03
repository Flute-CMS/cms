// @ts-check
/**
 * One undo stack for documents and layers. An entry is a revision pair; undo replays `before`
 * through the server journal (documents: studio.content/rewind, layers: studio.site/restore),
 * redo replays `after`, each comparing against the pair's other side. The client never posts a document.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.history) return;

    var LIMIT = 100;
    /** @type {StudioHistoryEntry[]} */ var undoStack = [];
    /** @type {StudioHistoryEntry[]} */ var redoStack = [];
    /** @type {Promise<any>} */ var running = Promise.resolve();

    function publish() {
        if (S.store) S.store.set({ history: { undo: undoStack.length, redo: redoStack.length } });
    }

    /** @param {StudioHistoryEntry} entry */
    function push(entry) {
        undoStack.push(entry);
        if (undoStack.length > LIMIT) undoStack.shift();
        redoStack = [];
        publish();
    }

    /** @param {StudioHistoryEntry} entry @returns {StudioHistoryEntry[]} */
    function leaves(entry) {
        return entry.kind === 'group' ? (entry.entries || []).reduce(function (all, item) { return all.concat(leaves(item)); }, /** @type {StudioHistoryEntry[]} */ ([])) : [entry];
    }

    /** @param {StudioHistoryEntry[]} entries in document order @returns {StudioHistoryEntry | null} */
    function wrap(entries) {
        return entries.length > 1 ? { kind: 'group', entries: entries } : entries[0] || null;
    }

    /** @param {StudioHistoryEntry} entry */
    function targetOf(entry) {
        return entry.kind + ':' + (entry.kind === 'doc' ? entry.doc : entry.layer);
    }

    /**
     * The replay wrote revision `now`, which holds what `to` held: every entry of that target follows,
     * so the next step of this editor's own chain compares against a revision it recorded itself.
     * @param {StudioHistoryEntry} entry @param {StudioHistoryEntry[]} peers @param {number} to @param {number} now
     */
    function advance(entry, peers, to, now) {
        var target = targetOf(entry);

        undoStack.concat(redoStack).reduce(function (all, item) { return all.concat(leaves(item)); }, peers).forEach(function (item) {
            if (targetOf(item) !== target) return;
            if (item.before === to) item.before = now;
            if (item.after === to) item.after = now;
        });
    }

    /**
     * The compare-and-set revision is the entry's own other side, never the store's: the store also
     * learns revisions other editors wrote, and replaying over those would erase their work.
     * @param {StudioHistoryEntry} entry @param {'before'|'after'} side @param {StudioHistoryEntry[]} peers
     * @returns {Promise<StudioWireAnswer>}
     */
    function one(entry, side, peers) {
        var to = /** @type {number} */ (side === 'before' ? entry.before : entry.after);
        var from = /** @type {number} */ (side === 'before' ? entry.after : entry.before);

        if (entry.kind === 'doc') {
            return S.ops.rewind(/** @type {string} */ (entry.doc), to, from).then(function (answer) {
                var state = answer.events['studio:content.state'];

                if (answer.ok && state && typeof state.revision === 'number') advance(entry, peers, to, state.revision);

                return answer;
            });
        }

        var layer = /** @type {string} */ (entry.layer);

        return S.wire.call('studio.site', 'restore', { layer: layer, to: to, revision: from })
            .then(function (answer) {
                var state = answer.events['studio:site.state'];

                if (state && state.revisions) S.store.set({ layers: Object.assign({}, S.store.get().layers, state.revisions) });
                if (answer.ok && state && state.revisions && typeof state.revisions[layer] === 'number') advance(entry, peers, to, state.revisions[layer]);
                if (answer.ok && layer === 'blocks') S.store.forget();
                if (answer.ok && S.app && S.app.layerChanged) S.app.layerChanged(layer);

                return answer;
            });
    }

    /**
     * @param {StudioHistoryEntry} entry @param {'before'|'after'} side
     * @returns {Promise<{answer: StudioWireAnswer, done: StudioHistoryEntry[], rest: StudioHistoryEntry[], failed: StudioHistoryEntry}>}
     * `done` replayed, `rest` was not tried (plus the failed one while offline), both in document order
     */
    function replay(entry, side) {
        var list = leaves(entry);
        var count = 0;

        if (side === 'before') list.reverse();

        return list.reduce(function (chain, item) {
            return chain.then(function (answer) {
                return answer.ok ? one(item, side, list).then(function (next) { if (next.ok) count++; return next; }) : answer;
            });
        }, Promise.resolve(/** @type {StudioWireAnswer} */ ({ ok: true, status: 'ok', events: {} }))).then(function (answer) {
            var order = function (/** @type {StudioHistoryEntry[]} */ part) { return side === 'before' ? part.reverse() : part; };

            return { answer: answer, done: order(list.slice(0, count)), rest: order(list.slice(answer.status === 'offline' ? count : count + 1)), failed: list[count] };
        });
    }

    /** @param {'before'|'after'} side */
    function stacks(side) {
        return side === 'before' ? { from: undoStack, to: redoStack } : { from: redoStack, to: undoStack };
    }

    /** @param {string} target */
    function drop(target) {
        var prune = function (/** @type {StudioHistoryEntry[]} */ stack) {
            return stack.reduce(function (kept, item) {
                var all = leaves(item);
                var left = all.filter(function (leaf) { return targetOf(leaf) !== target; });
                var next = left.length === all.length ? item : wrap(left);

                if (next) kept.push(next);

                return kept;
            }, /** @type {StudioHistoryEntry[]} */ ([]));
        };

        undoStack = prune(undoStack);
        redoStack = prune(redoStack);
    }

    /**
     * Waits for every op in flight (its entry is not pushed yet), then reads the stacks — at run
     * time, since a push replaces the redo array. A refused step is dropped (a gone journal cannot
     * be replayed again); the steps of a group that did replay stay redoable, the untried ones stay put.
     * @param {'before'|'after'} side
     * @returns {Promise<boolean>} whether the whole entry replayed
     */
    function step(side) {
        if (S.store.get().aiBusy) { S.ops.warn({ ok: false, status: 'busy', events: {} }, 'ai.busy'); return Promise.resolve(false); }
        running = running.then(S.ops.idle).then(function () {
            var entry = stacks(side).from.pop();

            if (!entry) return false;

            var current = entry;

            return replay(current, side).then(function (out) {
                var answer = out.answer;
                var applied = answer.ok ? current : wrap(out.done);
                // offline: the answer was lost, maybe after the server applied it; a retry then gets `stale`, which is safe
                var left = answer.ok ? null : wrap(out.rest);

                if (applied) stacks(side).to.push(applied);
                if (left) stacks(side).from.push(left);
                if (!answer.ok && answer.status !== 'offline') S.ops.warn(answer, answer.status === 'stale' ? 'status.stale' : 'status.gone');
                if (answer.status === 'stale') drop(targetOf(out.failed));
                publish();

                return answer.ok;
            });
        }).catch(function (error) {
            global.console.error(error);
            S.store.set({ status: 'error' });
            publish();

            return false;
        });

        return running;
    }

    S.history = {
        push: push,
        group: function (entries) { if (entries.length) push(entries.length === 1 ? entries[0] : { kind: 'group', entries: entries }); },
        undo: function () { return step('before'); },
        redo: function () { return step('after'); },
        // An undone step that cannot come back (files it showed are gone) leaves the redo stack — that step, not whatever is on top by now.
        dropRedo: function (entry) { redoStack = redoStack.filter(function (item) { return item !== entry; }); publish(); },
        // Page switch / version restore: the stack and the inspector payloads both belong to the old screen.
        clear: function () { undoStack = []; redoStack = []; S.store.forget(); publish(); },
        size: function () { return { undo: undoStack.length, redo: redoStack.length }; },
        top: function () { return undoStack[undoStack.length - 1] || null; },
    };
})(window);
