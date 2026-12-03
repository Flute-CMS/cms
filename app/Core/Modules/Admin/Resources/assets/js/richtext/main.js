// @ts-check
window.FluteRichText = window.FluteRichText || {};

class FluteRichTextEditor {
    constructor() {
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var self = /** @type {FluteRtRegistry} */ (/** @type {unknown} */ (this));
        /** @type {Record<string, FluteRtInstance | undefined>} */
        this.instances = {};
        this.toolbarBuilder = /** @type {FluteRtAdminToolbar} */ (new RT.ToolbarBuilder());
        this.modals = new RT.Modals();
        this.uploader = new RT.ImageUploader();
        RT._modals = this.modals;
        self._setupThemeObserver();
        self._setupEventListeners();
        self._setupEditorObserver();
    }

    /** @param {string} content */
    isMarkdown(content) {
        if (!content || !content.trim()) return false;
        if (
            /<(?:p|div|h[1-6]|ul|ol|li|table|br|img|a|strong|em|blockquote|pre|hr)\b/i.test(
                content,
            )
        )
            return false;
        return /(?:^#{1,6}\s|^\*\s|^-\s|^\d+\.\s|\*\*|__|~~|!\[|\[.*\]\(|```)/m.test(
            content,
        );
    }

    /** @this {FluteRtRegistry} @param {FluteRtTarget | NodeListOf<Element>} [target] */
    initialize(target) {
        if (target === undefined) target = '[data-editor="richtext"]';
        /** @type {ArrayLike<FluteRtField>} */
        var textareas;
        if (typeof target === 'string')
            textareas = /** @type {NodeListOf<FluteRtField>} */ (document.querySelectorAll(target));
        else if (target instanceof NodeList || Array.isArray(target))
            textareas = /** @type {ArrayLike<FluteRtField>} */ (/** @type {unknown} */ (target));
        else if (target instanceof Element)
            textareas =
                target.matches('textarea, [data-editor]')
                    ? [/** @type {FluteRtField} */ (target)]
                    : /** @type {NodeListOf<FluteRtField>} */ (target.querySelectorAll('[data-editor="richtext"]'));
        else textareas = /** @type {NodeListOf<FluteRtField>} */ (document.querySelectorAll('[data-editor="richtext"]'));

        var self = this;
        var editorsToInit = Array.from(textareas).filter(function (textarea) {
            if (!textarea.id)
                textarea.id =
                    'editor-' + Math.random().toString(36).substring(2, 9);
            var inst = self.instances[textarea.id];
            if (
                inst &&
                inst.textarea !== textarea
            ) {
                self.destroyInstance(textarea.id);
            }
            inst = self.instances[textarea.id];
            if (
                inst &&
                inst.wrapper &&
                !inst.wrapper.isConnected
            ) {
                self.destroyInstance(textarea.id);
            }
            if (textarea.parentElement) {
                textarea.parentElement
                    .querySelectorAll('.tiptap-editor, .rt-plain')
                    .forEach(function (w) {
                        var owned = Object.keys(self.instances).some(
                            function (k) {
                                return /** @type {FluteRtInstance} */ (self.instances[k]).wrapper === w;
                            },
                        );
                        if (!owned) w.remove();
                    });
                if (!self.instances[textarea.id]) textarea.hidden = false;
            }
            return !self.instances[textarea.id];
        });

        var loader = window.AdminAssetLoader;
        if (editorsToInit.length > 0 && !window.TipTapBundle) {
            if (loader && typeof loader.ensure === 'function') {
                loader.ensure('tiptap', function () {
                    self.initialize(editorsToInit.filter(function (textarea) {
                        return document.body.contains(textarea);
                    }));
                }, target instanceof Element ? target : document);
            } else {
                console.error('TipTapBundle not loaded');
            }

            return;
        }

        editorsToInit.forEach(function (t) {
            self._initEditor(t);
        });
    }

