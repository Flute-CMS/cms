// @ts-check
/**
 * What the draft site script threw on this canvas load, as `C.siteScript.errors()` and the message
 * `site-script {errors}`: after the load, on every later error, and when the shell opens the script node.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || !C.bridge || C.siteScript) return;

    /** @type {{ message: string, line: number }[]} */
    var uncaught = [];

    /** flute.site keeps the errors its own try/catch took: those raise no `error` event. */
    function errors() {
        var site = global.flute && global.flute.site;

        return uncaught.concat(site ? site.errors : []);
    }

    function report() {
        C.bridge.send('site-script', { errors: errors().slice(0, 3).map(function (e) { return { message: e.message.slice(0, 200), line: e.line }; }) });
    }

    global.addEventListener('error', function (event) {
        var tag = document.querySelector('script[data-studio-site-script]');

        if (!tag || event.filename !== /** @type {HTMLScriptElement} */ (tag).src) return;
        uncaught.push({ message: String(event.message || 'error'), line: event.lineno - (Number(tag.getAttribute('data-line')) || 0) });
        report();
    });
    global.addEventListener('load', report);
    C.bridge.on('select', function (data) {
        if (data.doc === 'scripts') report();
    });

    C.siteScript = { errors: errors };
})(window);
