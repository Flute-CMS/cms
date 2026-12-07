// @ts-check
/**
 * The shell's one network door: POST /wire actions (answers come back in HX-Trigger), GET /wire
 * fragments (answers in the body), the CSRF token, toasts (into the island when the shell has one) and the status.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.wire) return;

    var doc = global.document;
    var BAD = ['failed', 'stale', 'invalid', 'forbidden', 'gone', 'refused', 'missing', 'error'];
    // Reads never move the status line: it reports saving, not looking.
    var QUIET = ['state', 'status', 'pending', 'history', 'list', 'links', 'servers', 'read', 'look', 'lint'];
    var busy = 0;

    function csrf() {
        var meta = doc.querySelector('meta[name="csrf-token"]');

        return (meta && meta.getAttribute('content')) || S.boot.csrf || '';
    }

    /** @param {Record<string, unknown>} data */
    function body(data) {
        var out = new URLSearchParams();

        Object.keys(data).forEach(function (key) {
            var value = data[key];

            if (value === undefined || value === null) return;
            if (Array.isArray(value)) value.forEach(function (item) { out.append(key + '[]', String(item)); });
            else out.append(key, typeof value === 'object' ? JSON.stringify(value) : String(value));
        });

        return out;
    }

    /** @param {string|null} raw @returns {Record<string, any>} */
    function parse(raw) {
        try {
            var events = raw ? JSON.parse(raw) : {};

            return events && typeof events === 'object' ? events : {};
        } catch (e) {
            return {};
        }
    }

    /** @param {string} name */
    function status(name) {
        if (S.store) S.store.set({ status: name });
    }

    /** @param {string} [type] @returns {'default' | 'success' | 'danger'} */
    function tone(type) {
        if (type === 'success') return 'success';

        return type === 'error' || type === 'danger' ? 'danger' : 'default';
    }

    /**
     * @param {string} message @param {string} [type] @param {{ label: string, run: () => void }} [action]
     * @returns {StudioIslandHandle | null} the island line, to update while it shows
     */
    function toast(message, type, action) {
        var kit = /** @type {any} */ (global).ToastKit;

        if (!message) return null;
        if (S.island) return S.island.say({ text: message, tone: tone(type), action: action });
        if (kit) kit.show(action
            ? { message: message, type: type || 'default', duration: 6000, action: { label: action.label, dismiss: true, callback: action.run } }
            : { message: message, type: type || 'default' });

        return null;
    }

    /** @param {any} item */
    function serverToast(item) {
        var kit = /** @type {any} */ (global).ToastKit;
        // Server data: only a link the kit would render itself (no javascript:/data: …).
        var href = item && item.action && item.action.href && kit ? kit.safeHref(item.action.href) : null;

        if (!item || !(item.message || item.title)) return;
        if (!S.island) return void (kit && kit.show(item));
        S.island.say({
            text: String(item.message || item.title),
            tone: tone(item.type || item.variant),
            action: href ? { label: String(item.action.label || href), run: function () { global.location.assign(href); } } : undefined,
        });
    }

    /** A repeated event arrives as a list. @param {Record<string, any>} events */
    function toasts(events) {
        /** @type {any[]} */ ([]).concat(events['flute:toast'] || []).forEach(serverToast);
    }

    /** The CSRF middleware refuses with its own header toast, outside HX-Trigger. @param {string|null} raw */
    function headerToasts(raw) {
        try {
            /** @type {any[]} */ ([]).concat(raw ? JSON.parse(raw) : []).forEach(serverToast);
        } catch (e) { /* not ours */ }
    }

    /**
     * Status line name of an answer: stale (someone else saved), expired (CSRF token refused:
     * 403 with no wire answer, `HX-Reswap: none`; the token is already refreshed), error (5xx:
     * the save may be lost, so it waits for Retry), refused (the server said no and why: passes).
     * @param {Response} response @param {string} state @param {boolean} ok
     */
    function lineOf(response, state, ok) {
        if (ok) return 'idle';
        if (state === 'stale') return 'stale';
        if ((response.status === 419 || response.status === 403) && response.headers.get('HX-Reswap') === 'none' && !response.headers.get('HX-Trigger')) return 'expired';

        return response.status >= 500 ? 'error' : 'refused';
    }

    /** @param {Record<string, any>} events */
    function stateOf(events) {
        var found = Object.keys(events).map(function (k) { return events[k]; }).find(function (v) { return v && typeof v === 'object' && typeof v.status === 'string'; });

        return found ? found.status : '';
    }

    /**
     * `hush` names the answer statuses the caller reports itself: no server toast, no status line.
     * `keepalive`: a small write that must still arrive when the page is unloading.
     * `run`: a write the owner makes inside a live AI run, answering its question; the run lock lets it through.
     * @param {string} surface @param {string} action @param {Record<string, unknown>} [data] @param {{ hush?: string[], keepalive?: boolean, run?: boolean }} [opts]
     * @returns {Promise<StudioWireAnswer>}
     */
    function call(surface, action, data, opts) {
        var url = S.boot.wire + '?_surface=' + encodeURIComponent(surface) + '&_action=' + encodeURIComponent(action);
        var quiet = QUIET.indexOf(action) !== -1;

        // One seam for the AI run lock: every draft write (restore, publish, Code/Style, pages) waits for the run.
        // `auto` is the run's own checkpoint.
        if (!quiet && action !== 'auto' && !(opts && opts.run) && S.store && S.store.get().aiBusy) {
            // Keyed: a burst of refused writes shows one line, not a queue.
            if (S.island) S.island.say({ text: S.t('ai.busy'), tone: tone('warning'), key: 'ai.busy' });
            else toast(S.t('ai.busy'), 'warning');

            return Promise.resolve({ ok: false, status: 'busy', events: {} });
        }

        if (!quiet) {
            busy++;
            status('saving');
        }

        return global.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: !!opts && !!opts.keepalive,
            // X-Requested-With: refusals (CSRF, rights) answer short JSON with headers, not a full error page.
            // X-Wire-Accept: events past 4 KiB come as the body; Apache with mod_fcgid answers 500 to a header line past 8 KiB.
            headers: { 'X-CSRF-Token': csrf(), 'HX-Request': 'true', 'X-Requested-With': 'XMLHttpRequest', 'X-Wire-Accept': 'body', 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body(data || {}),
        }).then(function (response) {
            var inBody = response.headers.get('X-Wire-Events') === 'body';

            return (inBody ? response.text().catch(function () { return ''; }) : Promise.resolve('')).then(function (text) {
                return answered(response, text);
            });
        }, function () {
            if (quiet) return { ok: false, status: 'offline', events: {}, line: 'offline' };
            busy--;
            // No connection outranks "saving": the other calls in flight will fail the same way.
            status('offline');

            return { ok: false, status: 'offline', events: {}, line: 'offline' };
        });

        /** @param {Response} response @param {string} text the events when they came as the body @returns {StudioWireAnswer} */
        function answered(response, text) {
            var token = response.headers.get('X-CSRF-Token');
            var meta = doc.querySelector('meta[name="csrf-token"]');
            // Response listeners still add their events to the header.
            var events = Object.assign(parse(response.headers.get('HX-Trigger')), parse(text));
            var state = stateOf(events) || (response.ok ? 'ok' : 'error');
            var ok = response.ok && BAD.indexOf(state) === -1;

            var hushed = !!opts && !!opts.hush && opts.hush.indexOf(state) !== -1;
            var line = hushed ? 'idle' : lineOf(response, state, ok);

            if (token && meta) meta.setAttribute('content', token);
            if (!hushed) toasts(events);
            headerToasts(response.headers.get('X-Toasts'));
            // A refusal the server did not explain still gets one passing line.
            if (!quiet && line === 'refused' && !events['flute:toast'] && !response.headers.get('X-Toasts')) toast(S.t('status.failed'), 'error');
            if (!quiet) {
                busy--;
                status(busy > 0 ? 'saving' : line);
            }

            return { ok: ok, status: state, events: events, line: line };
        }
    }

    /**
     * GET /wire fragment: a read whose answer is too big for a header (the inspector's block JSON).
     * Rejects on a non-2xx answer or no connection.
     * @param {string} surface @param {string} id @param {Record<string, string | number>} data
     * @returns {Promise<string>}
     */
    function fragment(surface, id, data) {
        var params = new URLSearchParams({ _surface: surface, _fragment: id });

        Object.keys(data).forEach(function (key) { params.set(key, String(data[key])); });

        return global.fetch(S.boot.wire + '?' + params.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                if (!response.ok) return Promise.reject(response.status);

                return response.text();
            });
    }

    S.wire = { call: call, toast: toast, fragment: fragment };
})(window);