    /** @this {FluteRtRegistry} @param {FluteRtField} textarea */
    _initEditor(textarea) {
        if (!textarea.id || this.instances[textarea.id]) return;

        var T = window.TipTapBundle;
        if (!T) {
            console.error('TipTapBundle not loaded');
            return;
        }

        var id = textarea.id;
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var format = textarea.getAttribute('data-format') || 'html';
        var vars = RT.varConfig ? RT.varConfig(textarea) : null;
        if (format === 'text') {
            this._initPlain(textarea, vars);
            return;
        }
        var height = parseInt(
            textarea.getAttribute('data-height') || '300',
            10,
        );
        var uploadEnabled = textarea.getAttribute('data-upload') === 'true';
        var toolbarConfig = this.toolbarBuilder.getConfig(textarea);
        // Compact: one toolbar row that sticks while the page scrolls, and a
        // document that grows with its text instead of scrolling inside.
        var compact = textarea.getAttribute('data-toolbar') === 'compact';
        var buttons = RT.buttonsOn ? RT.buttonsOn(textarea) : false;

        var wrapper = document.createElement('div');
        wrapper.className = 'tiptap-editor' + (compact ? ' tiptap-editor--compact' : '');
        /** @type {ParentNode} */ (textarea.parentNode).insertBefore(wrapper, textarea);
        // Not an inline style: htmx puts the old node's style back on a same-id field while a swap settles.
        textarea.hidden = true;

        var toolbarEl = this.toolbarBuilder.build(
            toolbarConfig,
            uploadEnabled,
            id,
        );
        wrapper.appendChild(toolbarEl);

        var editorEl = document.createElement('div');
        editorEl.className = 'tiptap-content-area';
        editorEl.style.minHeight = height + 'px';
        if (!compact) {
            editorEl.style.maxHeight = height * 2 + 'px';
            editorEl.style.overflowY = 'auto';
        }
        wrapper.appendChild(editorEl);

        // Markdown conversion: a markdown field always parses; an html field
        // only when its stored text looks like legacy markdown.
        var content = textarea.value || '';
        if (format === 'markdown' || this.isMarkdown(content)) {
            try {
                content = T.marked.parse(content);
            } catch (e) {}
        }
        if (buttons) content = RT.tokenizeButtons(content);
        if (vars) content = RT.tokenizeHtml(content, vars);
        var serialize = this._serializer(format, vars);

        var self = this;
        /** @type {FluteRtActionContext} */
        var ctx = {
            modals: this.modals,
            uploader: this.uploader,
            toolbar: toolbarEl,
            toggleFullscreen: function () {
                self._toggleFullscreen(wrapper);
            },
        };

        // Extensions (no BubbleMenu — managed via FloatingUI in BubbleManager)
        var extensions = RT.createExtensions(textarea, T, vars);

        var editor = new T.Editor({
            element: editorEl,
            extensions: extensions,
            content: content,
            autofocus: textarea.hasAttribute('autofocus'),
            editable:
                !textarea.hasAttribute('readonly') &&
                !textarea.hasAttribute('disabled'),
            editorProps: {
                handleDOMEvents: {
                    click: function (/** @type {FluteRtView} */ view, /** @type {MouseEvent} */ event) {
                        var anchor = /** @type {Element} */ (event.target).closest('a');
                        if (anchor) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                    },
                },
            },
            onUpdate: function (/** @type {{ editor: FluteRtEditor }} */ params) {
                self._write(id, textarea, serialize(params.editor));
                self.toolbarBuilder.updateState(params.editor, toolbarEl);
            },
            onSelectionUpdate: function () {
                self.toolbarBuilder.updateState(editor, toolbarEl);
            },
            onFocus: function () {
                wrapper.classList.add('tiptap-focused');
            },
            onBlur: function () {
                wrapper.classList.remove('tiptap-focused');
            },
        });

        var bubble = new RT.BubbleManager();
        bubble.createElements(wrapper);
        bubble.bindEvents(editor, this.modals);

        var tableControls = null;
        if (RT.TableControls) {
            tableControls = new RT.TableControls(editor, wrapper);
        }

        if (uploadEnabled) this.uploader.setup(editor);

        var statusbar = document.createElement('div');
        statusbar.className = 'tiptap-statusbar';
        var _t = function(/** @type {string} */ key, /** @type {string} */ fallback) {
            var i18n = RT.i18n;
            return (i18n && i18n[key]) || fallback || key;
        };
        var updateStatus = function () {
            var text = editor.getText();
            var words = text.trim() ? text.trim().split(/\s+/).length : 0;
            statusbar.textContent =
                _t('words', 'words') + ': ' + words + ' \u00B7 ' + _t('chars', 'chars') + ': ' + text.length;
            var unknown = vars ? RT.unknownVariables(editor, vars) : [];
            if (unknown.length) {
                var warn = document.createElement('span');
                warn.className = 'tiptap-statusbar__warn';
                warn.textContent = _t('var_unknown_list', 'Unknown variables:') + ' ' + unknown.join(', ');
                statusbar.appendChild(warn);
            }
        };
        updateStatus();
        editor.on('update', updateStatus);
        wrapper.appendChild(statusbar);

        // Document/window listeners of this editor share one signal, aborted in destroyInstance():
        // htmx swaps re-create editors, and a leaked listener keeps the old editor alive.
        toolbarEl._rtAc = new AbortController();

        // Bind toolbar buttons (skip items inside portaled dropdown menus)
        var tb = this.toolbarBuilder;
        /** @type {NodeListOf<HTMLElement>} */ (toolbarEl
            .querySelectorAll('button[data-action]'))
            .forEach(function (btn) {
                if (btn.closest('.toolbar-dropdown-menu')) return;
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    tb.execAction(editor, btn.dataset.action, ctx);
                    setTimeout(function () {
                        tb.updateState(editor, toolbarEl);
                    }, 10);
                });
            });

        // Native toolbar dropdowns (heading / align) — no script.js dependency
        if (typeof tb.bindDropdowns === 'function') {
            tb.bindDropdowns(toolbarEl, editor, ctx);
        }

        toolbarEl
            .querySelectorAll('.toolbar-color-picker')
            .forEach(function (picker) {
                RT.bindColorPicker(picker, editor);
            });

        var outsideClick = function (/** @type {MouseEvent} */ e) {
            var target = /** @type {Node} */ (e.target);
            /** @type {NodeListOf<FluteRtElement>} */ (toolbarEl.querySelectorAll('.toolbar-color-picker.is-open')).forEach(function (p) {
                if (!p.contains(target) && !(p._rtColorMenu && p._rtColorMenu.contains(target))) {
                    p.classList.remove('is-open');
                    if (RT.closeColorMenu) {
                        RT.closeColorMenu(p);
                    }
                }
            });
        };
        document.addEventListener('mousedown', outsideClick, { signal: toolbarEl._rtAc.signal });

        if (vars) {
            RT.variableToolbar(editor, vars, toolbarEl, wrapper);
            RT.attachVariables(editor, vars, wrapper);
        }
        if (buttons) {
            RT.attachButtons(editor, editorEl, textarea, vars);
            ctx.insertButton = function () {
                /** @type {{ insert(): void }} */ (editor._rtButtons).insert();
            };
        }
        if (typeof tb.bindOverflow === 'function') tb.bindOverflow(toolbarEl);

        this.instances[id] = {
            editor: editor,
            serialize: serialize,
            format: format,
            changed: false,
            wrapper: wrapper,
            toolbar: toolbarEl,
            statusbar: statusbar,
            textarea: textarea,
            uploadEnabled: uploadEnabled,
            bubble: bubble,
            tableControls: tableControls,
            ctx: ctx,
        };
        this._destroyWithField(id, textarea);

        // Inline AI assistant (opt-in via data-ai on the textarea)
        if (RT.AiAssist) {
            RT.AiAssist.attach(editor, toolbarEl, wrapper, textarea);
        }

        this.toolbarBuilder.updateState(editor, toolbarEl);
        // Markdown keeps its stored bytes until someone edits: an untouched
        // document must save back identical.
        if (format === 'html') textarea.value = serialize(editor);
    }

}

[/** @type {FluteRtNs} */ (window.FluteRichText).EditorFieldsMixin, /** @type {FluteRtNs} */ (window.FluteRichText).EditorEventsMixin].forEach((mixin) => {
    var from = /** @type {Record<string, unknown>} */ (/** @type {{ prototype: object }} */ (mixin).prototype);
    var to = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (FluteRichTextEditor.prototype));
    Object.getOwnPropertyNames(from).forEach((key) => {
        if (key !== 'constructor') to[key] = from[key];
    });
});

window.fluteRichTextEditor = new FluteRichTextEditor();
