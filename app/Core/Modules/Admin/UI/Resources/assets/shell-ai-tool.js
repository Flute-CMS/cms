// @ts-check
/**
 * Flute AI tool call: a compact row that opens into its result, and the approval it may stop for.
 * Row: assistant-ui `tool-fallback.aui.tsx` (MIT, © 2025 AgentbaseAI Inc.) —
 * a muted one-line trigger, spinner + shimmering label while it runs,
 * duration in tabular figures, a denied call struck through, opening with
 * the 200 ms drawer curve. State model and the Result/Error sections: AI
 * Elements `tool.tsx`; the approval: AI Elements `confirmation.tsx`
 * (vercel/ai-elements, Apache-2.0, modified). Flute states map onto the AI
 * SDK ones: running = input-available, await = approval-requested,
 * done = output-available, error = output-error, denied = output-denied.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAITool) {
        return;
    }

    var STATES = ['is-running', 'is-await', 'is-done', 'is-error', 'is-denied', 'is-pending'];

    /** @param {{ T: FluteAIL10nTable, base: FluteAIBase }} deps */
    function create(deps) {
        var T = deps.T;
        var base = deps.base;
        var clear = global.FluteAIPrimitives.clear;
        var STATE_T = T.state || {};
        var SECTION_T = T.section || {};
        /** @type {WeakMap<Element, FluteAIFold>} */
        var folds = new WeakMap();
        /** The bot in a tool's icon slot while the tool runs. @type {WeakMap<Element, {release(): void}>} */
        var bots = new WeakMap();

        /** @param {Element} el @param {string} sel */
        function part(el, sel) { return /** @type {HTMLElement} */ (el.querySelector(sel)); }

        /** @param {FluteAIToolPart} p */
        function toolNode(p) {
            var f = base.fold('flute-ai-tool', false);
            var el = f.el;
            folds.set(el, f);
            el.setAttribute('data-kind', p.kind === 'write' ? 'write' : 'read');
            f.trigger.insertAdjacentHTML('beforeend',
                '<span class="flute-ai-fold__icon flute-ai-tool__icon"></span>'
                + '<span class="flute-ai-tool__title"></span>'
                + '<span class="flute-ai-tool__state"></span>'
                + '<span class="flute-ai-tool__time"></span>'
                + '<span class="flute-ai-chev">' + base.icon('chev') + '</span>');
            part(el, '.flute-ai-tool__title').textContent = p.title || p.name || p.call || '';
            if (p.call) { el.setAttribute('data-call', p.call); }
            // A row with nothing inside must not pretend it opens.
            f.trigger.addEventListener('click', function (/** @type {MouseEvent} */ e) {
                if (el.classList.contains('is-empty')) { e.preventDefault(); }
            });
            setToolState(el, p.status || 'done', p.result, p.diff, p.note);
            setToolTime(el, p.ms);
            return el;
        }

        /** @param {string} label @param {string|null} [kind] */
        function section(label, kind) {
            var sec = doc.createElement('div');
            sec.className = 'flute-ai-tool__section' + (kind ? ' is-' + kind : '');
            if (label) {
                var h = doc.createElement('div');
                h.className = 'flute-ai-tool__label';
                h.textContent = label;
                sec.appendChild(h);
            }
            return sec;
        }

        /** @param {string} label @param {string} text @param {string|null} [kind] */
        function textSection(label, text, kind) {
            var sec = section(label, kind);
            var pre = doc.createElement('pre');
            pre.className = 'flute-ai-tool__out';
            pre.textContent = text;
            sec.appendChild(pre);
            return sec;
        }

        /** The raw call is for whoever wants it: a quiet fold under the result, never the card's body. @param {string} call */
        function callDetails(call) {
            var f = base.fold('flute-ai-tool__call', false);
            f.trigger.textContent = SECTION_T.details || '';
            f.trigger.insertAdjacentHTML('beforeend', '<span class="flute-ai-chev">' + base.icon('chev') + '</span>');
            var pre = doc.createElement('pre');
            pre.className = 'flute-ai-tool__out';
            pre.textContent = call;
            f.body.appendChild(pre);
            return f.el;
        }

        /** @param {unknown} diff */
        function diffNode(diff) {
            var pre = doc.createElement('pre');
            pre.className = 'flute-ai-diff';
            String(diff).split('\n').forEach(function (line) {
                var row = doc.createElement('span');
                row.className = 'flute-ai-diff__line'
                    + (/^\+(?!\+\+)/.test(line) ? ' is-add' : /^-(?!--)/.test(line) ? ' is-del' : /^@@/.test(line) ? ' is-hunk' : '');
                row.textContent = line;
                pre.appendChild(row);
            });
            return pre;
        }

        /* The icon is the state, never the kind: a spinner while it runs, a
           check once it is done. */
        /** @param {Element} el @param {string} status */
        function setIcon(el, status) {
            var slot = part(el, '.flute-ai-tool__icon');
            var bot = bots.get(slot);
            if (status === 'running' || status === 'pending') {
                if (bot) { return; }
                if (global.FluteBotAvatar && global.FluteBotAvatar.spot) {
                    slot.textContent = '';
                    slot.classList.add('has-bot');
                    bots.set(slot, global.FluteBotAvatar.spot(slot, { size: 18 }));
                    return;
                }
                slot.innerHTML = '<i class="flute-ai-spin" aria-hidden="true"></i>';
                return;
            }
            var icon = base.icon(status === 'await' ? 'stateAwait'
                : status === 'error' ? 'stateError'
                : status === 'denied' ? 'stateDenied'
                : 'stateDone');
            if (!bot) { slot.innerHTML = icon; return; }
            bots.delete(slot);
            bot.release();
            global.setTimeout(function () {
                if (bots.has(slot)) { return; }
                slot.classList.remove('has-bot');
                slot.innerHTML = icon;
            }, 320);
        }

        /** @param {unknown} text */
        function reason(text) {
            var lines = String(text || '').split('\n').filter(function (l) { return l.trim() !== ''; });
            return (lines[0] || '').replace(/^(script error|tool error|error|invalid arguments)\s*:\s*/i, '').trim();
        }

        /** @param {Element} el @param {string} status @param {unknown} [result] @param {unknown} [diff] @param {string} [note] */
        function setToolState(el, status, result, diff, note) {
            var f = /** @type {FluteAIFold} */ (folds.get(el));
            var body = f.body;
            el.classList.remove.apply(el.classList, STATES);
            el.classList.add('is-' + status);
            setIcon(el, status);
            var title = part(el, '.flute-ai-tool__title');
            base.shimmer(title, status === 'running');
            // Words only where the icon alone is ambiguous: waiting, refused —
            // and a failure says what failed.
            part(el, '.flute-ai-tool__state').textContent = status === 'error'
                ? (reason(result) || STATE_T.error || '')
                : status === 'await' || status === 'denied' ? (STATE_T[status] || '') : '';

            var confirm = body.querySelector('.flute-ai-confirm');
            clear(body);
            if (result) {
                body.appendChild(textSection(
                    status === 'error' ? SECTION_T.error : SECTION_T.output,
                    String(result),
                    status === 'error' ? 'error' : null,
                ));
            }
            if (diff) {
                var sec = section(SECTION_T.diff, 'diff');
                sec.appendChild(diffNode(diff));
                body.appendChild(sec);
            }
            if (status === 'denied') {
                body.appendChild(textSection('', note || T.denied || '', 'denied'));
            }
            var call = el.getAttribute('data-call');
            if (call) { body.appendChild(callDetails(call)); }
            if (confirm && status === 'await') { body.appendChild(confirm); }
            el.classList.toggle('is-empty', !body.childElementCount);
            // Closed by default (Claude.ai / Codex). A pending approval opens
            // itself; a failure already says why on its row.
            if (status === 'await') { f.setOpen(true); }
            else if (!body.childElementCount) { f.setOpen(false); }
        }

        /** @param {Element} el @param {unknown} [ms] */
        function setToolTime(el, ms) {
            var t = part(el, '.flute-ai-tool__time');
            if (!t) { return; }
            if (typeof ms !== 'number' || ms < 100) { t.textContent = ''; return; }
            var sec = ms / 1000;
            t.textContent = (sec < 10 ? sec.toFixed(1) : String(Math.round(sec))) + ' ' + (T.sec || 's');
        }

        /** The decision sits inside what it is about, bottom-right, so it stays attached to the call once the run scrolls on. */
        /** @param {Element} el @param {string} okLabel @param {string} noLabel @param {(ok: boolean, rest: boolean, note: string) => void} decide @param {string} [alwaysLabel] @param {boolean} [askWhy] */
        function approvalButtons(el, okLabel, noLabel, decide, alwaysLabel, askWhy) {
            var body = /** @type {HTMLElement} */ (el.querySelector('.flute-ai-fold__body') || el);
            var box = doc.createElement('div');
            box.className = 'flute-ai-confirm';
            var deny = doc.createElement('button');
            deny.type = 'button';
            deny.className = 'flute-ai-confirm__deny';
            deny.textContent = noLabel;
            var allow = doc.createElement('button');
            allow.type = 'button';
            allow.className = 'flute-ai-confirm__allow';
            allow.textContent = okLabel;
            box.appendChild(deny);
            // Optional: yes to this call and to every next call of the same tool in this answer.
            if (alwaysLabel) {
                var always = doc.createElement('button');
                always.type = 'button';
                always.className = 'flute-ai-confirm__deny';
                always.textContent = alwaysLabel;
                always.addEventListener('click', function () { settle(true, true); });
                box.appendChild(always);
            }
            box.appendChild(allow);
            body.appendChild(box);
            el.classList.remove('is-empty');
            var f = folds.get(el);
            if (f) { f.setOpen(true); } else if (el instanceof HTMLDetailsElement) { el.open = true; }
            var settled = false;
            /** @param {boolean} ok @param {boolean} [rest] @param {string} [note] */
            function settle(ok, rest, note) {
                if (settled) { return; }
                settled = true;
                box.remove();
                decide(ok, !!rest, note || '');
            }
            allow.addEventListener('click', function () { settle(true); });
            // A no can say what to do instead: the field replaces the buttons, Enter sends it (empty is a plain no), Esc too.
            deny.addEventListener('click', function () {
                if (!askWhy || box.querySelector('input')) { settle(false, false, box.querySelector('input') ? /** @type {HTMLInputElement} */ (box.querySelector('input')).value.trim() : ''); return; }
                var note = doc.createElement('input');
                note.type = 'text';
                note.className = 'flute-ai-confirm__note';
                note.maxLength = 500;
                note.placeholder = T.denyNote || '';
                note.setAttribute('aria-label', T.denyNote || noLabel);
                note.addEventListener('keydown', function (/** @type {KeyboardEvent} */ e) {
                    if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); settle(false, false, note.value.trim()); }
                    if (e.key === 'Escape') { e.preventDefault(); settle(false); }
                });
                Array.prototype.forEach.call(box.querySelectorAll('button'), function (/** @type {HTMLButtonElement} */ b) { if (b !== deny) { b.remove(); } });
                box.insertBefore(note, deny);
                note.focus({ preventScroll: true });
            });
        }

        return {
            toolNode: toolNode,
            setToolState: setToolState,
            setToolTime: setToolTime,
            approvalButtons: approvalButtons,
            diffNode: diffNode,
        };
    }

    global.FluteAITool = { create: create };
})(window);
