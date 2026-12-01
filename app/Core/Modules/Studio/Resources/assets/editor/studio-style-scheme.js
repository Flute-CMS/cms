// @ts-check
/**
 * The canvas's light / dark preview (`S.style.scheme`): the topbar button, remembered in this browser and sent to
 * the canvas on every load; the editor chrome and the visitor's own choice stay as they are. Also the short canvas
 * fade while a ready-made theme reloads it (`S.style.fade`).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.style || S.style.scheme) return;

    var doc = global.document;
    var KEY = 'flute.studio.canvas.scheme';
    /** What the canvas says it shows; '' until it answers. */
    var shown = '';
    /** @type {Array<(scheme: string) => void>} */
    var watchers = [];
    /** @type {number | undefined} */
    var fading;

    function stored() {
        try {
            var v = global.localStorage.getItem(KEY);

            return v === 'light' || v === 'dark' ? v : '';
        } catch (error) {
            return '';
        }
    }

    /** @param {string} value */
    function remember(value) {
        try {
            global.localStorage.setItem(KEY, value);
        } catch (error) {
            return false;
        }

        return true;
    }

    /** @param {string} value */
    function send(value) {
        var channel = S.app && S.app.canvas();

        if (channel) channel.send('scheme', { scheme: value });
    }

    function paint() {
        var button = doc.querySelector('[data-studio-canvas-scheme]');
        var tip = S.t(shown === 'light' ? 'style.canvas_light' : 'style.canvas_dark');

        if (!button) return;
        button.setAttribute('data-scheme', shown || 'dark');
        button.setAttribute('aria-label', tip);
        button.setAttribute('data-tooltip', tip);
    }

    /** The canvas's scheme now, after switching it to `next` when given. @param {string} [next] */
    function scheme(next) {
        if (next === 'light' || next === 'dark') {
            remember(next);
            send(next);
        }

        return shown || stored();
    }

    function unfade() {
        global.clearTimeout(fading);
        doc.querySelector('[data-studio-frame]')?.removeAttribute('data-studio-fade');
    }

    /** Dims the canvas until its next load, so a reload that swaps every colour reads as one change. */
    function fade() {
        doc.querySelector('[data-studio-frame]')?.setAttribute('data-studio-fade', '');
        global.clearTimeout(fading);
        fading = global.setTimeout(unfade, 4000);
    }

    function connect() {
        var channel = S.app && S.app.canvas();
        var button = doc.querySelector('[data-studio-canvas-scheme]');

        if (!channel) return;
        channel.on('ready', function () {
            unfade();
            send(stored());
        });
        channel.on('scheme', function (data) {
            shown = data.scheme === 'light' ? 'light' : 'dark';
            paint();
            watchers.forEach(function (fn) { fn(shown); });
        });
        if (button) button.addEventListener('click', function () { scheme(shown === 'light' ? 'dark' : 'light'); });
        // The canvas may have loaded before this listened.
        send(stored());
    }

    // After the app has opened its canvas channel (studio-app.js starts on DOMContentLoaded or at once).
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', function () { global.setTimeout(connect); });
    else global.setTimeout(connect);

    S.style.scheme = scheme;
    S.style.onScheme = function (fn) { watchers.push(fn); };
    S.style.fade = fade;
})(window);
