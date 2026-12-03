// @ts-check
window.FluteRichText = window.FluteRichText || {};

/** How a field is read, written and shown: serializers, the plain one-line editor, fullscreen. Copied onto FluteRichTextEditor by main.js. */
/** @type {FluteRtNs} */ (window.FluteRichText).EditorFieldsMixin = class {
    /**
     * @param {string} format html | markdown | text
     * @param {FluteRtVarConfig|null} vars
     * @returns {(editor: FluteRtEditor) => string}
     */
    _serializer(format, vars) {
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        if (format === 'markdown') {
            return function (ed) {
                return RT.Markdown.serialize(ed.getJSON(), vars ? vars.write : null);
            };
        }
        if (format === 'text') {
            return function (ed) {
                return ed.getText({ blockSeparator: '\n' });
            };
        }
        return function (ed) {
            var html = ed.getHTML();
            return vars ? RT.untokenizeHtml(html, vars) : html;
        };
    }

    /** @this {FluteRtRegistry} @param {string} id @param {FluteRtField} field @param {string} value */
    _write(id, field, value) {
        var inst = this.instances[id];
        if (inst) inst.changed = true;
        if (field.value === value) return;
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /**
     * Current stored value of an instance (unchanged text stays byte-identical).
     * @param {FluteRtInstance} inst
     */
    _value(inst) {
        if (!inst.changed && inst.format !== 'html') return inst.textarea.value;
        return inst.serialize ? inst.serialize(inst.editor) : inst.editor.getHTML();
    }

    /** @this {FluteRtRegistry} @param {FluteRtField} field @param {FluteRtVarConfig|null} vars */
    _initPlain(field, vars) {
        var T = /** @type {FluteTipTapBundle} */ (window.TipTapBundle);
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var id = field.id;
        var single = field.tagName === 'INPUT' || field.hasAttribute('data-single-line');
        var self = this;

        var host = document.createElement('div');
        host.className = 'flute-field__control rt-plain' + (single ? ' rt-plain--line' : '');
        if (!single) host.style.setProperty('--rt-rows', field.getAttribute('rows') || '3');
        /** @type {ParentNode} */ (field.parentNode).insertBefore(host, field);
        field.hidden = true;

        var content = RT.textToHtml(field.value || '');
        if (vars) content = RT.tokenizeHtml(content, vars);
        var serialize = function (/** @type {FluteRtEditor} */ ed) {
            var text = ed.getText({ blockSeparator: '\n' });
            return single ? text.replace(/\s*\n\s*/g, ' ') : text;
        };

        var label = field.id ? document.querySelector('label[for="' + field.id + '"]') : null;
        /** @type {Record<string, string>} */
        var attrs = { role: 'textbox', 'aria-multiline': single ? 'false' : 'true', spellcheck: 'true' };
        if (label) attrs['aria-label'] = (label.textContent || '').replace(/\*/g, '').trim();
        // A hidden required control blocks native form validation with no way
        // to focus it; the server validates the field anyway.
        if (field.required) {
            field.required = false;
            attrs['aria-required'] = 'true';
        }

        var editor = new T.Editor({
            element: host,
            extensions: RT.createExtensions(field, T, vars),
            content: content,
            editable: !field.hasAttribute('readonly') && !field.hasAttribute('disabled'),
            editorProps: { attributes: attrs },
            onUpdate: function (p) {
                self._write(id, field, serialize(p.editor));
            },
        });

        // A group that hides the field disables it and enables it back: the editor follows.
        new MutationObserver(function () {
            editor.setEditable(!field.hasAttribute('readonly') && !field.hasAttribute('disabled'));
        }).observe(field, { attributes: true, attributeFilter: ['disabled', 'readonly'] });

        if (label) {
            label.addEventListener('click', function (e) {
                e.preventDefault();
                editor.commands.focus('end');
            });
        }

        if (single) {
            host.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && !e.defaultPrevented) e.preventDefault();
            });
        }
        if (vars) RT.attachVariables(editor, vars, host);

        this.instances[id] = {
            editor: editor,
            wrapper: host,
            textarea: field,
            serialize: serialize,
            format: 'text',
            changed: false,
            bubble: { destroy: function () {} },
            tableControls: null,
        };
        this._destroyWithField(id, field);
    }

    /** Swaps that never pass through htmx:beforeSwap (morph, outerHTML of an ancestor) still tear the editor down. */
    /** @this {FluteRtRegistry} @param {string} id @param {FluteRtField} field */
    _destroyWithField(id, field) {
        if (!window.Flute || typeof window.Flute.lifetime !== 'function') return;
        var self = this;
        window.Flute.lifetime(field).addEventListener('abort', function () {
            var inst = self.instances[id];
            if (inst && inst.textarea === field) self.destroyInstance(id);
        });
    }

    /** @this {FluteRtRegistry} @param {FluteRtElement} wrapper */
    _toggleFullscreen(wrapper) {
        var icon = /** @type {FluteRtNs} */ (window.FluteRichText).icon;
        var shell = wrapper;
        var isFs = shell.classList.toggle('tiptap-fullscreen');

        var btn = wrapper.querySelector('[data-action="fullscreen"]');
        if (btn)
            btn.innerHTML = icon(isFs ? 'exit-fullscreen' : 'fullscreen');

        if (isFs) {
            document.documentElement.classList.add('tiptap-fs-open');
            // Escape shell stacking contexts — fixed full-viewport on body
            if (!shell._fsPlaceholder) {
                var mark = document.createComment('tiptap-fs');
                shell._fsPlaceholder = mark;
                if (shell.parentNode) {
                    shell.parentNode.insertBefore(mark, shell);
                }
            }
            document.body.appendChild(shell);
            var self = this;
            if (!shell._fsEsc) {
                shell._fsEsc = function (e) {
                    if (e.key !== 'Escape') return;
                    e.preventDefault();
                    e.stopPropagation();
                    self._toggleFullscreen(wrapper);
                };
            }
            document.addEventListener('keydown', shell._fsEsc, true);
        } else {
            document.documentElement.classList.remove('tiptap-fs-open');
            if (shell._fsEsc) {
                document.removeEventListener('keydown', shell._fsEsc, true);
            }
            var home = shell._fsPlaceholder;
            if (home && home.parentNode) {
                home.parentNode.insertBefore(
                    shell,
                    home,
                );
                home.parentNode.removeChild(home);
            }
            shell._fsPlaceholder = null;
        }
    }
};
