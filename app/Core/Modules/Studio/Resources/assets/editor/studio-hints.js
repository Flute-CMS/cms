// @ts-check
/**
 * Hints: what a person was already taught, the budget, and one hint on screen at a time.
 * State lives on the user (`studio.hints`, embedded in the shell as `[data-studio-hints]`); a hint is done for good
 * once its action is performed, offered at most twice otherwise, and only one hint per session shows by itself.
 * `S.hint` is the older three-call contract (`want` / `shown` / `done`) kept for its callers.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.hints) return;

    var doc = global.document;
    var TIMES = 2;
    var SESSION = 'flute.studio.hints.auto';
    // Nothing offers itself while the editor is still being looked at for the first time.
    var CALM = 6000;
    var started = Date.now();
    var narrow = global.matchMedia('(max-width: 899px)');
    /** @type {Record<string, number>} */
    var state = read();
    /** @type {Record<string, number>} */
    var queued = {};
    var resetting = false;
    var timer = 0;
    /** @type {Record<string, Array<() => void>>} */
    var listeners = {};
    /** @type {{ key: string, close: () => void } | null} */
    var open = null;
    /** @type {StudioChannel | null} */
    var channel = null;

    /** @returns {Record<string, number>} */
    function read() {
        var node = doc.querySelector('script[data-studio-hints]');

        try {
            var data = JSON.parse((node && node.textContent) || '{}');

            return data && typeof data === 'object' && !Array.isArray(data) ? data : {};
        } catch (e) {
            return {};
        }
    }

    function flush() {
        var patch = queued;
        var reset = resetting;

        queued = {};
        resetting = false;
        timer = 0;
        S.wire.call('studio.hints', 'state', reset ? { patch: JSON.stringify(patch), reset: '1' } : { patch: JSON.stringify(patch) }, { keepalive: true });
    }

    global.addEventListener('pagehide', function () {
        if (!timer) return;
        global.clearTimeout(timer);
        flush();
    });

    /** @param {string} key @param {number} value 0 removes */
    function put(key, value) {
        if (value) state[key] = value;
        else delete state[key];
        queued[key] = value;
        if (!timer) timer = global.setTimeout(flush, 400);
    }

    /** @param {string} name */
    function emit(name) {
        (listeners[name] || []).slice().forEach(function (fn) { fn(); });
    }

    /** @param {string} name @param {() => void} fn */
    function when(name, fn) {
        (listeners[name] = listeners[name] || []).push(fn);
    }

    function enabled() {
        return !state.off;
    }

    /** @param {string} key */
    function want(key) {
        return enabled() && !state['done.' + key] && (state['shown.' + key] || 0) < TIMES;
    }

    /** @param {string} key */
    function shown(key) {
        put('shown.' + key, Math.min(TIMES, (state['shown.' + key] || 0) + 1));
    }

    /** @param {string} key */
    function done(key) {
        if (open && open.key === key) dismiss();
        if (!state['done.' + key]) put('done.' + key, 1);
    }

    function dismiss() {
        var was = open;

        open = null;
        if (was) was.close();
    }

    /** Whether this tab already had its one hint that came by itself; `used` records it. @param {boolean} used */
    function session(used) {
        try {
            if (used) global.sessionStorage.setItem(SESSION, '1');
            return global.sessionStorage.getItem(SESSION) === '1';
        } catch (e) {
            return used;
        }
    }

    /** Someone is in the middle of something: typing, a dialog, the picker, a run, a drag. */
    function busy() {
        var st = S.store.get();
        var active = doc.activeElement;

        return st.typing > 0 || st.aiBusy || narrow.matches || !!doc.querySelector('dialog[open]')
            || !!(S.palette && S.palette.isOpen())
            || (!!active && (/^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName) || /** @type {HTMLElement} */ (active).isContentEditable));
    }

    /**
     * Shows a hint when its budget allows: `auto` ones (nobody asked) once per session and not right after opening;
     * `show` paints it and returns its closer. Answers whether it went up.
     * @param {string} key @param {{ auto?: boolean, force?: boolean, show: () => () => void }} o
     */
    function offer(key, o) {
        if (!o.force && (!want(key) || open || busy())) return false;
        if (o.auto && !o.force && (session(false) || Date.now() - started < CALM)) return false;
        if (o.auto) session(true);
        dismiss();
        open = { key: key, close: o.show() };
        if (!o.force) shown(key);

        return true;
    }

    /** The bubble closed by itself or by its close button (not by the action it teaches). @param {string} key */
    function closed(key) {
        if (open && open.key === key) open = null;
    }

    /** @param {boolean} on */
    function setEnabled(on) {
        if (on === enabled()) return;
        put('off', on ? 0 : 1);
        if (!on) dismiss();
        emit('switch');
    }

    function reset() {
        Object.keys(state).forEach(function (key) {
            if (/^(done|shown)\./.test(key)) delete state[key];
        });
        resetting = true;
        put('off', 0);
        try { global.sessionStorage.removeItem(SESSION); } catch (e) { /* no storage */ }
        started = 0;
        emit('switch');
    }

    /** @param {string} name */
    function flag(name) {
        return state[name] || 0;
    }

    /** @param {string} name @param {boolean} on */
    function mark(name, on) {
        if (!!state[name] !== on) put(name, on ? 1 : 0);
    }

    /** A checklist step performed: kept even when the checklist was never opened, so it starts ticked. @param {string} step */
    function check(step) {
        if (state['check.' + step]) return;
        put('check.' + step, 1);
        emit('check');
    }

    // The drag hint used to count in this browser only: a person who already closed it keeps it closed.
    try {
        if (Number(global.localStorage.getItem('flute.studio.hints.drag') || 0) >= TIMES && !state['done.drag']) done('drag');
    } catch (e) { /* no storage */ }

    S.hints = {
        want: want,
        shown: shown,
        done: done,
        offer: offer,
        closed: closed,
        dismiss: dismiss,
        current: function () { return open ? open.key : ''; },
        enabled: enabled,
        setEnabled: setEnabled,
        reset: reset,
        flag: flag,
        mark: mark,
        check: check,
        checked: function (step) { return !!state['check.' + step]; },
        when: when,
        emit: emit,
        busy: busy,
        canvas: function () { return channel; },
    };

    S.hint = {
        connect: function (ch) {
            channel = ch;
            ch.on('hint-done', function (data) {
                if (typeof data.name === 'string') done(data.name);
            });
        },
        want: want,
        shown: shown,
        done: done,
    };
})(window);
