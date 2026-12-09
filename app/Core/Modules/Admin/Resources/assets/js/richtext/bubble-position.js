// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    /**
     * Bubble visibility and FloatingUI placement. Copied onto BubbleManager by bubble-menu.js.
     *
     * @global
     */
    /** @type {FluteRtNs} */ (window.FluteRichText).BubblePositionMixin = class {
        /** @this {FluteRtBubble} */
        _updateBubbles() {
            var editor = this._editor;
            if (!editor || editor.isDestroyed) return;

            var sel = editor.state.selection;
            var isLink = editor.isActive('link');
            // TipTap v3 ResizableNodeView: isActive may fail, also check NodeSelection
            var isImage = editor.isActive('image') || !!(sel.node && sel.node.type.name === 'image');
            var hasTextSelection = !sel.empty;
            // CellSelection: prosemirror-tables sets $anchorCell on cell selections
            var isCellSelection = !!(sel.$anchorCell);

            // Priority: image > link (cursor on link, no selection) > text (text selection, not in cell selection)
            // Table controls are handled by TableControls overlay, not bubble
            var showImage = isImage;
            var showLink = isLink && !hasTextSelection && !isImage;
            var showText = hasTextSelection && !isCellSelection && !isImage;

            this._toggleBubble('text', showText);
            this._toggleBubble('link', showLink);
            this._toggleBubble('image', showImage);
        }

        /** @this {FluteRtBubble} @param {FluteRtBubbleType} type @param {boolean} show */
        _toggleBubble(type, show) {
            var el = this.elements[type];
            if (!el) return;

            if (show) {
                if (type === 'link') this._updateLinkDisplay();
                if (type === 'text') this._updateTextState();

                var ref = this._getRefElement(type);
                if (!ref) {
                    this._hideBubble(type);
                    return;
                }

                if (!this._isRefVisible(ref)) {
                    this._hideBubble(type);
                    return;
                }

                el.style.display = 'flex';
                this._startPositioning(type, ref);
                this._visible[type] = true;
            } else {
                this._hideBubble(type);
            }
        }

        /** @this {FluteRtBubble} @param {FluteRtBubbleType} type */
        _hideBubble(type) {
            var el = this.elements[type];
            if (!el) return;
            el.style.display = 'none';
            el.querySelectorAll('.bubble-color-dropdown.is-open, .toolbar-color-picker.is-open, .bubble-heading-menu.is-open').forEach(function (/** @type {Element} */ dd) {
                dd.classList.remove('is-open');
            });
            this._visible[type] = false;
            this._stopPositioning(type);
        }

        /**
         * @this {FluteRtBubble}
         * @param {FluteRtBubbleType} type
         * @returns {FluteAnchor | null}
         */
        _getRefElement(type) {
            var editor = this._editor;
            if (!editor) return null;
            var view = editor.view;
            var from = editor.state.selection.from;

            try {
                if (type === 'text') {
                    var sel = window.getSelection();
                    if (!sel || sel.isCollapsed || sel.rangeCount === 0) return null;
                    var range = sel.getRangeAt(0);
                    var rect = range.getBoundingClientRect();
                    if (rect.width === 0 && rect.height === 0) return null;
                    // Live rect: the bubble follows the selection while the page or the content area scrolls.
                    return { contextElement: view.dom, getBoundingClientRect: function () { return range.getBoundingClientRect(); } };
                }
                if (type === 'link') {
                    var domAtPos = view.domAtPos(from);
                    var node = /** @type {Element | null} */ (domAtPos.node);
                    if (node && node.nodeType === 3) node = node.parentElement;
                    return node ? node.closest('a') : null;
                }
                if (type === 'image') {
                    var imgSel = editor.state.selection;
                    if (imgSel.node && imgSel.node.type.name === 'image') {
                        try {
                            var nodeDom = view.nodeDOM(imgSel.from);
                            if (nodeDom) return /** @type {Element} */ (nodeDom);
                        } catch (e2) {}
                    }
                    var selected = view.dom.querySelector('.ProseMirror-selectednode');
                    if (selected) return selected;
                    var domAtPos2 = view.domAtPos(from);
                    var node2 = /** @type {Element | null} */ (domAtPos2.node);
                    if (node2 && node2.nodeType === 3) node2 = node2.parentElement;
                    return node2 ? (node2.closest('[data-resize-container]') || node2.closest('img')) : null;
                }
            } catch (e) {}
            return null;
        }

        /**
         * The visible part of the content area below the editor's toolbar and the page's sticky header
         * (--shell-sticky-top): a bubble never covers either.
         *
         * @this {FluteRtBubble}
         * @returns {{ x: number, y: number, width: number, height: number } | null}
         */
        _boundary() {
            var w = this._wrapper;
            var contentArea = w ? w.querySelector('.tiptap-content-area') : null;
            if (!w || !contentArea) return null;
            var r = contentArea.getBoundingClientRect();
            var toolbar = w.querySelector('.tiptap-toolbar');
            var header = parseFloat(getComputedStyle(w).getPropertyValue('--shell-sticky-top')) || 0;
            var top = Math.max(r.top, header, toolbar ? toolbar.getBoundingClientRect().bottom : 0);
            return { x: r.left, y: top, width: r.width, height: Math.max(0, r.bottom - top) };
        }

        /** @this {FluteRtBubble} @param {FluteAnchor | null} refEl */
        _isRefVisible(refEl) {
            var b = this._boundary();
            if (!b || !refEl) return false;
            var refRect = refEl.getBoundingClientRect();
            return refRect.bottom > b.y && refRect.top < b.y + b.height;
        }

        /** @this {FluteRtBubble} @param {FluteRtBubbleType} type @param {FluteAnchor} refEl */
        _startPositioning(type, refEl) {
            this._stopPositioning(type);

            var el = /** @type {HTMLElement} */ (this.elements[type]);
            if (!el || !refEl) return;

            var FUI = window.FloatingUIDOM;
            if (!FUI) return;
            var fui = FUI;

            var placement = type === 'link' ? 'bottom' : 'top';
            var self = this;

            var updatePosition = function () {
                if (!self._isRefVisible(refEl)) {
                    el.style.display = 'none';
                    return;
                }
                el.style.display = 'flex';

                /** @type {FluteFloatingBoundary} */
                var boundary = self._boundary() || 'clippingAncestors';
                fui.computePosition(refEl, el, {
                    placement: placement,
                    strategy: 'absolute',
                    middleware: [
                        fui.offset(8),
                        fui.flip({ boundary: boundary, padding: 4, fallbackPlacements: ['top', 'bottom'] }),
                        // crossAxis: a selection taller than the area still keeps the bubble inside it.
                        fui.shift({ boundary: boundary, padding: 8, crossAxis: true }),
                    ],
                }).then(function (data) {
                    Object.assign(el.style, {
                        left: Math.round(data.x) + 'px',
                        top: Math.round(data.y) + 'px',
                    });
                });
            };

            this._cleanups[type] = FUI.autoUpdate(refEl, el, updatePosition, {
                ancestorScroll: true,
                ancestorResize: true,
                elementResize: true,
            });
        }

        /** @this {FluteRtBubble} @param {FluteRtBubbleType} type */
        _stopPositioning(type) {
            var cleanup = this._cleanups[type];
            if (typeof cleanup === 'function') {
                cleanup();
                delete this._cleanups[type];
            }
        }
    };
})();
