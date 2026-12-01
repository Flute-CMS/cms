// @ts-check
/** postMessage channels to the shell's child frames. Bridge v2: same origin, the expected window, flute:'studio', v:2. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.bridge) return;

    var ORIGIN = global.location.origin;

    /** @param {HTMLIFrameElement} frame @returns {StudioChannel} */
    function connect(frame) {
        /** @type {Map<string, Array<(data: any) => void>>} */
        var handlers = new Map();

        /** @param {MessageEvent} event */
        function receive(event) {
            var msg = event.data;

            if (event.origin !== ORIGIN || !frame.contentWindow || event.source !== frame.contentWindow) return;
            if (!msg || msg.flute !== 'studio' || msg.v !== 2 || typeof msg.type !== 'string') return;
            (handlers.get(msg.type) || []).forEach(function (fn) { fn(msg.data || {}); });
        }

        global.addEventListener('message', receive);

        return {
            send: function (type, data) {
                if (frame.contentWindow) frame.contentWindow.postMessage({ flute: 'studio', v: 2, type: type, data: data || {} }, ORIGIN);
            },
            on: function (type, fn) {
                handlers.set(type, (handlers.get(type) || []).concat(fn));
            },
            close: function () {
                global.removeEventListener('message', receive);
                handlers.clear();
            },
        };
    }

    S.bridge = { connect: connect };
})(window);
