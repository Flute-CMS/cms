// @ts-check
/**
 * Topbar behaviour: history, device switch, menu openers, publish count and the save status in the island.
 * At rest the island keeps «Saved · 14:32»; a line appears only for a slow save, a failure or a lost connection.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.topbar) return;

    var doc = global.document;
    // store.status → text key; `retry` offers the state refresh and stays until the status changes.
    /** @type {Record<string, { text: string, retry?: boolean }>} */
    var LINES = {
        saving: { text: 'status.saving' },
        error: { text: 'status.server', retry: true },
        offline: { text: 'status.offline', retry: true },
        stale: { text: 'status.outdated' },
        expired: { text: 'status.expired', retry: true },
    };
    /** What the `save` activity shows: '' nothing of ours, 'busy' saving, 'stuck' a failure with retry. */
    var shown = '';
    var last = '';
    /** The connection dropped since the last idle: coming back is said once. */
    var lost = false;
    /** @type {StudioIslandHandle | null} */
    var save = null;
    /** @type {number | undefined} */
    var busy;

    /** @param {string} selector */
    function el(selector) {
        return /** @type {HTMLElement | null} */ (doc.querySelector(selector));
    }

    /** @param {string} selector @param {(button: HTMLElement) => void} fn */
    function click(selector, fn) {
        var button = el(selector);

        if (!button) return;
        var target = button;
        button.addEventListener('click', function (event) {
            event.preventDefault();
            if (target.getAttribute('aria-disabled') !== 'true') fn(target);
        });
    }

    /** «14:32» in the interface language. @param {Date} [date] */
    function clock(date) {
        return (date || new Date()).toLocaleTimeString(doc.documentElement.lang || [], { hour: '2-digit', minute: '2-digit' });
    }

    /** A publish emptied the undo history: the button says so until there is something to undo again. */
    var cut = false;

    // aria-disabled, not disabled: a disabled button gets no tooltip, and «nothing to undo» is the answer to hovering it.
    function history() {
        var counts = S.store.get().history;

        if (counts.undo) cut = false;
        [['undo', counts.undo], ['redo', counts.redo]].forEach(function (pair) {
            var button = el('[data-studio-' + pair[0] + ']');

            if (!button) return;
            button.setAttribute('aria-disabled', pair[1] ? 'false' : 'true');
            button.setAttribute('data-tooltip', pair[0] === 'undo' && cut ? S.t('publish.undo_reset') : S.controls.keys(S.t('topbar.' + pair[0] + (pair[1] ? '_tip' : '_none'))));
        });
    }

    function device() {
        var width = String(S.store.get().device);
        var stage = el('[data-studio-stage]');
        var thumb = el('[data-studio-device-thumb]');

        if (stage) stage.setAttribute('data-device', width);
        doc.querySelectorAll('[data-studio-device]').forEach(function (button) {
            var on = button.getAttribute('data-studio-device') === width;

            button.setAttribute('aria-pressed', on ? 'true' : 'false');
            button.setAttribute('data-selected', on ? 'true' : 'false');
        });
        if (thumb) S.motion.slide(thumb, el('[data-studio-device="' + width + '"]'));
    }

    function aiBusy() {
        var on = !!S.store.get().aiBusy;

        S.controls.lock(el('[data-studio-versions]'), on);
        S.controls.lock(el('[data-studio-publish]'), on);
    }

    function pending() {
        var count = el('[data-studio-publish-count]');
        var button = el('[data-studio-publish]');
        var island = el('[data-studio-island-count]');
        var n = (S.store.get().pending || { count: 0 }).count || 0;
        var phrase = S.plural(n, 'topbar.changes');

        if (button) button.setAttribute('data-tooltip', n ? S.t('topbar.publish_tip', { count: phrase }) : S.t('topbar.publish_clean'));
        if (island) island.setAttribute('data-tooltip', S.t('island.pending', { count: n }));
        if (!count) return;
        count.textContent = String(n);
        count.hidden = !n;
    }

    /** The resting «Saved · 14:32» beside the page name. */
    function saved() {
        var found = el('[data-studio-island-saved]');
        var time = clock();

        if (!found) return;
        var mark = found;
        S.islandView.morph(function () {
            mark.textContent = S.t('island.saved_short', { time: time });
            mark.hidden = false;
        }, { inPlace: true });
        mark.setAttribute('data-tooltip', S.t('island.saved_tip', { time: time }));
        mark.setAttribute('data-tooltip-placement', 'bottom');
    }

    /** Offline names the edits still waiting. @param {string} name @param {{ text: string }} line */
    function text(name, line) {
        var waiting = S.store.get().unsent;

        return name === 'offline' && waiting > 0 ? S.t('status.offline_waiting', { edits: S.plural(waiting, 'status.edits_waiting') }) : S.t(line.text);
    }

    /** @param {StudioIslandOpts} o */
    function say(o) {
        save = S.island.say(Object.assign({ key: 'save' }, o));
    }

    function status() {
        var name = S.store.get().status;
        var line = LINES[name];
        var was = last;

        last = name;
        global.clearTimeout(busy);
        // A quick save never morphs the island: the saving status appears only once saving outlasts the busy delay.
        if (name === 'saving') {
            busy = global.setTimeout(function () {
                shown = 'busy';
                say({ busy: true, text: S.t(line.text) });
            }, S.motion.ms('--studio-delay-busy'));
            return;
        }
        // The refusal's reason is already a passing danger line; ours only stops showing «saving».
        if (name === 'refused') {
            if (shown && save) save.done();
            shown = '';
            return;
        }
        if (line) {
            if (name === 'offline') lost = true;
            shown = line.retry ? 'stuck' : '';
            say(line.retry
                ? { text: text(name, line), tone: 'danger', ttl: Infinity, action: { label: S.t('status.retry'), run: S.sync.retry } }
                : { text: S.t(line.text) });
            return;
        }
        if (was === 'saving' || was === 'offline') saved();
        // The parked edits go out as a save of their own, so «offline» is rarely the state right before idle.
        if (lost) say({ text: S.t('status.back_online'), glyph: 'check', tone: 'success', busy: false, ttl: 2600, action: undefined });
        else if (shown === 'busy' && save) save.update({ text: S.t('status.saved_at', { time: clock() }), glyph: 'check', tone: 'success', busy: false, ttl: 1600 });
        else if (shown === 'stuck' && save) save.done();
        shown = '';
        lost = false;
    }

    function mount() {
        var mode = el('[data-studio-mode-slot]');

        // Shortcut glyphs in the Blade-rendered tips read as Ctrl/Shift off macOS.
        doc.querySelectorAll('[data-studio-topbar] [data-tooltip]').forEach(function (node) {
            node.setAttribute('data-tooltip', S.controls.keys(String(node.getAttribute('data-tooltip'))));
        });
        // The mode switch inside brings a native title that would show on top of the slot's own tooltip.
        if (mode) ['pointerover', 'focusin'].forEach(function (type) {
            /** @type {HTMLElement} */ (mode).addEventListener(type, function () {
                /** @type {HTMLElement} */ (mode).querySelectorAll('[title]').forEach(function (node) { node.removeAttribute('title'); });
            });
        });
        click('[data-studio-undo]', function () { S.history.undo(); });
        click('[data-studio-redo]', function () { S.history.redo(); });
        click('[data-studio-pages]', function (button) { if (S.pages) S.pages.open(button); });
        click('[data-studio-versions]', function (button) { if (S.versions) S.versions.open(button); });
        click('[data-studio-publish]', function () { if (S.publish) S.publish.open(); });
        doc.querySelectorAll('[data-studio-device]').forEach(function (button) {
            button.addEventListener('click', function () {
                S.store.set({ device: Number(button.getAttribute('data-studio-device')) });
            });
        });

        S.store.on('aiBusy', aiBusy);
        S.store.on('history', history);
        S.store.on('device', device);
        S.store.on('pending', pending);
        S.store.on('status', status);
        S.store.on('unsent', function (state) {
            if (state.status === 'offline' && save) save.update({ text: text('offline', LINES.offline) });
        });
        history();
        device();
        pending();
        status();
    }

    S.topbar = { mount: mount, undoCut: function () { cut = true; history(); } };
})(window);
