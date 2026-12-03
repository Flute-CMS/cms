// @ts-check
/**
 * CodeMirror layer of S.codeEditor: the editor over the fallback textarea, template tags ({{key}} …)
 * marked and completed, the client syntax check (lezer tree), diagnostics shown inline. Colours come from
 * studio-code.css on design tokens (classHighlighter emits `tok-*` classes).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.codeEditor || S.codeEditor.mount) return;

    var TAG = /\{\{[#^\/&]?\s*[a-z][a-z0-9_]*\s*\}\}/g;
    /** No end tag by design, or one HTML closes on its own (`<li>a<li>b`): not "unclosed". */
    var OPEN_ENDED = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr',
        'li', 'p', 'dt', 'dd', 'tr', 'td', 'th', 'thead', 'tbody', 'tfoot', 'option', 'optgroup', 'colgroup', 'rt', 'rp', 'html', 'head', 'body'];

    /** @param {any} cm */
    function tagMarks(cm) {
        var marks = new cm.MatchDecorator({ regexp: TAG, decoration: cm.Decoration.mark({ class: 'cm-studio-tag' }) });

        return cm.ViewPlugin.fromClass(class {
            /** @param {any} view */
            constructor(view) { this.decorations = marks.createDeco(view); }
            /** @param {any} update */
            update(update) { this.decorations = marks.updateDeco(update, this.decorations); }
        }, { decorations: function (/** @type {any} */ v) { return v.decorations; } });
    }

    /**
     * `{{` + letters → the block's `{{key}}` / `{{&part}}` texts; after `{{#`, `{{^` or `{{/` the keys take that
     * sigil. An auto-closed `}}` after the cursor is eaten. @param {string[]} keys
     */
    function tagCompletion(keys) {
        return function (/** @type {any} */ context) {
            var typed = context.matchBefore(/\{\{[#^\/&]?[a-z0-9_]*$/);

            if (!typed) return null;
            var sigil = /^\{\{([#^\/&]?)/.exec(typed.text);
            var mark = sigil ? sigil[1] : '';
            var texts = !mark ? keys : keys.filter(function (text) { return (text.indexOf('{{&') === 0) === (mark === '&'); })
                .map(function (text) { return mark === '&' ? text : '{{' + mark + text.slice(2); });

            return {
                from: typed.from,
                filter: true,
                options: texts.map(function (text) {
                    return {
                        label: text,
                        type: text.indexOf('{{&') === 0 ? 'function' : 'variable',
                        apply: function (/** @type {any} */ view, /** @type {any} */ _c, /** @type {number} */ from, /** @type {number} */ to) {
                            var after = view.state.sliceDoc(to, to + 2);
                            var end = to + (after === '}}' ? 2 : after.charAt(0) === '}' ? 1 : 0);

                            view.dispatch({ changes: { from: from, to: end, insert: text }, selection: { anchor: from + text.length } });
                        },
                    };
                }),
            };
        };
    }

    /** @param {any} cm @param {any} state @param {StudioCodeOptions['lang']} lang */
    function syntax(cm, state, lang) {
        /** @type {{from: number, to: number, severity: 'error' | 'warning', message: string}[]} */
        var out = [];
        var size = state.doc.length;

        (cm.ensureSyntaxTree(state, size, 200) || cm.syntaxTree(state)).iterate({
            enter: function (/** @type {any} */ node) {
                if (node.type.isError) {
                    out.push({ from: node.from, to: Math.min(Math.max(node.to, node.from + 1), size), severity: 'error', message: S.t('code.lint_syntax') });
                } else if (lang === 'html' && node.name === 'MismatchedCloseTag') {
                    out.push({ from: node.from, to: node.to, severity: 'error', message: S.t('code.lint_mismatched', { tag: state.sliceDoc(node.from, node.to) }) });
                } else if (lang === 'html' && node.name === 'Element') {
                    var open = node.node.firstChild;
                    var last = node.node.lastChild;
                    var name = open && open.getChild('TagName');
                    var tag = name ? state.sliceDoc(name.from, name.to).toLowerCase() : '';

                    if (open && open.name === 'OpenTag' && tag && OPEN_ENDED.indexOf(tag) === -1 && (!last || last.name !== 'CloseTag')) {
                        out.push({ from: open.from, to: open.to, severity: 'warning', message: S.t('code.lint_unclosed', { tag: tag }) });
                    }
                }
            },
        });

        return out;
    }

    /** @param {HTMLElement} wrap @param {HTMLTextAreaElement} area @param {StudioCodeOptions} opts @param {() => void} changed @returns {StudioCodeView} */
    function mount(wrap, area, opts, changed) {
        var cm = /** @type {any} */ (global).FluteCodeMirror;
        var html = opts.lang === 'html';
        var language = /** @type {Record<string, any>} */ ({ html: cm.htmlLanguage, css: cm.cssLanguage, js: cm.javascriptLanguage })[opts.lang];
        var calm = global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var extensions = [
            cm.lineNumbers(),
            cm.highlightActiveLineGutter(),
            cm.lintGutter(),
            cm.history(),
            cm.drawSelection({ cursorBlinkRate: calm ? 0 : 1200 }),
            cm.indentOnInput(),
            cm.syntaxHighlighting(cm.classHighlighter),
            cm.bracketMatching(),
            cm.closeBrackets(),
            cm.autocompletion({ icons: false }),
            cm.highlightActiveLine(),
            cm.highlightSelectionMatches(),
            cm.search({ top: true }),
            cm.EditorView.lineWrapping,
            cm.keymap.of([{ key: 'Mod-s', preventDefault: true, run: function () { if (!opts.onSave) return false; opts.onSave(); return true; } }]
                .concat(cm.closeBracketsKeymap, cm.defaultKeymap, cm.searchKeymap, cm.historyKeymap, cm.completionKeymap, cm.lintKeymap, [cm.indentWithTab])),
            html ? cm.html({ autoCloseTags: true }) : opts.lang === 'js' ? cm.javascript() : cm.css(),
            cm.EditorView.contentAttributes.of({ spellcheck: 'false', autocorrect: 'off', autocapitalize: 'off', 'aria-label': opts.label }),
            cm.EditorView.updateListener.of(function (/** @type {any} */ update) { if (update.docChanged) changed(); }),
        ];

        if (opts.keys && opts.keys.length) {
            extensions.push(tagMarks(cm), language.data.of({ autocomplete: tagCompletion(opts.keys) }));
        }
        if (opts.readonly) extensions.push(cm.EditorState.readOnly.of(true), cm.EditorView.editable.of(false));

        var view = new cm.EditorView({ state: cm.EditorState.create({ doc: area.value, extensions: extensions }), parent: wrap });

        /** Server rows are 1-based line/col in characters; clamped to the text. @param {StudioLintRow} row */
        function place(row) {
            var text = view.state.doc;
            var line = text.line(Math.min(Math.max(row.line, 1), text.lines));
            var from = Math.min(line.from + Math.max(row.col, 1) - 1, line.to);

            return { from: from, to: Math.min(from + Math.max(row.len, 0), text.length), severity: row.severity, message: row.message };
        }

        return {
            value: function () { return view.state.doc.toString(); },
            set: function (value) { view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: value } }); },
            insert: function (text) {
                view.dispatch(view.state.replaceSelection(text));
                view.focus();
            },
            focus: function () { view.focus(); },
            syntax: function () { return syntax(cm, view.state, opts.lang); },
            show: function (local, server) {
                view.dispatch(cm.setDiagnostics(view.state, local.concat(server.map(place))));
            },
        };
    }

    S.codeEditor.mount = mount;
})(window);
