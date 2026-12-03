// @ts-check
/**
 * E-mail buttons: stored as {{button:Label|url}} (EmailRenderer::BUTTON), shown as an inline chip; serializes back to that text.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});

    // Mirrors EmailRenderer::BUTTON (label: no | { } newline except {var}; url: no space { } < > " except {var}).
    var SOURCE = '\\{\\{\\s*button:((?:[^|{}\\n]|\\{\\w+\\})*)\\|((?:[^\\s{}<>"]|\\{\\w+\\})+)\\}\\}';

    /** @param {string} key @param {string} fallback */
    function t(key, fallback) {
        var i18n = RT.i18n;
        return (i18n && i18n[key]) || fallback;
    }

    /** @param {Element} el */
    RT.buttonsOn = function (el) {
        return el.getAttribute('data-buttons') === 'email' && (el.getAttribute('data-format') || 'html') === 'html';
    };

    /** @param {string} label @param {string} url */
    RT.buttonText = function (label, url) {
        return '{{button:' + label + '|' + url + '}}';
    };

    /**
     * Turns each {{button:…}} in text (outside code) into a parse tag; a <template> keeps the markup inert.
     * @param {string} html
     */
    RT.tokenizeButtons = function (html) {
        var tpl = doc.createElement('template');
        tpl.innerHTML = html;
        var walker = doc.createTreeWalker(tpl.content, NodeFilter.SHOW_TEXT);
        /** @type {Text[]} */
        var texts = [];
        var n;
        while ((n = walker.nextNode())) texts.push(/** @type {Text} */ (n));
        texts.forEach(function (text) {
            var parent = text.parentElement;
            if (parent && parent.closest('code, pre')) return;
            var re = new RegExp(SOURCE, 'g');
            var value = text.data;
            var frag = doc.createDocumentFragment();
            var last = 0;
            var m;
            while ((m = re.exec(value))) {
                frag.appendChild(doc.createTextNode(value.slice(last, m.index)));
                var span = doc.createElement('span');
                span.setAttribute('data-email-button', '');
                span.setAttribute('data-label', m[1].trim());
                span.setAttribute('data-url', m[2]);
                frag.appendChild(span);
                last = m.index + m[0].length;
            }
            if (last === 0) return;
            frag.appendChild(doc.createTextNode(value.slice(last)));
            text.replaceWith(frag);
        });
        return tpl.innerHTML;
    };

    /** @param {string} label @param {string} url */
    function chip(label, url) {
        var el = doc.createElement('span');
        el.className = 'rt-btn';
        el.contentEditable = 'false';
        el.spellcheck = false;
        el.setAttribute('role', 'button');
        el.setAttribute('aria-label', t('button_edit', 'Edit button') + ': ' + label);
        var name = doc.createElement('span');
        name.className = 'rt-btn__label';
        name.textContent = label || t('button', 'Button');
        var link = doc.createElement('span');
        link.className = 'rt-btn__url';
        link.textContent = url;
        el.appendChild(name);
        el.appendChild(link);
        return el;
    }

    /** @param {any} T TipTapBundle */
    RT.emailButtonNode = function (T) {
        var Node = T.Image.constructor;
        return Node.create({
            name: 'emailButton',
            group: 'inline',
            inline: true,
            atom: true,
            selectable: true,
            draggable: false,
            addAttributes: function () {
                return {
                    label: {
                        default: '',
                        parseHTML: function (/** @type {Element} */ el) {
                            return el.getAttribute('data-label') || '';
                        },
                    },
                    url: {
                        default: '',
                        parseHTML: function (/** @type {Element} */ el) {
                            return el.getAttribute('data-url') || '';
                        },
                    },
                };
            },
            parseHTML: function () {
                return [{ tag: 'span[data-email-button]' }];
            },
            // A plain text node: the stored HTML keeps the engine's syntax.
            renderHTML: function (/** @type {any} */ p) {
                return RT.buttonText(p.node.attrs.label, p.node.attrs.url);
            },
            renderText: function (/** @type {any} */ p) {
                return RT.buttonText(p.node.attrs.label, p.node.attrs.url);
            },
            addNodeView: function () {
                return function (/** @type {any} */ p) {
                    var dom = chip(p.node.attrs.label, p.node.attrs.url);
                    return {
                        dom: dom,
                        update: function (/** @type {any} */ node) {
                            if (node.type.name !== 'emailButton') return false;
                            /** @type {HTMLElement} */ (dom.firstChild).textContent = node.attrs.label || t('button', 'Button');
                            /** @type {HTMLElement} */ (dom.lastChild).textContent = node.attrs.url;
                            return true;
                        },
                    };
                };
            },
        });
    };

    // The popover: one shared by every editor on the page.

    /** @type {{el: HTMLElement|null, label: HTMLInputElement|null, url: HTMLInputElement|null, list: HTMLDataListElement|null, editor: any, pos: number, anchor: HTMLElement|null}} */
    var pop = { el: null, label: null, url: null, list: null, editor: null, pos: -1, anchor: null };

    function build() {
        if (pop.el && pop.el.isConnected) return;
        var el = doc.createElement('div');
        el.className = 'rt-btn-pop';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-label', t('button_edit', 'Edit button'));
        el.hidden = true;

        /** @param {string} text @param {string} name */
        var field = function (text, name) {
            var row = doc.createElement('label');
            row.className = 'rt-btn-pop__field';
            var cap = doc.createElement('span');
            cap.textContent = text;
            var input = doc.createElement('input');
            input.type = 'text';
            input.name = name;
            input.spellcheck = false;
            input.autocomplete = 'off';
            row.appendChild(cap);
            row.appendChild(input);
            el.appendChild(row);
            return input;
        };
        var label = field(t('button_text', 'Button text'), 'rt-button-label');
        var url = field(t('button_link', 'Link'), 'rt-button-url');
        url.placeholder = t('button_link_hint', 'An address or a link variable, e.g. {url}');
        var list = doc.createElement('datalist');
        list.id = 'rt-btn-pop-urls';
        url.setAttribute('list', list.id);
        el.appendChild(list);

        var actions = doc.createElement('div');
        actions.className = 'rt-btn-pop__actions';
        var remove = doc.createElement('button');
        remove.type = 'button';
        remove.className = 'rt-btn-pop__remove';
        remove.textContent = t('button_remove', 'Remove button');
        var done = doc.createElement('button');
        done.type = 'button';
        done.className = 'rt-btn-pop__done';
        done.textContent = t('button_done', 'Done');
        actions.appendChild(remove);
        actions.appendChild(done);
        el.appendChild(actions);
        doc.body.appendChild(el);

        remove.addEventListener('click', function () {
            var ed = pop.editor;
            var at = pop.pos;
            close(false);
            if (ed && at >= 0) ed.chain().focus().deleteRange({ from: at, to: at + 1 }).run();
        });
        done.addEventListener('click', function () {
            close(true);
        });
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                close(true);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                close(false);
            }
        });
        doc.addEventListener('mousedown', function (e) {
            if (!pop.el || pop.el.hidden) return;
            var target = /** @type {Node} */ (e.target);
            if (pop.el.contains(target) || (pop.anchor && pop.anchor.contains(target))) return;
            close(true);
        });
        global.addEventListener('resize', function () {
            close(true);
        });

        pop.el = el;
        pop.label = label;
        pop.url = url;
        pop.list = list;
    }

    function place() {
        if (!pop.el || !pop.anchor) return;
        var r = pop.anchor.getBoundingClientRect();
        var w = pop.el.offsetWidth || 300;
        var h = pop.el.offsetHeight || 160;
        var left = Math.min(Math.max(8, r.left), global.innerWidth - w - 8);
        var top = r.bottom + 6;
        if (top + h > global.innerHeight - 72 && r.top - h - 6 > 8) top = r.top - h - 6;
        pop.el.style.left = Math.round(left) + 'px';
        pop.el.style.top = Math.round(top) + 'px';
    }

    /** @param {boolean} apply keep what was typed */
    function close(apply) {
        if (!pop.el || pop.el.hidden) return;
        var ed = pop.editor;
        var at = pop.pos;
        pop.el.hidden = true;
        pop.editor = null;
        pop.pos = -1;
        pop.anchor = null;
        if (!ed || at < 0) return;
        var node = ed.state.doc.nodeAt(at);
        if (apply && node && node.type.name === 'emailButton') {
            var label = (/** @type {HTMLInputElement} */ (pop.label).value || '').replace(/[|{}\n]/g, ' ').trim();
            var url = (/** @type {HTMLInputElement} */ (pop.url).value || '').replace(/[\s"<>]/g, '');
            if (label !== node.attrs.label || url !== node.attrs.url) {
                ed.view.dispatch(ed.state.tr.setNodeMarkup(at, undefined, { label: label, url: url }));
            }
        }
        ed.commands.focus(at + 1);
    }

    /**
     * @param {any} editor
     * @param {number} pos the node's position
     * @param {string[]} urls link variables offered in the list
     */
    function open(editor, pos, urls) {
        build();
        var node = editor.state.doc.nodeAt(pos);
        var dom = editor.view.nodeDOM(pos);
        if (!node || node.type.name !== 'emailButton' || !dom) return;
        pop.editor = editor;
        pop.pos = pos;
        pop.anchor = /** @type {HTMLElement} */ (dom);
        var label = /** @type {HTMLInputElement} */ (pop.label);
        /** @type {HTMLInputElement} */ (pop.url).value = node.attrs.url;
        label.value = node.attrs.label;
        var list = /** @type {HTMLDataListElement} */ (pop.list);
        list.replaceChildren();
        urls.forEach(function (u) {
            var o = doc.createElement('option');
            o.value = u;
            list.appendChild(o);
        });
        /** @type {HTMLElement} */ (pop.el).hidden = false;
        place();
        label.focus();
        label.select();
    }

    /**
     * Link variables of this field: `url` and `*_url` (the only ones the
     * renderer trusts as button links).
     * @param {any} vars VarConfig|null
     */
    function urlVars(vars) {
        if (!vars) return [];
        return vars.list
            .filter(function (/** @type {any} */ v) {
                return v.name === 'url' || /_url$/.test(v.name);
            })
            .map(function (/** @type {any} */ v) {
                return '{' + v.name + '}';
            });
    }

    /**
     * @param {any} editor
     */
    function normalize(editor) {
        var type = editor.schema.nodes.emailButton;
        if (!type) return;
        /** @type {{from: number, to: number, label: string, url: string}[]} */
        var hits = [];
        editor.state.doc.descendants(function (/** @type {any} */ node, /** @type {number} */ pos, /** @type {any} */ parent) {
            if (parent && parent.type.spec.code) return false;
            if (!node.isText) return;
            var re = new RegExp(SOURCE, 'g');
            var m;
            while ((m = re.exec(node.text))) {
                hits.push({ from: pos + m.index, to: pos + m.index + m[0].length, label: m[1].trim(), url: m[2] });
            }
        });
        if (!hits.length) return;
        var tr = editor.state.tr;
        for (var i = hits.length - 1; i >= 0; i--) {
            tr.replaceWith(hits[i].from, hits[i].to, type.create({ label: hits[i].label, url: hits[i].url }));
        }
        editor.view.dispatch(tr);
    }

    /**
     * @param {any} editor
     * @param {HTMLElement} host element that contains the editable DOM
     * @param {HTMLElement} field the textarea (default label: `data-button-label`)
     * @param {any} vars VarConfig|null
     */
    RT.attachButtons = function (editor, host, field, vars) {
        var urls = urlVars(vars);
        editor._rtButtons = {
            insert: function () {
                var label = field.getAttribute('data-button-label') || t('button', 'Button');
                var url = urls[0] || '{site_url}';
                editor
                    .chain()
                    .focus()
                    .insertContent([{ type: 'paragraph', content: [{ type: 'emailButton', attrs: { label: label, url: url } }] }])
                    .run();
                // The new node is the last one before the caret.
                var caret = editor.state.selection.from;
                var found = -1;
                editor.state.doc.descendants(function (/** @type {any} */ node, /** @type {number} */ pos) {
                    if (node.type.name === 'emailButton' && pos < caret) found = pos;
                });
                if (found >= 0) global.requestAnimationFrame(function () { open(editor, found, urls); });
            },
        };

        host.addEventListener('click', function (e) {
            var el = /** @type {HTMLElement} */ (e.target).closest('.rt-btn');
            if (!el || !host.contains(el)) return;
            e.preventDefault();
            var pos = editor.view.posAtDOM(el, 0);
            [pos, pos - 1].some(function (p) {
                var node = p >= 0 ? editor.state.doc.nodeAt(p) : null;
                if (!node || node.type.name !== 'emailButton') return false;
                open(editor, p, urls);
                return true;
            });
        });
        // Capture: runs before ProseMirror would split the paragraph.
        host.addEventListener(
            'keydown',
            function (e) {
                if (e.key !== 'Enter') return;
                var sel = editor.state.selection;
                if (sel.node && sel.node.type.name === 'emailButton') {
                    e.preventDefault();
                    e.stopPropagation();
                    open(editor, sel.from, urls);
                }
            },
            true,
        );

        editor.on('update', function () {
            normalize(editor);
        });
        normalize(editor);
    };
})(window);
