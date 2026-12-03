// @ts-check
/**
 * A theme other than the site's own shows on this tab's canvas only (an installed one, or the draft theme page
 * markup the assistant wrote lives in): the key rides in the shell URL (`?studio_theme=`), so a reload, a shared
 * address and a page switch keep it. Here: what the server knows about that theme, undoing the run's files, and
 * the owner's check + switch.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.markup) return;

    var PARAM = 'studio_theme';

    function key() {
        return new URL(global.location.href).searchParams.get(PARAM) || '';
    }

    /** Query tail for an editor address, so a page switch stays on the draft theme. */
    function tail() {
        return key() ? '&' + PARAM + '=' + encodeURIComponent(key()) : '';
    }

    /** @param {Record<string, string>} input @returns {Promise<StudioMarkupState>} */
    function ask(input) {
        return S.wire.call('studio.themes', 'state', input).then(function (answer) {
            return /** @type {StudioMarkupState} */ (answer.events['studio:themes.state'] || {});
        });
    }

    /** The draft theme on this canvas: `markup` is null once its folder is gone or it became the site's theme. */
    function info() {
        return key() ? ask({ theme: key() }) : Promise.resolve(/** @type {StudioMarkupState} */ ({ markup: null }));
    }

    /** Drops the param when nothing stands behind it any more: no such theme, or it is the site's own by now. */
    function verify() {
        return info().then(function (state) {
            var shown = key();
            var installed = (state.themes || []).some(function (/** @type {{ key: string }} */ theme) { return theme.key === shown; });

            if (shown && !state.markup && (shown === state.active || !installed)) S.app.previewTheme(null);

            return state;
        });
    }

    /** After a markup write of `run`: its theme goes on the canvas, or the canvas reloads onto the new file. */
    function written(/** @type {string} */ run) {
        return ask({ run: run }).then(function (state) {
            var next = (state.markup && state.markup.key) || state.preview || '';

            if (!next) return verify();
            if (!S.app.previewTheme(next)) S.app.reloadCanvas();

            return state;
        });
    }

    /**
     * Reverts the files the run wrote (sudo-gated like any write). `skipped` = files changed since.
     * @param {string} run @returns {Promise<{ ok: boolean, skipped: string[], error: string }>}
     */
    function undo(run) {
        var base = (S.boot.ai && S.boot.ai.base) || '/admin/ai';
        // The token the server last handed out (wire refreshes the meta tag); boot keeps the first one.
        var token = global.document.querySelector('meta[name="csrf-token"]');

        return global.fetch(base + '/runs/' + encodeURIComponent(run) + '/undo', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': (token && token.getAttribute('content')) || S.boot.csrf },
        }).then(function (response) {
            var fresh = response.headers.get('X-CSRF-Token');

            if (fresh && token) token.setAttribute('content', fresh);

            return response.json().then(function (/** @type {any} */ data) {
                var skipped = Array.isArray(data && data.skipped) ? data.skipped.map(String) : [];

                return { ok: response.ok, skipped: skipped, error: String((data && data.error) || '') };
            });
        }).catch(function () {
            return { ok: false, skipped: [], error: S.t('common.error') };
        }).then(function (out) {
            return verify().then(function () { S.app.reloadCanvas(); return out; });
        });
    }

    /** @param {string} theme */
    function check(theme) {
        return S.wire.call('studio.themes', 'check', { key: theme }).then(function (answer) {
            var result = answer.events['studio:themes.check'];

            return result ? { ok: !!result.ok, error: String(result.error || '') } : { ok: false, error: S.t('common.error') };
        });
    }

    /** The server checks it again and speaks through its own toast. @param {string} theme */
    function activate(theme) {
        return S.wire.call('studio.themes', 'activate', { key: theme }).then(function (answer) {
            var state = /** @type {StudioMarkupState} */ (answer.events['studio:themes.state'] || {});
            var on = answer.ok && state.active === theme;

            if (on) S.app.previewTheme(null);

            return on;
        });
    }

    S.markup = { key: key, tail: tail, info: info, verify: verify, written: written, undo: undo, check: check, activate: activate };
})(window);
