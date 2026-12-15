// @ts-check
/**
 * Placeholder tokens for the rich-text editor: data-variables lists them; stored text keeps its syntax.
 * The bundle does not export Node, so the node class is borrowed from a bundled
 * node (`T.Image.constructor.create`) — every TipTap node shares that class.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});

    /** @typedef {FluteRtVarDef} VarDef */
    /** @typedef {FluteRtVarConfig} VarConfig */

    var SYNTAXES = {
        // `{{…}}` (e-mail buttons, other engines) is matched first and skipped, so
        // `{url}` inside `{{button:Open|{url}}}` stays text.
        brace: {
            find: /\{\{[\s\S]*?\}\}|\{(\w+)\}/g,
            open: /\{(\w*)$/,
            write: function (/** @type {string} */ n) {
                return '{' + n + '}';
            },
        },
        mustache: {
            find: /\{\{\s*(\w+(?:\.\w+)*)\s*\}\}/g,
            open: /\{\{\s*([\w.]*)$/,
            write: function (/** @type {string} */ n) {
                return '{{ ' + n + ' }}';
            },
        },
    };

    /** @param {string} key @param {string} fallback */
    function t(key, fallback) {
        var i18n = RT.i18n;
        return (i18n && i18n[key]) || fallback;
    }

    /**
     * @param {Element} el
     * @returns {VarConfig|null}
     */
    RT.varConfig = function (el) {
        var raw = el.getAttribute('data-variables');
        if (!raw) return null;
        /** @type {VarDef[]} */
        var list;
        try {
            list = JSON.parse(raw);
        } catch (e) {
            return null;
        }
        if (!Array.isArray(list)) return null;
        var syntax = SYNTAXES[/** @type {'brace'|'mustache'} */ (el.getAttribute('data-variable-syntax') || 'brace')] || SYNTAXES.brace;
        /** @type {Record<string, VarDef>} */
        var byName = {};
        list.forEach(function (v) {
            byName[v.name] = v;
        });
        return { list: list, byName: byName, find: syntax.find, open: syntax.open, write: syntax.write };
    };

    /**
     * Wraps each placeholder in the text (outside code) in a parse tag; a <template> keeps it inert.
     * @param {string} html
     * @param {VarConfig} cfg
     */
    RT.tokenizeHtml = function (html, cfg) {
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
            var value = text.data;
            var re = new RegExp(cfg.find.source, 'g');
            var m;
            var last = 0;
            var frag = doc.createDocumentFragment();
            while ((m = re.exec(value))) {
                if (!m[1]) continue;
                frag.appendChild(doc.createTextNode(value.slice(last, m.index)));
                var span = doc.createElement('span');
                span.setAttribute('data-variable', m[1]);
                frag.appendChild(span);
                last = m.index + m[0].length;
            }
            if (last === 0) return;
            frag.appendChild(doc.createTextNode(value.slice(last)));
            text.replaceWith(frag);
        });
        return tpl.innerHTML;
    };

    /**
     * @param {string} html
     * @param {VarConfig} cfg
     */
    RT.untokenizeHtml = function (html, cfg) {
        return html.replace(/<span data-variable="([\w.]*)"[^>]*>[\s\S]*?<\/span>/g, function (_m, name) {
            return cfg.write(name);
        });
    };

    /** Plain text → one paragraph per line (the plain-mode document). */
    RT.textToHtml = function (/** @type {string} */ text) {
        return String(text)
            .split(/\r?\n/)
            .map(function (line) {
                var p = doc.createElement('p');
                p.textContent = line;
                return p.outerHTML;
            })
            .join('');
    };

    /**
     * @param {string} name
     * @param {VarConfig} cfg
     */
    RT.variableChip = function (name, cfg) {
        var def = cfg.byName[name];
        var el = doc.createElement('span');
        el.className = 'rt-var' + (def ? '' : ' is-unknown');
        el.contentEditable = 'false';
        el.spellcheck = false;
        el.setAttribute('data-variable', name);
        var label = doc.createElement('span');
        label.className = 'rt-var__name';
        label.textContent = def && def.label ? def.label : name;
        el.appendChild(label);
        if (def && def.sample) {
            var sample = doc.createElement('span');
            sample.className = 'rt-var__sample';
            sample.textContent = def.sample;
            el.appendChild(sample);
        }
        el.title = def
            ? [def.label, def.description].filter(Boolean).join(' — ')
            : t('var_unknown', 'Unknown variable — it will be sent as typed');
        return el;
    };

    /**
     * @param {any} T TipTapBundle
     * @param {VarConfig} cfg
     */
    RT.variableNode = function (T, cfg) {
        var Node = T.Image.constructor;
        return Node.create({
            name: 'variable',
            group: 'inline',
            inline: true,
            atom: true,
            selectable: true,
            draggable: false,
            addAttributes: function () {
                return {
                    name: {
                        default: '',
                        parseHTML: function (/** @type {Element} */ el) {
                            return el.getAttribute('data-variable') || '';
                        },
                        renderHTML: function (/** @type {any} */ attrs) {
                            return { 'data-variable': attrs.name };
                        },
                    },
                };
            },
            parseHTML: function () {
                return [{ tag: 'span[data-variable]' }];
            },
            renderHTML: function (/** @type {any} */ p) {
                return ['span', p.HTMLAttributes, cfg.write(p.node.attrs.name)];
            },
            renderText: function (/** @type {any} */ p) {
                return cfg.write(p.node.attrs.name);
            },
            addNodeView: function () {
                return function (/** @type {any} */ p) {
                    return { dom: RT.variableChip(p.node.attrs.name, cfg) };
                };
            },
        });
    };

    /**
     * Names used in the document that are not in the list.
     * @param {any} editor
     * @param {VarConfig} cfg
     * @returns {string[]}
     */
    RT.unknownVariables = function (editor, cfg) {
        /** @type {string[]} */
        var out = [];
        editor.state.doc.descendants(function (/** @type {any} */ node) {
            if (node.type.name === 'variable' && !cfg.byName[node.attrs.name] && out.indexOf(node.attrs.name) === -1) {
                out.push(node.attrs.name);
            }
        });
        return out;
    };
})(window);
