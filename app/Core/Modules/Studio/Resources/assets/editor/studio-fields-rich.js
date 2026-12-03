// @ts-check
/**
 * Rich text field: a formatting bar over an editable surface. The HTML lives in a textarea that goes
 * through `fields.typed`, so the debounce, the leave guard and the checks are the usual ones, and
 * «HTML» simply shows that textarea. The surface only makes what the server keeps (strong, em, links,
 * lists, a subheading, paragraphs); pasted HTML is cleaned to that set, and a paste that lost
 * formatting says so under the field.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.richText) return;

    var doc = global.document;
    /** Pasted tags kept as they are; others unwrap to their text. `b`/`i` are renamed, block containers become paragraphs. */
    var KEEP = ['P', 'BR', 'STRONG', 'EM', 'A', 'UL', 'OL', 'LI', 'H2', 'H3'];
    var RENAME = /** @type {Record<string, string>} */ ({ B: 'strong', I: 'em', DIV: 'p', H1: 'h2', H4: 'h3', H5: 'h3', H6: 'h3' });
    var DROP = ['SCRIPT', 'STYLE', 'TEMPLATE', 'IFRAME', 'OBJECT', 'EMBED', 'META', 'LINK', 'NOSCRIPT', 'IMG', 'VIDEO', 'AUDIO', 'TITLE'];
    /** What the server's HTML sanitizer keeps of stored rich text, tag → attributes; any other element goes whole. */
    var STORED = /** @type {Record<string, string[]>} */ ({
        a: ['href', 'title', 'target', 'rel', 'class'],
        img: ['src', 'alt', 'title', 'width', 'height', 'class'],
        td: ['colspan', 'rowspan', 'class'],
        th: ['colspan', 'rowspan', 'class'],
        span: ['class', 'style'],
        mark: ['class', 'style'],
    });

    'p br strong em u s h1 h2 h3 h4 h5 h6 ul ol li blockquote pre code table thead tbody tr hr div sub sup details summary aside figure figcaption'.split(' ').forEach(function (tag) {
        STORED[tag] = ['br', 'u', 's', 'thead', 'tbody', 'tr', 'hr', 'sub', 'sup', 'summary', 'figcaption'].indexOf(tag) === -1 ? ['class'] : [];
    });
    var INLINE = ['STRONG', 'EM', 'A', 'BR', 'B', 'I', 'U', 'S', 'SPAN', 'CODE', 'MARK', 'SUB', 'SUP'];
    var BUTTONS = [
        { name: 'bold', command: 'bold', keys: '⌘B' },
        { name: 'italic', command: 'italic', keys: '⌘I' },
        { name: 'link', command: 'link', keys: '⌘K' },
        { name: 'list', command: 'insertUnorderedList', keys: '' },
        { name: 'list-numbers', command: 'insertOrderedList', keys: '' },
        { name: 'heading', command: 'heading', keys: '' },
    ];

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {Element} el */
    function unwrap(el) {
        el.replaceWith.apply(el, Array.prototype.slice.call(el.childNodes));
    }

    /** Gone with its text: a tag of `DROP`, or anything outside HTML (an SVG icon's title and styles). @param {Element} el */
    function dropped(el) {
        return el.namespaceURI !== 'http://www.w3.org/1999/xhtml' || DROP.indexOf(el.tagName) !== -1;
    }

    /**
     * Rewrites `root`'s children to the kept set; true when anything beyond the kept tags and link
     * addresses was dropped (styles, classes, other tags). @param {Element} root
     */
    function clean(root) {
        var lost = false;

        Array.prototype.slice.call(root.childNodes).forEach(function (/** @type {ChildNode} */ child) {
            if (child.nodeType === 8) return void child.remove();
            if (child.nodeType !== 1) return;
            var el = /** @type {Element} */ (child);

            if (dropped(el)) {
                lost = true;
                return void el.remove();
            }
            if (clean(el)) lost = true;
            if (RENAME[el.tagName]) {
                var next = doc.createElement(RENAME[el.tagName]);

                next.append.apply(next, Array.prototype.slice.call(el.childNodes));
                el.replaceWith(next);
                el = next;
            }
            var href = el.tagName === 'A' ? el.getAttribute('href') || '' : '';

            if (el.attributes.length > (href ? 1 : 0)) lost = true;
            if (KEEP.indexOf(el.tagName) === -1 || (el.tagName === 'A' && !S.linkField.safeUrl(href))) {
                if (el.tagName !== 'SPAN') lost = true;
                return void unwrap(el);
            }
            Array.prototype.slice.call(el.attributes).forEach(function (/** @type {Attr} */ a) { if (a.name !== 'href') el.removeAttribute(a.name); });
        });

        return lost;
    }

    /** Keeps only what the server stores, in place. @param {Element} root */
    function allow(root) {
        Array.prototype.slice.call(root.children).forEach(function (/** @type {Element} */ el) {
            // Typed in the HTML box, `b`/`i` are what the bold and italic buttons stand for, not markup to drop.
            if (el.tagName === 'B' || el.tagName === 'I') {
                var named = el.ownerDocument.createElement(RENAME[el.tagName]);

                named.append.apply(named, Array.prototype.slice.call(el.childNodes));
                el.replaceWith(named);
                el = named;
            }
            var tag = el.tagName.toLowerCase();
            var attrs = STORED[tag];

            // An unknown tag keeps its words, as on the server.
            if (!attrs) return void (dropped(el) ? el.remove() : el.replaceWith(el.ownerDocument.createTextNode(el.textContent || '')));
            Array.prototype.slice.call(el.attributes).forEach(function (/** @type {Attr} */ a) {
                var name = a.name.toLowerCase();
                var url = name === 'href' || name === 'src';

                if (attrs.indexOf(name) === -1 || (url && !S.linkField.safeUrl(a.value, tag === 'img'))) el.removeAttribute(a.name);
            });
            allow(el);
        });
    }

    /** HTML parsed in a document of its own: nothing there loads or runs. @param {string} html */
    function parse(html) {
        return new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html').body;
    }

    /** The stored HTML shown in the surface: cut to what the server keeps before it reaches the editor. @param {string} html */
    function load(html) {
        var body = parse(html);

        allow(body);

        return Array.prototype.slice.call(body.childNodes).map(function (/** @type {Node} */ n) { return doc.importNode(n, true); });
    }

    /**
     * The surface as stored HTML: browser `b`/`i`/`div` renamed, loose text wrapped in paragraphs (bare text
     * would be read as Markdown by the server), the empty surface = ''. @param {HTMLElement} surface
     */
    function serialize(surface) {
        var copy = /** @type {HTMLElement} */ (surface.cloneNode(true));
        /** @type {HTMLElement | null} */
        var run = null;

        copy.querySelectorAll('b, i, div').forEach(function (el) {
            var next = doc.createElement(RENAME[el.tagName]);

            next.append.apply(next, Array.prototype.slice.call(el.childNodes));
            el.replaceWith(next);
        });
        copy.querySelectorAll('span, font').forEach(unwrap);
        Array.prototype.slice.call(copy.childNodes).forEach(function (/** @type {Node} */ n) {
            var inline = n.nodeType === 3 || (n.nodeType === 1 && INLINE.indexOf(/** @type {Element} */ (n).tagName) !== -1);

            if (!inline) return void (run = null);
            if (!run) {
                run = doc.createElement('p');
                copy.insertBefore(run, n);
            }
            run.appendChild(n);
        });
        copy.querySelectorAll('p, h2, h3, li').forEach(function (p) {
            if (!(p.textContent || '').trim()) p.remove();
        });

        return (copy.textContent || '').trim() ? copy.innerHTML.replace(/&nbsp;/g, ' ') : '';
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @returns {HTMLElement} */
    function control(field, value, onChange) {
        var wrap = node('div', 'studio-rich');
        var bar = node('div', 'studio-rich__bar');
        var surface = node('div', 'studio-rich__surface');
        var source = /** @type {HTMLTextAreaElement} */ (node('textarea', 'textarea textarea--primary textarea--full-width studio-rich__source'));
        var note = node('p', 'description studio-rich__note');
        var html = S.controls.toggle({ label: S.t('fields.rich_html'), checked: false, onChange: function (on) { code(on); } });
        /** @type {Range | null} */
        var saved = null;

        source.value = value === null || value === undefined ? '' : String(value);
        source.rows = 6;
        source.hidden = true;
        source.setAttribute('data-slot', 'textarea');
        if (field.max) source.maxLength = field.max;
        surface.contentEditable = field.readonly ? 'false' : 'true';
        surface.setAttribute('role', 'textbox');
        surface.setAttribute('aria-multiline', 'true');
        surface.replaceChildren.apply(surface, load(source.value));
        bar.setAttribute('role', 'toolbar');
        bar.setAttribute('aria-label', S.t('fields.rich_bar'));
        note.hidden = true;

        function sync() {
            source.value = serialize(surface);
            source.dispatchEvent(new Event('input'));
        }

        /** @param {boolean} on */
        function code(on) {
            if (!on) surface.replaceChildren.apply(surface, load(source.value));
            source.hidden = !on;
            surface.hidden = on;
            bar.querySelectorAll('button').forEach(function (b) { /** @type {HTMLButtonElement} */ (b).disabled = on; });
            (on ? source : surface).focus();
        }

        function remember() {
            var sel = global.getSelection();

            saved = sel && sel.rangeCount && surface.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null;
        }

        function restore() {
            var sel = global.getSelection();

            surface.focus();
            if (saved && sel) {
                sel.removeAllRanges();
                sel.addRange(saved);
            }
        }

        function link() {
            var current = '';
            var sel = global.getSelection();
            var at = sel && sel.anchorNode ? /** @type {Element | null} */ (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : null;
            var existing = at && at.closest('a');

            if (existing && surface.contains(existing)) current = existing.getAttribute('href') || '';
            remember();
            var box = S.linkField.control({ key: 'href', type: 'link', label: S.t('fields.rich_link') }, current, function () {});
            var input = /** @type {HTMLInputElement} */ (box.querySelector('input'));
            var error = node('p', 'description studio-field__error');
            var dialog = /** @type {HTMLDialogElement | null} */ (doc.querySelector('dialog[data-studio-dialog="confirm"]'));
            var press = dialog && dialog.querySelector('[data-studio-dialog-submit]');

            error.hidden = true;
            error.setAttribute('role', 'alert');
            box.appendChild(error);
            input.addEventListener('input', function () { error.hidden = true; input.removeAttribute('aria-invalid'); });
            /** A refused address keeps the dialog open and says why at the field. @param {Event} e */
            function guard(e) {
                var why = S.linkField.checkText(input.value);

                if (!why) return;
                e.preventDefault();
                error.textContent = why;
                error.hidden = false;
                input.setAttribute('aria-invalid', 'true');
            }
            if (press) press.addEventListener('click', guard, true);
            S.dialog.ask({ title: S.t('fields.rich_link'), content: box, action: S.t('fields.rich_link_apply') }).then(function (ok) {
                var url = input.value.trim();

                if (press) press.removeEventListener('click', guard, true);
                restore();
                if (!ok) return;
                if (!url) doc.execCommand('unlink');
                else if (!S.linkField.checkText(url)) doc.execCommand('createLink', false, S.linkField.href(url));
                sync();
            });
            global.setTimeout(function () { input.focus(); input.select(); });
        }

        /** @param {string} command */
        function run(command) {
            if (command === 'link') return link();
            surface.focus();
            if (command === 'heading') {
                var block = doc.queryCommandValue('formatBlock').toLowerCase();

                doc.execCommand('formatBlock', false, block === 'h3' ? 'p' : 'h3');
            } else doc.execCommand(command);
            sync();
            paint();
        }

        function paint() {
            bar.querySelectorAll('[data-command]').forEach(function (b) {
                var command = String(b.getAttribute('data-command'));
                var on = false;

                try {
                    on = command === 'heading' ? doc.queryCommandValue('formatBlock').toLowerCase() === 'h3' : command !== 'link' && doc.queryCommandState(command);
                } catch (e) {
                    on = false;
                }
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        }

        BUTTONS.forEach(function (spec) {
            var tip = S.t('fields.rich_' + spec.name.replace('-', '_')) + (spec.keys ? ' · ' + spec.keys : '');
            var b = S.controls.iconButton({ icon: spec.name, tip: tip, onClick: function () { run(spec.command); } });

            b.setAttribute('data-command', spec.command);
            if (spec.command !== 'link') b.setAttribute('aria-pressed', 'false');
            // The surface keeps its selection while a button is pressed.
            b.addEventListener('pointerdown', function (e) { e.preventDefault(); });
            bar.appendChild(b);
        });
        bar.appendChild(html);
        doc.execCommand('defaultParagraphSeparator', false, 'p');
        surface.addEventListener('input', function () {
            note.hidden = true;
            sync();
        });
        surface.addEventListener('blur', function () { source.dispatchEvent(new Event('change')); });
        surface.addEventListener('keyup', paint);
        surface.addEventListener('mouseup', paint);
        surface.addEventListener('keydown', function (e) {
            var mod = e.metaKey || e.ctrlKey;
            var key = e.code === 'KeyB' ? 'bold' : e.code === 'KeyI' ? 'italic' : e.code === 'KeyK' ? 'link' : '';

            if (!mod || !key || e.altKey || e.shiftKey) return;
            e.preventDefault();
            e.stopPropagation();
            run(key);
        });
        surface.addEventListener('paste', function (e) {
            var data = e.clipboardData;
            var pasted = data ? data.getData('text/html') : '';

            if (!data || !pasted) return;
            e.preventDefault();
            var holder = parse(pasted);
            var lost = clean(holder);

            doc.execCommand('insertHTML', false, holder.innerHTML);
            note.textContent = S.t('fields.rich_cleaned');
            note.hidden = !lost;
        });

        S.fields.typed(source, field, onChange);
        wrap.append(bar, surface, source, note);

        return S.fields.shell(field, wrap, surface);
    }

    S.richText = { control: control, clean: clean, serialize: serialize };
})(window);
