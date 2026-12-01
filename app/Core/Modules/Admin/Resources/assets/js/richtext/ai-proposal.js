// @ts-check
/**
 * Answer streams into a card under the target; accept is one transaction, so Ctrl+Z restores it.
 */
(/** @param {Window} global */ function (global) {
    'use strict';

    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});
    var AI = (RT.ai = RT.ai || /** @type {FluteRtAi} */ ({}));
    var doc = global.document;

    /** @type {any} */ var cur = null;
    /** @type {HTMLElement|null} */ var panel = null;
    /** @type {HTMLElement} */ var body;
    /** @type {HTMLElement} */ var status;
    /** @type {HTMLElement} */ var actionsEl;

    /** @param {string} tag @param {string} cls @param {string} [html] */
    function el(tag, cls, html) {
        var n = doc.createElement(tag);
        n.className = cls;
        if (html) n.innerHTML = html;
        return n;
    }

    /** @param {string} cls @param {string} text @param {string} [icon] @param {string} [key] */
    function button(cls, text, icon, key) {
        var b = el('button', 'rt-ai-proposal__btn ' + cls,
            (icon ? AI.icon(icon) : '') + '<span>' + AI.esc(text) + '</span>' + (key ? '<kbd>' + key + '</kbd>' : ''));
        b.setAttribute('type', 'button');
        return b;
    }

    function build() {
        var p = el('div', 'rt-ai-proposal');
        panel = p;
        p.setAttribute('role', 'dialog');
        p.setAttribute('aria-label', AI.t('ai_tip', 'AI assistant'));
        p.tabIndex = -1;
        body = el('div', 'rt-ai-proposal__body');
        var bar = el('div', 'rt-ai-proposal__bar');
        status = el('div', 'rt-ai-proposal__status');
        status.setAttribute('aria-live', 'polite');
        actionsEl = el('div', 'rt-ai-proposal__actions');
        bar.appendChild(status);
        bar.appendChild(actionsEl);
        p.appendChild(body);
        p.appendChild(bar);
        p.addEventListener('mousedown', function (e) {
            if (!(/** @type {HTMLElement} */ (e.target).closest('button'))) e.preventDefault();
        });
    }

    function markOld() {
        var t = cur.target;
        if (t.kind === 'sel') AI.mark('rt-ai-old', cur.editor.view, t.from, t.to);
        else if (t.kind === 'all' && !cur.empty) AI.mark('rt-ai-old-all', cur.editor.view, 0, cur.editor.state.doc.content.size);
    }

    function unmarkOld() {
        AI.unmark('rt-ai-old');
        AI.unmark('rt-ai-old-all');
    }

    /** Fallback only (no widget): under the target's last line, as wide as the text column; clamped to the viewport. */
    function place() {
        if (!cur || !panel || cur.inline) return;
        var view = cur.editor.view;
        var area = /** @type {HTMLElement} */ (view.dom);
        var box = area.getBoundingClientRect();
        var vw = global.innerWidth, vh = global.innerHeight;
        var end;
        try { end = view.coordsAtPos(Math.min(cur.target.to, view.state.doc.content.size)); } catch (e) { end = { bottom: box.bottom, top: box.bottom }; }
        var w = Math.max(Math.min(box.width, 720, vw - 16), Math.min(320, vw - 16));
        var left = Math.max(8, Math.min(box.left, vw - w - 8));
        panel.style.width = w + 'px';
        panel.style.left = Math.round(left) + 'px';
        var h = panel.offsetHeight;
        var top = end.bottom + 10;
        if (top + h > vh - 8 && end.top - 10 - h > 8) top = end.top - 10 - h;
        panel.style.top = Math.round(Math.max(8, Math.min(top, vh - h - 8))) + 'px';
    }

    /** @param {Element} root */
    function caretInto(root) {
        var node = root;
        while (node.lastElementChild && !/^(BR|HR|IMG)$/.test(node.lastElementChild.tagName)) node = node.lastElementChild;
        node.appendChild(el('span', 'rt-ai-caret'));
    }

    /** @param {boolean} [streaming] */
    function paintBody(streaming) {
        var html = cur.format === 'html' ? AI.safeHtml(cur.raw) : AI.textToHtml(cur.raw, true);
        body.innerHTML = html || '<p></p>';
        if (streaming) caretInto(body);
        body.hidden = false;
        body.scrollTop = body.scrollHeight;
        // In the document the card grows with the text: keep the stream point in view.
        var caret = streaming && cur.inline ? body.querySelector('.rt-ai-caret') : null;
        if (caret) caret.scrollIntoView({ block: 'nearest' });
        place();
    }

    /** @param {HTMLElement[]} buttons */
    function setActions(buttons) {
        actionsEl.innerHTML = '';
        buttons.forEach(function (b) { actionsEl.appendChild(b); });
    }

    function streaming() {
        if (!panel) return;
        panel.setAttribute('data-state', 'streaming');
        status.innerHTML = '<span class="flute-ai-shimmer">' + AI.esc(AI.t('ai_working', 'Writing…')) + '</span>';
        var stop = button('', AI.t('ai_stop', 'Stop'), '', 'esc');
        stop.addEventListener('click', stopRun);
        setActions([stop]);
        body.hidden = true;
        place();
    }

    /** @param {boolean} [stopped] */
    function ready(stopped) {
        if (!panel) return;
        panel.setAttribute('data-state', 'ready');
        paintBody(false);
        status.textContent = stopped ? AI.t('ai_stopped', 'Stopped') : '';
        var insertOnly = cur.target.kind === 'cursor' || cur.empty;
        var primary = button('rt-ai-proposal__btn--primary',
            insertOnly ? AI.t('ai_insert', 'Insert') : AI.t('ai_apply', 'Replace'), '', '↵');
        primary.addEventListener('click', function () { accept(false); });
        var list = [primary];
        if (!insertOnly) {
            var below = button('', AI.t('ai_insert_below', 'Insert below'));
            below.addEventListener('click', function () { accept(true); });
            list.push(below);
        }
        var again = button('', AI.t('ai_again', 'Another version'), 'ai-again');
        again.addEventListener('click', function () { go(cur.final !== null ? cur.final : cur.raw); });
        var discard = button('rt-ai-proposal__btn--quiet', AI.t('ai_discard', 'Discard'), '', 'esc');
        discard.addEventListener('click', function () { end(false); });
        list.push(again, discard);
        setActions(list);
        primary.focus(/** @type {any} */ ({ preventScroll: true, focusVisible: false }));
        if (cur.inline) actionsEl.scrollIntoView({ block: 'nearest' });
    }

    /** @param {any} err */
    function failed(err) {
        if (!panel) return;
        panel.setAttribute('data-state', 'error');
        body.hidden = true;
        status.innerHTML = '';
        var msg = el('span', 'rt-ai-proposal__error');
        msg.setAttribute('role', 'alert');
        msg.textContent = AI.errorText(err);
        var raw = String((err && err.message) || '');
        if (raw) msg.title = raw;
        status.appendChild(msg);
        var retry = button('', AI.t('ai_retry', 'Retry'), 'ai-again');
        retry.addEventListener('click', function () { go(cur.payload.avoid); });
        var discard = button('rt-ai-proposal__btn--quiet', AI.t('ai_discard', 'Discard'), '', 'esc');
        discard.addEventListener('click', function () { end(false); });
        setActions([retry, discard]);
        place();
        retry.focus(/** @type {any} */ ({ preventScroll: true, focusVisible: false }));
    }

    /** @param {string} [avoid] a previous answer the next one must not repeat */
    function go(avoid) {
        if (!cur) return;
        if (cur.ctrl) cur.ctrl.abort();
        var run = cur;
        var ctrl = new AbortController();
        run.ctrl = ctrl;
        run.raw = '';
        run.final = null;
        run.payload.humanize = AI.humanize();
        run.payload.avoid = avoid || '';
        streaming();
        var frame = 0;
        AI.stream(run.payload, {
            delta: function (s) {
                if (cur !== run || ctrl.signal.aborted) return;
                run.raw += s;
                if (!frame) frame = global.requestAnimationFrame(function () { frame = 0; if (cur === run && run.final === null) paintBody(true); });
            },
            done: function (text) {
                if (cur !== run || ctrl.signal.aborted) return;
                run.final = text || run.raw;
                run.raw = run.final;
                ready(false);
            },
            error: function (e) {
                if (cur !== run || ctrl.signal.aborted) return;
                failed(e);
            },
        }, ctrl.signal);
    }

    function stopRun() {
        if (!cur || !cur.ctrl) return;
        cur.ctrl.abort();
        if (cur.raw.trim()) { cur.final = cur.raw; ready(true); } else end(false);
    }

    /** @param {any} pmDoc @param {number} pos */
    function blockEnd(pmDoc, pos) {
        var $p = pmDoc.resolve(pos);
        return $p.depth > 0 ? $p.after(1) : pos;
    }

    /** One transaction per accept, so Ctrl+Z restores the original. @param {boolean} below */
    function accept(below) {
        var run = cur;
        if (!run) return;
        var ed = run.editor, t = run.target;
        var text = run.final !== null ? run.final : run.raw;
        var html = run.format === 'html';
        end(true);
        var size = ed.state.doc.content.size;
        var start = below ? (t.kind === 'all' ? size : blockEnd(ed.state.doc, t.to)) : t.kind === 'cursor' ? t.to : t.kind === 'all' ? 0 : t.from;
        var replaced = below || t.kind === 'cursor' ? 0 : t.kind === 'all' ? size : t.to - t.from;
        var opt = { parseOptions: { preserveWhitespace: html ? false : 'full' } };
        var chain = ed.chain().focus();
        if (below) {
            chain.insertContentAt(t.kind === 'all' ? size : blockEnd(ed.state.doc, t.to), html ? text : AI.textToHtml(text, true));
        } else if (t.kind === 'cursor') {
            var before = t.to > 1 ? ed.state.doc.textBetween(t.to - 1, t.to) : '';
            var s = before && !/\s/.test(before) && !/^\s/.test(text) ? ' ' + text : text;
            chain.insertContentAt(t.to, AI.textToHtml(s), opt);
        } else if (t.kind === 'all') {
            chain.insertContentAt({ from: 0, to: size }, html ? text : AI.textToHtml(text, true), opt);
        } else {
            chain.insertContentAt({ from: t.from, to: t.to }, AI.textToHtml(text), opt);
        }
        chain.run();
        revealInserted(ed, start, start + ed.state.doc.content.size - size + replaced);
    }

    /** @param {any} ed @param {number} from @param {number} to */
    function revealInserted(ed, from, to) {
        var fx = global.FluteEffects;
        if (!fx || !fx.reveal || to <= from) return;
        try {
            var a = ed.view.domAtPos(from), b = ed.view.domAtPos(to);
            var r = doc.createRange();
            r.setStart(a.node, a.offset);
            r.setEnd(b.node, b.offset);
            fx.reveal(r);
        } catch (e) { /* a flourish only */ }
    }

    /** @param {boolean} accepted */
    function end(accepted) {
        var run = cur;
        if (!run || !panel) return;
        cur = null;
        if (run.ctrl) run.ctrl.abort();
        unmarkOld();
        if (run.inline) run.inline.hide();
        panel.hidden = true;
        panel.classList.remove('is-open');
        doc.removeEventListener('keydown', onKey, true);
        global.removeEventListener('resize', reflow);
        global.removeEventListener('scroll', reflow, true);
        run.wrapper.classList.remove('is-ai-active');
        try { run.editor.setEditable(run.editable, false); } catch (e) { /* editor gone */ }
        if (accepted || !run.editor.view || !run.wrapper.isConnected) return;
        var t = run.target;
        try {
            if (t.kind === 'sel') run.editor.chain().focus().setTextSelection({ from: t.from, to: t.to }).run();
            else run.editor.commands.focus(t.kind === 'cursor' ? t.to : null);
        } catch (e) { /* focus is a courtesy */ }
    }

    /** @param {KeyboardEvent} e */
    function onKey(e) {
        if (!cur || !panel) return;
        var state = panel.getAttribute('data-state');
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            if (state === 'streaming') stopRun(); else end(false);
            return;
        }
        if (e.key !== 'Enter' || e.shiftKey || e.metaKey || e.ctrlKey || e.altKey || e.isComposing || state !== 'ready') return;
        var a = /** @type {HTMLElement|null} */ (doc.activeElement);
        if (a && (a.tagName === 'INPUT' || a.tagName === 'TEXTAREA' || a.isContentEditable)) return;
        if (a && a.tagName === 'BUTTON' && panel.contains(a)) return;
        e.preventDefault();
        accept(false);
    }

    function reflow() {
        if (cur && !cur.wrapper.isConnected) { end(false); return; }
        place();
    }

    AI.proposal = {
        /**
         * @param {{editor: any, wrapper: HTMLElement, target: {kind: string, from: number, to: number},
         *   format: string, payload: Record<string, any>, empty?: boolean}} o
         */
        start: function (o) {
            if (cur) end(false);
            if (!panel) build();
            var p = /** @type {HTMLElement} */ (panel);
            cur = {
                editor: o.editor, wrapper: o.wrapper, target: o.target, format: o.format, payload: o.payload,
                empty: !!o.empty, editable: o.editor.isEditable, raw: '', final: null, ctrl: null,
            };
            o.wrapper.classList.add('is-ai-active');
            var inline = AI.widget(o.editor);
            cur.inline = inline;
            try { o.editor.setEditable(false, false); } catch (e) { /* older editor */ }
            markOld();
            p.classList.toggle('is-inline', !!inline);
            p.contentEditable = 'false';
            p.style.cssText = '';
            if (inline) {
                var t = o.target;
                inline.show(t.kind === 'all' ? o.editor.state.doc.content.size : blockEnd(o.editor.state.doc, t.to), p);
            } else if (!p.isConnected || p.parentNode !== doc.body) {
                doc.body.appendChild(p);
            }
            p.hidden = false;
            p.classList.remove('is-open');
            void p.offsetWidth;
            p.classList.add('is-open');
            doc.addEventListener('keydown', onKey, true);
            global.addEventListener('resize', reflow);
            global.addEventListener('scroll', reflow, true);
            go();
            p.focus({ preventScroll: true });
        },
        isOpen: function () { return !!cur; },
        cancel: function () { end(false); },
    };
})(window);

