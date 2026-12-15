// @ts-check
/**
 * Flute AI run lifecycle: start or re-attach to a run, settle the message it produced, and pick up runs that outlived the page.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIRun) {
        return;
    }

    /**
     * @param {FluteAIRunDeps} deps
     * @returns {FluteAIRunApi}
     */
    function create(deps) {
        var app = deps.app;
        var T = deps.T;
        var store = deps.store;
        var parts = deps.parts;
        var attention = deps.attention;
        var aside = deps.aside;
        var thread = deps.thread;
        var TRANSPORT = deps.transport;
        var setBusy = deps.setBusy;
        var processQueue = deps.processQueue;
        var buildRequest = deps.buildRequest;
        var renderChrome = deps.renderChrome;
        var renderMessages = deps.renderMessages;
        var selectDialog = deps.selectDialog;
        var follow = thread.follow;
        var clear = parts.clear;

        var VIEW = global.FluteAIRunView.create({
            T: T,
            parts: parts,
            aside: aside,
            thread: thread,
        });
        var EVENTS = global.FluteAIRunEvents.create({
            T: T,
            MD: deps.MD,
            parts: parts,
            store: store,
            aside: aside,
            attention: attention,
            compactNote: thread.compactNote,
            perm: deps.perm,
            updateUsage: deps.updateUsage,
        });

        var renderRunList = global.FluteAIRunList.create({
            app: app,
            T: T,
            store: store,
            clear: clear,
            open: function (/** @type {FluteAIRunInfo} */ r) {
                if (r.dialog && r.dialog !== store.activeId()) {
                    selectDialog(r.dialog, function () { attachRun(r.run, r.dialog); });
                    return;
                }
                attachRun(r.run, r.dialog);
            },
        });

        /** @type {{ finish(discard: boolean): void, stopClock(): void, handle?: { detach?(): void } | null }|null} */
        var run = null;

        /**
         * @param {string} message
         * @param {FluteAIMsg|null} [variantBase]
         * @param {{ run: string, seq?: number, dialog?: string }} [resume] attach to a run already going on
         *        the server (page reload, other tab) instead of starting one.
         */
        function startReply(message, variantBase, resume) {
            var transport = TRANSPORT.get();
            if (!transport) { return; }
            thread.clearErrNotes();
            var open = store.active();
            var tail = open && open.msgs.length ? open.msgs[open.msgs.length - 1] : null;
            if (tail && tail.refused) {
                delete tail.refused;
                store.save();
            }
            setBusy(true);
            thread.stickToEnd();
            thread.hideHero();
            app.classList.add('is-chatting');

            var view = VIEW.open({ isCurrent: function () { return run === st; } });
            var st = view.st;
            var el = view.el;

            run = st;
            thread.mount(el);
            follow(true);

            /**
             * @param {boolean} discard
             * @param {boolean} [failed]
             * @param {string} [reason]
             * @param {string} [why]
             * @param {string} [detail]
             */
            function finishRun(discard, failed, reason, why, detail) {
                if (run !== st) { return; }
                run = null;
                view.setRunStatus('');
                attention.release();
                doc.dispatchEvent(new global.CustomEvent('flute:ai-status', {
                    detail: { state: discard ? 'idle' : failed ? 'error' : 'done' },
                }));
                // Nobody was watching: ping the tab so a long task doesn't
                // silently end unseen.
                if (!discard && attention.announce && doc.hidden) {
                    attention.announce(failed
                        ? ((T.run && T.run.failed) || '')
                        : ((T.run && T.run.done) || ''));
                }
                if (st.handle) { try { st.handle.stop(); } catch (e) {} }
                view.closeThink(true);
                aside.clearLive();
                view.stopClock();
                st.agentStack.forEach(/** @param {string} id */ function (id) {
                    var sub = st.agents[id];
                    if (!sub) { return; }
                    sub.record.status = 'denied';
                    parts.setAgentState(sub.card, 'denied', '');
                });
                st.agentStack = [];
                if (st.toolPending) {
                    var cut = st.toolPending;
                    var ran = cut.record.status === 'running';
                    cut.record.status = 'denied';
                    cut.record.note = T.toolInterrupted;
                    parts.setToolState(cut.card, 'denied', '', undefined, T.toolInterrupted);
                    // A card stopped while it asked for approval waits outside the steps; a reload shows it among them.
                    if (!cut.sub && st.workBody && cut.card.parentNode !== st.workBody) { st.workBody.appendChild(cut.card); }
                    view.pushPart(cut.record, cut.sub);
                    st.toolPending = null;
                    // Stopping does not stop a call already running on the server: its result is kept, so Continue does not redo it.
                    if (halted && !discard && ran && cut.id && st.run) { recoverResult(st.run, cut, 0); }
                }
                // After the cut call is recorded: the summary counts recorded steps, as a reload does.
                view.sealWork();
                var answered = st.parts.filter(/** @param {FluteAIPart} p */ function (p) { return p.t === 'text' && !p.mid; })
                    .map(/** @param {FluteAIPart} p */ function (p) { return p.text; }).join('\n');
                if (st.textSR && st.textSR.raw && view.isFiller(st.textSR.raw, answered)) {
                    // A one-line "done, all said" after the real answer (the
                    // model's extra turn after showing a card) is dropped.
                    st.textSR.finish();
                    if (st.textEl) { st.textEl.remove(); }
                } else if (st.textSR && st.textSR.raw) {
                    st.textSR.finish();
                    st.parts.push({ t: 'text', text: st.textSR.raw });
                } else if (!answered) {
                    // The run ended on a step: the last thing the assistant
                    // said is all the admin gets, so it is the answer.
                    view.promoteLastText();
                }
                // A spent quota or a rate limit mid-task is a pause, not a
                // failure: what was done is kept and Continue resumes it.
                if (failed && !discard && (why === 'quota' || why === 'rate' || why === 'paused') && st.parts.length) {
                    st.limit = why;
                    failed = false;
                }
                var d = store.active();
                var asked = d && d.msgs.length ? d.msgs[d.msgs.length - 1] : null;
                if (why === 'elevation' && asked && asked.role === 'user') {
                    asked.refused = why;
                    store.save();
                }
                if (discard || !st.parts.length) {
                    // A regeneration that produced nothing puts the previous
                    // answer back untouched.
                    if (variantBase && d) {
                        d.msgs.push(variantBase);
                        store.save();
                        renderMessages();
                        renderChrome();
                    }
                    st.el.remove();
                    setBusy(false);
                    if (failed && !discard) { thread.errNote(reason, null, why, detail); }
                    processQueue(halted);
                    return;
                }
                if (st.tasksCard) {
                    parts.setTasks(st.tasksCard, st.tasksRecord.tasks, true);
                    st.tasksCard.open = false;
                    view.body.insertBefore(st.tasksCard, view.body.firstChild);
                }
                if (st.writes && st.run) {
                    var changes = { t: 'changes', n: st.writes, run: st.run };
                    st.parts.push(changes);
                    view.body.appendChild(parts.changesNode(changes));
                }
                if (st.sources && st.sources.length) {
                    var cited = { t: 'sources', list: st.sources.slice(0, 24) };
                    st.parts.push(cited);
                    view.body.appendChild(parts.sourcesNode(cited));
                    global.FluteAISources.cite(view.body);
                }
                if (st.actions && st.actions.length) {
                    var offer = { t: 'actions', list: st.actions };
                    st.parts.push(offer);
                    view.body.appendChild(parts.actionsNode(offer));
                }
                // Stopped by hand: the answer says so and offers Continue, like a run cut short by a limit.
                if (halted && !discard && !st.limit) { st.limit = 'stopped'; }
                if (st.limit) {
                    var limit = { t: 'limit', kind: st.limit };
                    st.parts.push(limit);
                    view.body.appendChild(parts.limitNode(limit));
                }
                /** @type {FluteAIMsg} */
                var m;
                if (variantBase) {
                    m = variantBase;
                    store.addVariant(m, st.parts);
                } else {
                    m = { role: 'ai', parts: st.parts };
                }
                if (d) {
                    d.msgs.push(m);
                    store.touch(d);
                    store.save();
                    renderChrome();
                }
                thread.finalize(st.el, m);
                setBusy(false);
                if (failed) { thread.errNote(reason, null, why, detail); }
                processQueue(halted);
                // Buttons under the answer already are the next step; a stopped or cut-short run has none to guess.
                if (!halted && !failed && !st.limit && !(st.actions && st.actions.length)) { deps.offerNext(m); }
            }
            var halted = false;
            st.finish = /** @param {boolean} discard */ function (discard) { halted = true; finishRun(discard); };
            st.stopClock = view.stopClock;

            var events = EVENTS.build({
                view: view,
                isCurrent: function () { return run === st; },
                finish: finishRun,
            });

            st.handle = resume && transport.attach
                ? transport.attach(resume.run, resume.seq || 0, events, resume.dialog)
                : transport.send(buildRequest(message), events);
            st.run = st.handle && st.handle.run;
        }

        /**
         * The call a stop cut off finishes on the server and lands in the run journal; it replaces the "interrupted" note.
         * ponytail: polls about 30 s; a slower call stays interrupted until the server journals the end of a cancelled run.
         * @param {string} runId
         * @param {{ id: string, record: FluteAIPart, card: Element }} cut
         * @param {number} tries
         */
        function recoverResult(runId, cut, tries) {
            var transport = TRANSPORT.get();
            if (!transport || !transport.journal) { return; }
            transport.journal(runId).then(/** @param {FluteAIJournalEvent[]} events */ function (events) {
                var hit = events.filter(function (/** @type {FluteAIJournalEvent} */ e) { return e.event === 'tool_result' && String(e.data.id || '') === cut.id; })[0];
                if (!hit) {
                    if (tries < 15) { global.setTimeout(function () { recoverResult(runId, cut, tries + 1); }, 2000); }
                    return;
                }
                var data = hit.data;
                cut.record.status = data.error ? 'error' : 'done';
                cut.record.result = String(data.result || '');
                if (typeof data.ms === 'number') { cut.record.ms = data.ms; }
                if (data.diff) { cut.record.diff = data.diff; }
                delete cut.record.note;
                parts.setToolState(cut.card, cut.record.status, cut.record.result, cut.record.diff);
                parts.setToolTime(cut.card, cut.record.ms);
                store.save();
            });
        }

        /** @param {boolean} discard */
        function cancelStream(discard) {
            attention.release();
            if (run) { run.finish(discard); }
        }

        /**
         * @param {string} runId
         * @param {string} [dialog]
         */
        function attachRun(runId, dialog) {
            if (!run) { startReply('', null, { run: runId, seq: 0, dialog: dialog }); }
        }

        /** Runs survive the page: the open dialog's run reattaches into its bubble, the rest surface in the rail. */
        function resumeRuns() {
            var transport = TRANSPORT.get();
            if (!transport || !transport.runs) { return; }

            transport.runs().then(/** @param {FluteAIRunInfo[]} runs */ function (runs) {
                if (!deps.alive()) { return; }
                // `stale` is a run whose process died: the cron sweeper will
                // requeue or fail it. Listing it as live work would be a lie.
                var pending = runs.filter(function (r) {
                    return (r.status === 'running' || r.status === 'queued') && !r.stale;
                });
                var failed = runs.filter(function (r) { return r.status === 'error'; });

                renderRunList(pending);

                var here = pending.filter(function (r) { return r.dialog && r.dialog === store.activeId(); });
                if (here.length && !run) {
                    // after=0: replay the whole journal into the fresh bubble.
                    startReply('', null, { run: here[0].run, seq: 0, dialog: here[0].dialog });
                } else if (!run) {
                    // Finished while the tab was closed: the dialog still ends
                    // on the user's message, so replay the answer in.
                    var d = store.active();
                    var last = d && d.msgs.length ? d.msgs[d.msgs.length - 1] : null;
                    // A refused message never started a run: an older finished one of this dialog is not its answer.
                    var missed = last && last.role === 'user' && !last.refused && runs.filter(function (r) {
                        return r.status === 'done' && r.dialog === store.activeId();
                    })[0];
                    if (missed) { startReply('', null, { run: missed.run, seq: 0, dialog: missed.dialog }); }
                }

                // Only a failure that is still the end of the dialog: an answer
                // after it (a later run succeeded) makes the old note stale.
                var open = store.active();
                var tail = open && open.msgs.length ? open.msgs[open.msgs.length - 1] : null;
                var lastFailed = failed.filter(function (r) { return r.dialog && r.dialog === store.activeId(); })[0];
                if (lastFailed && !run && tail && tail.role === 'user') { showRunFailure(lastFailed); }
            });
        }

        /* A run that died while nobody watched: offer a server-side retry, which replays the request. */
        /** @param {FluteAIRunInfo} info */
        function showRunFailure(info) {
            thread.errNote(info.error || (T.run && T.run.failed) || '', function () {
                var transport = TRANSPORT.get();
                if (!transport || !transport.retry) { return; }
                transport.retry(info.run).then(/** @param {{ ok: boolean, error: string }} res */ function (res) {
                    if (res.ok) { startReply('', null, { run: info.run, seq: 0, dialog: info.dialog }); return; }
                    // 409: the run already finished; the server says so in the admin's language.
                    global.FluteAIPrimitives.toast(res.error || T.errNet || '');
                });
            }, '', info.detail || '');
        }

        return {
            start: startReply,
            cancel: cancelStream,
            attach: attachRun,
            detach: function () {
                // The run belongs to the server: detach, never cancel — the
                // rail picks it back up when the screen returns.
                if (run && run.handle && run.handle.detach) {
                    try { run.handle.detach(); } catch (e) {}
                }
                if (run) { run.stopClock(); }
                run = null;
            },
            resumeRuns: resumeRuns,
            isRunning: function () { return run !== null; },
        };
    }

    global.FluteAIRun = { create: create };
})(window);
