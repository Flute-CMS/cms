// @ts-check
/** E-mail body format per locale: Text (visual editor in the shared layout) or HTML (a code editor for a whole document). */
(function (global) {
    'use strict';

    var doc = global.document;
    if (/** @type {any} */ (global).FluteEmailBodyMode) {
        /** @type {any} */ (global).FluteEmailBodyMode.scan();
        return;
    }

    /** @returns {any} */
    function rt() {
        return /** @type {any} */ (global).fluteRichTextEditor;
    }

    function csrf() {
        var el = doc.querySelector('meta[name="csrf-token"]');
        return el ? el.getAttribute('content') || '' : '';
    }

    /** @param {string} message */
    function ask(message) {
        var tables = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
        if (tables && typeof tables.confirm === 'function') return Promise.resolve(tables.confirm(message));
        return Promise.resolve(global.confirm(message));
    }

    /** @param {string} s */
    function escape(s) {
        return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    var hljsWaiting = /** @type {Array<() => void>|null} */ (null);
    /** @param {() => void} done */
    function withHljs(done) {
        var g = /** @type {any} */ (global);
        if (g.hljs) return done();
        var src = g.FluteAIBackend && g.FluteAIBackend.hljs;
        if (!src) return;
        if (hljsWaiting) {
            hljsWaiting.push(done);
            return;
        }
        hljsWaiting = [done];
        var s = doc.createElement('script');
        s.src = src;
        s.async = true;
        s.onload = function () {
            var list = hljsWaiting || [];
            hljsWaiting = null;
            list.forEach(function (fn) {
                fn();
            });
        };
        doc.head.appendChild(s);
    }

    /**
     * @param {string} text
     * @param {Object<string, boolean>} known
     */
    function highlight(text, known) {
        var g = /** @type {any} */ (global);
        // hljs escapes the source itself; its output only holds its own spans.
        var html = g.hljs ? g.hljs.highlight(text, { language: 'xml', ignoreIllegals: true }).value : escape(text);
        return html.replace(/\{\{[\s\S]*?\}\}|\{(\w+)\}/g, function (/** @type {string} */ m, /** @type {string|undefined} */ name) {
            // {{button:…}} may straddle highlight spans; leave it as highlighted.
            if (!name) return m;
            return '<span class="email-code__var' + (known[name] ? '' : ' is-unknown') + '">' + m + '</span>';
        });
    }

    /** @param {HTMLTextAreaElement} ta */
    function mountCode(ta) {
        if (ta.closest('.email-code')) return;
        var known = /** @type {Object<string, boolean>} */ ({});
        try {
            JSON.parse(ta.getAttribute('data-variables') || '[]').forEach(function (/** @type {any} */ v) {
                known[v.name] = true;
            });
        } catch (e) {
            /* no variables: every placeholder reads as unknown */
        }

        var wrap = doc.createElement('div');
        wrap.className = 'email-code';
        var pre = doc.createElement('pre');
        pre.className = 'email-code__hl';
        pre.setAttribute('aria-hidden', 'true');
        var code = doc.createElement('code');
        pre.appendChild(code);
        /** @type {HTMLElement} */ (ta.parentNode).insertBefore(wrap, ta);
        wrap.appendChild(pre);
        wrap.appendChild(ta);
        ta.classList.add('email-code__input');
        ta.spellcheck = false;
        ta.setAttribute('autocapitalize', 'off');
        ta.setAttribute('autocomplete', 'off');
        ta.style.display = '';

        function paint() {
            // A trailing newline keeps the last empty line's height in the <pre>.
            code.innerHTML = highlight(ta.value, known) + '\n';
            pre.scrollTop = ta.scrollTop;
            pre.scrollLeft = ta.scrollLeft;
        }
        var frame = 0;
        ta.addEventListener('input', function () {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(paint);
        });
        ta.addEventListener('scroll', function () {
            pre.scrollTop = ta.scrollTop;
            pre.scrollLeft = ta.scrollLeft;
        });
        /** @type {any} */ (ta)._emailPaint = paint;
        paint();
        withHljs(paint);
    }

    /** @param {HTMLTextAreaElement} ta */
    function unmountCode(ta) {
        var wrap = ta.closest('.email-code');
        if (!wrap) return;
        /** @type {HTMLElement} */ (wrap.parentNode).insertBefore(ta, wrap);
        wrap.remove();
        ta.classList.remove('email-code__input');
    }

    /**
     * @param {HTMLElement} box the [data-email-mode] block
     * @param {string} mode
     */
    function apply(box, mode) {
        var form = box.closest('form');
        var locale = box.getAttribute('data-email-mode') || '';
        if (!form) return;
        var help = form.querySelector('[data-field="body_' + locale + '"] .flute-field__help');
        if (help) help.textContent = box.getAttribute(mode === 'html' ? 'data-help-html' : 'data-help-text') || '';
        var preheader = /** @type {HTMLElement|null} */ (form.querySelector('[data-field="preheader_' + locale + '"]'));
        // .flute-field sets display, so [hidden] alone would not hide it.
        if (preheader) preheader.style.display = mode === 'html' ? 'none' : '';
    }

    /**
     * @param {HTMLElement} box
     * @param {string} mode
     */
    function setRadio(box, mode) {
        var input = /** @type {HTMLInputElement|null} */ (box.querySelector('input[type="radio"][value="' + mode + '"]'));
        if (input) input.checked = true;
    }

    /**
     * @param {HTMLTextAreaElement} ta
     * @param {string} value
     */
    function write(ta, value) {
        ta.value = value;
        ta.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /** @param {HTMLElement} box */
    function toHtml(box) {
        const form = /** @type {HTMLFormElement|null} */ (box.closest('form'));
        var locale = box.getAttribute('data-email-mode') || '';
        const ta = /** @type {HTMLTextAreaElement|null} */ (form && form.querySelector('textarea[name="body_' + locale + '"]'));
        const panel = /** @type {HTMLElement|null} */ (doc.querySelector('[data-email-editor][data-mode="template"]'));
        if (!form || !ta || !panel) return;
        var reg = rt();
        var inst = reg && reg.instances[ta.id];
        var text = inst ? reg._value(inst) : ta.value;
        /** @type {any} */ (box)._lastText = text;

        var value = function (/** @type {string} */ name) {
            var el = /** @type {any} */ (form.elements.namedItem(name));
            return el && 'value' in el ? String(el.value) : '';
        };
        var body = new URLSearchParams();
        body.set('key', panel.dataset.key || '');
        body.set('locale', locale);
        body.set('subject', value('subject_' + locale));
        body.set('preheader', value('preheader_' + locale));
        body.set('body', text);
        body.set('seed', '1');
        box.setAttribute('aria-busy', 'true');

        fetch(panel.dataset.previewUrl || '', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded',
                Accept: 'application/json',
            },
            body: body.toString(),
        })
            .then(function (r) {
                return r.json().catch(function () { return null; }).then(function (data) {
                    if (!r.ok || !data || typeof data.seed !== 'string') throw new Error((data && data.error) || '');
                    return data.seed;
                });
            })
            .then(function (seed) {
                if (reg && reg.instances[ta.id]) reg.destroyInstance(ta.id);
                ta.setAttribute('data-editor', 'code');
                ta.removeAttribute('data-format');
                write(ta, seed);
                mountCode(ta);
                apply(box, 'html');
            })
            .catch(function (err) {
                setRadio(box, 'text');
                doc.body.dispatchEvent(
                    new CustomEvent('flute:ui.toast', { detail: { message: (err && err.message) || panel.dataset.failed || '', type: 'error' } }),
                );
            })
            .finally(function () {
                box.removeAttribute('aria-busy');
            });
    }

    /** @param {HTMLElement} box */
    function toText(box) {
        var form = box.closest('form');
        var locale = box.getAttribute('data-email-mode') || '';
        var ta = /** @type {HTMLTextAreaElement|null} */ (form && form.querySelector('textarea[name="body_' + locale + '"]'));
        if (!ta) return;
        var field = ta;
        ask(box.getAttribute('data-confirm-text') || '').then(function (ok) {
            if (!ok) {
                setRadio(box, 'html');
                return;
            }
            unmountCode(field);
            write(field, /** @type {any} */ (box)._lastText || box.getAttribute('data-default-text') || '');
            field.setAttribute('data-editor', 'richtext');
            field.setAttribute('data-format', 'html');
            apply(box, 'text');
            var reg = rt();
            if (reg) reg.initialize(field);
        });
    }

    function scan() {
        doc.querySelectorAll('[data-email-mode]').forEach(function (el) {
            var box = /** @type {HTMLElement} */ (el);
            if (box.dataset.ready === '1') return;
            box.dataset.ready = '1';
            var form = box.closest('form');
            var locale = box.getAttribute('data-email-mode') || '';
            var ta = /** @type {HTMLTextAreaElement|null} */ (form && form.querySelector('textarea[name="body_' + locale + '"]'));
            var html = !!ta && ta.getAttribute('data-editor') === 'code';
            if (ta && html) mountCode(ta);
            apply(box, html ? 'html' : 'text');
        });
    }

    doc.addEventListener('change', function (e) {
        var input = /** @type {HTMLInputElement} */ (e.target);
        if (!input || input.type !== 'radio' || input.name.indexOf('_email_mode_') !== 0) return;
        var box = /** @type {HTMLElement|null} */ (input.closest('[data-email-mode]'));
        if (!box) return;
        if (input.value === 'html') toHtml(box);
        else toText(box);
    });

    /** @type {any} */ (global).FluteEmailBodyMode = { scan: scan };

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', scan);
    else scan();
    doc.addEventListener('htmx:afterSettle', scan);
})(window);
