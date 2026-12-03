// @ts-check
/**
 * Flute AI Sources under an answer: the run's own reads (log lines, errors, queries, files) and the citations that point into them.
 * Saved as a `{t: 'sources', list}` part, never written by the model; it cites with `[1](flute://source/<id>)`.
 * An id the run never produced stays plain text.
 * window.FluteAISources: node(part) -> <details>, cite(container)
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAISources) {
        return;
    }

    function T() {
        return (/** @type {any} */ (global).FluteAIL10n || {}).refs || {};
    }

    /** @typedef {{ id?: string, kind?: string, label?: string, detail?: string, url?: unknown, surface?: string, params?: Record<string, any> }} FluteAISource */

    /** @param {string} cls @param {string} text */
    function span(cls, text) {
        var s = doc.createElement('span');
        s.className = cls;
        s.textContent = text;
        return s;
    }

    /** @param {FluteAISource} s */
    function openSurface(s) {
        var refs = /** @type {any} */ (global).FluteAIRefs;
        if (refs) { refs.openSurface(s.surface, s.params); }
    }

    /** @param {FluteAISource} s @param {number} n */
    function item(s, n) {
        var li = doc.createElement('li');
        li.className = 'flute-ai-src';
        li.setAttribute('data-src', String(s.id || ''));
        var d = doc.createElement('details');
        var head = doc.createElement('summary');
        head.className = 'flute-ai-src__head';
        head.appendChild(span('flute-ai-src__n', String(n)));
        head.appendChild(span('flute-ai-src__kind', (T().kind || {})[s.kind || ''] || s.kind || ''));
        head.appendChild(span('flute-ai-src__label', s.label || ''));
        d.appendChild(head);
        var body = doc.createElement('div');
        body.className = 'flute-ai-src__body';
        if (s.detail) {
            var pre = doc.createElement('pre');
            pre.className = 'flute-ai-src__detail';
            pre.textContent = s.detail;
            body.appendChild(pre);
        }
        var url = typeof s.url === 'string' && /^\/(?![\/\\])/.test(s.url) ? s.url : null;
        if (s.surface || url) {
            var open = doc.createElement('a');
            open.className = 'flute-ai-src__open';
            open.href = url || '#';
            open.textContent = T().open || 'Open';
            if (s.surface) {
                open.addEventListener('click', function (e) {
                    if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
                    e.preventDefault();
                    openSurface(s);
                });
            }
            body.appendChild(open);
        }
        if (body.childNodes.length) { d.appendChild(body); }
        li.appendChild(d);
        return li;
    }

    /** @param {Element} foot */
    function count(foot) {
        var n = foot.querySelectorAll('li.flute-ai-src:not([hidden])').length;
        var head = foot.querySelector(':scope > summary');
        if (head) { head.textContent = (T().sources || 'Sources') + ' · ' + n; }
    }

    /** @param {{list?: FluteAISource[]}} part */
    function node(part) {
        var foot = doc.createElement('details');
        foot.className = 'flute-ai-sources';
        var head = doc.createElement('summary');
        head.className = 'flute-ai-sources__head';
        foot.appendChild(head);
        var ol = doc.createElement('ol');
        ol.className = 'flute-ai-sources__list';
        (Array.isArray(part.list) ? part.list : []).forEach(function (s, i) {
            if (s && s.id && s.label) { ol.appendChild(item(s, i + 1)); }
        });
        foot.appendChild(ol);
        count(foot);
        return foot;
    }

    /** @param {HTMLDetailsElement} foot @param {HTMLElement} li */
    function reveal(foot, li) {
        foot.open = true;
        var d = li.querySelector(':scope > details');
        if (d) { /** @type {HTMLDetailsElement} */ (d).open = true; }
        li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        li.classList.remove('is-hit');
        void li.offsetWidth;
        li.classList.add('is-hit');
    }

    /** @param {ParentNode} container */
    function cite(container) {
        if (!container || !container.querySelectorAll) { return; }
        var marks = container.querySelectorAll('span[data-ref^="source/"]:not([data-ref-done])');
        if (!marks.length) { return; }
        var foot = /** @type {HTMLDetailsElement|null} */ (container.querySelector('.flute-ai-sources'));
        if (!foot) { return; }
        var list = foot;
        /** @type {HTMLElement[]} */
        var order = [];
        // Every citation of the message in reading order — ones already drawn
        // too, so a block re-rendered later keeps the numbering whole.
        container.querySelectorAll('button.flute-ai-cite[data-src], span[data-ref^="source/"]:not([data-ref-done])').forEach(function (mark) {
            var drawn = mark.tagName === 'BUTTON';
            var id = drawn ? mark.getAttribute('data-src') || '' : (mark.getAttribute('data-ref') || '').slice(7);
            var li = /** @type {HTMLLIElement|null} */ (list.querySelector('li[data-src="' + id.replace(/[^A-Za-z0-9_.:-]/g, '') + '"]'));
            if (!drawn) { mark.setAttribute('data-ref-done', ''); }
            if (!li) { return; }
            if (order.indexOf(li) < 0) { order.push(li); }
            var n = String(order.indexOf(li) + 1);
            if (drawn) { mark.textContent = n; return; }
            var b = doc.createElement('button');
            b.type = 'button';
            b.className = 'flute-ai-cite';
            b.setAttribute('data-src', id);
            b.textContent = n;
            var label = li.querySelector('.flute-ai-src__label');
            b.title = label ? String(label.textContent) : '';
            var target = li;
            b.addEventListener('click', function () { reveal(list, target); });
            mark.replaceWith(b);
        });
        if (!order.length) { return; }
        var ol = foot.querySelector('ol');
        foot.querySelectorAll('li.flute-ai-src').forEach(function (li) {
            /** @type {HTMLElement} */ (li).hidden = order.indexOf(/** @type {HTMLElement} */ (li)) < 0;
        });
        order.forEach(function (li, i) {
            if (ol) { ol.appendChild(li); }
            var n = li.querySelector('.flute-ai-src__n');
            if (n) { n.textContent = String(i + 1); }
        });
        count(foot);
    }

    global.FluteAISources = { node: node, cite: cite };
})(window);
