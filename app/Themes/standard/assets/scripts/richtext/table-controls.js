// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    /** Grips, add buttons and a context menu drawn over the editor's tables. */
    /** @type {FluteRtNs} */ (window.FluteRichText).TableControls = /** @type {new (editor: FluteRtEditor, wrapper: HTMLElement) => FluteRtTableControls} */ (/** @type {unknown} */ (class {
        /** @param {FluteRtEditor} editor @param {HTMLElement} wrapper */
        constructor(editor, wrapper) {
            var self = /** @type {FluteRtTableControls} */ (/** @type {unknown} */ (this));
            this.editor = editor;
            this.wrapper = wrapper;
            this.contentArea = wrapper.querySelector('.tiptap-content-area');
            this._overlay = null;
            this._contextMenu = null;
            this._gripDropdown = null;
            this._visible = false;
            this._hoverTW = null;
            this._selTW = null;

            this._boundUpdate = self._scheduleUpdate.bind(self);
            this._boundHideMenus = self._onGlobalDown.bind(self);
            this._boundCtxMenu = self._onContextMenu.bind(self);
            this._boundMouseMove = self._onMouseMove.bind(self);
            this._boundMouseLeave = self._onMouseLeave.bind(self);
            this._boundScroll = self._scheduleUpdate.bind(self);
            this._boundKeydown = self._onKeydown.bind(self);

            self._createOverlay();
            self._bindEvents();
            self._scheduleUpdate();
        }

        /** @param {string} key @param {string} [fallback] */
        _t(key, fallback) {
            var i18n = /** @type {FluteRtNs | undefined} */ (window.FluteRichText)?.i18n;
            return (i18n && i18n[key]) || fallback || key;
        }

        /** @this {FluteRtTableControls} */
        _selectionTW() {
            try {
                var state = this.editor.state;
                var sel = state.selection;
                var pos = sel.$from || sel.$anchor;
                if (!pos) return null;
                var dom = this.editor.view.domAtPos(pos.pos);
                var node = /** @type {Element | null} */ (dom.node);
                if (node && node.nodeType === 3) node = node.parentElement;
                return node ? node.closest('.tableWrapper') : null;
            } catch (e) {
                return null;
            }
        }

        /** @this {FluteRtTableControls} */
        _activeTW() {
            return this._selectionTW() || this._hoverTW || null;
        }

        /** @this {FluteRtTableControls} */
        _createOverlay() {
            var el = document.createElement('div');
            el.className = 'table-controls-overlay';
            var target = this.contentArea || this.wrapper;
            target.appendChild(el);
            this._overlay = el;
        }

        /** @this {FluteRtTableControls} */
        _bindEvents() {
            this.editor.on('update', this._boundUpdate);
            this.editor.on('selectionUpdate', this._boundUpdate);

            var area = this.contentArea;
            if (area) {
                area.addEventListener('mousemove', this._boundMouseMove);
                area.addEventListener('mouseleave', this._boundMouseLeave);
            }

            var pm = /** @type {HTMLElement | null} */ (this.wrapper.querySelector('.ProseMirror'));
            if (pm) {
                pm.addEventListener('contextmenu', this._boundCtxMenu);
            }

            if (this.contentArea) {
                this.contentArea.addEventListener('scroll', this._boundScroll);
            }

            document.addEventListener('mousedown', this._boundHideMenus);
            document.addEventListener('keydown', this._boundKeydown);
        }

        /** @this {FluteRtTableControls} @param {MouseEvent} e */
        _onMouseMove(e) {
            clearTimeout(this._leaveTimer);

            var target = /** @type {Element} */ (e.target);

            if (this._overlay && this._overlay.contains(target)) return;
            if (this._gripDropdown && this._gripDropdown.contains(target)) return;
            if (this._contextMenu && this._contextMenu.contains(target)) return;

            var tw = target.closest && target.closest('.tableWrapper');
            if (tw !== this._hoverTW) {
                this._hoverTW = tw || null;
                this._doUpdate();
            }
        }

        /** @this {FluteRtTableControls} */
        _onMouseLeave() {
            var self = this;
            clearTimeout(this._leaveTimer);
            this._leaveTimer = setTimeout(function () {
                self._hoverTW = null;
                self._doUpdate();
            }, 150);
        }

        /** @this {FluteRtTableControls} @param {MouseEvent} e */
        _onGlobalDown(e) {
            var target = /** @type {Element} */ (e.target);
            if (this._contextMenu && !this._contextMenu.contains(target)) {
                this._hideContextMenu();
            }
            if (this._gripDropdown && !this._gripDropdown.contains(target)) {
                // Check if click is on a grip button itself (will open new dropdown)
                var isGrip = target.closest && (
                    target.closest('.table-ctrl-col-grip') ||
                    target.closest('.table-ctrl-row-grip')
                );
                if (!isGrip) {
                    this._hideGripDropdown();
                }
            }
        }

        /** @this {FluteRtTableControls} @param {KeyboardEvent} e */
        _onKeydown(e) {
            if (e.key === 'Escape') {
                this._hideContextMenu();
                this._hideGripDropdown();
            }
        }

        // Debounced via rAF so selection+hover don't double-paint.
        /** @this {FluteRtTableControls} */
        _scheduleUpdate() {
            if (this._raf) return;
            var self = this;
            this._raf = requestAnimationFrame(function () {
                self._raf = null;
                self._doUpdate();
            });
        }

        /** @this {FluteRtTableControls} */
        _doUpdate() {
            if (!this._overlay) return;
            this._overlay.innerHTML = '';

            var tw = this._activeTW();
            if (!tw) {
                this._overlay.style.display = 'none';
                this._visible = false;
                return;
            }

            var table = tw.querySelector('table');
            if (!table) {
                this._overlay.style.display = 'none';
                this._visible = false;
                return;
            }

            var refEl = this.contentArea || this.wrapper;
            var refRect = refEl.getBoundingClientRect();
            var tRect = table.getBoundingClientRect();

            var pad = 4;
            var addBtnW = 22;
            var addBtnH = 24;
            var gripH = 16;
            var gripW = 16;

            var oLeft = tRect.left - refRect.left + refEl.scrollLeft - gripW;
            var oTop  = tRect.top  - refRect.top  + refEl.scrollTop  - gripH;
            var oWidth  = gripW + tRect.width + pad + addBtnW;
            var oHeight = gripH + tRect.height + pad + addBtnH;

            var ov = this._overlay;
            ov.style.display = 'block';
            ov.style.left   = oLeft + 'px';
            ov.style.top    = oTop  + 'px';
            ov.style.width  = oWidth + 'px';
            ov.style.height = oHeight + 'px';

            this._renderColumnGrips(table, tRect, gripW, gripH);
            this._renderRowGrips(table, tRect, gripW, gripH);
            this._renderAddColumnBtn(table, tRect, gripW, gripH, pad);
            this._renderAddRowBtn(table, tRect, gripW, gripH, pad);

            this._visible = true;
        }

        /** @this {FluteRtTableControls} @param {HTMLTableElement} table @param {DOMRect} tRect @param {number} gW @param {number} gH */
        _renderColumnGrips(table, tRect, gW, gH) {
            var self = this;
            var firstRow = table.querySelector('tr');
            if (!firstRow) return;

            var cells = firstRow.querySelectorAll('th, td');
            cells.forEach(function (cell, idx) {
                var cRect = cell.getBoundingClientRect();
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'table-ctrl-col-grip';
                btn.style.left   = (gW + cRect.left - tRect.left) + 'px';
                btn.style.top    = '0';
                btn.style.width  = cRect.width + 'px';
                btn.style.height = gH + 'px';
                btn.innerHTML = '<svg viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/></svg>';

                btn.addEventListener('mousedown', function (e) { e.preventDefault(); e.stopPropagation(); });
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    self._focusCellAt(cell);
                    self._showColumnDropdown(btn, cell);
                });

                /** @type {HTMLElement} */ (self._overlay).appendChild(btn);
            });
        }

        /** @this {FluteRtTableControls} @param {HTMLTableElement} table @param {DOMRect} tRect @param {number} gW @param {number} gH */
        _renderRowGrips(table, tRect, gW, gH) {
            var self = this;
            var rows = table.querySelectorAll('tr');
            rows.forEach(function (row, idx) {
                var rRect = row.getBoundingClientRect();
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'table-ctrl-row-grip';
                btn.style.left   = '0';
                btn.style.top    = (gH + rRect.top - tRect.top) + 'px';
                btn.style.width  = gW + 'px';
                btn.style.height = rRect.height + 'px';
                btn.innerHTML = '<svg viewBox="0 0 16 16" fill="currentColor"><circle cx="8" cy="5" r="1.5"/><circle cx="8" cy="11" r="1.5"/></svg>';

                btn.addEventListener('mousedown', function (e) { e.preventDefault(); e.stopPropagation(); });
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var firstCell = row.querySelector('td, th');
                    if (firstCell) self._focusCellAt(firstCell);
                    self._showRowDropdown(btn, row);
                });

                /** @type {HTMLElement} */ (self._overlay).appendChild(btn);
            });
        }

        /** @this {FluteRtTableControls} @param {HTMLTableElement} table @param {DOMRect} tRect @param {number} gW @param {number} gH @param {number} pad */
        _renderAddColumnBtn(table, tRect, gW, gH, pad) {
            var self = this;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'table-ctrl table-ctrl-add-col';
            btn.setAttribute('data-tooltip', this._t('add_column', 'Add column'));
            btn.innerHTML = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="3" x2="8" y2="13"/><line x1="3" y1="8" x2="13" y2="8"/></svg>';

            btn.style.left   = (gW + tRect.width + pad) + 'px';
            btn.style.top    = gH + 'px';
            btn.style.height = tRect.height + 'px';
            btn.style.width  = '20px';

            btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                self._focusLastCell(table, 'col');
                setTimeout(function () {
                    self.editor.chain().focus().addColumnAfter().run();
                }, 0);
            });

            /** @type {HTMLElement} */ (this._overlay).appendChild(btn);
        }

        /** @this {FluteRtTableControls} @param {HTMLTableElement} table @param {DOMRect} tRect @param {number} gW @param {number} gH @param {number} pad */
        _renderAddRowBtn(table, tRect, gW, gH, pad) {
            var self = this;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'table-ctrl table-ctrl-add-row';
            btn.setAttribute('data-tooltip', this._t('add_row', 'Add row'));
            btn.innerHTML = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="3" x2="8" y2="13"/><line x1="3" y1="8" x2="13" y2="8"/></svg>';

            btn.style.left   = gW + 'px';
            btn.style.top    = (gH + tRect.height + pad) + 'px';
            btn.style.width  = tRect.width + 'px';
            btn.style.height = '22px';

            btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                self._focusLastCell(table, 'row');
                setTimeout(function () {
                    self.editor.chain().focus().addRowAfter().run();
                }, 0);
            });

            /** @type {HTMLElement} */ (this._overlay).appendChild(btn);
        }

        /** @this {FluteRtTableControls} */
        destroy() {
            if (this._raf) cancelAnimationFrame(this._raf);
            clearTimeout(this._leaveTimer);
            this._hideContextMenu();
            this._hideGripDropdown();

            this.editor.off('update', this._boundUpdate);
            this.editor.off('selectionUpdate', this._boundUpdate);

            var area = this.contentArea;
            if (area) {
                area.removeEventListener('mousemove', this._boundMouseMove);
                area.removeEventListener('mouseleave', this._boundMouseLeave);
                area.removeEventListener('scroll', this._boundScroll);
            }

            var pm = /** @type {HTMLElement | null} */ (this.wrapper.querySelector('.ProseMirror'));
            if (pm) {
                pm.removeEventListener('contextmenu', this._boundCtxMenu);
            }

            document.removeEventListener('mousedown', this._boundHideMenus);
            document.removeEventListener('keydown', this._boundKeydown);

            if (this._overlay && this._overlay.parentNode) {
                this._overlay.remove();
            }
            this._overlay = null;
        }
    }));

    (function () {
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var from = /** @type {Record<string, unknown>} */ (/** @type {{ prototype: object }} */ (RT.TableMenusMixin).prototype);
        var to = /** @type {Record<string, unknown>} */ (/** @type {{ prototype: object }} */ (RT.TableControls).prototype);
        Object.getOwnPropertyNames(from).forEach((key) => {
            if (key !== 'constructor') to[key] = from[key];
        });
    })();
})();
