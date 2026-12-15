// @ts-check
/**
 * Flute AI workspace page runtime: mounts the shell-ai-* modules against one DOM instance.
 * Model layer (store, attention, transport) survives navigation; a run in flight is only detached, never cancelled.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIApp) {
        return;
    }

    var SIDE_COOKIE = 'ai-side';

    /** @type {FluteAIModel} */
    var model = { store: null, attention: null, archiveLoaded: false, asideNudged: false };

    /** @type {{ root: Element, destroy(): void }|null} */
    var mounted = null;

    /**
     * @param {string} name
     * @param {string} value
     */
    function cookie(name, value) {
        doc.cookie = name + '=' + value + '; path=/; max-age=' + (365 * 86400) + '; SameSite=Lax';
    }

    function ensureTransport() {
        var TRANSPORT = global.FluteAITransport;
        if (!TRANSPORT) { return null; }
        if (!TRANSPORT.get()) {
            var backend = global.FluteAIBackend;
            if (backend && backend.enabled && TRANSPORT.HttpTransport) {
                TRANSPORT.set(new TRANSPORT.HttpTransport(backend));
            }
        }
        return TRANSPORT;
    }

    /** @param {HTMLElement} app */
    function mount(app) {
        var MD = global.FluteAIMarkdown;
        var TRANSPORT = ensureTransport();
        var T = global.FluteAIL10n || {};

        var STORE = global.FluteAIStore;
        var PARTS = global.FluteAIParts;
        if (!MD || !TRANSPORT || !STORE || !PARTS) {
            return null;
        }

        var conv = app.querySelector('[data-ai-conv]');
        // Non-null past the guard below.
        var input = /** @type {HTMLTextAreaElement} */ (app.querySelector('[data-ai-input]'));
        var send = app.querySelector('[data-ai-send]');

        if (!conv || !input || !send) {
            return null;
        }

        var NEW_LABEL = T.newDialog || 'New dialog';

        if (!model.store) {
            model.store = STORE.create(NEW_LABEL);
        }
        if (!model.attention) {
            model.attention = global.FluteAIAttention
                ? global.FluteAIAttention.create(T)
                : { request: function () {}, release: function () {} };
        }

        const store = model.store;
        const attention = model.attention;
        /* Widget actions send through the composer like a suggestion chip, so any write still needs approval. */
        var parts = PARTS.create({
            T: T,
            MD: MD,
            act: /** @param {string} prompt */ function (prompt) {
                if (!prompt) { return; }
                input.value = prompt;
                autosize();
                input.focus();
                if (!app.classList.contains('is-busy')) { composer.submit(); }
            },
            onChange: function () { store.save(); },
        });

        /** @type {FluteAIAsideApi} */
        var aside;
        /** @type {NonNullable<Window['FluteAIThread']>} */
        var thread;
        /** @type {FluteAIPlanApi} */
        var plan;
        /** @type {FluteAIRailApi} */
        var rail;
        /** @type {FluteAIRunApi} */
        var runner;
        /** @type {FluteAIComposerApi} */
        var composer;
        /** @type {FluteAISchedApi} */
        var sched;

        /** @type {Array<() => void>} */
        var disposers = [];
        /** @type {FluteAIOn} */
        function on(target, type, handler, options) {
            var listener = /** @type {EventListener} */ (handler);
            target.addEventListener(type, listener, options);
            disposers.push(function () { target.removeEventListener(type, listener, options); });
        }

        /* Popovers belong to this screen and are cleaned up with it. */
        function pops() {
            return /** @type {NodeListOf<HTMLElement>} */ (app.querySelectorAll('[data-ai-pop]'));
        }
        /** @param {Element|null} except */
        function closePops(except) {
            pops().forEach(/** @param {HTMLElement} pop */ function (pop) {
                if (pop === except) { return; }
                pop.hidden = true;
                var btn = app.querySelector('[data-ai-pop-toggle="' + pop.getAttribute('data-ai-pop') + '"]');
                if (btn) { btn.setAttribute('aria-expanded', 'false'); }
            });
        }
        on(app, 'click', function (e) {
            var hit = /** @type {Element} */ (e.target);
            var toggle = hit.closest && hit.closest('[data-ai-pop-toggle]');
            if (toggle) {
                e.stopPropagation();
                var pop = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-pop="' + toggle.getAttribute('data-ai-pop-toggle') + '"]'));
                if (!pop) { return; }
                var willOpen = pop.hidden;
                closePops(null);
                pop.hidden = !willOpen;
                toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen && toggle.getAttribute('data-ai-pop-toggle') === 'ai-usage') { plan.fetch(true); }
                return;
            }
            if (!hit.closest || !hit.closest('[data-ai-pop]')) { closePops(null); }
        });
        on(doc, 'click', function (e) {
            if (!app.contains(/** @type {Node|null} */ (e.target))) { closePops(null); }
        });

        app.querySelectorAll('[data-ai-side-toggle]').forEach(function (btn) {
            on(btn, 'click', function () {
                var closed = app.classList.toggle('is-side-closed');
                if (!phone()) { cookie(SIDE_COOKIE, closed ? 'closed' : 'open'); }
            });
        });
        /* Phones: the rail is an overlay that starts closed; the desktop cookie is not used there. */
        // The docked panel is phone-narrow at any viewport: same overlay rail.
        function phone() {
            return app.classList.contains('flute-aip--dock')
                || !!(global.matchMedia && global.matchMedia('(max-width: 780px)').matches);
        }
        if (phone()) { app.classList.add('is-side-closed'); }
        var sideEl = app.querySelector('[data-ai-side]');
        if (sideEl) {
            on(sideEl, 'click', function (e) {
                var hit = /** @type {Element} */ (e.target);
                if (phone() && hit.closest
                    && hit.closest('[data-ai-new], [data-ai-sched-open], [data-ai-memory-open], .flute-aip__item, .flute-aip__run')
                    && !hit.closest('.flute-aip__item-acts')) {
                    app.classList.add('is-side-closed');
                }
            });
        }

        function renderMessages() {
            thread.renderMessages();
            if (composer) { composer.syncSend(); }
        }
        function renderChrome() { rail.renderChrome(); }
        function updateUsage() { plan.usage(); }
        function autosize() { composer.autosize(); }

        /**
         * The open dialog is in the address. Uses replaceState, never push: htmx owns this screen's history entry.
         */
        var URL_BASE = new URL((global.FluteAIBackend || {}).base || '/admin/ai', global.location.href).pathname.replace(/\/$/, '');

        /**
         * Opens the deep-linked dialog only if the archive carries it: a dialog deleted on another device must not open an empty shell.
         */
        var deepLink = app.getAttribute('data-ai-dialog') || '';

        /* `then` runs once the active dialog's history is in memory (store.hydrate). */
        /** @param {() => void} then */
        function restoreDeepLink(then) {
            if (deepLink && store.byId(deepLink)) { store.setActive(deepLink); }
            deepLink = '';
            store.hydrate(store.activeId(), then);
        }

        /** @param {string|null} id */
        function syncUrl(id) {
            if (!global.history || !global.history.replaceState) { return; }
            if (global.location.pathname.indexOf(URL_BASE) !== 0) { return; }

            var next = id ? URL_BASE + '/' + encodeURIComponent(id) : URL_BASE;

            if (next === global.location.pathname) { return; }

            global.history.replaceState(
                global.history.state,
                '',
                next + global.location.search + global.location.hash,
            );
        }

        /** Another dialog opens: its run keeps going on the server and the rail lists it. Stop and delete still cancel. */
        function leaveRun() {
            if (!runner.isRunning()) { return; }
            runner.detach();
            attention.release();
            aside.clearLive();
            composer.setBusy(false);
            doc.dispatchEvent(new global.CustomEvent('flute:ai-status', { detail: { state: 'idle' } }));
        }
        function newDialog() {
            leaveRun();
            composer.clearQueue();
            store.setActive(null);
            syncUrl(null);
            input.value = '';
            autosize();
            renderMessages();
            renderChrome();
            thread.renderIdeas();
            input.focus();
            runner.resumeRuns();
        }
        /**
         * @param {string} id
         * @param {() => void} [then]
         */
        function selectDialog(id, then) {
            leaveRun();
            composer.clearQueue();
            sched.close();
            store.setActive(id);
            syncUrl(id);
            store.hydrate(id, function () {
                if (mounted !== instance || store.activeId() !== id) { return; }
                renderMessages();
                renderChrome();
                // The dialog's own run, left earlier, reattaches into its bubble.
                runner.resumeRuns();
                if (then) { then(); }
            });
        }
        /** @param {string} id */
        function deleteDialog(id) {
            if (store.remove(id)) {
                runner.cancel(true);
                composer.clearQueue();
                renderMessages();
                syncUrl(store.activeId());
            }
            renderChrome();
        }

        aside = /** @type {NonNullable<Window['FluteAIAside']>} */ (global.FluteAIAside).create({ app: app, T: T, model: model, parts: parts });
        thread = global.FluteAIThread.create({
            app: app,
            conv: conv,
            input: input,
            T: T,
            store: store,
            parts: parts,
            aside: aside,
            on: on,
            dispose: /** @param {() => void} fn */ function (fn) { disposers.push(fn); },
            autosize: autosize,
            startReply: /**
             * @param {string} message
             * @param {FluteAIMsg|null} [variantBase]
             */ function (message, variantBase) { runner.start(message, variantBase); },
            cancelStream: /** @param {boolean} discard */ function (discard) { runner.cancel(discard); },
            renderChrome: renderChrome,
        });
        plan = /** @type {NonNullable<Window['FluteAIPlan']>} */ (global.FluteAIPlan).create({ app: app, input: input, T: T, store: store, on: on });
        rail = /** @type {NonNullable<Window['FluteAIRail']>} */ (global.FluteAIRail).create({
            app: app,
            T: T,
            store: store,
            model: model,
            parts: parts,
            on: on,
            newLabel: NEW_LABEL,
            updateUsage: updateUsage,
            selectDialog: selectDialog,
            deleteDialog: deleteDialog,
            closePops: closePops,
        });
        runner = /** @type {NonNullable<Window['FluteAIRun']>} */ (global.FluteAIRun).create({
            app: app,
            T: T,
            MD: MD,
            store: store,
            parts: parts,
            attention: attention,
            aside: aside,
            thread: thread,
            transport: TRANSPORT,
            setBusy: function (on_) { composer.setBusy(on_); },
            processQueue: function (stopped) { composer.processQueue(stopped); },
            buildRequest: function (message) { return composer.buildRequest(message); },
            offerNext: function (msg) { composer.offerNext(msg); },
            perm: function () { return composer.perm(); },
            renderChrome: renderChrome,
            renderMessages: renderMessages,
            updateUsage: updateUsage,
            selectDialog: selectDialog,
            alive: function () { return mounted === instance; },
        });
        composer = /** @type {NonNullable<Window['FluteAIComposer']>} */ (global.FluteAIComposer).create({
            app: app,
            input: input,
            send: send,
            T: T,
            store: store,
            parts: parts,
            on: on,
            thread: thread,
            plan: plan,
            attention: attention,
            transport: TRANSPORT,
            startReply: runner.start,
            cancelStream: runner.cancel,
            renderChrome: renderChrome,
        });

        app.querySelectorAll('[data-ai-new]').forEach(function (btn) {
            on(btn, 'click', function () { newDialog(); });
        });

        app.querySelectorAll('[data-ai-aside-toggle]').forEach(function (btn) {
            on(btn, 'click', function () { aside.toggle(); });
        });
        aside.sync();

        sched = /** @type {NonNullable<Window['FluteAISched']>} */ (global.FluteAISched).create({
            app: app,
            T: T,
            parts: parts,
            on: on,
            selectDialog: selectDialog,
            attachRun: runner.attach,
        });
        // Memory screen: closes itself on any other rail destination.
        /** @type {NonNullable<Window['FluteAIMemory']>} */ (global.FluteAIMemory).create({ app: app, on: on });

        // Delegated: openers are reshuffled on every new dialog, so a binding made at mount would go stale.
        on(app, 'click', function (e) {
            var hit = /** @type {Element} */ (e.target);
            var btn = hit.closest ? hit.closest('[data-ai-suggest]') : null;
            if (!btn || app.classList.contains('is-busy')) { return; }
            var text = btn.getAttribute('data-ai-suggest') || '';
            // An opener of the empty dialog is a draft to edit; a suggestion anywhere else is sent as it is.
            if (btn.closest('[data-ai-ideas]')) {
                input.value = text;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.focus();
                return;
            }
            sched.close();
            newDialog();
            input.value = text;
            autosize();
            composer.submit();
        });

        // Page-relevant openers follow the page the docked panel sits next to.
        on(doc, 'flute:ai-context', function () {
            if (!app.classList.contains('is-chatting')) { thread.renderIdeas(); }
        });

        /* Esc stops a stream (⌘J is shell-wide, bound in shell-ai-dock.js); inside a dialog (the password prompt) it only closes that. */
        on(global, 'keydown', /** @param {KeyboardEvent} e */ function (e) {
            if (e.key === 'Escape'
                && app.classList.contains('is-busy')
                && !app.querySelector('[data-ai-menu]:not([hidden])')
                && !(e.target instanceof Element && e.target.closest('dialog[open]'))) {
                runner.cancel(false);
            }
        }, true);

        if (global.FluteAIVoice) {
            var stopVoice = global.FluteAIVoice.init({ mic: app.querySelector('[data-ai-mic]'), input: input, autosize: autosize });
            if (stopVoice) { disposers.push(stopVoice); }
        }

        var instance = {
            root: app,
            destroy: function () {
                runner.detach();
                attention.release();
                disposers.forEach(function (off) {
                    try { off(); } catch (e) {}
                });
                disposers = [];
            },
        };

        renderMessages();
        renderChrome();
        autosize();

        if (model.archiveLoaded) {
            restoreDeepLink(function () {
                // Runs synchronously inside mount() unless a lazy deep link loads.
                if (mounted && mounted !== instance) { return; }
                renderMessages();
                renderChrome();
                syncUrl(store.activeId());
                runner.resumeRuns();
            });
        } else {
            // Show nothing until the archive lands: a greeting would flash over a stale thread.
            app.classList.add('is-booting');
            store.load(function () {
                if (mounted !== instance) { return; }
                model.archiveLoaded = true;
                app.classList.remove('is-booting');
                restoreDeepLink(function () {
                    if (mounted !== instance) { return; }
                    renderChrome();
                    // Repainting from the store while a run streams would orphan its live bubble.
                    if (runner.isRunning()) { return; }
                    renderMessages();
                    syncUrl(store.activeId());
                    runner.resumeRuns();
                });
            });
        }

        return instance;
    }

    /* Full screen wins while it is open; otherwise the docked panel, even hidden, keeps receiving the stream. */
    function sync() {
        var app = /** @type {HTMLElement|null} */ (doc.querySelector('#screen-container [data-flute-ai-app]')
            || doc.querySelector('[data-ai-dock] [data-flute-ai-app]'));

        if (mounted && mounted.root === app) {
            return;
        }
        if (mounted) {
            mounted.destroy();
            mounted = null;
        }
        if (app) {
            mounted = mount(app);
        }
    }

    global.FluteAIApp = { sync: sync, __version: 1 };

    /* Last admin page before the assistant (path and heading, per tab), sent as run context. */
    function rememberPage() {
        var path = global.location.pathname;
        if (path.indexOf('/admin') !== 0 || path.indexOf('/admin/ai') === 0) { return; }
        // The crumb names the page; a heading may be a greeting (the dashboard) rather than a name.
        var named = doc.querySelector('[data-shell-crumb]') || doc.querySelector('#screen-container h1, .flute-shell h1');
        var title = (named && (named.textContent || '').replace(/\s+/g, ' ').trim()) || doc.title || '';
        try {
            global.sessionStorage.setItem('flute.ai.from', JSON.stringify({
                path: path + global.location.search,
                title: title.slice(0, 120),
                at: Date.now()
            }));
        } catch (e) { /* storage blocked: the assistant simply gets no page hint */ }
    }

    function boot() {
        sync();
        rememberPage();
        // The screen arrives (and leaves) through htmx swaps of #screen-container.
        doc.body.addEventListener('htmx:afterSettle', sync);
        doc.body.addEventListener('htmx:afterSettle', rememberPage);
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})(window);
