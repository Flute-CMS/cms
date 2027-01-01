// @ts-check
/**
 * Flute AI: one agent run seen from the browser (window.FluteAIRunSession), reattached after drops with ?after=<seq>.
 */
(function (global) {
    'use strict';

    if (global.FluteAIRunSession) {
        return;
    }

    var LIVE_KEY = 'flute-ai-live-runs';

    /* No byte at all for this long (the server pings every 10–15 s while it
       waits, and a provider turn times out at 180 s) means the socket is dead
       even if the browser has not noticed: drop it and reattach. */
    var SILENCE_MS = 240000;
    /* A run whose heartbeat stays frozen this long is lost: end it with an error. */
    var STALL_GIVE_UP_MS = 180000;

    // Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
    function csrf() {
        return /** @type {FluteBridge} */ (global.Flute).csrf();
    }

    /* Runs the browser knows about, so a reload can reattach before the
       /runs poll answers. The server list stays the source of truth. */
    /** @returns {FluteAILiveRun[]} */
    function liveRuns() {
        try {
            var raw = JSON.parse(global.localStorage.getItem(LIVE_KEY) || '[]');
            return Array.isArray(raw) ? raw : [];
        } catch (e) { return []; }
    }
    /** @param {FluteAILiveRun} entry */
    function rememberRun(entry) {
        var list = liveRuns().filter(function (r) { return r.run !== entry.run; });
        list.push(entry);
        try { global.localStorage.setItem(LIVE_KEY, JSON.stringify(list.slice(-10))); } catch (e) {}
    }
    /** @param {string} runId */
    function forgetRun(runId) {
        try {
            global.localStorage.setItem(LIVE_KEY, JSON.stringify(liveRuns().filter(function (r) {
                return r.run !== runId;
            })));
        } catch (e) {}
    }

    /** One SSE frame of the run journal. @param {string} frame @returns {FluteAIJournalEvent} */
    function parseFrame(frame) {
        var event = '';
        var id = 0;
        /** @type {string[]} */
        var dataLines = [];
        frame.split('\n').forEach(function (line) {
            if (line.indexOf('event:') === 0) { event = line.slice(6).trim(); }
            else if (line.indexOf('id:') === 0) { id = parseInt(line.slice(3).trim(), 10) || 0; }
            else if (line.indexOf('data:') === 0) { dataLines.push(line.slice(5).trim()); }
        });
        /** @type {Record<string, any>} */
        var data = {};
        try { data = JSON.parse(dataLines.join('') || '{}'); } catch (e) { data = {}; }
        return { event: event, id: id, data: data };
    }

    /** A whole journal read in one response, e.g. of a run that has ended. @param {string} text @returns {FluteAIJournalEvent[]} */
    function frames(text) {
        return text.split('\n\n').map(parseFrame).filter(function (f) { return f.event !== ''; });
    }

    /**
     * One agent run, seen from the browser.
     *
     * The run belongs to the server: this object is a subscriber that can die
     * and come back. Every frame carries `id: <seq>`; on a dropped connection
     * we reattach with ?after=<seq> and the server replays what we missed, so
     * the panel never loses a run just because the socket did.
     * @constructor
     * @this {FluteAIRunSession}
     * @param {string} base @param {string} runId @param {FluteAIRunCallbacks} events @param {string|null} [dialogId]
     */
    function RunSession(base, runId, events, dialogId) {
        this.base = base;
        this.runId = runId;
        this.events = events;
        this.dialogId = dialogId || null;
        this.seq = 0;
        this.alive = true;
        this.finished = false;
        this.attempt = 0;
        this.controller = null;
        this.timer = null;
    }

    /** @this {FluteAIRunSession} @param {string} path @param {Record<string, unknown>} [data] */
    RunSession.prototype.post = function (path, data) {
        return global.fetch(this.base + path, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrf(),
            },
            body: JSON.stringify(data || {}),
        });
    };

    /** @this {FluteAIRunSession} @param {string} name @param {unknown} payload @returns {any} */
    RunSession.prototype.emit = function (name, payload) {
        var fn = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (this.events))[name];
        if (typeof fn === 'function') { return fn.call(this.events, payload); }
        return undefined;
    };

    /** `why`: the server's failure class (quota | rate | auth | transient | other). @this {FluteAIRunSession} @param {string} kind @param {string} [message] @param {string} [why] @param {string} [detail] */
    RunSession.prototype.settle = function (kind, message, why, detail) {
        if (!this.alive) { return; }
        this.alive = false;
        this.finished = true;
        forgetRun(this.runId);
        if (kind === 'error') { this.events.error(message || '', why || '', detail || ''); }
        else { this.events.done(); }
    };

    /** @this {FluteAIRunSession} @param {string} event @param {Record<string, any>} data */
    RunSession.prototype.handle = function (event, data) {
        if (!this.alive) { return; }
        var self = this;

        if (event !== 'stalled') { this.stalledSince = 0; }
        // Fan-out: events of parallel subagents name the card they belong to.
        this.emit('route', data && data.agent ? String(data.agent) : '');
        if (event === 'run') { return; }
        if (event === 'thinking') { this.events.thinkingDelta(data.text || ''); return; }
        if (event === 'thinking_done') { this.events.thinkingDone(); return; }
        if (event === 'text') { this.events.textDelta(data.text || ''); return; }
        if (event === 'tool_call') {
            /* `auto` is the server's verdict (it may have downgraded the mode,
               e.g. "full" without sudo). Dropping it made the card say
               "running" while the server sat waiting for a decision. */
            /** @type {FluteAIToolCall} */
            var call = { id: String(data.id || ''), title: data.title, call: data.call, tool: data.tool, kind: data.kind, confirm: !!data.confirm, diff: data.diff || null, ui: !!data.ui };
            if (typeof data.auto === 'boolean') { call.auto = data.auto; }
            this.events.toolCall(call).then(function (/** @type {boolean | string} */ answer) {
                if (data.auto === true) { return; }
                // A string is a no with the owner's words on what to do instead.
                var approved = answer === true;
                var note = typeof answer === 'string' ? answer : '';
                var refuse = function () { return self.post('/runs/' + self.runId + '/decision', { call: data.id, approved: false }).catch(function () {}); };
                // A yes the server refused (password not confirmed) must still end the wait, or the run sits for minutes.
                self.post('/runs/' + self.runId + '/decision', { call: data.id, approved: approved, note: note })
                    .then(function (/** @type {Response} */ r) { if (!r.ok && approved) { refuse(); } }, function () { if (approved) { refuse(); } });
            });
            return;
        }
        if (event === 'tool_result') {
            this.events.toolResult(data.diff || data.widget || data.error || typeof data.ms === 'number'
                ? { text: data.result || '', diff: data.diff, widget: data.widget, error: !!data.error, ms: data.ms }
                : (data.result || ''));
            return;
        }
        if (event === 'tasks') { this.emit('tasks', data.tasks || []); return; }
        if (event === 'actions') { this.emit('actions', data.actions || []); return; }
        if (event === 'sources') { this.emit('sources', data.sources || []); return; }
        if (event === 'turn') { this.emit('turn', { work: data.work !== false }); return; }
        if (event === 'selfnote') { this.emit('selfnote', String(data.text || '')); return; }
        if (event === 'tool_start') { this.emit('toolStart', String(data.title || '')); return; }
        if (event === 'limit') { this.emit('limit', { turns: data.turns || 0, reason: data.reason || 'steps' }); return; }
        /* Delegated subagent: everything between start and end belongs to its
           card. Tool calls inside it keep the normal decision protocol. */
        if (event === 'agent_start') {
            this.emit('agentStart', { id: data.id || '', title: data.title || '', task: data.task || '' });
            return;
        }
        if (event === 'agent_end') {
            this.emit('agentEnd', {
                id: data.id || '',
                summary: data.summary || '',
                error: !!data.error,
            });
            return;
        }
        if (event === 'compacted') {
            this.emit('compacted', { summary: data.summary || '', upto: data.upto || 0 });
            return;
        }
        if (event === 'question') {
            var answered = this.emit('question', { question: data.question || '', topic: data.topic || '', options: data.options || [] });
            if (answered && answered.then) {
                answered.then(function (/** @type {unknown} */ answer) {
                    self.post('/runs/' + self.runId + '/decision', {
                        call: data.id,
                        answer: String(answer == null ? '' : answer),
                    }).catch(function () {});
                });
            }
            return;
        }
        /* Server-side retry of the whole attempt: the partial answer of the
           failed attempt is void, the UI restarts the bubble. */
        if (event === 'retry') {
            this.emit('retrying', {
                message: data.message || '',
                attempt: data.attempt || 1,
                max: data.max || 1,
                wait: data.wait || 0,
            });
            return;
        }
        if (event === 'stalled') {
            /* The server says the run's heartbeat froze. A few minutes of that
               is a dead run, not a slow one — end it visibly instead of
               leaving a spinner that never resolves. */
            this.stalledSince = this.stalledSince || Date.now();
            if (Date.now() - this.stalledSince > STALL_GIVE_UP_MS) {
                this.settle('error', data.message || '');
                try { this.controller && this.controller.abort(); } catch (e) {}
                return;
            }
            this.emit('stalled', { message: data.message || '' });
            return;
        }
        if (event === 'done') { this.settle('done'); return; }
        if (event === 'error') {
            // Non-final errors are informational: the run itself continues.
            if (data && data.final === false) { this.emit('warning', { message: data.message || '' }); return; }
            this.settle('error', (data && data.message) || '', (data && data.kind) || '', (data && data.detail) || '');
        }
    };

    /** @this {FluteAIRunSession} @param {Response} response */
    RunSession.prototype.consume = function (response) {
        var self = this;

        if (!response.ok || !response.body) {
            throw new Error('HTTP ' + response.status);
        }

        var reader = response.body.getReader();
        var decoder = new TextDecoder();
        var buffer = '';
        var idle = 0;

        function arm() {
            global.clearTimeout(idle);
            idle = global.setTimeout(function () {
                try { reader.cancel(); } catch (e) {}
            }, SILENCE_MS);
        }

        /** @returns {Promise<undefined>} */
        function pump() {
            arm();
            return reader.read().then(function (chunk) {
                if (chunk.done) { global.clearTimeout(idle); return undefined; }
                buffer += decoder.decode(chunk.value, { stream: true });
                var split;
                while ((split = buffer.indexOf('\n\n')) >= 0) {
                    var frame = parseFrame(buffer.slice(0, split));
                    buffer = buffer.slice(split + 2);
                    if (frame.event === '') { continue; }
                    if (frame.id > self.seq) {
                        self.seq = frame.id;
                        rememberRun({ run: self.runId, dialog: self.dialogId, seq: frame.id, ts: Date.now() });
                    }
                    self.handle(frame.event, frame.data);
                }
                return pump();
            });
        }

        return pump();
    };

    /** A closed socket is not a finished run — reattach to the journal. @this {FluteAIRunSession} */
    RunSession.prototype.dropped = function () {
        if (!this.alive || this.finished) { return; }
        var self = this;
        this.attempt++;

        if (this.attempt > 12) {
            this.settle('error', '');
            return;
        }

        this.emit('reconnecting', { attempt: this.attempt });
        var delay = Math.min(8000, 500 * Math.pow(2, Math.min(4, this.attempt)));
        this.timer = global.setTimeout(function () { self.follow(); }, delay);
    };

    /** @this {FluteAIRunSession} @param {Record<string, unknown>} request */
    RunSession.prototype.start = function (request) {
        var self = this;
        this.controller = new AbortController();
        rememberRun({ run: this.runId, dialog: this.dialogId, seq: 0, ts: Date.now() });

        global.fetch(this.base + '/stream', {
            method: 'POST',
            credentials: 'same-origin',
            signal: this.controller.signal,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'text/event-stream',
                'X-CSRF-Token': csrf(),
            },
            body: JSON.stringify(Object.assign({ run: this.runId, dialog: this.dialogId }, request)),
        }).then(function (response) {
            self.attempt = 0;
            // Refused before the run was registered (the owner closed the confirmation): nothing to follow.
            if (response.status === 403) {
                return response.json().catch(function () { return {}; }).then(function (/** @type {any} */ data) {
                    self.settle('error', (data && typeof data.error === 'string' && data.error) || '', data && data.key === 'elevation_required' ? 'elevation' : '');
                });
            }
            return self.consume(response);
        }).then(function () {
            self.dropped();
        }).catch(function (err) {
            if (err && err.name === 'AbortError') { return; }
            // A failed POST /stream may still have registered the run.
            self.dropped();
        });
    };

    /** Subscribe to a run already in flight (reload, reconnect, other tab). @this {FluteAIRunSession} @param {number} [after] */
    RunSession.prototype.follow = function (after) {
        var self = this;
        if (typeof after === 'number' && after > this.seq) { this.seq = after; }
        if (!this.alive) { return; }
        this.controller = new AbortController();

        global.fetch(this.base + '/runs/' + this.runId + '/events?after=' + this.seq, {
            method: 'GET',
            credentials: 'same-origin', cache: 'no-store',
            signal: this.controller.signal,
            headers: { 'Accept': 'text/event-stream' },
        }).then(function (response) {
            if (response.status === 404) {
                self.settle('error', '');
                return undefined;
            }
            self.attempt = 0;
            return self.consume(response);
        }).then(function () {
            self.dropped();
        }).catch(function (err) {
            if (err && err.name === 'AbortError') { return; }
            self.dropped();
        });
    };

    /** Detach without touching the run — it keeps going server-side. @this {FluteAIRunSession} */
    RunSession.prototype.detach = function () {
        this.alive = false;
        if (this.timer) { global.clearTimeout(this.timer); }
        try { this.controller && this.controller.abort(); } catch (e) {}
    };

    /** @this {FluteAIRunSession} */
    RunSession.prototype.cancel = function () {
        /* A settled run is over: a late cancel only races the server's own
           finish and can flip a completed run to "cancelled". */
        if (this.finished) { this.detach(); return; }
        this.detach();
        this.finished = true;
        forgetRun(this.runId);
        this.post('/runs/' + this.runId + '/cancel', {}).catch(function () {});
    };

    global.FluteAIRunSession = { RunSession: RunSession, liveRuns: liveRuns, forgetRun: forgetRun, frames: frames };
})(window);
