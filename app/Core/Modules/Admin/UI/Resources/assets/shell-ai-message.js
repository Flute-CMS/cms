// @ts-check
/**
 * Flute AI — one message of the conversation and its actions row.
 * Anatomy of AI Elements `message.tsx` (vercel/ai-elements, Apache-2.0,
 * modified): the user's turn is a right-aligned filled bubble, the
 * assistant's turn has no bubble and owns the column. Actions follow the
 * Claude.ai / ChatGPT convention (assistant-ui `thread.aui.tsx`, MIT): icon
 * buttons with tooltips, always visible under the last answer and revealed on
 * hover or focus for older ones. Copy copies the markdown source, never the
 * rendered DOM (the fade spans are presentation only).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIMessage) {
        return;
    }

    /** @param {FluteAIMessageDeps} deps */
    function create(deps) {
        var T = deps.T;
        var parts = deps.parts;
        var store = deps.store;

        function bar() {
            var row = doc.createElement('div');
            row.className = 'flute-ai-actions';
            return row;
        }
        /** @param {string} label @param {string} icon @param {string} fallback @param {(btn: HTMLButtonElement) => void} onClick */
        function act(label, icon, fallback, onClick) {
            var btn = parts.iconButton('flute-ai-act', label, icon, fallback);
            btn.addEventListener('click', function () {
                if (deps.busy()) { return; }
                onClick(btn);
            });
            return btn;
        }

        /** @param {FluteAIMsg} msg */
        function user(msg) {
            var el = doc.createElement('div');
            el.className = 'flute-ai-msg is-user';
            var ctx = /** @type {string[] | undefined} */ (msg.ctx);
            if (ctx && ctx.length) {
                var sent = doc.createElement('div');
                sent.className = 'flute-ai-msg__ctx';
                ctx.forEach(function (label) {
                    var c = doc.createElement('span');
                    c.textContent = label;
                    sent.appendChild(c);
                });
                el.appendChild(sent);
            }
            var images = /** @type {Array<{ data: string }> | undefined} */ (msg.images);
            if (images && images.length) {
                var strip = doc.createElement('div');
                strip.className = 'flute-ai-msg__files';
                images.forEach(function (img) {
                    var thumb = doc.createElement('img');
                    thumb.src = img.data;
                    thumb.alt = '';
                    thumb.loading = 'lazy';
                    thumb.setAttribute('data-lightbox', 'ai-msg-' + (msg.id || ''));
                    strip.appendChild(thumb);
                });
                el.appendChild(strip);
            }
            var content = doc.createElement('div');
            content.className = 'flute-ai-msg__content';
            content.textContent = msg.text || '';
            content.hidden = !msg.text;
            el.appendChild(content);

            var row = bar();
            row.appendChild(parts.copyButton(msg.text || ''));
            row.appendChild(act(T.revert, 'edit', parts.ICONS.retry, function () { deps.onRevert(msg); }));
            row.appendChild(act(T.fork, 'fork', parts.ICONS.branch, function () { deps.onFork(msg, 0); }));
            el.appendChild(row);
            return el;
        }

        function live() {
            var el = doc.createElement('div');
            el.className = 'flute-ai-msg is-assistant is-streaming';
            // Not aria-busy: the admin kit paints a veil + spinner on any busy block.
            // Words are not announced one by one; the finished answer is.
            el.setAttribute('aria-live', 'off');
            var body = doc.createElement('div');
            body.className = 'flute-ai-msg__body';
            el.appendChild(body);
            return { el: el, body: body };
        }

        /** @param {FluteAIMsg} msg @returns {HTMLDivElement} */
        function assistant(msg) {
            var shell = live();
            shell.el.classList.remove('is-streaming');
            shell.el.removeAttribute('aria-live');
            parts.renderParts(shell.body, store.msgParts(msg));
            actions(shell.el, msg);
            return shell.el;
        }

        /** @param {FluteAIMsg} msg */
        function undoable(msg) {
            var list = /** @type {FluteAIStoredPart[]} */ (store.msgParts(msg));
            for (var i = 0; i < list.length; i++) {
                if (list[i].t === 'changes' && list[i].run && list[i].undone == null) { return list[i]; }
            }
            return null;
        }

        /** Takes back what one run changed on the site; the part records how many changes went. @param {FluteAIStoredPart} part @returns {Promise<void>} */
        function undoRun(part) {
            var base = (global.FluteAIBackend && global.FluteAIBackend.base) || '/admin/ai';
            return global.fetch(base + '/runs/' + encodeURIComponent(part.run) + '/undo', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': global.Flute && global.Flute.csrf ? global.Flute.csrf() : '',
                },
                body: '{}',
            }).then(function (r) {
                return r.json().then(function (/** @type {Record<string, any>} */ data) { return { ok: r.ok, data: data || {} }; });
            }).then(function (res) {
                if (!res.ok) { throw new Error(res.data.error || ''); }
                part.undone = res.data.undone || 0;
            });
        }

        /** @param {Element} el @param {FluteAIStoredPart} part @param {HTMLButtonElement} btn */
        function undo(el, part, btn) {
            var line = el.querySelector('.flute-ai-changes');
            btn.disabled = true;
            undoRun(part).then(function () {
                btn.remove();
                if (line) { parts.paintChanges(line, part); }
                deps.onChange();
            }).catch(function (e) {
                btn.disabled = false;
                if (line) { parts.paintChanges(line, part, (e && e.message) || (T.changes && T.changes.failed) || ''); }
            });
        }

        /** @param {Element} el @param {FluteAIMsg} msg */
        function actions(el, msg) {
            var old = el.querySelector(':scope > .flute-ai-actions');
            if (old) { old.remove(); }
            var row = bar();

            const vs = msg.vs || [];
            if (vs.length > 1) {
                var pager = doc.createElement('span');
                pager.className = 'flute-ai-actions__pager';
                var cur = msg.cur || 0;
                var prev = act(T.variantPrev, 'chev', parts.ICONS.caret, function () { flip(-1); });
                prev.classList.add('is-prev');
                var count = doc.createElement('span');
                count.textContent = (cur + 1) + '/' + vs.length;
                var next = act(T.variantNext, 'chev', parts.ICONS.caret, function () { flip(1); });
                next.classList.add('is-next');
                prev.disabled = cur === 0;
                next.disabled = cur === vs.length - 1;
                pager.appendChild(prev);
                pager.appendChild(count);
                pager.appendChild(next);
                row.appendChild(pager);
            }
            /** @param {number} delta */
            function flip(delta) {
                var to = (msg.cur || 0) + delta;
                if (to < 0 || to >= vs.length) { return; }
                msg.cur = to;
                deps.onChange();
                el.replaceWith(assistant(msg));
            }

            row.appendChild(parts.copyButton(function () { return store.msgText(msg); }));
            var retry = act(T.retry, 'retry', parts.ICONS.retry, function () { deps.onRetry(); });
            retry.classList.add('flute-ai-act--retry');
            row.appendChild(retry);

            const change = undoable(msg);
            if (change) {
                var u = act((T.changes && T.changes.undo) || 'Undo', 'undo', parts.ICONS.undo, function (btn) { undo(el, change, btn); });
                u.classList.add('flute-ai-act--undo');
                row.appendChild(u);
            }

            var up = act(T.good, 'up', parts.ICONS.up, function () { rate('up'); });
            var down = act(T.bad, 'down', parts.ICONS.down, function () { rate('down'); });
            function paint() {
                up.classList.toggle('is-on', store.getFb(msg) === 'up');
                down.classList.toggle('is-on', store.getFb(msg) === 'down');
            }
            /** @param {string} v */
            function rate(v) {
                store.setFb(msg, store.getFb(msg) === v ? null : v);
                paint();
                deps.onChange();
            }
            paint();
            row.appendChild(up);
            row.appendChild(down);
            row.appendChild(act(T.fork, 'fork', parts.ICONS.branch, function () { deps.onFork(msg, 1); }));
            el.appendChild(row);
        }

        return { user: user, assistant: assistant, live: live, actions: actions, undoable: undoable, undoRun: undoRun };
    }

    global.FluteAIMessage = { create: create };
})(window);
