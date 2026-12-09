// @ts-check
/** Flute AI context: chips and attachments the assistant sees, and the "Ask about this" triggers. The browser only names an error or log file; the server builds the text the model reads. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIContext) {
        return;
    }

    /** @type {Array<{kind: string, id: string, label: string, text?: string}>} */
    var items = [];
    var pageOff = '';

    function T() { return (global.FluteAIL10n || {}).dock || {}; }

    function onAiPage() {
        return global.location.pathname.indexOf('/admin/ai') === 0;
    }

    /** The admin page the owner is on — or, on /admin/ai itself, the one they came from. */
    function page() {
        if (onAiPage()) {
            try {
                var from = JSON.parse(global.sessionStorage.getItem('flute.ai.from') || 'null');
                if (from && Date.now() - (from.at || 0) < 30 * 60 * 1000) {
                    return { page: String(from.title || ''), path: String(from.path || '') };
                }
            } catch (e) { /* no storage, no hint */ }
            return { page: '', path: '' };
        }
        var h = doc.querySelector('#screen-container h1');
        var crumb = doc.querySelector('[data-shell-crumb]');
        // The crumb names the page; a heading may be a greeting (the dashboard) rather than a name.
        var title = (crumb && crumb.textContent || h && h.textContent || '').replace(/\s+/g, ' ').trim();
        return { page: title.slice(0, 120), path: global.location.pathname + global.location.search };
    }

    /** Values that look like credentials never leave the browser as typed. @param {unknown} text */
    function redact(text) {
        return String(text || '')
            .replace(/((?:password|passwd|pwd|secret|token|api_?key|access_?key|client_?secret)["']?\s*[:=]\s*["']?)[^"'\s,&}]+/gi, '$1[redacted]')
            .replace(/(Bearer\s+)[A-Za-z0-9._~+/=-]{8,}/gi, '$1[redacted]');
    }

    /** @param {{ kind: string, id?: string, label?: string, text?: string }} item */
    function add(item) {
        if (!item || !item.kind) { return; }
        var id = String(item.id || '');
        items = items.filter(function (it) { return !(it.kind === item.kind && it.id === id && item.kind !== 'log'); });
        /** @type {{kind: string, id: string, label: string, text?: string}} */
        var entry = { kind: String(item.kind), id: id, label: String(item.label || '').slice(0, 160) };
        if (item.text) { entry.text = redact(String(item.text).slice(0, 6000)); }
        items.push(entry);
        items = items.slice(-5);
        render();
    }

    function clear() { items = []; render(); }

    /** A screen's "make it with AI" item rides as a chip until it is sent once (its run is scoped). */
    function action() {
        var it = items.filter(function (x) { return x.kind === 'action'; })[0];
        if (!it) { return null; }
        items = items.filter(function (x) { return x !== it; });
        render();
        return it.id;
    }

    function request() {
        var p = page();
        var off = pageOff !== '' && pageOff === p.path;
        return {
            page: off ? '' : p.page,
            path: off ? '' : p.path,
            attachments: items.filter(function (it) { return it.kind !== 'action'; }).map(/** @returns {Record<string, string>} */ function (it) {
                return it.text ? { kind: it.kind, label: it.label, text: it.text } : { kind: it.kind, id: it.id, label: it.label };
            }),
        };
    }

    /** @param {{ kind: string, label: string }} it */
    function chipLabel(it) {
        var t = T();
        var kind = t['kind_' + it.kind] || it.kind;
        return kind + (it.label ? ' · ' + it.label : '');
    }

    function labels() { return items.map(chipLabel); }

    function ideas() {
        var path = onAiPage() ? request().path : global.location.pathname;
        var m = /^\/admin\/([^/?#]+)(?:\/([^/?#]+))?/.exec(path || '');
        var ideasMap = T().ideas || {};
        if (!m) { return []; }
        var key = m[1] === 'diagnostics' ? (m[2] === 'errors' ? 'errors' : '') : m[1];
        if (m[1] === 'logs' || m[1] === 'journal') { key = 'logs'; }
        return ideasMap[key] || [];
    }

    /** @param {string} label @param {string} title @param {() => void} onRemove */
    function chip(label, title, onRemove) {
        var el = doc.createElement('span');
        el.className = 'flute-aichip';
        el.title = title || label;
        var text = doc.createElement('span');
        text.className = 'flute-aichip__label';
        text.textContent = label;
        el.appendChild(text);
        var off = doc.createElement('button');
        off.type = 'button';
        off.className = 'flute-aichip__off';
        off.setAttribute('aria-label', T().remove || 'Remove');
        var icons = (global.FluteAIL10n || {}).cardIcons || {};
        if (icons.stateDenied) { off.innerHTML = icons.stateDenied; } else { off.textContent = '×'; }
        off.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            onRemove();
        });
        el.appendChild(off);
        return el;
    }

    /* The page goes along by itself: a quiet line under the composer and a switch in "+", not a chip. */
    function render() {
        var p = page();
        var pageOn = !!p.page && pageOff !== p.path;
        doc.querySelectorAll('[data-ai-ctxline]').forEach(function (line) {
            var text = line.querySelector('[data-ai-ctxline-text]');
            if (text) { text.textContent = (text.getAttribute('data-template') || ':page').replace(':page', p.page); }
            /** @type {HTMLElement} */ (line).hidden = !pageOn;
        });
        doc.querySelectorAll('[data-ai-page-toggle]').forEach(function (row) {
            row.setAttribute('aria-checked', pageOn ? 'true' : 'false');
        });
        doc.querySelectorAll('[data-ai-chips]').forEach(function (host) {
            host.replaceChildren();
            items.forEach(function (it) {
                host.appendChild(chip(chipLabel(it), it.text ? it.text.slice(0, 600) : chipLabel(it), function () {
                    items = items.filter(function (x) { return x !== it; });
                    render();
                }));
            });
            /** @type {HTMLElement} */ (host).hidden = host.childNodes.length === 0;
        });
        doc.dispatchEvent(new global.CustomEvent('flute:ai-context'));
    }

    /** @type {Record<string, string>} */
    var QUESTION = { error: 'q_error', log: 'q_log', logfile: 'q_logfile' };

    /** @param {Array<any>} attach the last one decides the question @param {Element} opener */
    function ask(attach, opener) {
        var dock = global.FluteAIDock;
        if (!dock) { return; }
        var t = T();
        var item = attach[attach.length - 1];
        var auto = item.kind === 'error' || item.kind === 'log' || item.kind === 'logfile';
        dock.open({
            fresh: true,
            attach: attach,
            text: t[QUESTION[item.kind] || 'q_record'] || '',
            send: auto,
            opener: opener,
        });
    }

    /** @param {string|null} raw */
    function parse(raw) {
        try { return JSON.parse(raw || 'null'); } catch (e) { return null; }
    }

    doc.addEventListener('click', function (e) {
        var target = /** @type {Element} */ (e.target);
        var trigger = target && target.closest ? target.closest('[data-ai-ask]') : null;
        if (!trigger) { return; }
        e.preventDefault();
        e.stopPropagation();
        var menu = trigger.closest('details');
        if (menu) { menu.removeAttribute('open'); }
        var item = parse(trigger.getAttribute('data-ai-ask'));
        if (item && item.kind) { ask([item], trigger); }
    }, true);

    // A screen's Flute AI menu (partials/ai-generate): its request goes into the composer to be edited, then sent.
    doc.addEventListener('click', function (e) {
        var target = /** @type {Element} */ (e.target);
        var trigger = target && target.closest ? target.closest('[data-ai-generate]') : null;
        var dock = global.FluteAIDock;
        if (!trigger || !dock) { return; }
        e.preventDefault();
        var menu = trigger.closest('details');
        if (menu) { menu.removeAttribute('open'); }
        var gen = parse(trigger.getAttribute('data-ai-generate'));
        if (!gen || !gen.id) { return; }
        dock.open({ fresh: true, attach: [{ kind: 'action', id: gen.id, label: gen.label }], text: gen.text || '', opener: trigger });
    }, true);

    // A new dialog is a new question: what was attached to the old one goes.
    doc.addEventListener('click', function (e) {
        var target = /** @type {Element} */ (e.target);
        if (target && target.closest && target.closest('[data-ai-new]')) { clear(); }
    });

    /** @type {HTMLButtonElement|null} */
    var selChip = null;
    /** @type {{ text: string, ref: any }|null} */
    var selPayload = null;

    function hideSel() {
        if (selChip) { selChip.hidden = true; }
        selPayload = null;
    }

    /** @param {Selection|null} sel */
    function selectionScope(sel) {
        if (!sel || sel.isCollapsed || !sel.rangeCount) { return null; }
        var node = sel.getRangeAt(0).commonAncestorContainer;
        var el = node.nodeType === 1 ? /** @type {Element} */ (node) : node.parentElement;
        return el && el.closest ? el.closest('[data-ai-selectable]') : null;
    }

    /** @param {Selection} sel @param {Element} scope */
    function selectionText(sel, scope) {
        var text = sel.toString().trim();
        var lines = scope.querySelectorAll('[data-ai-line]');
        if (!lines.length) { return text; }
        var range = sel.getRangeAt(0);
        var first = -1;
        var last = -1;
        lines.forEach(function (line, i) {
            if (range.intersectsNode(line)) {
                if (first < 0) { first = i; }
                last = i;
            }
        });
        if (first < 0) { return text; }
        /** @type {string[]} */
        var out = [];
        for (var i = Math.max(0, first - 5); i <= Math.min(lines.length - 1, last + 5); i++) {
            out.push((i >= first && i <= last ? '> ' : '  ') + (lines[i].textContent || '').trim());
        }
        return out.join('\n');
    }

    function showSel() {
        var sel = global.getSelection ? global.getSelection() : null;
        var scope = selectionScope(sel);
        if (!scope || !global.FluteAIDock || !sel) { hideSel(); return; }
        var text = selectionText(sel, scope);
        if (text.length < 3) { hideSel(); return; }
        var ref = parse(scope.getAttribute('data-ai-ref'));
        selPayload = { text: text, ref: ref };

        if (!selChip) {
            const made = doc.createElement('button');
            selChip = made;
            made.type = 'button';
            made.className = 'flute-aisel';
            made.addEventListener('mousedown', function (e) { e.preventDefault(); });
            made.addEventListener('click', function () {
                var payload = selPayload;
                hideSel();
                if (!payload) { return; }
                var sel = { kind: 'log', label: payload.text.replace(/\s+/g, ' ').slice(0, 48), text: payload.text };
                ask(payload.ref && payload.ref.kind ? [payload.ref, sel] : [sel], made);
            });
            var host = doc.querySelector('.flute-shell') || doc.body;
            host.appendChild(made);
        }
        selChip.textContent = T().ask || 'Ask Flute AI';
        // Under the end of the selection, kept inside the viewport.
        var range = sel.getRangeAt(0);
        var rects = range.getClientRects();
        var rect = rects.length ? rects[rects.length - 1] : range.getBoundingClientRect();
        selChip.style.left = Math.max(8, Math.min(rect.right - 60, global.innerWidth - 160)) + 'px';
        selChip.style.top = Math.max(8, Math.min(rect.bottom + 6, global.innerHeight - 44)) + 'px';
        selChip.hidden = false;
    }

    doc.addEventListener('mouseup', function () { global.setTimeout(showSel, 0); });
    doc.addEventListener('keyup', function (e) { if (e.shiftKey) { showSel(); } });
    doc.addEventListener('selectionchange', function () {
        var sel = global.getSelection ? global.getSelection() : null;
        if (!sel || sel.isCollapsed) { hideSel(); }
    });
    global.addEventListener('scroll', hideSel, true);

    doc.addEventListener('click', function (e) {
        var t = /** @type {Element} */ (e.target);
        if (!t || !t.closest) { return; }
        if (t.closest('[data-ai-ctxline-off]')) {
            pageOff = page().path;
            render();
        } else if (t.closest('[data-ai-page-toggle]')) {
            var p = page();
            pageOff = pageOff === p.path ? '' : p.path;
            render();
        }
    });

    function boot() {
        render();
        // The page chip follows navigation; attachments stay.
        doc.body.addEventListener('htmx:afterSettle', function () {
            pageOff = '';
            render();
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    global.FluteAIContext = {
        request: request,
        add: add,
        clear: clear,
        labels: labels,
        ideas: ideas,
        action: action,
        render: render,
        redact: redact,
    };
})(window);
