// @ts-check
/**
 * Flute AI conversation: message list, following the end, notes and openers.
 * Conversation anatomy from AI Elements `conversation.tsx` (vercel,
 * Apache-2.0, modified): a `role="log"` column, a round "scroll to latest"
 * button shown only away from the end; following the end is
 * FluteAIScroll.stick (use-stick-to-bottom rules).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIThread) {
        return;
    }

    /** @param {FluteAIThreadDeps} deps */
    function create(deps) {
        var app = deps.app;
        var conv = deps.conv;
        var T = deps.T;
        var store = deps.store;
        var parts = deps.parts;
        var aside = deps.aside;
        var on = deps.on;
        var input = deps.input;
        var clear = parts.clear;

        var hero = /** @type {HTMLElement|null} */ (app.querySelector('.flute-aip__hero'));

        /* Calm mesh-gradient shader behind the empty dialog (FluteShader, lazy); CSS fades it out with the first message and the canvas is freed after. */
        var backdrop = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-backdrop]'));
        /** @type {{destroy: () => void} | null} */
        var shader = null;
        var shaderOff = 0;
        function syncShader() {
            var FS = /** @type {any} */ (global).FluteShader;
            var show = !!(hero && backdrop && FS && !hero.hidden);
            global.clearTimeout(shaderOff);
            if (show && !shader && backdrop) {
                shader = FS.mount(backdrop, {
                    frag: 'meshGradientFragmentShader',
                    speed: 0.15,
                    pixels: 480 * 480,
                    vars: '--aibg',
                    src: backdrop.getAttribute('data-src') || undefined,
                    uniforms: function (/** @type {Record<string, number[]>} */ c) {
                        return {
                            u_fit: 2, u_scale: 1,
                            u_colors: [c.back, c.soft, c.ink, c.accent], u_colorsCount: 4,
                            u_distortion: 0.8, u_swirl: 0.35, u_grainMixer: 0, u_grainOverlay: 0,
                        };
                    },
                });
            } else if (!show && shader) {
                shaderOff = global.setTimeout(function () {
                    if (shader) { shader.destroy(); shader = null; }
                }, 600);
            }
        }
        if (deps.dispose) {
            deps.dispose(function () {
                global.clearTimeout(shaderOff);
                if (shader) { shader.destroy(); shader = null; }
            });
        }

        var log = /** @type {HTMLElement} */ (conv.querySelector('[data-ai-log]'));
        if (!log) {
            log = doc.createElement('div');
            log.className = 'flute-ai-log';
            log.setAttribute('role', 'log');
            log.setAttribute('data-ai-log', '');
            conv.appendChild(log);
        }

        function busy() { return app.classList.contains('is-busy'); }

        /* The bot mirrors the root: working while an answer streams, asleep while the assistant is off. */
        var bots = /** @type {HTMLElement[]} */ (Array.from(app.querySelectorAll('[data-bot-avatar]')));
        // The fx scripts load after this one: the kit is looked up when the state changes.
        function syncBots() {
            var kit = global.FluteBotAvatar;
            if (!kit) { return; }
            /** @type {'default' | 'working' | 'sleeping'} */
            var s = app.classList.contains('is-locked') ? 'sleeping' : busy() ? 'working' : 'default';
            for (var i = 0; i < bots.length; i++) { kit.mount(bots[i]).state(s); }
        }
        if (bots.length) {
            var botWatch = new MutationObserver(syncBots);
            botWatch.observe(app, { attributes: true, attributeFilter: ['class'] });
            syncBots();
            if (global.document.readyState !== 'complete') { global.addEventListener('load', syncBots, { once: true }); }
            if (deps.dispose) { deps.dispose(function () { botWatch.disconnect(); }); }
        }

        var MSG = /** @type {FluteAIMessageApi} */ (global.FluteAIMessage.create({
            T: T,
            parts: parts,
            store: store,
            busy: busy,
            onRetry: regenerate,
            onFork: fork,
            onRevert: revertTo,
            onChange: function () { store.save(); },
        }));

        var jumpBtn = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-jump]'));
        var stick = /** @type {any} */ (global).FluteAIScroll.stick(conv, log, syncJump);
        function syncJump() {
            if (!jumpBtn) { return; }
            jumpBtn.hidden = stick.atBottom() || conv.scrollHeight - conv.clientHeight < 80;
        }
        on(conv, 'scroll', syncJump, { passive: true });
        if (jumpBtn) {
            on(jumpBtn, 'click', function () {
                stick.toBottom(true);
                input.focus({ preventScroll: true });
            });
        }
        if (deps.dispose) { deps.dispose(stick.destroy); }

        /** Growth is followed by the observer; `force` re-locks (send, new run). @param {boolean} [force] */
        function follow(force) {
            if (force) { stick.toBottom(false); }
            syncJump();
        }

        /** @type {WeakMap<FluteAIMsg, Element>} */
        var bubbles = new WeakMap();
        /** A message being rewritten: the thread stays as it is until the new text is sent. @type {{d: FluteAIDialog, msg: FluteAIMsg} | null} */
        var rewriting = null;

        /** @param {FluteAIMsg} msg @param {boolean} animate */
        function appendBubble(msg, animate) {
            var el = msg.role === 'ai' ? MSG.assistant(msg) : MSG.user(msg);
            bubbles.set(msg, el);
            if (animate) { el.classList.add('is-new'); }
            log.appendChild(el);
            if (msg.role === 'ai') { indexWidgets(el); }
            return el;
        }

        /* Re-index on reload: a card drawn in a past run is still a card the
           admin may want to jump back to. */
        /** @param {Element} el */
        function indexWidgets(el) {
            el.querySelectorAll('.flute-ai-widget').forEach(function (node) {
                var title = node.querySelector('.flute-ai-widget-title');
                aside.artifact(node, title ? title.textContent : '');
            });
        }

        /** @param {Node} el */
        function mount(el) {
            log.appendChild(el);
        }

        /** @param {Element} el @param {FluteAIMsg} msg */
        function finalize(el, msg) {
            el.classList.remove('is-streaming');
            el.removeAttribute('aria-live');
            MSG.actions(el, msg);
        }

        function renderMessages() {
            rewriting = null;
            clear(log);
            aside.clearArtifacts();
            var d = store.active();
            var msgs = d ? d.msgs : [];
            app.classList.toggle('is-chatting', msgs.length > 0);
            if (hero) { hero.hidden = msgs.length > 0; }
            syncShader();
            msgs.forEach(function (m) { appendBubble(m, false); });
            // A message full access refused (password prompt closed) never got a run: the note is all that is left of it.
            var tail = msgs[msgs.length - 1];
            if (tail && tail.role === 'user' && tail.refused) { errNote('', null, String(tail.refused)); }
            stick.toBottom(false);
            syncJump();
        }

        function regenerate() {
            if (busy()) { return; }
            var d = store.active();
            if (!d || !d.msgs.length) { return; }
            var variantBase = null;
            if (d.msgs[d.msgs.length - 1].role === 'ai') {
                variantBase = d.msgs.pop();
                store.save();
            }
            renderMessages();
            deps.renderChrome();
            var lastUser = '';
            for (var i = d.msgs.length - 1; i >= 0; i--) {
                if (d.msgs[i].role === 'user') { lastUser = d.msgs[i].text || ''; break; }
            }
            deps.startReply(lastUser, variantBase);
        }

        /* Branch at a message: the current dialog stays intact, a copy becomes
           active. `offset` 1 keeps the message, 0 drops it and puts the
           question back into the composer to be reworded. */
        /** @param {FluteAIMsg} msg @param {number} offset */
        function fork(msg, offset) {
            var d = store.active();
            if (!d) { return; }
            var idx = d.msgs.indexOf(msg);
            if (idx < 0 || !store.fork(d, idx + offset)) { return; }
            if (!offset) {
                input.value = msg.text || '';
                deps.autosize();
            }
            renderMessages();
            deps.renderChrome();
            input.focus();
        }

        /** @param {FluteAIMsg} msg */
        function revertTo(msg) {
            var d = store.active();
            if (!d) { return; }
            var idx = d.msgs.indexOf(msg);
            if (idx < 0) { return; }
            deps.cancelStream(true);
            dropRewrite();
            input.value = msg.text || '';
            deps.autosize();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            rewriting = { d: d, msg: msg };
            for (var el = bubbles.get(msg) || null; el; el = el.nextElementSibling) { el.classList.add('is-rewriting'); }
            offerUndo(d.msgs.slice(idx + 1));
            input.focus();
        }

        /* Rewriting an earlier message drops the answers after it, not what they changed on the site: the owner picks. */
        /** @param {FluteAIMsg[]} later */
        function offerUndo(later) {
            var changed = later.filter(function (m) { return m.role !== 'user' && MSG.undoable(m); });
            if (!changed.length) { return; }
            var back = doc.createElement('button');
            back.type = 'button';
            back.className = 'flute-ai-note__action';
            back.textContent = T.rewriteUndo || '';
            var keep = doc.createElement('button');
            keep.type = 'button';
            keep.className = 'flute-ai-note__action';
            keep.textContent = T.rewriteKeep || '';
            var row = doc.createElement('div');
            row.className = 'flute-ai-note__links';
            row.appendChild(back);
            row.appendChild(keep);
            var bar = note('is-rewrite-undo', T.rewriteAsk || '', row);
            log.appendChild(bar);
            follow(true);
            keep.addEventListener('click', function () { bar.remove(); });
            back.addEventListener('click', function () {
                back.disabled = keep.disabled = true;
                // Newest first: a later run may have built on what an earlier one changed.
                changed.slice().reverse().reduce(function (chain, m) {
                    return chain.then(function () {
                        var found = MSG.undoable(m);
                        if (!found) { return; }
                        var part = found;
                        return MSG.undoRun(part).then(function () {
                            var el = bubbles.get(m);
                            var line = el && el.querySelector('.flute-ai-changes');
                            if (line) { parts.paintChanges(line, part); }
                            if (el) { MSG.actions(el, m); }
                        });
                    });
                }, Promise.resolve()).then(function () {
                    store.save();
                    bar.remove();
                }, function (/** @type {Error} */ e) {
                    store.save();
                    var span = bar.querySelector('span');
                    if (span) { span.textContent = (e && e.message) || (T.changes && T.changes.failed) || ''; }
                    bar.classList.add('is-error');
                    back.disabled = keep.disabled = false;
                });
            });
        }

        function dropRewrite() {
            rewriting = null;
            log.querySelectorAll('.is-rewriting').forEach(function (el) { el.classList.remove('is-rewriting'); });
            log.querySelectorAll('.is-rewrite-undo').forEach(function (el) { el.remove(); });
        }

        /* Called as the rewritten text is sent: only now the old tail goes. */
        function applyRewrite() {
            var r = rewriting;
            if (!r || r.d !== store.active()) { return; }
            var idx = r.d.msgs.indexOf(r.msg);
            if (idx < 0) { dropRewrite(); return; }
            r.d.msgs = r.d.msgs.slice(0, idx);
            if (r.d.sum && (r.d.sum.upto || 0) > r.d.msgs.length) { delete r.d.sum; }
            renderMessages();
        }

        on(input, 'input', function () {
            if (rewriting && input.value.trim() === '') { dropRewrite(); }
        });

        /** @param {string} cls @param {string} text @param {Element|null} action */
        function note(cls, text, action) {
            var el = doc.createElement('div');
            el.className = 'flute-ai-note ' + cls;
            var span = doc.createElement('span');
            span.textContent = text;
            el.appendChild(span);
            if (action) { el.appendChild(action); }
            return el;
        }

        function clearErrNotes() {
            log.querySelectorAll('.flute-ai-note.is-error, .flute-ai-note.is-connect').forEach(function (n) { n.remove(); });
        }

        function connectNote() {
            clearErrNotes();
            var link = doc.createElement('a');
            link.className = 'flute-ai-note__action';
            link.href = (global.FluteAIBackend && global.FluteAIBackend.settings) || '#';
            link.textContent = T.planSettings || '';
            log.appendChild(note('is-connect', T.planPromo || '', link));
            follow(true);
        }

        /* The provider's own (sanitized) words under a plain message: folded, never the headline. */
        /** @param {HTMLElement} el @param {string} [message] @param {string} [detail] */
        function withDetail(el, message, detail) {
            if (!detail || detail === message) { return el; }
            var fold = parts.fold('flute-ai-note__details', false);
            fold.trigger.textContent = T.errDetails || '';
            fold.body.textContent = detail;
            /** @type {Element} */ (el.firstChild).appendChild(fold.el);
            return el;
        }

        /* `message` is the server's own reason when there is one; `why` its
           class — a spent quota or a rejected key needs the settings, not a retry. */
        /** @param {string} [message] @param {(() => void) | null} [onRetry] @param {string} [why] @param {string} [detail] */
        function errNote(message, onRetry, why, detail) {
            var backend = global.FluteAIBackend || { topup: '', change: '' };
            if (why === 'frozen' || why === 'consent' || why === 'steps' || (why === 'plan' && !backend.change)) {
                log.appendChild(note('is-error', message || T.errFrozen || '', null));
                follow(true);
                return log.lastChild;
            }
            if (why === 'plan' || (why === 'paused' && (backend.topup || backend.change))) {
                var links = doc.createElement('div');
                links.className = 'flute-ai-note__links';
                var offers = why === 'plan' ? [[backend.change, T.planChange]] : [[backend.topup, T.planTopup], [backend.change, T.planChange]];
                offers.forEach(function (pair) {
                    if (!pair[0]) { return; }
                    var a = doc.createElement('a');
                    a.className = 'flute-ai-note__action';
                    a.href = pair[0];
                    a.target = '_blank';
                    a.rel = 'noopener';
                    a.textContent = pair[1] || '';
                    links.appendChild(a);
                });
                log.appendChild(note('is-error', message || '', links));
                follow(true);
                return log.lastChild;
            }
            if (why === 'quota' || why === 'auth' || why === 'paused') {
                var link = doc.createElement('a');
                link.className = 'flute-ai-note__action';
                link.href = (global.FluteAIBackend && global.FluteAIBackend.settings) || '#';
                link.textContent = T.planSettings || '';
                var box = withDetail(note('is-error', message || T.errNet || '', link), message, why === 'auth' ? '' : detail);
                log.appendChild(box);
                follow(true);
                return box;
            }
            if (why === 'elevation') { message = T.elevationRefused || message; }
            var retry = doc.createElement('button');
            retry.type = 'button';
            retry.className = 'flute-ai-note__action';
            retry.textContent = T.retryNow || '';
            var el = withDetail(note('is-error', message || T.errNet || '', retry), message, detail);
            retry.addEventListener('click', function () {
                el.remove();
                (onRetry || regenerate)();
            });
            log.appendChild(el);
            follow(true);
            return el;
        }

        /** @param {Node | null} [before] */
        function compactNote(before) {
            var el = note('is-compact', T.compacted || '', null);
            log.insertBefore(el, before && before.parentNode === log ? before : null);
        }

        /* Openers under the composer of an empty dialog; next to an admin page the first group is about that page. */

        const ideasHost = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-ideas]'));
        var ideasBank = /** @type {HTMLTemplateElement|null} */ (app.querySelector('[data-ai-ideas-bank]'));
        var starters = ideasHost && ideasBank && global.FluteAIStarters ? global.FluteAIStarters.create({
            host: ideasHost,
            bank: ideasBank,
            labels: (T.dock && T.dock.starters) || {},
            pageIdeas: function () {
                return app.classList.contains('flute-aip--dock') && global.FluteAIContext ? global.FluteAIContext.ideas() : [];
            }
        }) : null;

        function renderIdeas() {
            if (starters) { starters.render(); }
        }
        renderIdeas();
        // The opener is for an empty composer: once the admin types, it steps aside.
        const ideaInput = /** @type {HTMLTextAreaElement|null} */ (app.querySelector('[data-ai-input]'));
        if (ideasHost && ideaInput) {
            ideaInput.addEventListener('input', function () { ideasHost.hidden = ideaInput.value.trim() !== ''; });
        }

        var greetEl = app.querySelector('[data-ai-greet]');
        if (greetEl && T.greet) {
            var hour = new Date().getHours();
            greetEl.textContent = hour >= 5 && hour < 12 ? T.greet.morning
                : hour >= 12 && hour < 18 ? T.greet.day
                : hour >= 18 && hour < 23 ? T.greet.evening : T.greet.night;
        }

        return {
            log: log,
            messages: MSG,
            renderMessages: renderMessages,
            appendBubble: appendBubble,
            mount: mount,
            finalize: finalize,
            regenerate: regenerate,
            hideHero: function () { if (hero) { hero.hidden = true; } syncShader(); },
            follow: follow,
            stickToEnd: function () { stick.toBottom(false); },
            clearErrNotes: clearErrNotes,
            connectNote: connectNote,
            errNote: errNote,
            compactNote: compactNote,
            renderIdeas: renderIdeas,
            applyRewrite: applyRewrite,
        };
    }

    global.FluteAIThread = { create: create };
})(window);
