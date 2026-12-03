// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    /**
     * Grip dropdowns and the cell context menu. Copied onto TableControls by table-controls.js.
     *
     * @global
     */
    /** @type {FluteRtNs} */ (window.FluteRichText).TableMenusMixin = class {
        /** @this {FluteRtTableControls} @param {HTMLElement} gripBtn @param {Element} cell */
        _showColumnDropdown(gripBtn, cell) {
            this._hideGripDropdown();
            this._hideContextMenu();

            var self = this;
            var t = this._t.bind(this);

            /** @type {FluteRtTableAction[]} */
            var actions = [
                { label: t('insert_left', 'Insert left'), cmd: 'addColumnBefore' },
                { label: t('insert_right', 'Insert right'), cmd: 'addColumnAfter' },
                { type: 'separator' },
                { label: t('toggle_header_col', 'Toggle header column'), cmd: 'toggleHeaderColumn' },
                { type: 'separator' },
                { label: t('delete_column', 'Delete column'), cmd: 'deleteColumn', danger: true },
            ];

            this._gripDropdown = this._buildDropdown(actions, gripBtn);
        }

        /** @this {FluteRtTableControls} @param {HTMLElement} gripBtn @param {Element} row */
        _showRowDropdown(gripBtn, row) {
            this._hideGripDropdown();
            this._hideContextMenu();

            var self = this;
            var t = this._t.bind(this);

            /** @type {FluteRtTableAction[]} */
            var actions = [
                { label: t('insert_above', 'Insert above'), cmd: 'addRowBefore' },
                { label: t('insert_below', 'Insert below'), cmd: 'addRowAfter' },
                { type: 'separator' },
                { label: t('toggle_header_row', 'Toggle header row'), cmd: 'toggleHeaderRow' },
                { type: 'separator' },
                { label: t('delete_row', 'Delete row'), cmd: 'deleteRow', danger: true },
            ];

            this._gripDropdown = this._buildDropdown(actions, gripBtn);
        }

        /** @this {FluteRtTableControls} @param {FluteRtTableAction[]} actions @param {HTMLElement} anchorBtn */
        _buildDropdown(actions, anchorBtn) {
            var self = this;
            var menu = document.createElement('div');
            menu.className = 'table-context-menu';

            actions.forEach(function (action) {
                if (action.type === 'separator') {
                    var sep = document.createElement('div');
                    sep.className = 'table-ctx-sep';
                    menu.appendChild(sep);
                    return;
                }

                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'table-ctx-item' + (action.danger ? ' table-ctx-danger' : '');
                btn.textContent = action.label || '';

                btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var chain = self.editor.chain().focus();
                    var cmd = action.cmd;
                    if (cmd && typeof chain[cmd] === 'function') {
                        chain[cmd]().run();
                    }
                    self._hideGripDropdown();
                });

                menu.appendChild(btn);
            });

            document.body.appendChild(menu);

            var aRect = anchorBtn.getBoundingClientRect();
            requestAnimationFrame(function () {
                if (!menu.parentNode) return;
                var mRect = menu.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;

                var left = aRect.left;
                var top = aRect.bottom + 4;

                if (left + mRect.width > vw - 8) left = vw - mRect.width - 8;
                if (top + mRect.height > vh - 8) top = aRect.top - mRect.height - 4;
                if (left < 8) left = 8;
                if (top < 8) top = 8;

                menu.style.left = left + 'px';
                menu.style.top  = top + 'px';
            });

            return menu;
        }

        /** @this {FluteRtTableControls} */
        _hideGripDropdown() {
            if (!this._gripDropdown) return;
            this._gripDropdown.remove();
            this._gripDropdown = null;
        }

        /** @this {FluteRtTableControls} @param {Element} cell */
        _focusCellAt(cell) {
            try {
                var pos = this.editor.view.posAtDOM(cell, 0);
                if (pos != null) {
                    this.editor.chain().focus().setTextSelection(pos).run();
                }
            } catch (e) { /* ignore */ }
        }

        /** @this {FluteRtTableControls} @param {HTMLTableElement} table @param {'row' | 'col'} direction */
        _focusLastCell(table, direction) {
            var rows = table.querySelectorAll('tr');
            if (!rows.length) return;
            var cell;
            if (direction === 'row') {
                cell = rows[rows.length - 1].querySelector('td, th');
            } else {
                var lastRow = rows[rows.length - 1];
                var cells = lastRow.querySelectorAll('td, th');
                cell = cells[cells.length - 1];
            }
            if (cell) this._focusCellAt(cell);
        }

        /** @this {FluteRtTableControls} @param {MouseEvent} e */
        _onContextMenu(e) {
            var target = /** @type {Element} */ (e.target);
            var cell = target.closest && target.closest('td, th');
            if (!cell) return;
            if (!cell.closest('.tableWrapper')) return;

            e.preventDefault();
            e.stopPropagation();
            this._focusCellAt(cell);
            this._hideGripDropdown();
            this._showContextMenu(e.clientX, e.clientY);
        }

        /** @this {FluteRtTableControls} @param {number} x @param {number} y */
        _showContextMenu(x, y) {
            this._hideContextMenu();

            var self = this;
            var t = this._t.bind(this);
            var menu = document.createElement('div');
            menu.className = 'table-context-menu';

            /** @type {FluteRtTableAction[]} */
            var actions = [
                { label: t('insert_left', 'Insert left'), cmd: 'addColumnBefore' },
                { label: t('insert_right', 'Insert right'), cmd: 'addColumnAfter' },
                { label: t('insert_above', 'Insert above'), cmd: 'addRowBefore' },
                { label: t('insert_below', 'Insert below'), cmd: 'addRowAfter' },
                { type: 'separator' },
                { label: t('delete_column', 'Delete column'), cmd: 'deleteColumn', danger: true },
                { label: t('delete_row', 'Delete row'), cmd: 'deleteRow', danger: true },
                { type: 'separator' },
                { label: t('merge_cells', 'Merge cells'), cmd: 'mergeCells' },
                { label: t('toggle_header_row', 'Toggle header row'), cmd: 'toggleHeaderRow' },
                { label: t('toggle_header_col', 'Toggle header column'), cmd: 'toggleHeaderColumn' },
                { type: 'separator' },
                { label: t('delete_table', 'Delete table'), cmd: 'deleteTable', danger: true },
            ];

            actions.forEach(function (action) {
                if (action.type === 'separator') {
                    var sep = document.createElement('div');
                    sep.className = 'table-ctx-sep';
                    menu.appendChild(sep);
                    return;
                }

                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'table-ctx-item' + (action.danger ? ' table-ctx-danger' : '');
                btn.textContent = action.label || '';

                btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var chain = self.editor.chain().focus();
                    var cmd = action.cmd;
                    if (cmd && typeof chain[cmd] === 'function') {
                        chain[cmd]().run();
                    }
                    self._hideContextMenu();
                });

                menu.appendChild(btn);
            });

            document.body.appendChild(menu);
            this._contextMenu = menu;

            requestAnimationFrame(function () {
                if (!self._contextMenu) return;
                var rect = menu.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;
                var left = x, top = y;
                if (left + rect.width > vw - 8)  left = vw - rect.width - 8;
                if (top + rect.height > vh - 8)  top  = vh - rect.height - 8;
                if (left < 8) left = 8;
                if (top  < 8) top  = 8;
                menu.style.left = left + 'px';
                menu.style.top  = top + 'px';
            });
        }

        /** @this {FluteRtTableControls} */
        _hideContextMenu() {
            if (!this._contextMenu) return;
            this._contextMenu.remove();
            this._contextMenu = null;
        }
    };
})();
