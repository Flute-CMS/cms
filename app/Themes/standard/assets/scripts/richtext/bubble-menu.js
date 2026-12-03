// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    /** @param {string} href */
    function openLink(href) {
        if (/^(https?:|mailto:|tel:|\/|#)/i.test(href.trim())) window.open(href, '_blank', 'noopener');
    }

    /** @type {FluteRtNs} */ (window.FluteRichText).BubbleManager = /** @type {new () => FluteRtBubble} */ (/** @type {unknown} */ (class {
        constructor() {
            this.elements = {};
            this._cleanups = {};
            this._visible = {};
            this._wrapper = null;
            this._editor = null;
            this._modals = null;
        }

        /** @param {string} key @param {string} [fallback] */
        _t(key, fallback) {
            var i18n = /** @type {FluteRtNs | undefined} */ (window.FluteRichText)?.i18n;
            return (i18n && i18n[key]) || fallback || key;
        }

        /** @this {FluteRtBubble} @param {string} key @param {string} [fallback] */
        _h(key, fallback) {
            return /** @type {{ escapeHtml(s: string): string }} */ (window.FluteTheme).escapeHtml(this._t(key, fallback));
        }

        /** @this {FluteRtBubble} @param {HTMLElement} wrapper */
        createElements(wrapper) {
            var icon = /** @type {FluteRtNs} */ (window.FluteRichText).icon;
            this._wrapper = wrapper;

            this.elements.text = this._createTextBubble(wrapper, icon);
            this.elements.link = this._createLinkBubble(wrapper, icon);
            this.elements.image = this._createImageBubble(wrapper, icon);

            return this.elements;
        }

        /** @this {FluteRtBubble} @param {FluteRtEditor} editor @param {FluteRtModals} modals */
        bindEvents(editor, modals) {
            this._editor = editor;
            this._modals = modals;

            this._bindTextEvents(editor, modals);
            this._bindLinkEvents(editor, modals);
            this._bindImageEvents(editor, modals);

            // Prevent selection loss on mousedown for all bubble menus
            // — but allow Pickr widgets and inputs to capture focus / drag
            var self = this;
            /** @type {FluteRtBubbleType[]} */ (Object.keys(this.elements)).forEach(function (key) {
                var el = self.elements[key];
                if (el) el.addEventListener('mousedown', function (e) {
                    var t = /** @type {HTMLElement | null} */ (e.target);
                    if (t && (t.closest('.pcr-app') || t.closest('.rt-pickr-host') ||
                              t.tagName === 'INPUT' || t.tagName === 'TEXTAREA')) {
                        return;
                    }
                    e.preventDefault();
                });
            });

            var update = function () { self._updateBubbles(); };
            // Delayed update ensures DOM is fully synced (NodeView classes applied)
            var delayedUpdate = function () {
                update();
                requestAnimationFrame(update);
            };
            editor.on('selectionUpdate', delayedUpdate);
            editor.on('transaction', delayedUpdate);
        }

        /** @this {FluteRtBubble} */
        destroy() {
            var self = this;
            Object.keys(this._cleanups).forEach(function (key) {
                var cleanup = self._cleanups[key];
                if (typeof cleanup === 'function') cleanup();
            });
            this._cleanups = {};
            /** @type {FluteRtBubbleType[]} */ (Object.keys(this.elements)).forEach(function (key) {
                var el = self.elements[key];
                if (el && el.parentNode) el.remove();
            });
            this.elements = {};
            this._visible = {};
        }

        /** @param {string} className */
        _el(className) {
            var el = document.createElement('div');
            el.className = 'tiptap-bubble-menu ' + className;
            el.style.display = 'none';
            return el;
        }

        /** @this {FluteRtBubble} @param {HTMLElement} wrapper @param {FluteRtIconFn} icon */
        _createTextBubble(wrapper, icon) {
            var t = this._h.bind(this);
            var bubble = this._el('tiptap-bubble-text');
            bubble.innerHTML =
                '<div class="bubble-heading-dropdown">' +
                    '<button type="button" class="bubble-btn bubble-heading-toggle" data-tooltip="' + t('heading', 'Heading') + '">' +
                        '<span class="bubble-heading-label">' + t('paragraph', 'P') + '</span>' +
                        '<span class="bubble-heading-chevron">' + icon('chevron-down') + '</span>' +
                    '</button>' +
                    '<div class="bubble-heading-menu">' +
                        '<button type="button" class="bubble-heading-item" data-heading="p">' + icon('paragraph') + ' ' + t('paragraph', 'Paragraph') + '</button>' +
                        '<button type="button" class="bubble-heading-item" data-heading="1">' + icon('heading-1') + ' ' + t('heading_1', 'Heading 1') + '</button>' +
                        '<button type="button" class="bubble-heading-item" data-heading="2">' + icon('heading-2') + ' ' + t('heading_2', 'Heading 2') + '</button>' +
                        '<button type="button" class="bubble-heading-item" data-heading="3">' + icon('heading-3') + ' ' + t('heading_3', 'Heading 3') + '</button>' +
                    '</div>' +
                '</div>' +
                '<span class="bubble-sep"></span>' +
                '<button type="button" class="bubble-btn" data-cmd="bold" data-tooltip="' + t('bold', 'Bold') + '">' + icon('bold') + '</button>' +
                '<button type="button" class="bubble-btn" data-cmd="italic" data-tooltip="' + t('italic', 'Italic') + '">' + icon('italic') + '</button>' +
                '<button type="button" class="bubble-btn" data-cmd="underline" data-tooltip="' + t('underline', 'Underline') + '">' + icon('underline') + '</button>' +
                '<button type="button" class="bubble-btn" data-cmd="strike" data-tooltip="' + t('strikethrough', 'Strikethrough') + '">' + icon('strikethrough') + '</button>' +
                '<span class="bubble-sep"></span>' +
                this._colorDropdownHtml('color', t('text_color', 'Text color'), icon) +
                this._colorDropdownHtml('highlight', t('bg_color', 'Background'), icon) +
                '<button type="button" class="bubble-btn" data-cmd="code" data-tooltip="' + t('inline_code', 'Code') + '">' + icon('inline-code') + '</button>' +
                '<button type="button" class="bubble-btn" data-cmd="link" data-tooltip="' + t('link', 'Link') + '">' + icon('link') + '</button>' +
                '<span class="bubble-sep"></span>' +
                '<button type="button" class="bubble-btn" data-cmd="align-left" data-tooltip="' + t('align_left', 'Left') + '">' + icon('align-left') + '</button>' +
                '<button type="button" class="bubble-btn" data-cmd="align-center" data-tooltip="' + t('align_center', 'Center') + '">' + icon('align-center') + '</button>' +
                '<button type="button" class="bubble-btn" data-cmd="align-right" data-tooltip="' + t('align_right', 'Right') + '">' + icon('align-right') + '</button>';
            wrapper.appendChild(bubble);
            return bubble;
        }

        /** @this {FluteRtBubble} @param {string} mode @param {string} label @param {FluteRtIconFn} icon */
        _colorDropdownHtml(mode, label, icon) {
            var t = this._h.bind(this);
            var iconName = mode === 'highlight' ? 'highlight' : 'text-color';
            return '<div class="bubble-color-dropdown toolbar-color-picker" data-color-mode="' + mode + '">' +
                    '<button type="button" class="bubble-btn bubble-color-toggle" data-tooltip="' + label + '">' +
                        '<span class="bubble-color-icon">' + icon(iconName) + '</span>' +
                        '<span class="bubble-color-indicator" data-color-indicator></span>' +
                    '</button>' +
                    '<div class="bubble-color-menu">' +
                        '<div class="rt-pickr-host" data-pickr-host></div>' +
                        '<div class="rt-pickr-actions">' +
                            '<button type="button" class="rt-pickr-reset" data-color-reset>' +
                                icon('clear') + '<span>' + t('reset_color', 'Reset') + '</span>' +
                            '</button>' +
                        '</div>' +
                    '</div>' +
                '</div>';
        }

        /** @this {FluteRtBubble} @param {FluteRtEditor} editor @param {FluteRtModals} modals */
        _bindTextEvents(editor, modals) {
            var bubble = this.elements.text;
            if (!bubble) return;
            var textBubble = bubble;

            var headingToggle = bubble.querySelector('.bubble-heading-toggle');
            var headingMenu = bubble.querySelector('.bubble-heading-menu');
            if (headingToggle && headingMenu) {
                var toggleEl = headingToggle, menuEl = headingMenu;
                headingToggle.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    textBubble.querySelectorAll('.bubble-color-dropdown.is-open').forEach(function (dd) { dd.classList.remove('is-open'); });
                    menuEl.classList.toggle('is-open');
                });
                /** @type {NodeListOf<HTMLElement>} */ (headingMenu.querySelectorAll('[data-heading]')).forEach(function (item) {
                    item.addEventListener('click', function (e) {
                        e.preventDefault();
                        var h = item.dataset.heading || '';
                        if (h === 'p') {
                            editor.chain().focus().setParagraph().run();
                        } else {
                            editor.chain().focus().toggleHeading({ level: parseInt(h) }).run();
                        }
                        menuEl.classList.remove('is-open');
                    });
                });
                var outside = function (/** @type {MouseEvent} */ e) {
                    var target = /** @type {Node | null} */ (e.target);
                    if (!toggleEl.contains(target) && !menuEl.contains(target)) {
                        menuEl.classList.remove('is-open');
                    }
                };
                document.addEventListener('click', outside);
                this._cleanups.headingOutside = function () {
                    document.removeEventListener('click', outside);
                };
            }

            bubble.querySelectorAll('.bubble-color-dropdown').forEach(function (dd) {
                var RT = /** @type {FluteRtNs | undefined} */ (window.FluteRichText);
                if (RT && RT.bindColorPicker) {
                    RT.bindColorPicker(dd, editor);
                }
            });

            /** @type {NodeListOf<HTMLElement>} */ (bubble.querySelectorAll('[data-cmd]')).forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var cmd = btn.dataset.cmd;
                    switch (cmd) {
                        case 'bold': editor.chain().focus().toggleBold().run(); break;
                        case 'italic': editor.chain().focus().toggleItalic().run(); break;
                        case 'underline': editor.chain().focus().toggleUnderline().run(); break;
                        case 'strike': editor.chain().focus().toggleStrike().run(); break;
                        case 'code': editor.chain().focus().toggleCode().run(); break;
                        case 'link': modals.showLink(editor); break;
                        case 'align-left': editor.chain().focus().setTextAlign('left').run(); break;
                        case 'align-center': editor.chain().focus().setTextAlign('center').run(); break;
                        case 'align-right': editor.chain().focus().setTextAlign('right').run(); break;
                    }
                });
            });
        }

        /** @this {FluteRtBubble} */
        _updateTextState() {
            var editor = this._editor;
            var bubble = this.elements.text;
            if (!bubble || !editor) return;
            var ed = editor;

            var label = bubble.querySelector('.bubble-heading-label');
            if (label) {
                var t = this._t.bind(this);
                if (editor.isActive('heading', { level: 1 })) label.textContent = 'H1';
                else if (editor.isActive('heading', { level: 2 })) label.textContent = 'H2';
                else if (editor.isActive('heading', { level: 3 })) label.textContent = 'H3';
                else label.textContent = t('paragraph', 'P');
            }
            var headingMenu = bubble.querySelector('.bubble-heading-menu');
            if (headingMenu) {
                /** @type {NodeListOf<HTMLElement>} */ (headingMenu.querySelectorAll('[data-heading]')).forEach(function (item) {
                    var h = item.dataset.heading || '';
                    var active = h === 'p' ? !ed.isActive('heading') : ed.isActive('heading', { level: parseInt(h) });
                    item.classList.toggle('is-active', active);
                });
            }

            /** @type {Record<string, boolean | undefined>} */
            var states = {
                'bold': editor.isActive('bold'),
                'italic': editor.isActive('italic'),
                'underline': editor.isActive('underline'),
                'strike': editor.isActive('strike'),
                'code': editor.isActive('code'),
                'link': editor.isActive('link'),
                'align-left': editor.isActive({ textAlign: 'left' }),
                'align-center': editor.isActive({ textAlign: 'center' }),
                'align-right': editor.isActive({ textAlign: 'right' }),
            };

            /** @type {NodeListOf<HTMLElement>} */ (bubble.querySelectorAll('[data-cmd]')).forEach(function (btn) {
                btn.classList.toggle('is-active', !!states[btn.dataset.cmd || '']);
            });

            try {
                var colorAttr = editor.getAttributes('textStyle');
                var hlAttr = editor.getAttributes('highlight');
                var curColor = (colorAttr && colorAttr.color) || '';
                var curBg = (hlAttr && hlAttr.color) || '';
                /** @type {NodeListOf<HTMLElement>} */ (bubble.querySelectorAll('.bubble-color-dropdown')).forEach(function (dd) {
                    var mode = dd.dataset.colorMode;
                    var ind = /** @type {HTMLElement | null} */ (dd.querySelector('[data-color-indicator]'));
                    var val = mode === 'highlight' ? curBg : curColor;
                    if (ind) ind.style.backgroundColor = val || 'transparent';
                    dd.classList.toggle('has-color', !!val);
                });
            } catch (e) {}
        }

        /** @this {FluteRtBubble} @param {HTMLElement} wrapper @param {FluteRtIconFn} icon */
        _createLinkBubble(wrapper, icon) {
            var t = this._h.bind(this);
            var bubble = this._el('tiptap-bubble-link');
            bubble.innerHTML =
                '<span class="bubble-link-url" data-bubble-href></span>' +
                '<button type="button" class="bubble-btn" data-bubble="edit" data-tooltip="' + t('edit', 'Edit') + '">' + icon('pencil') + '</button>' +
                '<button type="button" class="bubble-btn" data-bubble="open" data-tooltip="' + t('open', 'Open') + '">' + icon('external-link') + '</button>' +
                '<button type="button" class="bubble-btn bubble-btn-danger" data-bubble="unlink" data-tooltip="' + t('remove', 'Remove') + '">' + icon('unlink') + '</button>';
            wrapper.appendChild(bubble);
            return bubble;
        }

        /** @this {FluteRtBubble} @param {FluteRtEditor} editor @param {FluteRtModals} modals */
        _bindLinkEvents(editor, modals) {
            var bubble = this.elements.link;
            if (!bubble) return;

            var urlEl = /** @type {HTMLElement | null} */ (bubble.querySelector('[data-bubble-href]'));
            if (urlEl) {
                var hrefEl = urlEl;
                urlEl.style.cursor = 'pointer';
                urlEl.addEventListener('click', function () {
                    var href = hrefEl.dataset.href;
                    if (href) openLink(href);
                });
            }

            /** @type {Element} */ (bubble.querySelector('[data-bubble="edit"]')).addEventListener('click', function () {
                if (modals) modals.showLink(editor);
            });
            /** @type {Element} */ (bubble.querySelector('[data-bubble="open"]')).addEventListener('click', function () {
                var attrs = editor.getAttributes('link');
                if (attrs.href) openLink(attrs.href);
            });
            /** @type {Element} */ (bubble.querySelector('[data-bubble="unlink"]')).addEventListener('click', function () {
                editor.chain().focus().unsetLink().run();
            });
        }

        /** @this {FluteRtBubble} */
        _updateLinkDisplay() {
            var editor = this._editor;
            var bubble = this.elements.link;
            if (!bubble || !editor) return;

            var urlEl = /** @type {HTMLElement | null} */ (bubble.querySelector('[data-bubble-href]'));
            if (!urlEl) return;
            var attrs = editor.getAttributes('link');
            var href = attrs.href || '';
            urlEl.textContent = href.length > 40 ? href.substring(0, 40) + '\u2026' : href;
            urlEl.setAttribute('data-tooltip', href);
            urlEl.dataset.href = href;
        }

        /** @this {FluteRtBubble} @param {HTMLElement} wrapper @param {FluteRtIconFn} icon */
        _createImageBubble(wrapper, icon) {
            var t = this._h.bind(this);
            var bubble = this._el('tiptap-bubble-image');
            bubble.innerHTML =
                '<button type="button" class="bubble-btn" data-size="small" data-tooltip="' + t('small', 'Small') + '">S</button>' +
                '<button type="button" class="bubble-btn" data-size="medium" data-tooltip="' + t('medium', 'Medium') + '">M</button>' +
                '<button type="button" class="bubble-btn" data-size="full" data-tooltip="' + t('full_width', 'Full width') + '">F</button>' +
                '<span class="bubble-sep"></span>' +
                '<button type="button" class="bubble-btn" data-img-align="left" data-tooltip="' + t('float_left', 'Float left') + '">' + icon('align-left') + '</button>' +
                '<button type="button" class="bubble-btn" data-img-align="center" data-tooltip="' + t('center', 'Center') + '">' + icon('align-center') + '</button>' +
                '<button type="button" class="bubble-btn" data-img-align="right" data-tooltip="' + t('float_right', 'Float right') + '">' + icon('align-right') + '</button>' +
                '<span class="bubble-sep"></span>' +
                '<button type="button" class="bubble-btn" data-bubble="alt" data-tooltip="' + t('alt_text', 'Alt text') + '">' + icon('pencil') + '</button>' +
                '<button type="button" class="bubble-btn bubble-btn-danger" data-bubble="delete" data-tooltip="' + t('delete', 'Delete') + '">' + icon('trash') + '</button>';
            wrapper.appendChild(bubble);
            return bubble;
        }

        /** @this {FluteRtBubble} @param {FluteRtEditor} editor @param {FluteRtModals} modals */
        _bindImageEvents(editor, modals) {
            var bubble = this.elements.image;
            var self = this;
            if (!bubble) return;

            // Size buttons: direct transaction to avoid focus() losing NodeSelection
            /** @type {NodeListOf<HTMLElement>} */ (bubble.querySelectorAll('[data-size]')).forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    try {
                        var ed = self._editor;
                        if (!ed) return;
                        var sel = ed.state.selection;
                        var node = sel.node;
                        var isNodeSel = node && node.type.name === 'image';
                        if (!isNodeSel && !ed.isActive('image')) return;

                        /** @type {Record<string, number | undefined>} */
                        var ratios = { small: 0.33, medium: 0.5, full: 1 };
                        var ratio = ratios[btn.dataset.size || ''] || 1;

                        var container = self._getImageContainer();
                        if (!container) return;
                        var parentEl = /** @type {HTMLElement | null} */ (container.parentElement);
                        if (!parentEl || !parentEl.offsetWidth) return;

                        var newWidth = Math.round(parentEl.offsetWidth * ratio);

                        if (isNodeSel && node) {
                            // Direct transaction preserves NodeSelection
                            var tr = ed.state.tr.setNodeMarkup(sel.from, undefined,
                                Object.assign({}, node.attrs, { width: newWidth }));
                            ed.view.dispatch(tr);
                        } else {
                            ed.commands.updateAttributes('image', { width: newWidth });
                        }
                    } catch (err) {
                        console.warn('Image size failed:', err);
                    }
                });
            });

            /** @type {NodeListOf<HTMLElement>} */ (bubble.querySelectorAll('[data-img-align]')).forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    try {
                        self._setImageParentAlign(self._editor, btn.dataset.imgAlign);
                    } catch (err) {
                        console.warn('Image align failed:', err);
                    }
                });
            });

            var altBtn = bubble.querySelector('[data-bubble="alt"]');
            if (altBtn) altBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (modals && self._editor) modals.showImageAlt(self._editor);
            });

            var delBtn = bubble.querySelector('[data-bubble="delete"]');
            if (delBtn) delBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var ed = self._editor;
                if (!ed) return;
                var sel = ed.state.selection;
                if (sel.node) {
                    ed.view.dispatch(ed.state.tr.delete(sel.from, sel.to));
                } else {
                    ed.chain().focus().deleteSelection().run();
                }
            });
        }

        /** @this {FluteRtBubble} @returns {Element | null} */
        _getImageContainer() {
            var ed = this._editor;
            if (!ed) return null;
            var view = ed.view;
            var sel = ed.state.selection;
            if (sel.node && sel.node.type.name === 'image') {
                try {
                    var dom = view.nodeDOM(sel.from);
                    if (dom) return /** @type {Element} */ (dom);
                } catch (e) {}
            }
            return view.dom.querySelector('.ProseMirror-selectednode') ||
                   view.dom.querySelector('[data-resize-container]');
        }

        /** @param {FluteRtEditor | null} editor @param {string | undefined} align */
        _setImageParentAlign(editor, align) {
            if (!editor) return;
            var state = editor.state;
            var sel = state.selection;
            var pos = sel.from;
            var resolved = state.doc.resolve(pos);

            for (var d = resolved.depth; d >= 0; d--) {
                var node = resolved.node(d);
                if (node.type.name === 'paragraph' || node.type.name === 'heading') {
                    var startPos = resolved.before(d);
                    var tr = state.tr.setNodeMarkup(startPos, undefined,
                        Object.assign({}, node.attrs, { textAlign: align }));
                    editor.view.dispatch(tr);
                    return;
                }
            }
        }
    }));

    (function () {
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var from = /** @type {Record<string, unknown>} */ (/** @type {{ prototype: object }} */ (RT.BubblePositionMixin).prototype);
        var to = /** @type {Record<string, unknown>} */ (RT.BubbleManager.prototype);
        Object.getOwnPropertyNames(from).forEach((key) => {
            if (key !== 'constructor') to[key] = from[key];
        });
    })();
})();
