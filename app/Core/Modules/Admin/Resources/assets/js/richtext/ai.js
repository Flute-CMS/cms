// @ts-check
/**
 * Rich-text AI entry: the command bar opens on the selection (or the whole field); changes land only on accept.
 */
(/** @param {Window} global */ function (global) {
    'use strict';

    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});
    var AI = (RT.ai = RT.ai || /** @type {FluteRtAi} */ ({}));
    var doc = global.document;

    var MAC = /Mac|iPhone|iPad/.test(global.navigator.platform || global.navigator.userAgent);
    var HOTKEY = MAC ? '⌘J' : 'Ctrl+J';

    /** @param {any} editor */
    function hasSelection(editor) {
        var sel = editor.state.selection;
        return !sel.empty && !sel.node && editor.state.doc.textBetween(sel.from, sel.to, ' ').trim() !== '';
    }

    /** @param {any} editor */
    function anchorOf(editor) {
        var view = editor.view;
        if (!view || !view.dom.isConnected) return null;
        var sel = editor.state.selection;
        var box = view.dom.getBoundingClientRect();
        try {
            var a = view.coordsAtPos(sel.from), b = view.coordsAtPos(sel.to);
            return { left: a.left, top: Math.min(a.top, b.top), bottom: b.bottom, boundLeft: box.left, boundRight: box.right };
        } catch (e) {
            return { left: box.left, top: box.top, bottom: box.top + 24, boundLeft: box.left, boundRight: box.right };
        }
    }

    /**
     * @param {any} editor @param {HTMLElement} wrapper @param {string} format
     * @param {{action: string, lang?: string, instruction?: string}} cmd @param {{from: number, to: number}} range
     */
    function run(editor, wrapper, format, cmd, range) {
        var pm = editor.state.doc;
        var empty = pm.textContent.trim() === '';
        /** @type {FluteRtAiPayload} */
        var payload = { action: cmd.action, lang: cmd.lang || '', instruction: cmd.instruction || '', humanize: false };
        /** @type {FluteRtAiTarget} */
        var target;
        var fmt = 'text';
        if (cmd.action === 'continue') {
            target = { kind: 'cursor', from: range.to, to: range.to };
            payload.text = pm.textBetween(0, range.to, '\n');
        } else if (range.from !== range.to && !empty) {
            target = { kind: 'sel', from: range.from, to: range.to };
            payload.text = pm.textBetween(range.from, range.to, '\n');
        } else {
            target = { kind: 'all', from: 0, to: pm.content.size };
            fmt = format === 'html' || format === 'markdown' ? 'html' : 'text';
            payload.text = empty ? '' : fmt === 'html' ? editor.getHTML() : editor.getText();
        }
        payload.format = fmt;
        AI.proposal.start({ editor: editor, wrapper: wrapper, target: target, format: fmt, payload: payload, empty: empty });
    }

    /** @param {any} editor @param {HTMLElement} wrapper @param {string} format @param {boolean} keyboard */
    function open(editor, wrapper, format, keyboard) {
        // No working assistant: the panel says how to get one.
        if (!(/** @type {any} */ (global).FluteAIBackend || {}).enabled) {
            var dock = /** @type {any} */ (global).FluteAIDock;
            if (dock) dock.open({ opener: wrapper });
            return;
        }
        if (!AI.palette || !AI.proposal || AI.proposal.isOpen() || !editor.isEditable) return;
        var sel = editor.state.selection;
        var range = { from: sel.from, to: sel.to };
        var picked = hasSelection(editor);
        if (!picked) range.from = range.to;
        var empty = editor.state.doc.textContent.trim() === '';
        hideChip();
        wrapper.classList.add('is-ai-active');
        // Focus leaves for the prompt field: keep the selection visible.
        if (picked) AI.mark('rt-ai-sel', editor.view, range.from, range.to);
        AI.palette.open({
            anchor: function () { return anchorOf(editor); },
            hasText: !empty,
            scope: empty ? '' : picked ? AI.t('ai_selection', 'Selection') : AI.t('ai_whole', 'Whole text'),
            keyboard: keyboard,
            onRun: function (cmd) { AI.unmark('rt-ai-sel'); run(editor, wrapper, format, cmd, range); },
            onClose: function () {
                AI.unmark('rt-ai-sel');
                wrapper.classList.remove('is-ai-active');
                try { editor.commands.focus(); } catch (e) { /* editor gone */ }
            },
        });
    }

    // "Ask AI" chip under a text selection (the formatting bubble sits above it). One per page, bound to the focused editor.
    /** @type {HTMLButtonElement|null} */ var chip = null;
    /** @type {any} */ var chipFor = null;
    /** @type {any} */ var focusedF = null;
    var dragging = false;

    function hideChip() {
        chipFor = null;
        if (chip) chip.hidden = true;
    }

    function makeChip() {
        var c = doc.createElement('button');
        c.type = 'button';
        c.className = 'rt-ai-chip';
        c.innerHTML = AI.icon('ai') + '<span>' + AI.esc(AI.t('ai_custom', 'Ask AI')) + '</span><kbd>' + HOTKEY + '</kbd>';
        c.addEventListener('mousedown', function (e) { e.preventDefault(); });
        c.addEventListener('click', function () { var g = chipFor; hideChip(); if (g) g.go(false); });
        doc.body.appendChild(c);
        chip = c;
        return c;
    }

    /** @param {{editor: any, go: (k: boolean) => void}} f */
    function showChip(f) {
        var ed = f.editor;
        var a = !dragging && ed.isFocused && ed.isEditable && hasSelection(ed) && !AI.palette.isOpen() && !AI.proposal.isOpen() && anchorOf(ed);
        if (!a) { if (chipFor === f) hideChip(); return; }
        var c = chip || makeChip();
        chipFor = f;
        c.hidden = false;
        var top = a.bottom + 8;
        if (top + c.offsetHeight > global.innerHeight - 8) top = a.top - c.offsetHeight - 8;
        c.style.top = Math.round(top) + 'px';
        c.style.left = Math.round(Math.max(8, Math.min(a.left, global.innerWidth - c.offsetWidth - 8))) + 'px';
    }

    doc.addEventListener('mousedown', function (e) {
        var t = /** @type {any} */ (e.target);
        dragging = !!(t && t.closest && t.closest('[data-rt-ai] .ProseMirror'));
        if (dragging) hideChip();
    }, true);
    doc.addEventListener('mouseup', function () {
        if (!dragging) return;
        dragging = false;
        setTimeout(function () { if (focusedF) showChip(focusedF); }, 0);
    }, true);
    global.addEventListener('scroll', function () { if (chipFor) showChip(chipFor); }, true);

    /** @param {any} editor @param {(k: boolean) => void} go */
    function bindChip(editor, go) {
        var f = { editor: editor, go: go };
        var upd = function () { focusedF = f; showChip(f); };
        editor.on('selectionUpdate', upd);
        editor.on('focus', upd);
        editor.on('blur', function () {
            if (focusedF === f) focusedF = null;
            if (chipFor === f) hideChip();
        });
    }

    RT.AiAssist = {
        /**
         * @param {any} editor @param {HTMLElement} toolbarEl @param {HTMLElement} wrapper
         * @param {FluteRtField} textarea
         */
        attach: function (editor, toolbarEl, wrapper, textarea) {
            if (!editor || !toolbarEl || !textarea) return;
            var flag = textarea.getAttribute('data-ai');
            if (flag === 'false' || textarea.readOnly || textarea.disabled) return;
            if (flag !== 'true' && !(/** @type {any} */ (global).FluteAIBackend || {}).entry) return;
            // The field can be re-initialised on the same wrapper: every entry point reads the live editor.
            var w = /** @type {any} */ (wrapper);
            var fresh = !w.__rtAi;
            w.__rtAi = { editor: editor, format: textarea.getAttribute('data-format') || 'html' };
            var go = function (/** @type {boolean} */ keyboard) { open(w.__rtAi.editor, wrapper, w.__rtAi.format, keyboard); };
            bindChip(editor, go);
            if (fresh) {
                wrapper.setAttribute('data-rt-ai', '');
                // ⌘J inside the editor asks about this text; elsewhere it stays the shell's shortcut.
                wrapper.addEventListener('keydown', function (/** @type {KeyboardEvent} */ e) {
                    if (e.code !== 'KeyJ' || !(e.metaKey || e.ctrlKey) || e.shiftKey || e.altKey) return;
                    if (!(/** @type {HTMLElement} */ (e.target)).closest('.ProseMirror')) return;
                    e.preventDefault();
                    e.stopPropagation();
                    go(true);
                });
            }
            if (toolbarEl.querySelector('.tiptap-ai-btn')) return;

            var sep = doc.createElement('span');
            sep.className = 'toolbar-separator';
            var btn = doc.createElement('button');
            btn.type = 'button';
            btn.className = 'tiptap-toolbar-btn tiptap-ai-btn';
            btn.setAttribute('aria-label', AI.t('ai_tip', 'AI assistant'));
            btn.setAttribute('aria-keyshortcuts', MAC ? 'Meta+J' : 'Control+J');
            btn.setAttribute('data-tooltip', AI.t('ai_tip', 'AI assistant') + ' · ' + HOTKEY);
            btn.setAttribute('data-tooltip-placement', 'top');
            btn.innerHTML = AI.icon('ai');
            btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
            btn.addEventListener('click', function (e) { e.preventDefault(); go(e.detail === 0); });
            toolbarEl.appendChild(sep);
            toolbarEl.appendChild(btn);
        },
    };
})(window);
