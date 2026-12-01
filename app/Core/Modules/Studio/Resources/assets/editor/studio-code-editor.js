// @ts-check
/**
 * A code field: a plain textarea at once, swapped for CodeMirror (the vendored bundle, loaded on first
 * use; the textarea stays if it fails). Lint = the editor's own syntax check plus `opts.lint` (server
 * rules), debounced and merged: shown inline, counted through `onDiagnostics`.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.codeEditor) return;

    var doc = global.document;
    var LINT_DELAY = 400;
    /** @type {Promise<any> | null} */
    var loading = null;
    /** @type {WeakMap<Element, StudioCodeEditor>} */
    var editors = new WeakMap();

    /** @returns {Promise<any>} */
    function library() {
        var w = /** @type {any} */ (global);

        if (w.FluteCodeMirror) return Promise.resolve(w.FluteCodeMirror);
        if (!loading) {
            loading = new Promise(function (resolve) {
                var script = doc.createElement('script');

                script.src = (S.boot.urls && S.boot.urls.codemirror) || '';
                script.onload = function () { resolve(w.FluteCodeMirror || null); };
                script.onerror = function () { resolve(null); };
                doc.head.appendChild(script);
            });
        }

        return loading;
    }

    /** @param {StudioLintCounts} counts */
    function summary(counts) {
        return [counts.errors ? S.plural(counts.errors, 'code.lint_errors') : '', counts.warnings ? S.plural(counts.warnings, 'code.lint_warnings') : '']
            .filter(Boolean).join(' · ');
    }

    /** «Строка 3: <p> не закрыт»: local rows carry an offset, server rows a line. @param {any} row @param {string} text */
    function where(row, text) {
        // A server row without a length names something missing, not a place.
        var line = typeof row.line === 'number' ? (row.len > 0 ? row.line : 0) : typeof row.from === 'number' ? text.slice(0, row.from).split('\n').length : 0;

        return line ? S.t('code.lint_line', { line: line, message: row.message }) : row.message;
    }

    /** @param {HTMLElement} host @param {StudioCodeOptions} opts @returns {StudioCodeEditor} */
    function create(host, opts) {
        var wrap = doc.createElement('div');
        var area = doc.createElement('textarea');
        /** @type {StudioCodeView | null} */
        var view = null;
        /** @type {StudioLintCounts} */
        var counts = { errors: 0, warnings: 0, first: '' };
        var timer = 0;
        var seq = 0;

        wrap.className = 'studio-code-editor';
        wrap.setAttribute('data-studio-code-lang', opts.lang);
        area.className = 'studio-code-editor__input';
        area.spellcheck = false;
        area.readOnly = !!opts.readonly;
        area.setAttribute('autocapitalize', 'off');
        area.setAttribute('autocomplete', 'off');
        area.setAttribute('aria-label', opts.label);
        area.value = opts.value;
        wrap.appendChild(area);
        host.appendChild(wrap);

        /** Any edit. Under CodeMirror the textarea mirrors the text and re-fires `input` / `change`, so a host may listen there. */
        function changed() {
            if (view) {
                area.value = view.value();
                area.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (opts.onInput) opts.onInput(api.value());
            clearTimeout(timer);
            timer = global.setTimeout(check, LINT_DELAY);
        }

        /** Server rows arrive late: only the answer to the newest text is shown. */
        function check() {
            var n = ++seq;
            var text = api.value();
            var asked = opts.lint ? opts.lint(text).catch(function () { return []; }) : Promise.resolve([]);

            asked.then(function (server) {
                if (n !== seq || !wrap.isConnected) return;
                var local = view ? view.syntax() : [];
                /** @type {{severity: string, message: string}[]} */
                var all = /** @type {any[]} */ (local).concat(server);
                var errors = all.filter(function (d) { return d.severity === 'error'; });

                if (view) view.show(local, server);
                counts = { errors: errors.length, warnings: all.length - errors.length, first: errors.length ? where(errors[0], text) : '' };
                if (opts.onDiagnostics) opts.onDiagnostics(counts);
            });
        }

        area.addEventListener('input', function () { if (!view) changed(); });
        wrap.addEventListener('focusout', function (event) {
            if (view && !wrap.contains(/** @type {Node | null} */ (event.relatedTarget))) area.dispatchEvent(new Event('change', { bubbles: true }));
        });
        area.addEventListener('keydown', function (event) {
            if (event.key === 'Tab' && !event.shiftKey && !event.metaKey && !event.ctrlKey && !event.altKey) {
                event.preventDefault();
                area.setRangeText('  ', area.selectionStart, area.selectionEnd, 'end');
                changed();
            }
            if (event.key.toLowerCase() === 's' && (event.metaKey || event.ctrlKey)) {
                event.preventDefault();
                if (opts.onSave) opts.onSave();
            }
        });

        /** @type {StudioCodeEditor} */
        var api = {
            value: function () { return view ? view.value() : area.value; },
            set: function (value) {
                if (api.value() === value) return;
                if (view) view.set(value);
                else area.value = value;
                changed();
            },
            insert: function (text) {
                if (view) return view.insert(text);
                area.focus();
                area.setRangeText(text, area.selectionStart, area.selectionEnd, 'end');
                changed();
            },
            focus: function () { if (view) view.focus(); else area.focus(); },
            counts: function () { return counts; },
        };

        editors.set(wrap, api);
        check();

        /** CodeMirror over the textarea; if the bundle fails, the textarea stays with a way to try again. */
        function upgrade() {
            library().then(function (lib) {
                if (lib && S.codeEditor.mount) return mount();
                var note = doc.createElement('p');
                var again = /** @type {HTMLButtonElement} */ (doc.createElement('button'));

                loading = null;
                note.className = 'studio-code-editor__note';
                note.textContent = S.t('code.plain');
                again.type = 'button';
                again.className = 'button button--ghost button--sm';
                again.textContent = S.t('status.retry');
                again.addEventListener('click', function () { note.remove(); upgrade(); });
                note.appendChild(again);
                wrap.after(note);
            });
        }

        function mount() {
            var cm = S.codeEditor.mount;

            if (view || !wrap.isConnected || !cm) return;
            var focused = doc.activeElement === area;

            view = cm(wrap, area, opts, changed);
            area.hidden = true;
            if (focused && view) view.focus();
            check();
        }

        upgrade();

        return api;
    }

    S.codeEditor = {
        create: create,
        of: function (el) { return el ? editors.get(el) : undefined; },
        summary: summary,
    };
})(window);
