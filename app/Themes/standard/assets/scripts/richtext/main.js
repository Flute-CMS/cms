// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    class FluteRichTextEditor {
        constructor() {
            var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
            /** @type {Record<string, FluteRtInstance | undefined>} */
            this.instances = {};
            this.toolbarBuilder = new RT.ToolbarBuilder();
            this.modals = new RT.Modals();
            this.uploader = new RT.ImageUploader();
            RT._modals = this.modals;
            this._setupThemeObserver();
            this._setupEventListeners();
            this._setupEditorObserver();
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

    /** @param {FluteRtTarget | NodeListOf<Element>} [target] */
    initialize(target) {
        if (target === undefined) target = '[data-editor="richtext"]';
        /** @type {ArrayLike<FluteRtField>} */
        var textareas;
        if (typeof target === 'string')
            textareas = /** @type {NodeListOf<FluteRtField>} */ (document.querySelectorAll(target));
        else if (target instanceof NodeList || Array.isArray(target))
            textareas = /** @type {ArrayLike<FluteRtField>} */ (/** @type {unknown} */ (target));
        else if (target instanceof Element) textareas = [/** @type {FluteRtField} */ (target)];
        else textareas = /** @type {NodeListOf<FluteRtField>} */ (document.querySelectorAll('[data-editor="richtext"]'));

        var self = this;
        var editorsToInit = Array.from(textareas).filter(function (textarea) {
            if (!textarea.id)
                textarea.id =
                    'editor-' + Math.random().toString(36).substring(2, 9);
            var inst = self.instances[textarea.id];
            if (inst && inst.textarea !== textarea) {
                self.destroyInstance(textarea.id);
            }
            if (
                textarea.parentElement &&
                textarea.parentElement.querySelector('.tiptap-editor')
            ) {
                if (!self.instances[textarea.id]) {
                    var stale =
                        textarea.parentElement.querySelector('.tiptap-editor');
                    if (stale) stale.remove();
                    textarea.style.display = '';
                } else {
                    return false;
                }
            }
            return !self.instances[textarea.id];
        });

        if (editorsToInit.length > 0 && !window.TipTapBundle) {
            if (window.AdminAssetLoader && typeof window.AdminAssetLoader.ensure === 'function') {
                window.AdminAssetLoader.ensure('tiptap', function () {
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

    /** @param {FluteRtField} textarea */
    _initEditor(textarea) {
        if (!textarea.id || this.instances[textarea.id]) return;

        var T = window.TipTapBundle;
        if (!T) {
            console.error('TipTapBundle not loaded');
            return;
        }

        var id = textarea.id;
        var height = parseInt(
            textarea.getAttribute('data-height') || '300',
            10,
        );
        var uploadEnabled = textarea.getAttribute('data-upload') === 'true';
        var uploadUrl =
            textarea.getAttribute('data-upload-url') ||
            '/admin/api/upload-image';
        var toolbarConfig = this.toolbarBuilder.getConfig(textarea);

        var wrapper = document.createElement('div');
        wrapper.className = 'tiptap-editor';
        /** @type {ParentNode} */ (textarea.parentNode).insertBefore(wrapper, textarea);
        textarea.style.display = 'none';

        var toolbarEl = this.toolbarBuilder.build(
            toolbarConfig,
            uploadEnabled,
            id,
        );
        wrapper.appendChild(toolbarEl);

        var editorEl = document.createElement('div');
        editorEl.className = 'tiptap-content-area';
        editorEl.style.minHeight = height + 'px';
        editorEl.style.maxHeight = height * 2 + 'px';
        editorEl.style.overflowY = 'auto';
        wrapper.appendChild(editorEl);

        var content = textarea.value || '';
        if (this.isMarkdown(content)) {
            try {
                content = T.marked.parse(content);
            } catch (e) {}
        }

        var self = this;
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var ctx = {
            modals: this.modals,
            uploader: this.uploader,
            toolbar: toolbarEl,
            uploadUrl: uploadUrl,
            toggleFullscreen: function () {
                self._toggleFullscreen(wrapper);
            },
        };

        // Extensions (no BubbleMenu — managed via FloatingUI in BubbleManager)
        var extensions = RT.createExtensions(textarea, T);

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
                textarea.value = params.editor.getHTML();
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

        if (uploadEnabled) this.uploader.setup(editor, wrapper, uploadUrl);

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
        };
        updateStatus();
        editor.on('update', updateStatus);
        wrapper.appendChild(statusbar);

        var tb = this.toolbarBuilder;
        /** @type {NodeListOf<HTMLElement>} */ (toolbarEl
            .querySelectorAll('button[data-action]'))
            .forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    tb.execAction(editor, btn.dataset.action, ctx);
                    setTimeout(function () {
                        tb.updateState(editor, toolbarEl);
                    }, 10);
                });
            });

        toolbarEl
            .querySelectorAll('.toolbar-color-picker')
            .forEach(function (picker) {
                RT.bindColorPicker(picker, editor);
            });

        var outsideClick = function (/** @type {MouseEvent} */ e) {
            toolbarEl.querySelectorAll('.toolbar-color-picker.is-open').forEach(function (p) {
                if (!p.contains(/** @type {Node} */ (e.target))) p.classList.remove('is-open');
            });
        };
        toolbarEl._rtAc = new AbortController();
        document.addEventListener('mousedown', outsideClick, { signal: toolbarEl._rtAc.signal });

        this.instances[id] = {
            editor: editor,
            wrapper: wrapper,
            toolbar: toolbarEl,
            statusbar: statusbar,
            textarea: textarea,
            uploadUrl: uploadUrl,
            uploadEnabled: uploadEnabled,
            bubble: bubble,
            tableControls: tableControls,
            ctx: ctx,
        };

        this.toolbarBuilder.updateState(editor, toolbarEl);
        textarea.value = editor.getHTML();
    }

    /** @param {HTMLElement} wrapper */
    _toggleFullscreen(wrapper) {
        var icon = /** @type {FluteRtNs} */ (window.FluteRichText).icon;
        var isFs = wrapper.classList.toggle('tiptap-fullscreen');
        var btn = wrapper.querySelector('[data-action="fullscreen"]');
        if (btn)
            btn.innerHTML = icon(isFs ? 'exit-fullscreen' : 'fullscreen');
    }

    /** @param {string} id */
    destroyInstance(id) {
        var inst = this.instances[id];
        if (!inst) return;
        try {
            inst.textarea.value = inst.editor.getHTML();
            if (inst.toolbar && inst.toolbar._rtAc) inst.toolbar._rtAc.abort();
            if (inst.tableControls) inst.tableControls.destroy();
            inst.bubble.destroy();
            inst.editor.destroy();
            this.toolbarBuilder.cleanupDropdowns(id);
            if (inst.wrapper && inst.wrapper.parentNode) inst.wrapper.remove();
            inst.textarea.style.display = '';
        } catch (e) {}
        delete this.instances[id];
    }

    /** @param {string | ParentNode | null} [container] */
    destroy(container) {
        try {
            if (container) {
                var el =
                    typeof container === 'string'
                        ? document.querySelector(container)
                        : container;
                if (el) {
                    var self = this;
                    el.querySelectorAll(
                        '[data-editor="richtext"]',
                    ).forEach(function (/** @type {Element} */ ta) {
                        if (ta.id && self.instances[ta.id])
                            self.destroyInstance(ta.id);
                    });
                }
            } else {
                var self2 = this;
                Object.keys(this.instances).forEach(function (id) {
                    self2.destroyInstance(id);
                });
            }
        } catch (e) {}
    }

    updateEditorsTheme() {}

    /** @param {ParentNode | null | undefined} container */
    saveContent(container) {
        if (!container) return;
        var self = this;
        /** @type {NodeListOf<FluteRtField>} */ (container
            .querySelectorAll('[data-editor="richtext"]'))
            .forEach(function (ta) {
                var inst = self.instances[ta.id];
                if (ta.id && inst) {
                    try {
                        var html = inst.editor.getHTML();
                        ta.value = html;
                        ta.setAttribute('data-editor-content', html);
                    } catch (e) {}
                }
            });
    }

    _setupThemeObserver() {
        var self = this;
        new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                if (
                    mutations[i].type === 'attributes' &&
                    mutations[i].attributeName === 'data-theme'
                ) {
                    self.updateEditorsTheme();
                    break;
                }
            }
        }).observe(document.documentElement, { attributes: true });
    }

    _setupEventListeners() {
        var self = this;

        document.addEventListener('DOMContentLoaded', function () {
            self.initialize();
        });

        document.addEventListener('htmx:configRequest', function (e) {
            var event = /** @type {CustomEvent<{ elt: Element, parameters: Record<string, string> }>} */ (e);
            var form = event.detail.elt.closest('form');
            if (form) {
                self.saveContent(form);
                /** @type {NodeListOf<FluteRtField>} */ (form.querySelectorAll(
                    '[data-editor="richtext"]',
                )).forEach(function (ta) {
                    if (ta.name && ta.form)
                        event.detail.parameters[ta.name] = ta.value;
                });
            }
        });

        document.addEventListener('htmx:beforeSwap', function (e) {
            var container = /** @type {CustomEvent<{ target: Element | null }>} */ (e).detail.target;
            if (container) {
                container
                    .querySelectorAll('[data-editor="richtext"]')
                    .forEach(function (ta) {
                        var inst = self.instances[ta.id];
                        if (ta.id && inst) {
                            try {
                                ta.setAttribute(
                                    'data-editor-content',
                                    inst.editor.getHTML(),
                                );
                                self.destroyInstance(ta.id);
                            } catch (e) {}
                        }
                    });
            }
        });

        document.addEventListener('htmx:afterSwap', function (e) {
            var swapTarget = /** @type {CustomEvent<{ target: Element | null }>} */ (e).detail.target;
            if (
                swapTarget &&
                typeof swapTarget.querySelectorAll === 'function'
            ) {
                var editors = /** @type {Element[]} */ ([]);
                if (
                    swapTarget.matches &&
                    swapTarget.matches('[data-editor="richtext"]')
                )
                    editors.push(swapTarget);
                editors = editors.concat(
                    Array.from(
                        swapTarget.querySelectorAll(
                            '[data-editor="richtext"]',
                        ),
                    ),
                );
                editors = Array.from(new Set(editors));
                if (editors.length > 0) {
                    self.initialize(editors);
                    editors.forEach(function (ta) {
                        var inst = self.instances[ta.id];
                        if (ta.id && inst) {
                            var saved = ta.getAttribute(
                                'data-editor-content',
                            );
                            if (saved) {
                                inst.editor.commands.setContent(saved);
                                ta.removeAttribute('data-editor-content');
                            }
                        }
                    });
                }
            }
        });

        document.addEventListener('submit', function (event) {
            self.saveContent(/** @type {HTMLFormElement} */ (event.target));
        });

        document.addEventListener('htmx:beforeRequest', function (e) {
            var event = /** @type {CustomEvent<{ elt: Element }>} */ (e);
            if (event.detail.elt.tagName === 'FORM')
                self.saveContent(event.detail.elt);
        });

        document.addEventListener('click', function (event) {
            var opener = /** @type {Element} */ (event.target).closest('[data-modal-open]');
            if (!opener) return;
            var modal = document.getElementById(
                opener.getAttribute('data-modal-open') || '',
            );
            if (modal)
                setTimeout(function () {
                    var eds = /** @type {HTMLElement} */ (modal).querySelectorAll(
                        '[data-editor="richtext"]',
                    );
                    if (eds.length) self.initialize(eds);
                }, 100);
        });

        var origShow = window.onModalShow || function () {};
        window.onModalShow = function (el) {
            origShow(el);
            setTimeout(function () {
                var e = el.querySelectorAll('[data-editor="richtext"]');
                if (e.length) self.initialize(e);
            }, 100);
        };

        var origHide = window.onModalHide || function () {};
        window.onModalHide = function (el) {
            self.saveContent(el);
            self.destroy(el);
            origHide(el);
        };
    }

    _setupEditorObserver() {
        var self = this;
        new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (added) {
                    if (added.nodeType === Node.ELEMENT_NODE) {
                        var node = /** @type {Element} */ (added);
                        var eds = /** @type {Element[]} */ ([]);
                        if (
                            node.matches &&
                            node.matches('[data-editor="richtext"]')
                        )
                            eds.push(node);
                        else if (typeof node.querySelectorAll === 'function')
                            eds = eds.concat(
                                Array.from(
                                    node.querySelectorAll(
                                        '[data-editor="richtext"]',
                                    ),
                                ),
                            );
                        if (eds.length)
                            self.initialize(Array.from(new Set(eds)));
                    }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }
}

window.fluteRichTextEditor = new FluteRichTextEditor();
})();
