// @ts-check
/** Flute AI composer: input, send/stop, message queue, image attachments, behaviour picker and the request payload a run starts from. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIComposer) {
        return;
    }

    /**
     * @param {FluteAIComposerDeps} deps
     * @returns {FluteAIComposerApi}
     */
    function create(deps) {
        var app = deps.app;
        var input = deps.input;
        var send = deps.send;
        var T = deps.T;
        var store = deps.store;
        var parts = deps.parts;
        var on = deps.on;
        var thread = deps.thread;
        var plan = deps.plan;
        var attention = deps.attention;
        var TRANSPORT = deps.transport;
        var startReply = deps.startReply;
        var cancelStream = deps.cancelStream;
        var renderChrome = deps.renderChrome;
        var follow = thread.follow;
        var appendBubble = thread.appendBubble;
        var showConnectNote = thread.connectNote;

        var idlePlaceholder = input.getAttribute('placeholder') || '';
        function syncSend() {
            var busy = app.classList.contains('is-busy');
            var draft = (input.value || '').trim() !== '' || (!!files && files.count() > 0);
            app.classList.toggle('has-draft', draft);
            send.toggleAttribute('data-fx-on', draft);
            var fx = global.FluteEffects;
            if (draft && fx && fx.metal) { fx.metal(/** @type {HTMLElement} */ (send)); }
            // While busy the button stops only when there is nothing typed; with a draft it queues.
            var label = !busy ? T.send : (draft ? queue.addLabel : T.stop);
            send.setAttribute('data-tooltip', label);
            send.setAttribute('aria-label', label);
            if (next) { next.sync(); }
        }
        /** @param {boolean} on_ */
        function setBusy(on_) {
            app.classList.toggle('is-busy', on_);
            var box = app.querySelector('.flute-aip__box');
            if (box) { box.toggleAttribute('data-fx-on', on_); }
            input.setAttribute('placeholder', on_ && T.queuePlaceholder ? T.queuePlaceholder : idlePlaceholder);
            syncSend();
        }

        var queue = /** @type {NonNullable<Window['FluteAIQueue']>} */ (global.FluteAIQueue).create({
            host: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-queue]')),
            T: T,
            label: function (/** @type {string} */ text) { return text; },
            interrupt: function () { if (app.classList.contains('is-busy')) { cancelStream(false); } else { processQueue(); } },
        });
        /** @param {boolean} [stopped] the run was stopped by hand */
        function processQueue(stopped) {
            if (!queue.resumes(!!stopped) || app.classList.contains('is-busy')) { return; }
            setTimeout(function () {
                if (!queue.size() || app.classList.contains('is-busy')) { return; }
                var text = /** @type {string} */ (queue.shift());
                pushUserMessage(text);
                startReply(text);
                files.clear();
            }, 320);
        }

        /**
         * @param {string} message
         * @returns {FluteAIRequest}
         */
        function buildRequest(message) {
            var d = store.active();
            /** @type {FluteAIMsg[]} */
            var history = [];
            if (d) {
                // Auto-compacted dialogs send the stored digest + the tail
                // after it instead of the full message list (see `compacted`).
                var base = d.sum ? Math.min(d.sum.upto || 0, d.msgs.length) : 0;
                history = d.msgs.slice(base, -1);
                if (d.sum && d.sum.text) {
                    history = /** @type {FluteAIMsg[]} */ ([{ role: 'summary', text: d.sum.text }]).concat(history);
                }
            }
            /** @type {FluteAIRequest} */
            var request = {
                message: message,
                mode: currentMode,
                permission: perm,
                dialog: d ? d.id : null,
                context: pageContext(),
                history: history,
            };
            // A screen task: the server builds the prompt and the tool scope from its id; the text is the admin's request.
            var task = global.FluteAIContext && global.FluteAIContext.action ? global.FluteAIContext.action() : null;
            if (task) { request.action = task; request.input = { request: message, page: global.location.pathname + global.location.search }; }
            if (modes.unlimited()) { request.unlimited = true; }
            if (modes.speed() === 'normal') { request.speed = 'normal'; }
            if (files.count()) { request.images = files.payload(); }

            return request;
        }

        /* Input takes the full width above the controls once it wraps; back to the row when empty, or the pill jumps on every wrap. */
        const box = input.closest('.flute-aip__box');
        function autosize() {
            // Empty = the CSS height: a placeholder wrapped while the panel was still
            // opening (narrow) must not leave the field taller than its row.
            if (input.value === '') {
                input.style.height = '';
                if (box) { box.classList.remove('is-tall'); }
                return;
            }
            input.style.height = 'auto';
            var h = Math.min(input.scrollHeight, 240);
            input.style.height = h + 'px';
            if (!box) { return; }
            if (input.value === '') {
                box.classList.remove('is-tall');
            } else if (h > 40 && !box.classList.contains('is-tall')) {
                box.classList.add('is-tall');
                input.style.height = 'auto';
                input.style.height = Math.min(input.scrollHeight, 240) + 'px';
            }
        }
        on(input, 'input', autosize);
        on(input, 'input', syncSend);
        // The panel opens/resizes with an animation: re-fit once the width settles.
        if (global.ResizeObserver) {
            var lastWidth = 0;
            new ResizeObserver(/** @param {ResizeObserverEntry[]} entries */ function (entries) {
                var w = Math.round(entries[0].contentRect.width);
                if (w !== lastWidth) { lastWidth = w; autosize(); }
            }).observe(input);
        }

        var files = global.FluteAIFiles.create({
            app: app, input: input, on: on, T: T, parts: parts, store: store,
            onChange: function () { syncSend(); },
        });

        /* The admin page the owner came from, while it is fresh: an hour-old page is not what they are looking at. */
        function pageContext() {
            if (global.FluteAIContext) { return global.FluteAIContext.request(); }
            try {
                var from = JSON.parse(global.sessionStorage.getItem('flute.ai.from') || 'null');
                if (from && Date.now() - (from.at || 0) < 30 * 60 * 1000) {
                    return { page: String(from.title || ''), path: String(from.path || '') };
                }
            } catch (e) { /* no storage, no hint */ }
            return { page: '' };
        }

        function pageTitle() {
            return pageContext().page;
        }

        var next = /** @type {NonNullable<Window['FluteAINext']>} */ (global.FluteAINext).create({
            app: app, input: input, on: on, store: store, transport: TRANSPORT,
            idle: function () { return !app.classList.contains('is-busy') && !queue.size() && !files.count(); },
        });

        var menu = global.FluteAIMenu
            ? global.FluteAIMenu.create({ panel: app, input: input, T: T, pageTitle: pageTitle, autosize: autosize })
            : { handleKey: function () { return false; }, close: function () {} };

        /** @param {string} text */
        function pushUserMessage(text) {
            thread.applyRewrite();
            var d = store.ensureActive();
            if (d.msgs.length) { delete d.msgs[d.msgs.length - 1].next; }
            /** @type {FluteAIMsg} */
            var m = { role: 'user', text: text };
            var sentWith = global.FluteAIContext ? global.FluteAIContext.labels() : [];
            if (sentWith.length) { m.ctx = sentWith; }
            if (files.count()) { m.images = files.payload(); }
            d.msgs.push(m);
            app.classList.add('is-chatting');
            thread.hideHero();
            appendBubble(m, true);
            follow(true);
            store.touch(d);
            store.save();
            renderChrome();
        }
        /** @param {boolean} [now] during a run: cut it short instead of waiting for its end */
        function submit(now) {
            if (navigator.onLine === false) { return; }
            var text = (input.value || '').trim();
            if (!text && !files.count()) { return; }
            if (!TRANSPORT.get()) {
                // No subscription wired up — invite instead of pretending.
                menu.close();
                showConnectNote();
                return;
            }
            if (plan.limitOver()) {
                // Plan limit exhausted: the bar above the composer explains,
                // the draft stays in the input.
                menu.close();
                var limitbar = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-limitbar]'));
                if (limitbar) {
                    limitbar.classList.remove('is-bump');
                    void limitbar.offsetWidth;
                    limitbar.classList.add('is-bump');
                }
                return;
            }
            menu.close();
            // Sending is the user gesture browsers require before we may ask
            // for notification rights — the task may well outlive this tab.
            if (attention.ask) { attention.ask(); }
            input.value = '';
            autosize();
            syncSend();
            if (app.classList.contains('is-busy')) {
                if (now) { queue.now(text); } else { queue.push(text); }
                return;
            }
            pushUserMessage(text);
            startReply(text);
            files.clear();
        }

        on(send, 'click', function () {
            if (app.classList.contains('is-busy') && (input.value || '').trim() === '') {
                cancelStream(false);
                input.focus();
                return;
            }
            submit();
        });
        // Enter sends (during a run it queues, with ⌘/Ctrl it interrupts the run), Shift+Enter breaks, nothing fires mid-IME; Backspace in an empty field removes the last attachment.
        on(input, 'keydown', /** @param {KeyboardEvent} e */ function (e) {
            if (e.isComposing || e.keyCode === 229) { return; }
            if (menu.handleKey(e)) { return; }
            if (next.handleKey(e)) { return; }
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submit(e.metaKey || e.ctrlKey); return; }
            // ↑ in an empty field brings the last question back to rework it.
            if (e.key === 'ArrowUp' && input.value === '' && !e.shiftKey && !e.altKey && !e.metaKey && !e.ctrlKey) {
                /** @type {FluteAIMsg[]} */
                var msgs = (store.active() || { msgs: [] }).msgs;
                for (var i = msgs.length - 1; i >= 0; i--) {
                    if (msgs[i].role !== 'user' || !msgs[i].text) { continue; }
                    e.preventDefault();
                    input.value = /** @type {string} */ (msgs[i].text);
                    autosize();
                    syncSend();
                    input.setSelectionRange(input.value.length, input.value.length);
                    return;
                }
            }
            if (e.key === 'Backspace' && input.value === '' && files.count()) {
                e.preventDefault();
                files.pop();
                syncSend();
            }
        });

        function syncOnline() {
            app.classList.toggle('is-offline', navigator.onLine === false);
        }
        on(global, 'online', syncOnline);
        on(global, 'offline', syncOnline);
        syncOnline();

        /** @type {Record<string, { mode: string, perm: string }>} */
        var BEHAVIORS = {
            ask: { mode: 'ask', perm: 'readonly' },
            look: { mode: 'agent', perm: 'readonly' },
            approve: { mode: 'agent', perm: 'approve' },
            full: { mode: 'agent', perm: 'full' },
        };
        var currentMode = 'agent';
        var perm = 'approve';
        /** @type {string|null} */
        var behavior = null;
        try { behavior = localStorage.getItem('flute-ai-behavior'); } catch (e) {}
        if (!BEHAVIORS[String(behavior)]) {
            // Migrate from the old two-switch storage.
            var oldMode = null;
            var oldPerm = null;
            try {
                oldMode = localStorage.getItem('flute-ai-mode');
                oldPerm = localStorage.getItem('flute-ai-perm');
            } catch (e) {}
            behavior = oldMode === 'ask' ? 'ask'
                : oldPerm === 'readonly' ? 'look'
                : oldPerm === 'full' ? 'full' : 'approve';
        }
        var modes = global.FluteAIModes.create({ app: app, on: on, store: store });
        const behaviorSelect = /** @type {HTMLSelectElement|null} */ (app.querySelector('[data-ai-behavior-select]'));
        var behaviorWrap = app.querySelector('[data-ai-behavior-wrap]');
        /** @param {string} next */
        function applyBehavior(next) {
            var picked = BEHAVIORS[next] ? next : 'approve';
            behavior = picked;
            currentMode = BEHAVIORS[picked].mode;
            perm = BEHAVIORS[picked].perm;
            if (behaviorWrap) {
                behaviorWrap.classList.toggle('is-open-access', behavior === 'full');
            }
            // Every composer copy (idle hero + chat) carries its own label.
            doc.querySelectorAll('[data-ai-access-label]').forEach(function (label) {
                label.textContent = label.getAttribute(behavior === 'full' ? 'data-full' : 'data-approve') || '';
            });
            // The kit select owns the label and the icon; only the value is ours.
            // FluteSelect mirrors a programmatic value change off the native node.
            if (behaviorSelect && behaviorSelect.value !== behavior) {
                behaviorSelect.value = behavior;
                behaviorSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            try { localStorage.setItem('flute-ai-behavior', behavior); } catch (e) {}
        }
        if (behaviorSelect) {
            on(behaviorSelect, 'change', function () {
                var next = behaviorSelect.value;
                if (next === behavior) { return; }
                // Acting without asking is confirmed first, with its risks in
                // front of the admin; until then the old mode stays.
                if (next === 'full') {
                    // After the kit select has painted its choice, put the
                    // current mode back on the trigger until it is confirmed.
                    // Ask only after that: a remembered "don't ask again" resolves at
                    // once, and the restore must not land after it and undo the choice.
                    // Set by the migration above, so never null here.
                    var keep = /** @type {string} */ (behavior);
                    global.setTimeout(function () {
                        applyBehavior(keep);
                        modes.confirm('full').then(/** @param {boolean} yes */ function (yes) { if (yes) { applyBehavior('full'); } });
                    }, 0);
                    return;
                }
                applyBehavior(next);
                if (perm === 'approve' && 'Notification' in global && Notification.permission === 'default') {
                    try { Notification.requestPermission(); } catch (e) {}
                }
            });
        }
        applyBehavior(/** @type {string} */ (behavior));

        return {
            autosize: autosize,
            syncSend: syncSend,
            setBusy: setBusy,
            submit: submit,
            pushUserMessage: pushUserMessage,
            clearQueue: queue.clear,
            processQueue: processQueue,
            buildRequest: buildRequest,
            offerNext: function (msg) { if (!queue.size() && !plan.limitOver()) { next.request(msg); } },
            perm: function () { return perm; },
        };
    }

    global.FluteAIComposer = { create: create };
})(window);
