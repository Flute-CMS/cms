// @ts-check
/**
 * Flute AI: burst smoothing for streamed text. Tokens arrive in network-sized lumps; they are revealed at an even pace instead.
 * Port of TextStreamAnimator (assistant-ui/assistant-ui,
 * packages/react/src/utils/smooth/useSmooth.ts, MIT, © 2025 AgentbaseAI Inc.).
 */
(function (global) {
    'use strict';

    if (global.FluteAISmooth) {
        return;
    }

    var DRAIN_MS = 250;
    var MAX_CHAR_MS = 5;
    var MIN_COMMIT_MS = 32;

    /** @param {(text: string) => void} commit */
    function create(commit) {
        var goal = '';
        var shown = 0;
        var last = 0;
        var committed = 0;
        var frame = 0;
        /** @type {null | (() => void)} */
        var onDrained = null;

        function tick() {
            frame = 0;
            var now = Date.now();
            var budget = now - last;
            var remaining = goal.length - shown;
            var perChar = Math.min(MAX_CHAR_MS, DRAIN_MS / remaining);
            var add = 0;
            while (budget >= perChar && add < remaining) {
                add++;
                budget -= perChar;
            }
            if (add < remaining) { frame = global.requestAnimationFrame(tick); }
            if (!add) { return; }
            shown += add;
            // Carry the unspent time into the next frame.
            last = now - budget;
            var caught = shown >= goal.length;
            if (!caught && now - committed < MIN_COMMIT_MS) { return; }
            committed = now;
            commit(goal.slice(0, shown));
            if (caught && onDrained) {
                var done = onDrained;
                onDrained = null;
                done();
            }
        }

        return {
            /** The whole text received so far. */
            target: function (/** @type {string} */ text) {
                goal = text;
                if (!frame && shown < goal.length) {
                    last = Date.now();
                    frame = global.requestAnimationFrame(tick);
                }
            },
            /** Call `done` once everything received is on screen. */
            end: function (/** @type {() => void} */ done) {
                if (shown >= goal.length) { done(); return; }
                onDrained = done;
            },
            stop: function () {
                if (frame) { global.cancelAnimationFrame(frame); frame = 0; }
                onDrained = null;
            },
        };
    }

    global.FluteAISmooth = { create: create };
})(window);
