// @ts-check
/**
 * Flute AI run answer view: ONE work block for everything the run did, the answer below it, and the part list the saved message is built from.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIRunView) {
        return;
    }

    var WORK = ['think', 'tool', 'agent'];

    /** @typedef {{ record: { parts: unknown[] }, card?: Element, body: Element, row: FluteAIAsideRow | null }} FluteAIAgentScope */

    /** @param {{ T: FluteAIL10nTable, parts: FluteAIPartsApi, aside: FluteAIAsideApi, thread: { messages: FluteAIMessageApi } }} deps */
    function create(deps) {
        var T = deps.T;
        var parts = deps.parts;
        var aside = deps.aside;
        var clear = parts.clear;

        /** @param {{ isCurrent(): boolean }} opts */
        function open(opts) {
            var shell = deps.thread.messages.live();
            var el = shell.el;
            var body = shell.body;

            /** @type {any} */
            var st = {
                el: el,
                parts: [],
                think: null,
                textSR: null,
                textEl: null,
                toolPending: null,
                tasksRecord: null,
                tasksCard: null,
                agents: {},
                agentStack: [],
                work: null,
                workBody: null,
                workSteps: 0,
                workFrom: Date.now(),
                midParts: [],
                handle: null,
                statusEl: null,
                clockTimer: 0,
                stepLabel: '',
            };

            function mountWork() {
                st.work = parts.workNode('');
                st.work.classList.add('is-live');
                // Open while the run goes on, so the reasoning and the steps are read as they arrive; sealWork folds it.
                st.work.open = true;
                st.workBody = st.work.querySelector(':scope > .flute-ai-fold__body');
                body.insertBefore(st.work, body.firstChild);
                st.workSteps = 0;
                st.workFolded = false;
                st.stepLabel = '';
                paintLive();
            }

            function paintLive() {
                // The collapsed launcher reads this (shell-ai-status.js): the run goes on while the panel is shut.
                if (!opts || !opts.isCurrent || opts.isCurrent()) {
                    doc.dispatchEvent(new global.CustomEvent('flute:ai-status', { detail: { state: 'working', steps: st.workSteps } }));
                }
                // Past 30 s of work: something to watch (shell-ai-wait.js).
                if (!st.wait && Date.now() - st.workFrom > 30000) {
                    st.wait = (global.FluteAIWait && global.FluteAIWait.show(el, T)) || { hide: function () {} };
                }
                if (!st.work || !st.work.classList.contains('is-live')) { return; }
                parts.setWorkLive(st.work, st.stepLabel || T.thinking || '', Date.now() - st.workFrom);
            }
            mountWork();
            st.clockTimer = global.setInterval(paintLive, 1000);
            /* The run waits for the admin's password, not for the model: the clock stands still meanwhile. */
            var pausedAt = 0;
            /** @param {Event} e */
            function onElevation(e) {
                var opened = !!(/** @type {CustomEvent} */ (e).detail || {}).open;
                if (opened && st.clockTimer) {
                    pausedAt = Date.now();
                    global.clearInterval(st.clockTimer);
                    st.clockTimer = 0;
                } else if (!opened && pausedAt) {
                    st.workFrom += Date.now() - pausedAt;
                    pausedAt = 0;
                    st.clockTimer = global.setInterval(paintLive, 1000);
                    paintLive();
                }
            }
            doc.addEventListener('flute:elevation', onElevation);
            function stopClock() {
                doc.removeEventListener('flute:elevation', onElevation);
                pausedAt = 0;
                if (st.clockTimer) { global.clearInterval(st.clockTimer); st.clockTimer = 0; }
                if (st.wait) { st.wait.hide(); }
            }

            // Kept for the event map: the work line is the status now.
            function ensureBody() {}
            function showGap() {}

            /* A text block is written below the work block; if more work follows it was thinking aloud and moves into the block as narration. */
            /** @param {Element|null} el */
            function unclip(el) {
                if (el) { el.classList.remove('is-live-text', 'is-clipped'); }
            }
            /** The live window fades its top only once the text outgrows it. @param {HTMLElement} el */
            function clipLive(el) {
                if (el.classList.contains('is-live-text') && !el.classList.contains('is-clipped') && el.scrollHeight > el.clientHeight + 2) {
                    el.classList.add('is-clipped');
                }
            }

            function closeText() {
                if (!st.textSR) { return; }
                unclip(st.textEl);
                st.textSR.finish();
                if (st.textSR.raw) {
                    var record = { t: 'text', text: st.textSR.raw, mid: 1 };
                    st.parts.push(record);
                    st.midParts.push({ record: record, el: st.textEl });
                    if (st.textEl) {
                        st.textEl.classList.add('is-narration');
                        if (st.workBody && st.textEl.parentNode === body) { st.workBody.appendChild(parts.foldNarration(st.textEl)); }
                    }
                } else if (st.textEl) {
                    st.textEl.remove();
                }
                st.textSR = null;
                st.textEl = null;
            }
            /* Text before a presentation call (card, buttons) is answer; only a working call later in the same turn (demoteTurn) makes it narration. */
            st.turnAnswers = [];
            function commitAnswer() {
                if (!st.textSR) { return; }
                unclip(st.textEl);
                st.textSR.finish();
                if (st.textSR.raw) {
                    var record = { t: 'text', text: st.textSR.raw };
                    st.parts.push(record);
                    st.turnAnswers.push({ record: record, el: st.textEl });
                } else if (st.textEl) {
                    st.textEl.remove();
                }
                st.textSR = null;
                st.textEl = null;
            }
            function demoteTurn() {
                st.turnAnswers.forEach(function (/** @type {any} */ a) {
                    a.record.mid = 1;
                    st.midParts.push(a);
                    if (a.el) {
                        a.el.classList.add('is-narration');
                        if (st.workBody) { st.workBody.appendChild(parts.foldNarration(a.el)); }
                    }
                });
                st.turnAnswers = [];
            }

            /* The run ended on a step: the last narration IS the answer. */
            function promoteLastText() {
                var last = st.midParts.pop();
                if (!last) { return; }
                delete last.record.mid;
                if (last.el) {
                    last.el.classList.remove('is-narration');
                    var fold = last.el.parentElement && last.el.parentElement.closest('.flute-ai-reasoning');
                    body.appendChild(last.el);
                    if (fold) { fold.remove(); }
                }
            }
            /* The last turn only closes off an answer the turn before already
               gave: short, while that one was substantial. */
            /** @param {unknown} text @param {unknown} answered */
            function isFiller(text, answered) {
                var tail = String(text || '').trim();
                return tail.length > 0 && tail.length < 90
                    && String(answered || '').trim().length > Math.max(160, tail.length * 3);
            }

            /* Also called defensively before any card or text: a lost
               thinking_done must not leave the block open forever. */
            function closeThink() {
                if (!st.think) { return; }
                var think = st.think;
                st.think = null;
                var dur = think.done();
                if (think.raw()) { pushPart({ t: 'think', text: think.raw(), dur: dur }, scope()); }
                else { think.el.remove(); }
            }

            function scope() {
                if (st.route && st.agents[st.route]) { return st.agents[st.route]; }
                var id = st.agentStack[st.agentStack.length - 1];
                return id ? st.agents[id] || null : null;
            }

            function sealWork() {
                unclip(st.textEl);
                if (!st.work) { return; }
                var work = st.work;
                st.work = null;
                work.classList.remove('is-live');
                if (!st.workBody || !st.workBody.childElementCount) {
                    work.remove();
                    return;
                }
                var ms = Date.now() - st.workFrom;
                // Wall-clock time of the run, kept on its first step so a
                // reload prints the same line.
                for (var i = 0; i < st.parts.length; i++) {
                    if (WORK.indexOf(st.parts[i].t) >= 0) { st.parts[i].wms = ms; break; }
                }
                var calls = st.parts.filter(/** @param {FluteAIPart} p */ function (p) { return p.t === 'tool' || p.t === 'agent'; }).length;
                parts.setWorkLabel(work, parts.workSummary(calls, ms), false);
                if (global.FluteAIScroll) { global.FluteAIScroll.lock(work, 200); }
                work.open = false;
            }
            /* Steps land in the work block and name its line as they go;
               anything that BLOCKS the run (a plan, a question) or that the
               run SHOWS (a card) goes below it, next to the answer. */
            /** @param {FluteAIAgentScope | null} sub @param {string} [label_] @returns {Element} */
            function hostOf(sub, label_) {
                if (sub) {
                    aside.setRow(sub.row, 'running', label_ || '');
                    return sub.body;
                }
                if (!st.work) { mountWork(); }
                if (st.workFolded) {
                    st.workFolded = false;
                    st.work.open = true;
                }
                st.workSteps++;
                st.stepLabel = label_ || '';
                paintLive();
                return st.workBody;
            }
            /* The model began writing a call: the block names it while the arguments arrive (a whole file takes
               a while), instead of saying it is still thinking. */
            /** @param {string} label_ */
            function announceStep(label_) {
                if (!label_) { return; }
                if (!st.work) { mountWork(); }
                st.stepLabel = label_;
                paintLive();
            }
            /* The answer starts: the block folds now, before there is text to read, so nothing moves under the
               reader when the run ends. More work after that text reopens it (hostOf). */
            function foldWork() {
                if (!st.work || !st.work.open) { return; }
                if (global.FluteAIScroll) { global.FluteAIScroll.lock(st.work, 200); }
                st.work.open = false;
                st.workFolded = true;
            }
            /** @param {FluteAIAgentScope | null} sub */
            function blockingHost(sub) {
                return sub ? sub.body : body;
            }
            /** @param {FluteAIPart} part @param {FluteAIAgentScope | null} sub */
            function pushPart(part, sub) {
                if (sub) { sub.record.parts.push(part); } else { st.parts.push(part); }
            }

            /** @param {string} [text] @param {string} [tone] */
            function setRunStatus(text, tone) {
                if (!text) {
                    if (st.statusEl) { st.statusEl.remove(); st.statusEl = null; }
                    return;
                }
                if (!st.statusEl) {
                    st.statusEl = doc.createElement('div');
                    st.statusEl.className = 'flute-ai-runstatus';
                    el.appendChild(st.statusEl);
                }
                st.statusEl.dataset.tone = tone || 'wait';
                st.statusEl.textContent = text;
            }
            /* A retried attempt replays from scratch — drop what it printed. `writes` stays: those changes already happened on the server. */
            function resetStream() {
                if (st.textSR) { st.textSR.finish(); }
                st.parts = [];
                st.textSR = null;
                st.textEl = null;
                st.think = null;
                st.toolPending = null;
                st.tasksRecord = null;
                st.tasksCard = null;
                st.agents = {};
                st.agentStack = [];
                st.route = '';
                st.sources = null;
                st.actions = null;
                st.midParts = [];
                st.turnAnswers = [];
                st.limit = false;
                aside.clearLive();
                clear(body);
                st.workFrom = Date.now();
                mountWork();
            }

            return {
                st: st,
                el: el,
                body: body,
                ensureBody: ensureBody,
                showGap: function () { if (opts.isCurrent()) { showGap(); } },
                closeText: closeText,
                promoteLastText: promoteLastText,
                isFiller: isFiller,
                commitAnswer: commitAnswer,
                demoteTurn: demoteTurn,
                closeThink: closeThink,
                scope: scope,
                sealWork: sealWork,
                hostOf: hostOf,
                foldWork: foldWork,
                clipLive: clipLive,
                announceStep: announceStep,
                blockingHost: blockingHost,
                pushPart: pushPart,
                setRunStatus: setRunStatus,
                resetStream: resetStream,
                stopClock: stopClock,
            };
        }

        return { open: open };
    }

    global.FluteAIRunView = { create: create };
})(window);
