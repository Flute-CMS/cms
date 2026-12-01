// @ts-check
/** Flute AI message queue: what is sent during a run waits as rows above the composer, and the chat that owns it takes the head when the run ends. A run the user stopped leaves the rows waiting. */
(function (global) {
    'use strict';

    var doc = global.document;
    var mac = /Mac|iPhone|iPad/.test(global.navigator.platform || global.navigator.userAgent || '');

    /**
     * @template I
     * @param {FluteAIQueueDeps<I>} deps
     * @returns {FluteAIQueueApi<I>}
     */
    function create(deps) {
        var T = deps.T;
        var base = global.FluteAIPrimitives;
        var kit = base.create({ T: T });
        /** @type {I[]} */
        var items = [];
        var pulling = false;

        function render() {
            const host = deps.host;
            if (!host) { return; }
            host.replaceChildren();
            host.hidden = !items.length;
            items.forEach(function (item) {
                var row = doc.createElement('div');
                row.className = 'flute-shell__ai-queue-item';
                row.appendChild(doc.createElement('span')).textContent = deps.label(item);
                var now = kit.iconButton('flute-shell__ai-queue-now', T.queueSendNow, 'sendNow', base.ICONS.spark);
                now.addEventListener('click', function () { sendNow(item); });
                row.appendChild(now);
                var off = kit.toolButton('flute-shell__ai-queue-off', T.queueRemove, base.ICONS.x);
                off.addEventListener('click', function () { drop(item); render(); });
                row.appendChild(off);
                host.appendChild(row);
            });
        }

        /** @param {I} item */
        function drop(item) {
            var at = items.indexOf(item);
            if (at >= 0) { items.splice(at, 1); }
        }

        /** Puts the item first and has the chat send it: `interrupt` ends a run in progress, or takes the head when there is none. @param {I} item */
        function sendNow(item) {
            drop(item);
            items.unshift(item);
            render();
            pulling = true;
            deps.interrupt();
        }

        return {
            addLabel: String(T.queueAdd || T.send || '').replace('Ctrl+Enter', mac ? '⌘Enter' : 'Ctrl+Enter'),
            push: function (item) { items.push(item); render(); },
            now: sendNow,
            resumes: function (stopped) {
                var go = !stopped || pulling;
                pulling = false;
                return go && items.length > 0;
            },
            shift: function () { var item = items.shift(); render(); return item; },
            size: function () { return items.length; },
            clear: function () { items = []; render(); },
        };
    }

    global.FluteAIQueue = { create: create };
})(window);
