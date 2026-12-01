// @ts-check
/** Canvas side of the Studio bridge v2: the only channel to the shell (parent window). */
(function (global) {
    'use strict';

    /** @type {Record<string, Array<(data: any) => void>>} */
    var handlers = {};
    var framed = global.parent !== global;

    if (!global.FluteStudioCanvas) global.FluteStudioCanvas = /** @type {any} */ ({});
    var C = global.FluteStudioCanvas;

    var config = document.querySelector('script[data-studio-canvas]');
    try {
        C.config = JSON.parse((config && config.textContent) || '{}');
    } catch (e) {
        C.config = { text: {}, wire: '' };
    }
    C.config.text = C.config.text || {};
    C.config.wire = C.config.wire || '/wire';

    C.bridge = {
        send: function (type, data) {
            if (framed) global.parent.postMessage({ flute: 'studio', v: 2, type: type, data: data || {} }, location.origin);
        },
        on: function (type, fn) {
            (handlers[type] = handlers[type] || []).push(fn);
        },
    };

    if (!framed) return;

    global.addEventListener('message', function (event) {
        var msg = event.data;

        if (event.origin !== location.origin || event.source !== global.parent) return;
        if (!msg || msg.flute !== 'studio' || msg.v !== 2 || typeof msg.type !== 'string') return;

        (handlers[msg.type] || []).forEach(function (fn) {
            fn(msg.data || {});
        });
    });
})(window);
