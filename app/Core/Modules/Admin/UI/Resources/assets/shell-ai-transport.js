// @ts-check
/**
 * Flute AI transport layer: the integration point for a real backend (window.FluteAITransport.set, send(request, events) returns { stop }).
 * request = { message, mode: 'agent'|'ask', permission: 'approve'|'full', context: { page }, history: [{ role, text?, parts? }] }.
 * events: thinkingDelta(text), thinkingDone(), plan({ title, steps }) -> Promise<bool>, toolCall({ title, call, kind: 'read'|'write', confirm })
 * -> Promise<bool> (`confirm` overrides every auto path), toolResult(string | { text, diff, widget, error }), textDelta(text), done(), error(message).
 * RESILIENCE: a real transport survives drops itself, reattaching with ?after=<seq> so the server replays missed events. Call events.error() only when the run is lost.
 */
(function (global) {
    'use strict';

    if (global.FluteAITransport) {
        return;
    }

    /* Live backend: POST /admin/ai/stream, fetch-parsed SSE; the extra events (tasks, limit, question, compacted, agent_start/end) map onto the contract.
       Decisions and answers go to POST {base}/runs/{run}/decision. */

    var SESSION = global.FluteAIRunSession;
    var RunSession = SESSION.RunSession;

    /**
     * @typedef {{ run: string, stop(): void, detach(): void }} FluteAIRunHandle
     * @typedef {{
     *   send(request: { dialog?: string }, events: object): FluteAIRunHandle,
     *   attach?(runId: string, after: number, events: object, dialogId?: string): FluteAIRunHandle,
     *   runs?(): Promise<Array<Record<string, unknown>>>,
     *   retry?(runId: string): Promise<{ ok: boolean, error: string }>,
     *   journal?(runId: string): Promise<FluteAIJournalEvent[]>,
     *   suggest?(tail: { user: string, answer: string }): Promise<string>,
     * }} FluteAITransportImpl
     */

    /**
     * @this {{ base: string }}
     * @param {{ base?: string }} [opts]
     */
    function HttpTransport(opts) {
        this.base = String((opts && opts.base) || '/admin/ai').replace(/\/$/, '');
    }

    /**
     * @param {{ dialog?: string }} request
     * @param {object} events
     * @returns {FluteAIRunHandle}
     */
    HttpTransport.prototype.send = function (request, events) {
        var runId = 'r' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
        var session = new RunSession(this.base, runId, events, request && request.dialog);

        session.start(request);

        return {
            run: runId,
            stop: function () { session.cancel(); },
            detach: function () { session.detach(); },
        };
    };

    /**
     * @param {string} runId
     * @param {number} after
     * @param {object} events
     * @param {string} [dialogId]
     * @returns {FluteAIRunHandle}
     */
    HttpTransport.prototype.attach = function (runId, after, events, dialogId) {
        var session = new RunSession(this.base, runId, events, dialogId);

        session.follow(after || 0);

        return {
            run: runId,
            stop: function () { session.cancel(); },
            detach: function () { session.detach(); },
        };
    };

    /** @returns {Promise<Array<Record<string, unknown>>>} */
    HttpTransport.prototype.runs = function () {
        return global.fetch(this.base + '/runs', {
            credentials: 'same-origin', cache: 'no-store',
            headers: { 'Accept': 'application/json' },
        }).then(function (response) {
            return response.ok ? response.json() : { runs: [] };
        }).then(function (data) {
            return (data && data.runs) || [];
        }).catch(function () { return []; });
    };

    /** Everything the run journalled so far; for a stopped run the server keeps writing what its last call returned. @param {string} runId @returns {Promise<FluteAIJournalEvent[]>} */
    HttpTransport.prototype.journal = function (runId) {
        return global.fetch(this.base + '/runs/' + runId + '/events?after=0', {
            credentials: 'same-origin', cache: 'no-store',
            headers: { 'Accept': 'text/event-stream' },
        }).then(function (response) {
            return response.ok ? response.text() : '';
        }).then(function (text) {
            return SESSION.frames(text);
        }).catch(function () { return []; });
    };

    /**
     * @param {string} runId
     * @returns {Promise<{ ok: boolean, error: string }>} error: the server's own reason, already in the admin's language
     */
    HttpTransport.prototype.retry = function (runId) {
        return global.fetch(this.base + '/runs/' + runId + '/retry', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': /** @type {FluteBridge} */ (global.Flute).csrf() },
            body: '{}',
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (/** @type {{ error?: string, message?: string }} */ data) {
                return { ok: response.ok, error: response.ok ? '' : String(data.error || data.message || '') };
            });
        }).catch(function () { return { ok: false, error: '' }; });
    };

    /**
     * @param {{ user: string, answer: string }} tail the last exchange of the dialog
     * @returns {Promise<string>} the admin's likely next message, '' when there is no clear one
     */
    HttpTransport.prototype.suggest = function (tail) {
        return global.fetch(this.base + '/suggest', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': /** @type {FluteBridge} */ (global.Flute).csrf() },
            body: JSON.stringify(tail),
        }).then(function (response) {
            return response.ok ? response.json() : {};
        }).then(/** @param {{ text?: string }} data */ function (data) {
            return String((data && data.text) || '');
        }).catch(function () { return ''; });
    };

    global.FluteAITransport = {
        /** @type {FluteAITransportImpl|null} */
        _active: null,
        /** @param {FluteAITransportImpl|null} transport */
        set: function (transport) { this._active = transport; },
        get: function () { return this._active; },
        HttpTransport: HttpTransport,
        liveRuns: SESSION.liveRuns,
        forgetRun: SESSION.forgetRun,
    };
})(window);
