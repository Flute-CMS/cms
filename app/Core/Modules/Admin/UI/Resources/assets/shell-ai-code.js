// @ts-check
/**
 * Flute AI — code blocks inside answers: language header, copy, highlight.
 * Markup and behaviour from AI Elements `code-block.tsx` and Streamdown
 * `lib/code-block/*` (vercel, Apache-2.0, modified): header with the language
 * in mono and the copy button on the right, body capped at 400 px, copy turns
 * into a check for 2 s and is announced through an <output>. Highlighting is
 * highlight.js (BSD-3-Clause), loaded on the first closed fence only.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAICode) {
        return;
    }

    var T = function () { return global.FluteAIL10n || {}; };
    var COPY = 'M216,32H88a8,8,0,0,0-8,8V80H40a8,8,0,0,0-8,8V216a8,8,0,0,0,8,8H168a8,8,0,0,0,8-8V176h40a8,8,0,0,0,8-8V40A8,8,0,0,0,216,32ZM160,208H48V96H160Zm48-48H176V88a8,8,0,0,0-8-8H96V48H208Z';
    var CHECK = 'M229.66,77.66l-128,128a8,8,0,0,1-11.32,0l-56-56a8,8,0,0,1,11.32-11.32L96,188.69,218.34,66.34a8,8,0,0,1,11.32,11.32Z';

    /* The admin icon bank (lucide, server-rendered) when the shell sent it. */
    /** @param {string} path @param {string} name */
    function svg(path, name) {
        var bank = T().cardIcons || {};
        return bank[name] || '<svg viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="' + path + '"/></svg>';
    }

    /* highlight.js arrives on demand: a thread without code never pays for it. */
    /** @type {Array<() => void> | null} */
    var waiting = null;
    /** @param {() => void} done */
    function withHljs(done) {
        if (global.hljs) { done(); return; }
        var src = (global.FluteAIBackend && global.FluteAIBackend.hljs) || '';
        if (!src) { return; }
        if (waiting) { waiting.push(done); return; }
        waiting = [done];
        var s = doc.createElement('script');
        s.src = src;
        s.async = true;
        s.onload = function () {
            var list = waiting || [];
            waiting = null;
            list.forEach(function (/** @type {() => void} */ fn) { try { fn(); } catch (e) { /* one bad block must not stop the rest */ } });
        };
        s.onerror = function () { waiting = null; };
        doc.head.appendChild(s);
    }

    /** @param {Element} code */
    function langOf(code) {
        var m = /(?:^|\s)language-([\w+#.-]+)/.exec(code.className || '');
        return m ? m[1].toLowerCase() : '';
    }

    /** @param {Element} box */
    function highlight(box) {
        const code = box.querySelector('pre > code');
        if (!code || code.hasAttribute('data-highlighted')) { return; }
        var lang = box.getAttribute('data-lang') || '';
        withHljs(function () {
            // No isConnected check: decorate() runs before the block is
            // inserted, and with hljs loaded this callback is synchronous.
            if (code.hasAttribute('data-highlighted')) { return; }
            // ponytail: only the languages bundled in highlight.min.js (the
            // "common" set: php, js, sql, css, html, json, bash, yaml, …).
            var hl = global.hljs;
            if (lang && !hl.getLanguage(lang)) { return; }
            var text = code.textContent || '';
            var out = lang ? hl.highlight(text, { language: lang, ignoreIllegals: true })
                : hl.highlightAuto(text);
            // hljs escapes the source itself; the output only holds its spans.
            code.innerHTML = out.value;
            code.setAttribute('data-highlighted', '');
        });
    }

    /** @param {Element} box */
    function copyButton(box) {
        var btn = doc.createElement('button');
        btn.type = 'button';
        btn.className = 'flute-ai-code__copy';
        var label = T().copy || 'Copy';
        btn.setAttribute('aria-label', label);
        btn.setAttribute('data-tooltip', label);
        btn.innerHTML = svg(COPY, 'copy');
        var live = doc.createElement('output');
        live.className = 'flute-ai-sr';
        live.setAttribute('aria-live', 'polite');
        btn.addEventListener('click', function () {
            var code = box.querySelector('pre > code');
            if (!code || !navigator.clipboard) { return; }
            navigator.clipboard.writeText(code.textContent || '').then(function () {
                btn.innerHTML = svg(CHECK, 'check');
                btn.classList.add('is-done');
                live.textContent = T().copied || 'Copied';
                global.setTimeout(function () {
                    btn.innerHTML = svg(COPY, 'copy');
                    btn.classList.remove('is-done');
                    live.textContent = '';
                }, 2000);
            }, function () {});
        });
        return [btn, live];
    }

    /** @param {Element} root @param {boolean} open */
    function decorate(root, open) {
        root.querySelectorAll('pre').forEach(function (/** @type {HTMLPreElement} */ pre) {
            if (pre.parentElement && pre.parentElement.classList.contains('flute-ai-code')) { return; }
            var code = pre.querySelector('code');
            var lang = code ? langOf(code) : '';
            var box = doc.createElement('div');
            box.className = 'flute-ai-code';
            box.setAttribute('data-lang', lang);
            var head = doc.createElement('div');
            head.className = 'flute-ai-code__head';
            var name = doc.createElement('span');
            name.className = 'flute-ai-code__lang';
            name.textContent = lang || 'text';
            head.appendChild(name);
            copyButton(box).forEach(function (n) { head.appendChild(n); });
            pre.replaceWith(box);
            box.appendChild(head);
            box.appendChild(pre);
            if (open) {
                box.setAttribute('data-incomplete', '');
                /** @type {HTMLButtonElement} */ (head.querySelector('button')).disabled = true;
            } else {
                highlight(box);
            }
        });
    }

    /** @param {Element} root */
    function settle(root) {
        var boxes = root.classList && root.classList.contains('flute-ai-code')
            ? [root] : /** @type {Element[]} */ ([].slice.call(root.querySelectorAll('.flute-ai-code[data-incomplete]')));
        boxes.forEach(function (box) {
            box.removeAttribute('data-incomplete');
            var btn = box.querySelector('.flute-ai-code__copy');
            if (btn) { /** @type {HTMLButtonElement} */ (btn).disabled = false; }
            highlight(box);
        });
    }

    global.FluteAICode = { decorate: decorate, settle: settle };
})(window);
