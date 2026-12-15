// @ts-check
/**
 * Flute AI background runs in the rail: one row per run still going, each opening its dialog and attaching to it.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIRunList) {
        return;
    }

    /**
     * @param {{ app: Element, T: FluteAIL10nTable, store: FluteAIStoreApi, clear(el: Element): void, open(run: FluteAIRunInfo): void }} deps
     * @returns {(pending: FluteAIRunInfo[]) => void}
     */
    function create(deps) {
        var app = deps.app;
        var T = deps.T;
        var store = deps.store;
        var clear = deps.clear;

        /* A run keeps its slot across refreshes: a new slot would call the shared bot over from where the work is. */
        /** @type {Map<string, HTMLElement>} */
        var runMarks = new Map();

        /** @param {FluteAIRunInfo[]} pending */
        function render(pending) {
            const host = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-runs]'));
            if (!host) { return; }
            clear(host);
            runMarks.forEach(function (_, id) {
                if (!pending.some(function (r) { return r.run === id; })) { runMarks.delete(id); }
            });
            host.hidden = !pending.length;
            if (!pending.length) { return; }

            var head = doc.createElement('div');
            head.className = 'flute-aip__runs-head';
            head.textContent = (T.run && T.run.activeTitle) || '';
            host.appendChild(head);

            pending.forEach(function (r) {
                var row = doc.createElement('button');
                row.type = 'button';
                row.className = 'flute-aip__run';
                if (global.FluteBotAvatar && global.FluteBotAvatar.spot) {
                    var mark = runMarks.get(r.run);
                    if (!mark) {
                        mark = doc.createElement('span');
                        mark.className = 'flute-aip__run-bot';
                        runMarks.set(r.run, mark);
                        global.FluteBotAvatar.spot(mark, { size: 20 });
                    }
                    row.appendChild(mark);
                } else {
                    row.insertAdjacentHTML('beforeend', '<i class="flute-ai-spin"></i>');
                }
                var label = doc.createElement('span');
                label.textContent = store.trim40(r.title || ((T.run && T.run.working) || ''));
                row.appendChild(label);
                row.addEventListener('click', function () { deps.open(r); });
                host.appendChild(row);
            });
        }

        return render;
    }

    global.FluteAIRunList = { create: create };
})(window);
