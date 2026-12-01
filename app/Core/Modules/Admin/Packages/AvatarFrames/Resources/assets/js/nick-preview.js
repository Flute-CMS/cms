// @ts-check
// Live preview: typed CSS on a sample name inside a shadow root, so a half-typed rule never leaks into the page.
(function () {
    'use strict';

    var host = /** @type {Window & { __fluteNickPreview?: boolean }} */ (window);
    if (host.__fluteNickPreview) return;
    host.__fluteNickPreview = true;

    var SCOPE = '.nick-style--preview';

    /** @param {string} css */
    function scope(css) {
        // Comments go first, as on the server: a rule right after one must still be scoped.
        css = css.replace(/\/\*[\s\S]*?(\*\/|$)/g, '');
        if (css.indexOf('{') === -1) return SCOPE + '{' + css + '}';
        return css.replace(/(^|[{};,])(\s*)&/g, '$1$2' + SCOPE);
    }

    /** @param {string} href */
    function ensureSheet(href) {
        if (!href || document.querySelector('link[data-nick-font="' + href + '"]')) return;
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        link.setAttribute('data-nick-font', href);
        document.head.appendChild(link);
    }

    /** @param {Element} box */
    function render(box) {
        var form = box.closest('form');
        if (!form) return;
        var area = /** @type {HTMLTextAreaElement|null} */ (form.querySelector('textarea[name="css"]'));
        var font = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="font"]'));
        /** @type {Record<string, { stylesheet?: string, stack?: string }>} */
        var fonts = {};
        try { fonts = JSON.parse(box.getAttribute('data-fonts') || '{}'); } catch (e) { fonts = {}; }
        var f = font && font.value ? fonts[font.value] : null;
        if (f && f.stylesheet) ensureSheet(f.stylesheet);

        box.querySelectorAll('[data-nick-preview-host]').forEach(function (host) {
            var root = host.shadowRoot || host.attachShadow({ mode: 'open' });
            var style = document.createElement('style');
            style.textContent = (f ? SCOPE + '{font-family:' + f.stack + '}' : '') + scope(area ? area.value : '');
            var span = document.createElement('span');
            span.className = 'nick-style nick-style--preview';
            span.textContent = host.getAttribute('data-sample') || 'Nickname';
            root.replaceChildren(style, span);
        });
    }

    /** @param {Event} e */
    function onEdit(e) {
        var t = e.target;
        if (!(t instanceof Element)) return;
        var form = t.closest('form');
        var box = form && form.querySelector('[data-nick-preview]');
        if (box) render(box);
    }

    function scan() {
        document.querySelectorAll('[data-nick-preview]:not([data-nick-ready])').forEach(function (box) {
            box.setAttribute('data-nick-ready', '');
            render(box);
        });
    }

    document.addEventListener('input', onEdit);
    document.addEventListener('change', onEdit);
    new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    scan();
})();
