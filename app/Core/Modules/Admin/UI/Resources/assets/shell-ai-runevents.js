// @ts-check
/**
 * Flute AI transport event map of one run: thinking, tool approval, subagents, tasks, compaction, questions, answer text, resilience.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIRunEvents) {
        return;
    }

    /**
     * @param {FluteAIRunEventsDeps} deps
     */
    function create(deps) {
        var T = deps.T;
        var MD = deps.MD;
        var parts = deps.parts;
        var store = deps.store;
        var aside = deps.aside;
        var attention = deps.attention;
        var ASIDE_T = T.aside || {};

        /**
         * @param {{
         *   view: ReturnType<ReturnType<NonNullable<Window['FluteAIRunView']>['create']>['open']>,
         *   isCurrent: () => boolean,
         *   finish: (discard: boolean, failed?: boolean, reason?: string, why?: string, detail?: string) => void,
         * }} ctx
         */
        function build(ctx) {
            var view = ctx.view;
            var st = view.st;
            var el = view.el;
            var ensureBody = view.ensureBody;
            var showGap = view.showGap;
            var closeText = view.closeText;
            var closeThink = view.closeThink;
            var scope = view.scope;
            var hostOf = view.hostOf;
            var blockingHost = view.blockingHost;
            var pushPart = view.pushPart;
            var setRunStatus = view.setRunStatus;
            var resetStream = view.resetStream;
            var current = ctx.isCurrent;
            var finishRun = ctx.finish;

            /* A subagent's text is its own: parallel subagents write at once,
               so each streams into its card and ends up in its own parts. */
            /** @param {{ textSR: { finish(): void, raw?: string } | null, record: { parts: FluteAIPart[] } } | null | undefined} sub */
            function closeSubText(sub) {
                if (!sub || !sub.textSR) { return; }
                sub.textSR.finish();
                if (sub.textSR.raw) { sub.record.parts.push({ t: 'text', text: sub.textSR.raw }); }
                sub.textSR = null;
            }
            /** @param {{ textSR: { finish(): void, raw?: string } | null, record: { parts: FluteAIPart[] } } | null | undefined} sub */
            function closeFor(sub) {
                if (sub) { closeSubText(sub); } else { closeText(); }
            }

            return {
                thinkingDelta: /** @param {string} text */ function (text) {
                    if (!current()) { return; }
                    ensureBody();
                    // Reasoning and words interleave in a reasoning model's turn:
                    // neither closes the other — one thought, one paragraph.
                    if (!st.think) {
                        st.think = parts.reasoningLive();
                        hostOf(scope(), T.thinkTitle || T.thinkLabel).appendChild(st.think.el);
                    }
                    st.think.append(text);
                },
                thinkingDone: function () {
                    if (!current()) { return; }
                    closeThink();
                },
                plan: /** @param {{ title?: string, steps?: unknown[] }} p */ function (p) {
                    if (!current()) { return Promise.resolve(false); }
                    ensureBody();
                    closeText();
                    closeThink(true);
                    var record = { t: 'plan', title: p.title || T.planTitle, steps: p.steps || [], status: 'await' };
                    var card = parts.planNode(record);
                    blockingHost(scope()).appendChild(card);
                    attention.request();
                    return new Promise(function (resolve) {
                        parts.approvalButtons(card, T.planRun, T.planReject, /** @param {boolean} ok */ function (ok) {
                            if (!current()) { return; }
                            attention.release();
                            record.status = ok ? 'done' : 'denied';
                            parts.setPlanState(card, record.status);
                            pushPart(record, scope());
                            if (!ok) { showGap(); }
                            resolve(ok);
                        });
                    });
                },
                /* A delegated subagent opened: everything until agentEnd is
                   rendered inside its card so the tree stays readable. */
                agentStart: /** @param {{ id: string, title?: string, task?: string }} a */ function (a) {
                    if (!current()) { return; }
                    ensureBody();
                    closeText();
                    closeThink(true);
                    var record = { t: 'agent', id: a.id, title: a.title, task: a.task, status: 'running', parts: [] };
                    var card = parts.agentNode(record);
                    hostOf(null, a.title || T.agentTitle).appendChild(card);
                    st.agents[a.id] = {
                        record: record,
                        card: card,
                        body: card.querySelector('.flute-ai-agent-stream'),
                        row: aside.row(a.id, a.title || T.agentTitle, a.task || ''),
                    };
                    pushPart(record, null);
                    st.agentStack.push(a.id);
                },
                agentEnd: /** @param {{ id: string, error?: unknown, summary?: string }} a */ function (a) {
                    if (!current()) { return; }
                    closeThink(true);
                    var sub = st.agents[a.id];
                    closeSubText(sub);
                    var at = st.agentStack.indexOf(a.id);
                    if (at >= 0) { st.agentStack.splice(at, 1); }
                    if (!sub) { return; }
                    sub.record.status = a.error ? 'denied' : 'done';
                    sub.record.summary = a.summary || '';
                    parts.setAgentState(sub.card, sub.record.status, sub.record.summary);
                    aside.setRow(sub.row, sub.record.status, sub.record.summary
                        || (a.error ? ASIDE_T.failed : ASIDE_T.done));
                    showGap();
                },
                toolCall: /** @param {{ id?: string, ui?: boolean, kind?: string, auto?: boolean, confirm?: boolean, title?: string, call?: string, tool?: string, diff?: unknown }} call */ function (call) {
                    if (!current()) { return Promise.resolve(false); }
                    var perm = deps.perm();
                    ensureBody();
                    var sub = scope();
                    // A card or buttons are presentation: the words before them
                    // stay the answer. Any other call makes this turn work.
                    if (call.ui && !sub) {
                        view.commitAnswer();
                    } else {
                        closeFor(sub);
                        if (!sub) { view.demoteTurn(); }
                    }
                    closeThink(true);
                    var kind = call.kind || 'read';
                    /* `auto` is the server's own verdict — the only way the card
                       and the run agree on whether a decision is still coming.
                       The formula below is the fallback for journals recorded
                       before the flag existed; `confirm` means this one always
                       stops for a human (deletions, bans, writing scripts). */
                    var auto = typeof call.auto === 'boolean'
                        ? call.auto
                        // A presentation call (a card) never waits for a decision, even without the flag.
                        : !!call.ui || ((perm === 'full' || (perm === 'readonly' && kind !== 'write')) && !call.confirm);
                    // The admin allowed this tool for the rest of the answer: the server still waits, the panel answers.
                    var trusted = !auto && !!call.tool && !!(st.trusted && st.trusted[call.tool]);
                    // `kind` is persisted with the part: it picks the card's
                    // leading icon, so a reloaded transcript looks like the
                    // live one.
                    /** @type {FluteAIPart} */
                    var record = {
                        t: 'tool',
                        title: call.title,
                        call: call.call,
                        tool: call.tool || undefined,
                        kind: kind,
                        status: auto || trusted ? 'running' : 'await',
                        diff: call.diff || undefined
                    };
                    if (perm === 'readonly' && kind === 'write') {
                        record.status = 'denied';
                        record.note = T.deniedReadonly;
                        hostOf(sub, call.title).appendChild(parts.toolNode(record));
                        pushPart(record, sub);
                        return Promise.resolve(false);
                    }
                    var card = parts.toolNode(record);
                    hostOf(sub, call.title).appendChild(card);
                    // Pending per scope: parallel subagents have calls in flight at once.
                    (sub || st).toolPending = { record: record, card: card, sub: sub, t0: Date.now(), id: call.id || '' };
                    if (auto || trusted) {
                        return Promise.resolve(true);
                    }
                    attention.request();
                    // The work block may be collapsed: the question waits outside it,
                    // and files back into the block once answered.
                    if (!sub) { blockingHost(null).appendChild(card); }
                    // Waiting on the admin, not on the model: the pastime goes.
                    if (st.wait) { st.wait.hide(); } else { st.wait = { hide: function () {} }; }
                    return new Promise(function (resolve) {
                        parts.approvalButtons(card, T.allow, T.deny, /** @param {boolean} ok @param {boolean} rest @param {string} note */ function (ok, rest, note) {
                            if (!current()) { return; }
                            if (ok && rest && call.tool) {
                                st.trusted = st.trusted || {};
                                st.trusted[call.tool] = true;
                            }
                            attention.release();
                            if (!sub && st.workBody) { st.workBody.appendChild(card); }
                            if (ok) {
                                record.status = 'running';
                                parts.setToolState(card, 'running');
                            } else {
                                record.status = 'denied';
                                parts.setToolState(card, 'denied');
                                pushPart(record, sub);
                                (sub || st).toolPending = null;
                            }
                            resolve(ok ? true : (note || false));
                        }, call.tool ? T.allowRest : undefined, true);
                    });
                },
                toolResult: /** @param {string | { ms?: number, text?: string, diff?: unknown, widget?: FluteAIWidget, error?: unknown }} result */ function (result) {
                    var owner = scope() || st;
                    if (!current() || !owner.toolPending) { return; }
                    var pend = owner.toolPending;
                    owner.toolPending = null;
                    /** @type {unknown} */
                    var text = result;
                    /** @type {unknown} */
                    var diff = null;
                    /** @type {FluteAIWidget|null} */
                    var widget = null;
                    var failed = false;
                    var ms = null;
                    if (result && typeof result === 'object') {
                        ms = typeof result.ms === 'number' ? result.ms : null;
                        text = result.text || '';
                        diff = result.diff || null;
                        widget = result.widget || null;
                        failed = !!result.error;
                    }
                    pend.record.status = failed ? 'error' : 'done';
                    pend.record.result = text;
                    // The server's own measure when it sent one; the client
                    // clock (call → result) for everything else.
                    pend.record.ms = ms !== null ? ms : Date.now() - pend.t0;
                    if (diff) { pend.record.diff = diff; }
                    // A write that went through is a change this run can undo.
                    if (!failed && pend.record.kind === 'write') { st.writes = (st.writes || 0) + 1; }
                    parts.setToolState(pend.card, pend.record.status, text, diff || pend.record.diff);
                    parts.setToolTime(pend.card, pend.record.ms);
                    pushPart(pend.record, pend.sub);
                    // A card is an answer, not a step: it leaves the work log
                    // and stays visible next to the reply it belongs to.
                    // Cards belong to the answer — even one a subagent drew —
                    // never to the collapsed run block.
                    if (widget) {
                        var wrec = { t: 'widget', w: widget };
                        var wnode = parts.widgetNode(widget);
                        blockingHost(null).appendChild(wnode);
                        aside.artifact(wnode, widget.title || pend.record.title);
                        pushPart(wrec, null);
                    }
                    showGap();
                },
                tasks: /** @param {unknown[]} tasks */ function (tasks) {
                    if (!current()) { return; }
                    ensureBody();
                    closeText();
                    closeThink(true);
                    if (st.tasksRecord) {
                        st.tasksRecord.tasks = tasks;
                        parts.setTasks(st.tasksCard, tasks);
                    } else {
                        st.tasksRecord = { t: 'tasks', tasks: tasks };
                        st.tasksCard = parts.tasksNode(st.tasksRecord);
                        // Live above the composer; the record still goes into
                        // the transcript, so the finished run replays it inside
                        // the work log like every other step.
                        aside.live(st.tasksCard);
                        st.parts.push(st.tasksRecord);
                    }
                    showGap();
                },
                /* Which subagent the next event belongs to (fan-out events
                   carry `agent`); empty = the run itself or the latest agent. */
                actions: /** @param {unknown} list */ function (list) {
                    if (!current()) { return; }
                    st.actions = Array.isArray(list) ? list.slice(0, 3) : [];
                },
                /* What the run's tools read (log lines, errors, queries, files): the
                   footer and the citations are built from it when the run settles. */
                sources: /** @param {unknown} list */ function (list) {
                    if (!current() || !Array.isArray(list)) { return; }
                    var have = st.sources || (st.sources = []);
                    list.forEach(/** @param {{ id?: string }|null} s */ function (s) {
                        if (s && s.id && !have.some(/** @param {{ id?: string }} h */ function (h) { return h.id === s.id; })) { have.push(s); }
                    });
                },
                /* A model turn that called tools ended: its words were narration. */
                turn: /** @param {{ work?: boolean }|null} info */ function (info) {
                    if (!current() || st.route) { return; }
                    if (info && info.work === false) {
                        view.commitAnswer();
                    } else {
                        view.demoteTurn();
                        closeText();
                    }
                },
                toolStart: /** @param {string} title */ function (title) {
                    if (current()) { view.announceStep(title); }
                },
                selfnote: /** @param {string} text */ function (text) {
                    if (!current() || !text || !st.textSR) { return; }
                    var raw = st.textSR.raw || '';
                    if (raw.indexOf(text) < 0) { return; }
                    var rest = raw.replace(text, '').replace(/^\s+/, '');
                    var el = st.textEl;
                    // The old stream drains into the detached element; the
                    // rest starts over in a fresh one at the same place.
                    st.textSR.finish();
                    if (rest && el) {
                        var fresh = /** @type {HTMLElement} */ (el.cloneNode(false));
                        el.replaceWith(fresh);
                        st.textEl = fresh;
                        st.textSR = new MD.Stream(fresh);
                        st.textSR.append(rest);
                    } else {
                        if (el) { el.remove(); }
                        st.textSR = null;
                        st.textEl = null;
                    }
                    var note = { t: 'think', text: text, dur: 0 };
                    view.hostOf(null, T.thinkTitle || T.thinkLabel).appendChild(parts.reasoningNode(note));
                    pushPart(note, null);
                },
                route: /** @param {string} id */ function (id) {
                    st.route = id || '';
                },
                limit: /** @param {{ reason?: string }|null} info */ function (info) {
                    if (!current()) { return; }
                    st.limit = (info && info.reason) || 'steps';
                },
                compacted: /** @param {{ summary?: string, upto?: number }} c */ function (c) {
                    if (!current()) { return; }
                    var d = store.active();
                    if (d && c.summary) {
                        var base = d.sum ? Math.min(d.sum.upto || 0, d.msgs.length) : 0;
                        d.sum = { text: c.summary, upto: base + (c.upto || 0) };
                        store.save();
                    }
                    deps.compactNote(el);
                },
                question: /** @param {{ question: string, topic?: string, options?: unknown[] }} q */ function (q) {
                    if (!current()) { return Promise.resolve(''); }
                    ensureBody();
                    closeText();
                    closeThink(true);
                    var sub = scope();
                    /** @type {FluteAIPart} */
                    var record = { t: 'question', question: q.question, topic: q.topic || '', options: q.options || [] };
                    var card = parts.questionNode(record);
                    blockingHost(sub).appendChild(card);
                    pushPart(record, sub);
                    attention.request();
                    if (st.wait) { st.wait.hide(); } else { st.wait = { hide: function () {} }; }
                    return new Promise(function (resolve) {
                        parts.questionControls(card, record.options, /** @param {string} answer */ function (answer) {
                            if (!current()) { return; }
                            attention.release();
                            record.answer = answer;
                            var settled = parts.questionNode(record);
                            card.replaceWith(settled);
                            showGap();
                            resolve(answer);
                        });
                    });
                },
                textDelta: /** @param {string} text */ function (text) {
                    if (!current()) { return; }
                    ensureBody();
                    var sub = scope();
                    var owner = sub || st;
                    if (owner.textSR) {
                        owner.textSR.append(text);
                        if (!sub && st.textEl) { view.clipLive(st.textEl); }
                        return;
                    }
                    // The answer is written below the work block; if more
                    // work follows, closeText() moves it in as narration.
                    var block = doc.createElement('div');
                    block.className = 'flute-ai-text flute-ai-md';
                    (sub ? sub.body : view.body).appendChild(block);
                    if (!sub) {
                        st.textEl = block;
                        // After the first step the words may be thinking aloud: a window on their last lines until the turn says what they were.
                        if (st.workSteps > 0) { block.classList.add('is-live-text'); }
                        view.foldWork();
                    }
                    owner.textSR = new MD.Stream(block);
                    owner.textSR.append(text);
                },
                /* Server retried the whole attempt: whatever this attempt had
                   streamed is void, so the bubble starts over. */
                retrying: /** @param {{ wait?: number, attempt?: number, max?: number }} info */ function (info) {
                    if (!current()) { return; }
                    resetStream();
                    var line = info.wait && T.run && T.run.retryIn ? T.run.retryIn
                        : (T.run && T.run.retrying ? T.run.retrying : 'Retry :n/:max');
                    setRunStatus(line
                        .replace(':s', info.wait || 0)
                        .replace(':n', info.attempt || 1)
                        .replace(':max', info.max || 1), 'warn');
                },
                stalled: /** @param {{ message?: string }} info */ function (info) {
                    if (!current()) { return; }
                    setRunStatus(info.message || (T.run && T.run.stalled) || '', 'warn');
                },
                reconnecting: function () {
                    if (!current()) { return; }
                    setRunStatus((T.run && T.run.background) || '', 'wait');
                },
                warning: /** @param {{ message?: string }} info */ function (info) {
                    if (!current()) { return; }
                    setRunStatus(info.message || '', 'warn');
                },
                done: function () {
                    if (!current()) { return; }
                    finishRun(false);
                },
                error: /**
                 * @param {string} [message]
                 * @param {string} [why]
                 * @param {string} [detail]
                 */ function (message, why, detail) {
                    if (!current()) { return; }
                    // The transport reconnects on its own (see the contract);
                    // error() means the run is terminally lost. Keep whatever
                    // streamed in and offer a retry.
                    finishRun(false, true, message || '', why || '', detail || '');
                },
            };
        }

        return { build: build };
    }

    global.FluteAIRunEvents = { create: create };
})(window);
