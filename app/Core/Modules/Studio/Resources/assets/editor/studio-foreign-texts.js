// @ts-check
/**
 * Site wording changed from the canvas of a page Studio does not own: the canvas maps a double-clicked string to its
 * translation key (the render's key registry) and edits it in place, or asks for the template when the shown text
 * carries filled-in values. Saved through the `texts` layer for the whole site, one undo step each.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.foreignTexts) return;

    var SURFACE = 'studio.texts';
    var EVENT = 'studio:texts.state';
    /** @type {Promise<boolean>} */
    var queue = Promise.resolve(true);

    /** @param {number} revision */
    function hold(revision) {
        S.store.set({ layers: Object.assign({}, S.store.get().layers, { texts: revision }) });
    }

    /**
     * One key; a stale answer is sent once more on the revision it carries. Resolves to the revision the accepted
     * write was built on, or null.
     * @param {string} locale @param {string} key @param {string} value @param {boolean} [again] @returns {Promise<number | null>}
     */
    function put(locale, key, value, again) {
        var revision = Number(S.store.get().layers.texts) || 0;

        return S.sync.deliver(function () {
            return S.wire.call(SURFACE, 'set', { locale: locale, key: key, value: value, revision: revision }, { hush: ['stale'] });
        }).then(function (answer) {
            var state = answer.events[EVENT] || {};

            if (answer.status === 'stale' && !again && typeof state.revision === 'number') {
                hold(state.revision);

                return put(locale, key, value, true);
            }
            if (!answer.ok || state.status !== 'draft') return null;
            hold(state.revision);

            return revision;
        });
    }

    /**
     * The shown text may be several keys with the same words (a «Cancel» of two screens): all of them change,
     * as one undo step. Saves run one after another, so each step starts where the previous one ended.
     * @param {string} locale @param {string[]} keys @param {string} value @returns {Promise<boolean>}
     */
    function save(locale, keys, value) {
        var run = queue.then(function () { return write(locale, keys, value); });

        queue = run.catch(function () { return false; });

        return run;
    }

    /** @param {string} locale @param {string[]} keys @param {string} value @returns {Promise<boolean>} */
    function write(locale, keys, value) {
        /** @type {number | null} */
        var start = null;

        return keys.reduce(function (/** @type {Promise<boolean>} */ chain, key) {
            return chain.then(function (ok) {
                return ok && put(locale, key, value).then(function (from) {
                    if (from !== null && start === null) start = from;

                    return from !== null;
                });
            });
        }, Promise.resolve(true)).then(function (ok) {
            var now = Number(S.store.get().layers.texts) || 0;

            // Undo starts where the first accepted write did: what another editor saved before it stays.
            if (start !== null && now !== start) S.ops.layer('texts', start, now);
            if (!ok) return false;
            S.island.say({ text: S.t('foreign.saved'), key: 'foreign.text' });

            return true;
        });
    }

    /** The template behind a string with filled-in values (`:count`), in a dialog. @param {string} locale @param {string} key */
    function ask(locale, key) {
        S.wire.call(SURFACE, 'keys', { locale: locale, keys: [key] }).then(function (answer) {
            var state = answer.events[EVENT] || {};
            var entry = state.keys && state.keys[key];

            if (!entry) return;
            var value = typeof entry.value === 'string' ? entry.value : String(entry.original || '');
            var field = S.pages.field(S.t('foreign.template_field'), 'text', value, 'textarea', S.t('foreign.template_hint'));
            var input = /** @type {HTMLTextAreaElement | null} */ (field.querySelector('textarea'));

            S.dialog.ask({ title: S.t('foreign.template'), content: field, action: S.t('foreign.template_save') }).then(function (yes) {
                var next = input ? input.value.trim() : '';

                if (!yes || !next || next === value) return;
                save(locale, [key], next).then(function (ok) { if (ok) S.app.reloadCanvas(); });
            });
            if (input) input.focus();
        });
    }

    function miss() {
        var url = S.boot.foreign && S.boot.foreign.settings;

        S.island.say({
            text: S.t('foreign.data'),
            key: 'foreign.text',
            action: url ? { label: S.t('foreign.settings'), run: function () { global.open(url, '_blank', 'noopener'); } } : undefined,
        });
    }

    /** @param {StudioChannel} channel */
    function connect(channel) {
        channel.on('text-on', function () { S.island.say({ text: S.t('foreign.shared'), key: 'foreign.text' }); });
        channel.on('text', function (data) {
            var keys = Array.isArray(data.keys) ? data.keys.filter(function (/** @type {unknown} */ k) { return typeof k === 'string'; }) : [];

            // The canvas already shows the typed wording; a refused save puts the saved one back.
            if (keys.length && typeof data.value === 'string') save(String(data.locale || ''), keys, data.value).then(function (ok) { if (!ok) S.app.reloadCanvas(); });
        });
        channel.on('text-ask', function (data) {
            if (typeof data.key === 'string') ask(String(data.locale || ''), data.key);
        });
        channel.on('text-miss', miss);
    }

    S.foreignTexts = { connect: connect, save: save };
})(window);
