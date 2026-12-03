// @ts-check
/**
 * Keeps edits through a dropped connection and a second editor: an op that found no network waits and
 * is sent again once the connection is back; the documents are read again on returning to the tab or the
 * window, and every few seconds while the editor sits idle in view, so a change made elsewhere shows up.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.sync) return;

    var RETRY_MS = 5000;
    var REFRESH_GAP_MS = 10000;
    var WATCH_MS = 12000;
    /** A tab nobody has touched for this long stops asking; coming back to it reads everything again. */
    var WATCH_IDLE_MS = 600000;
    /** @type {Array<() => void>} */
    var parked = [];
    var timer = 0;
    var refreshedAt = 0;
    var activeAt = Date.now();

    function flush() {
        var jobs = parked;

        parked = [];
        global.clearTimeout(timer);
        timer = 0;
        jobs.forEach(function (job) { job(); });
    }

    function arm() {
        if (timer) return;
        timer = global.setTimeout(function () {
            timer = 0;
            if (global.navigator.onLine === false) arm();
            else flush();
        }, RETRY_MS);
    }

    /**
     * Runs a write until the server has answered it: no connection parks it, a refused CSRF token
     * (already replaced by the answer) repeats it once.
     * @param {() => Promise<StudioWireAnswer>} job @param {boolean} [renewed]
     * @returns {Promise<StudioWireAnswer>}
     */
    function deliver(job, renewed) {
        return job().then(function (answer) {
            if (answer.line === 'expired' && !renewed) return deliver(job, true);
            if (answer.line !== 'offline') return answer;

            return new Promise(function (resolve) {
                parked.push(function () { resolve(deliver(job, renewed)); });
                arm();
            });
        });
    }

    /** @returns {StudioDocKey[]} */
    function keys() {
        var all = S.store.get().order.concat(Object.keys(S.store.get().docs));

        return all.filter(function (/** @type {string} */ key, /** @type {number} */ index) { return all.indexOf(key) === index; });
    }

    /** Reads every document again; a draft another tab moved is repainted and announced. */
    function refresh() {
        var before = Object.assign({}, S.store.get().docs);

        return Promise.all(keys().map(function (key) { return S.ops.load(key); })).then(function (states) {
            var moved = keys().filter(function (key) {
                var now = S.store.doc(key);

                return now && before[key] && now.revision !== before[key].revision;
            });

            moved.forEach(S.ops.repaint);
            if (moved.length) S.island.say({ text: S.t('status.refreshed'), key: 'sync.refreshed' });
            if (states.every(Boolean) && S.store.get().status !== 'saving') S.store.set({ status: 'idle' });
        });
    }

    function retry() {
        if (parked.length) flush();
        else refresh();
    }

    function settled() {
        var state = S.store.get();

        return state.status === 'idle' && !state.typing && !state.aiBusy && !parked.length;
    }

    global.addEventListener('online', function () {
        if (parked.length || S.store.get().status === 'offline') retry();
    });
    /** Not while the person types or an edit is on its way: their own change would be read back half-made. */
    function look() {
        if (global.document.hidden || !settled() || Date.now() - refreshedAt < REFRESH_GAP_MS) return;
        refreshedAt = Date.now();
        refresh();
    }

    /**
     * The idle editor asks only whether a draft moved, and reads the documents again when one did: storing an
     * unchanged document would repaint the panels under the person every few seconds.
     */
    function watch() {
        if (global.document.hidden || !settled() || Date.now() - activeAt > WATCH_IDLE_MS) return;
        var docs = keys().map(S.store.doc).filter(function (doc) { return doc && !(S.foreignInserts && S.foreignInserts.mine(doc.key)); });

        Promise.all(docs.map(function (doc) {
            return S.wire.call('studio.content', 'state', doc.target).then(function (answer) {
                var state = answer.events['studio:content.state'];
                var now = S.store.doc(doc.key);

                return !!state && !!now && typeof state.revision === 'number' && state.revision !== now.revision;
            });
        })).then(function (moved) {
            if (moved.some(Boolean)) look();
        });
    }

    ['pointerdown', 'keydown'].forEach(function (name) {
        global.addEventListener(name, function () { activeAt = Date.now(); }, true);
    });
    global.document.addEventListener('visibilitychange', look);
    global.addEventListener('focus', look);
    global.setInterval(watch, WATCH_MS);

    S.sync = { deliver: deliver, retry: retry, waiting: function () { return parked.length; } };
})(window);
