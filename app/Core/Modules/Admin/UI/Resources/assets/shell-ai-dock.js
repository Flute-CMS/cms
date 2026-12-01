// @ts-check
/**
 * Docked panel: one assistant, one shortcut. It lives in <aside data-ai-dock>, a sibling of <main>, so page swaps never touch it and a run survives navigation.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIDock) {
        return;
    }

    var KEY = 'flute.ai.dock';
    var WIDTH_KEY = 'flute.ai.dock.w';
    var MIN_W = 360;
    /** @type {HTMLElement|null} */
    var host = null;
    /** @type {Promise<HTMLElement>|null} */
    var loading = null;
    /** @type {any} */
    var opener = null;

    /** @param {boolean} on */
    function remember(on) {
        try {
            if (on) { global.sessionStorage.setItem(KEY, '1'); } else { global.sessionStorage.removeItem(KEY); }
        } catch (e) { /* storage blocked: the panel just does not reopen after a reload */ }
    }
    function remembered() {
        try { return global.sessionStorage.getItem(KEY) === '1'; } catch (e) { return false; }
    }

    /** @returns {HTMLElement|null} */
    function pageApp() { return doc.querySelector('#screen-container [data-flute-ai-app]'); }
    /** @returns {HTMLElement|null} */
    function dockApp() { return host ? host.querySelector('[data-flute-ai-app]') : null; }
    function isOpen() { return !!host && !host.hidden; }

    /** @param {boolean} on */
    function setToggles(on) {
        doc.querySelectorAll('[data-ai-dock-toggle]').forEach(function (b) {
            b.setAttribute('aria-expanded', on ? 'true' : 'false');
        });
    }

    function load() {
        var ready = dockApp();
        if (ready) { return Promise.resolve(ready); }
        if (loading) { return loading; }
        var src = (host && host.getAttribute('data-src')) || '/admin/ai';
        loading = global.fetch(src, {
            credentials: 'same-origin',
            headers: { 'HX-Request': 'true', Accept: 'text/html' },
        }).then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.text();
        }).then(function (html) {
            var tpl = doc.createElement('template');
            tpl.innerHTML = html;
            var app = /** @type {HTMLElement|null} */ (tpl.content.querySelector('[data-flute-ai-app]'));
            if (!app || !host) { throw new Error('no workspace'); }
            // Same workspace, sized to a panel: the dialog rail starts closed
            // (it opens as an overlay), the run panel stays shut, and the
            // composer glow does not come along — the thinking shimmer is the
            // only "magic" the panel shows.
            app.classList.add('flute-aip--dock', 'is-side-closed');
            app.classList.remove('is-aside-open');
            app.removeAttribute('data-ai-dialog');
            host.appendChild(app);
            var htmx = /** @type {any} */ (global).htmx;
            if (htmx && htmx.process) { htmx.process(app); }
            var select = /** @type {any} */ (global).Select;
            if (select && select.init) { select.init(app); }
            if (global.FluteAIContext) { global.FluteAIContext.render(); }
            return app;
        }).finally(function () { loading = null; });

        return loading;
    }

    function show() {
        if (!host) { return; }
        host.hidden = false;
        var shell = doc.querySelector('.flute-shell');
        if (shell) { shell.classList.add('has-ai-dock'); }
        setToggles(true);
        remember(true);
        global.setTimeout(syncLift, 50);
    }

    /** @param {boolean} [focusBack] */
    function close(focusBack) {
        if (!host || host.hidden) { return; }
        host.hidden = true;
        var shell = doc.querySelector('.flute-shell');
        if (shell) { shell.classList.remove('has-ai-dock'); }
        setToggles(false);
        remember(false);
        syncLift();
        if (focusBack !== false && opener && opener.focus && doc.contains(opener)) { opener.focus(); }
        opener = null;
    }

    /**
     * Write the request into a mounted workspace, after the dialog archive has landed (or its restore repaints the old dialog).
     * @param {HTMLElement} app @param {FluteAIDockOpen} opts @param {number} [tries]
     */
    function apply(app, opts, tries) {
        if (app.classList.contains('is-booting') && (tries || 0) < 50) {
            global.setTimeout(function () { apply(app, opts, (tries || 0) + 1); }, 100);
            return;
        }
        var input = /** @type {HTMLTextAreaElement|null} */ (app.querySelector('[data-ai-input]'));
        if (!input) { return; }
        var busy = app.classList.contains('is-busy');
        // "Ask about this" / ⌘K hand-off is a new question: start clean unless a
        // reply is still streaming (starting over would cancel it).
        if (opts.fresh && !busy && app.classList.contains('is-chatting')) {
            var fresh = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-new]'));
            if (fresh) { fresh.click(); }
        }
        var ctx = global.FluteAIContext;
        (opts.attach || []).forEach(function (a) { if (ctx) { ctx.add(/** @type {{ kind: string }} */ (a)); } });
        if (opts.text) {
            input.value = opts.text;
            input.dispatchEvent(new global.Event('input', { bubbles: true }));
        }
        if (opts.send && !busy && input.value.trim() !== '') {
            var send = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-send]'));
            if (send) { send.click(); }
        }
        if (!opts.quiet) { input.focus(); }
    }

    /** @param {FluteAIDockOpen} [opts] */
    function open(opts) {
        opts = opts || {};
        var page = pageApp();
        if (page) {
            apply(page, /** @type {FluteAIDockOpen} */ (opts));
            return;
        }
        if (!host) { return; }
        if (!isOpen()) { opener = opts.opener || doc.activeElement; }
        show();
        load().then(function (app) {
            var runtime = /** @type {any} */ (global).FluteAIApp;
            if (runtime) { runtime.sync(); }
            apply(app, /** @type {FluteAIDockOpen} */ (opts));
            syncLift();
        }).catch(function () { close(false); });
    }

    /** @param {Element|null} [trigger] */
    function toggle(trigger) {
        if (pageApp() || !isOpen()) {
            open({ opener: trigger || doc.activeElement });
        } else {
            close();
        }
    }

    function maxWidth() { return Math.max(MIN_W, Math.min(960, Math.round(global.innerWidth * 0.6))); }

    /** @param {number|null} w  null = back to the stylesheet default @param {boolean} save */
    function setWidth(w, save) {
        if (!host) { return; }
        if (w === null) {
            host.style.removeProperty('--aidock-w');
            try { global.localStorage.removeItem(WIDTH_KEY); } catch (e) { /* storage blocked */ }
            return;
        }
        var px = Math.round(Math.min(maxWidth(), Math.max(MIN_W, w)));
        host.style.setProperty('--aidock-w', px + 'px');
        if (save) {
            try { global.localStorage.setItem(WIDTH_KEY, String(px)); } catch (e) { /* storage blocked: the width lasts this page only */ }
        }
    }

    function mountGrip() {
        if (!host) { return; }
        var dockHost = host;
        var T = (/** @type {any} */ (global).FluteAIL10n || {}).dock || {};
        var grip = doc.createElement('div');
        grip.className = 'flute-aidock__grip';
        grip.setAttribute('role', 'separator');
        grip.setAttribute('aria-orientation', 'vertical');
        grip.setAttribute('tabindex', '0');
        grip.setAttribute('aria-label', T.resize || '');
        grip.title = T.resize || '';
        dockHost.insertBefore(grip, dockHost.firstChild);

        var saved = 0;
        try { saved = parseInt(global.localStorage.getItem(WIDTH_KEY) || '', 10) || 0; } catch (e) { saved = 0; }
        if (saved) { setWidth(saved, false); }

        var startX = 0;
        var startW = 0;
        var frame = 0;
        var nextW = 0;
        function width() { return dockHost.getBoundingClientRect().width; }
        grip.addEventListener('pointerdown', function (e) {
            if (e.button !== 0) { return; }
            e.preventDefault();
            grip.setPointerCapture(e.pointerId);
            startX = e.clientX;
            startW = width();
            doc.documentElement.classList.add('is-aidock-resizing');
        });
        grip.addEventListener('pointermove', function (e) {
            if (!grip.hasPointerCapture(e.pointerId)) { return; }
            // The panel sits on the right edge: dragging left widens it.
            nextW = startW + (startX - e.clientX);
            if (!frame) {
                frame = global.requestAnimationFrame(function () { frame = 0; setWidth(nextW, false); });
            }
        });
        /** @param {PointerEvent} e */
        function end(e) {
            if (!grip.hasPointerCapture(e.pointerId)) { return; }
            grip.releasePointerCapture(e.pointerId);
            doc.documentElement.classList.remove('is-aidock-resizing');
            setWidth(width(), true);
        }
        grip.addEventListener('pointerup', end);
        grip.addEventListener('pointercancel', end);
        grip.addEventListener('dblclick', function () { setWidth(null, true); });
        grip.addEventListener('keydown', function (e) {
            var step = e.shiftKey ? 64 : 16;
            if (e.key === 'ArrowLeft') { setWidth(width() + step, true); } else if (e.key === 'ArrowRight') { setWidth(width() - step, true); } else if (e.key === 'Home') { setWidth(null, true); } else { return; }
            e.preventDefault();
        });
    }

    /** The full screen is /admin/ai; navigate there the way nav links do (htmx + URL push). */
    function expand() {
        close(false);
        var a = doc.createElement('a');
        var url = ((global.FluteAIBackend || {}).base) || '/admin/ai';
        a.href = url;
        a.setAttribute('hx-get', url);
        a.setAttribute('hx-target', '#screen-container');
        a.setAttribute('hx-swap', 'outerHTML show:window:top');
        a.setAttribute('hx-push-url', 'true');
        a.hidden = true;
        doc.body.appendChild(a);
        var htmx = /** @type {any} */ (global).htmx;
        if (htmx && doc.querySelector('#screen-container')) {
            // The anchor lives until the request ends: htmx reports the end on it, and the page loader listens for that.
            a.addEventListener('htmx:afterRequest', function () { a.remove(); }, { once: true });
            htmx.process(a);
            a.click();
        } else {
            global.location.assign(url);
        }
    }

    /* The dev profiler pill lives in the bottom-right corner, where the
       composer is: while the panel or the AI screen is open it sits just above
       the composer (toolbar.css reads --ai-badge-lift), in every state. */
    var lifted = /** @type {Element|null} */ (null);
    var liftObserver = 'ResizeObserver' in global ? new ResizeObserver(function () { syncLift(); }) : null;
    var liftStates = new MutationObserver(function () { global.requestAnimationFrame(syncLift); });
    function syncLift() {
        var root = doc.documentElement;
        var page = pageApp();
        var app = page || (isOpen() ? dockApp() : null);
        var area = app ? app.querySelector('.flute-aip__box') : null;
        if (area !== lifted) {
            if (liftObserver) {
                if (lifted) { liftObserver.unobserve(lifted); }
                if (area) { liftObserver.observe(area); }
            }
            // An empty dialog turning into a conversation moves the composer
            // to the bottom without resizing it: watch the workspace state too.
            liftStates.disconnect();
            if (app) { liftStates.observe(app, { attributes: true, attributeFilter: ['class'] }); }
            lifted = area;
        }
        var rect = area ? area.getBoundingClientRect() : null;
        // Only a composer that sits at the bottom edge (a conversation) is in
        // the pill's way; the centred one of an empty dialog is not.
        if (!rect || rect.top <= 0 || rect.bottom < global.innerHeight - 120) {
            root.classList.remove('has-ai-lift');
            return;
        }
        root.style.setProperty('--ai-badge-lift', Math.round(global.innerHeight - rect.top + 8) + 'px');
        root.classList.add('has-ai-lift');
    }

    function boot() {
        host = doc.querySelector('[data-ai-dock]');
        if (!host) { return; }
        mountGrip();
        global.addEventListener('resize', syncLift);
        doc.body.addEventListener('htmx:afterSettle', function () { global.setTimeout(syncLift, 50); });
        global.setTimeout(syncLift, 300);

        var mac = /Mac|iPhone|iPad/.test(global.navigator.platform || global.navigator.userAgent || '');
        if (mac) {
            doc.querySelectorAll('[data-ai-dock-toggle][data-tooltip]').forEach(function (b) {
                b.setAttribute('data-tooltip', (b.getAttribute('data-tooltip') || '').replace('Ctrl+J', '⌘J'));
            });
        }

        doc.addEventListener('click', function (e) {
            var t = /** @type {Element} */ (e.target);
            if (!t || !t.closest) { return; }
            var btn = t.closest('[data-ai-dock-toggle], [data-ai-dock-close], [data-ai-dock-expand]');
            if (!btn) { return; }
            e.preventDefault();
            if (btn.hasAttribute('data-ai-dock-toggle')) { toggle(btn); } else if (btn.hasAttribute('data-ai-dock-close')) { close(); } else { expand(); }
        });

        // ⌘J / Ctrl+J anywhere in the admin. e.code, so a non-latin layout works.
        global.addEventListener('keydown', function (e) {
            // A rich-text field with inline AI ([data-rt-ai], richtext/ai.js) keeps ⌘J for its own command bar.
            var inRt = e.target instanceof Element && !!e.target.closest('[data-rt-ai] .ProseMirror');
            if ((e.metaKey || e.ctrlKey) && !e.altKey && !e.shiftKey && e.code === 'KeyJ' && !inRt) {
                e.preventDefault();
                e.stopPropagation();
                toggle(null);
                return;
            }
            if (e.key !== 'Escape' || !isOpen() || !host || !host.contains(doc.activeElement)) { return; }
            var app = dockApp();
            // A streaming reply, an open "/" menu or popover take Esc first.
            if (!app || app.classList.contains('is-busy')
                || app.querySelector('[data-ai-menu]:not([hidden]), [data-ai-pop]:not([hidden])')) {
                return;
            }
            e.preventDefault();
            close();
        }, true);

        doc.body.addEventListener('htmx:afterSettle', function () {
            // A body rebuild (dev hot reload) keeps the panel but brings a fresh shell and toggles.
            var shell = doc.querySelector('.flute-shell');
            if (shell) { shell.classList.toggle('has-ai-dock', isOpen()); }
            setToggles(isOpen());
            if (!pageApp() && remembered() && !isOpen()) { open({ quiet: true }); }
        });

        if (remembered() && !pageApp()) { open({ quiet: true }); }
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    /** Mount the panel without showing it, so a run that outlived a reload is followed again (shell-ai-status.js). */
    function warm() {
        if (!host || pageApp()) { return; }
        load().then(function () {
            var runtime = /** @type {any} */ (global).FluteAIApp;
            if (runtime) { runtime.sync(); }
        }).catch(function () { /* the launcher simply goes back to rest */ });
    }

    global.FluteAIDock = { open: open, close: close, toggle: toggle, isOpen: isOpen, warm: warm };
})(window);
