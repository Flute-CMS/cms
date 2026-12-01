// @ts-check
/**
 * Admin tables runtime — the admin's own view of a table: column widths (drag the right edge of a header cell,
 * double-click to reset) and hidden columns (the "Columns" menu of the toolbar).
 * Both live in this browser (localStorage), per table id and column key; desktop only, the phone layout is cards.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));
    var STORE_KEY = 'flute.admin.table-widths';
    var HIDDEN_KEY = 'flute.admin.table-columns';
    var MIN = 64;

    /** @returns {Record<string, string[]>} */
    function readHidden() {
        try {
            var parsed = JSON.parse(global.localStorage.getItem(HIDDEN_KEY) || '{}');
            return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
        } catch (e) {
            return {};
        }
    }

    /** One sheet in <head> hides the columns, so a reloaded table fragment arrives already hidden. */
    function paintHidden() {
        var hidden = readHidden();
        var sheet = doc.getElementById('flute-table-columns');
        if (!sheet) {
            sheet = doc.createElement('style');
            sheet.id = 'flute-table-columns';
            doc.head.appendChild(sheet);
        }
        /** @type {string[]} */
        var rules = [];
        Object.keys(hidden).forEach(function (table) {
            (Array.isArray(hidden[table]) ? hidden[table] : []).forEach(function (column) {
                rules.push('[data-flute-component="' + CSS.escape(table) + '"] :is(th, td)[data-col="' + CSS.escape(String(column)) + '"]');
            });
        });
        sheet.textContent = rules.length ? '@media (min-width: 641px) {' + rules.join(',') + '{display:none}}' : '';
        doc.querySelectorAll('[data-flute-col-toggle]').forEach(function (item) {
            var off = (hidden[tableId(item)] || []).indexOf(item.getAttribute('data-flute-col-toggle') || '') !== -1;
            item.setAttribute('aria-checked', off ? 'false' : 'true');
        });
    }

    /** @param {string} table @param {string[]|null} columns */
    function rememberHidden(table, columns) {
        var hidden = readHidden();
        if (columns && columns.length) {
            hidden[table] = columns;
        } else {
            delete hidden[table];
        }
        try {
            global.localStorage.setItem(HIDDEN_KEY, JSON.stringify(hidden));
        } catch (e) {
            // Private mode or a full store: nothing to keep.
        }
        paintHidden();
        ns.measureTables();
    }

    /** @returns {Record<string, Record<string, number>>} */
    function read() {
        try {
            var parsed = JSON.parse(global.localStorage.getItem(STORE_KEY) || '{}');
            return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
        } catch (e) {
            return {};
        }
    }

    /** @param {string} table @param {string} column @param {number|null} width */
    function remember(table, column, width) {
        var store = read();
        var widths = store[table] || {};
        if (width === null) {
            delete widths[column];
        } else {
            widths[column] = Math.round(width);
        }
        if (Object.keys(widths).length) {
            store[table] = widths;
        } else {
            delete store[table];
        }
        try {
            global.localStorage.setItem(STORE_KEY, JSON.stringify(store));
        } catch (e) {
            // Private mode or a full store: the width holds until the page reloads.
        }
    }

    /** @param {Element} th */
    function tableId(th) {
        var host = th.closest('[data-flute-component]');
        return host ? host.getAttribute('data-flute-component') || '' : '';
    }

    function desktop() {
        return global.matchMedia('(min-width: 641px) and (pointer: fine)').matches;
    }

    function enhance() {
        paintHidden();
        if (!desktop()) {
            return;
        }
        var store = read();
        doc.querySelectorAll('.flute-table__th[data-col]').forEach(function (cell) {
            var th = /** @type {HTMLElement} */ (cell);
            if (th.querySelector('[data-flute-col-resize]') || th.closest('.flute-expansion__content')) {
                return;
            }
            var handle = doc.createElement('span');
            handle.className = 'flute-table__resize';
            handle.setAttribute('data-flute-col-resize', '');
            handle.setAttribute('aria-hidden', 'true');
            th.appendChild(handle);

            // A double click goes back to the width the server gave the column, if any.
            th.setAttribute('data-col-width', th.style.width);
            var saved = (store[tableId(th)] || {})[th.getAttribute('data-col') || ''];
            if (typeof saved === 'number' && saved >= MIN) {
                th.style.width = saved + 'px';
                th.style.minWidth = saved + 'px';
            }
        });
        ns.measureTables();
    }

    /** @param {Event} e */
    function handleOf(e) {
        var hit = /** @type {Element|null} */ (e.target);
        return /** @type {HTMLElement|null} */ (hit && hit.closest ? hit.closest('[data-flute-col-resize]') : null);
    }

    ns.initResize = function () {
        doc.addEventListener('pointerdown', function (e) {
            var handle = handleOf(e);
            var th = handle && /** @type {HTMLElement|null} */ (handle.closest('.flute-table__th'));
            if (!handle || !th || e.button !== 0) {
                return;
            }
            e.preventDefault();
            var startX = e.clientX;
            var startWidth = th.getBoundingClientRect().width;
            var width = startWidth;
            handle.setPointerCapture(e.pointerId);
            handle.classList.add('is-dragging');

            /** @param {PointerEvent} move */
            function onMove(move) {
                width = Math.max(MIN, startWidth + move.clientX - startX);
                /** @type {HTMLElement} */ (th).style.width = width + 'px';
                /** @type {HTMLElement} */ (th).style.minWidth = width + 'px';
            }
            function onUp() {
                /** @type {HTMLElement} */ (handle).removeEventListener('pointermove', onMove);
                /** @type {HTMLElement} */ (handle).classList.remove('is-dragging');
                if (Math.abs(width - startWidth) >= 1) {
                    // What the table agreed to, which can be wider than asked when the content does not shrink.
                    width = /** @type {HTMLElement} */ (th).getBoundingClientRect().width;
                    remember(tableId(/** @type {HTMLElement} */ (th)), /** @type {HTMLElement} */ (th).getAttribute('data-col') || '', width);
                }
                ns.measureTables();
            }
            handle.addEventListener('pointermove', onMove);
            handle.addEventListener('pointerup', onUp, { once: true });
            handle.addEventListener('pointercancel', onUp, { once: true });
        });
        // The handle sits over a sortable header: a drag must not end as a sort click.
        doc.addEventListener('click', function (e) {
            if (handleOf(e)) {
                e.preventDefault();
                e.stopPropagation();
            }
        }, true);
        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var toggle = hit && hit.closest ? hit.closest('[data-flute-col-toggle]') : null;
            var reset = hit && hit.closest ? hit.closest('[data-flute-col-reset]') : null;
            var table = tableId(toggle || reset || doc.body);
            if (toggle && table) {
                var column = toggle.getAttribute('data-flute-col-toggle') || '';
                var hidden = (readHidden()[table] || []).filter(function (key) { return key !== column; });
                if (toggle.getAttribute('aria-checked') === 'true') {
                    hidden.push(column);
                }
                rememberHidden(table, hidden);
            } else if (reset && table) {
                var widths = read();
                delete widths[table];
                try {
                    global.localStorage.setItem(STORE_KEY, JSON.stringify(widths));
                } catch (err) {
                    // Nothing was kept, so nothing to drop.
                }
                doc.querySelectorAll('[data-flute-component="' + CSS.escape(table) + '"] .flute-table__th[data-col]').forEach(function (cell) {
                    var th = /** @type {HTMLElement} */ (cell);
                    th.style.width = th.getAttribute('data-col-width') || '';
                    th.style.minWidth = '';
                });
                rememberHidden(table, null);
            }
        });
        doc.addEventListener('dblclick', function (e) {
            var handle = handleOf(e);
            var th = handle && /** @type {HTMLElement|null} */ (handle.closest('.flute-table__th'));
            if (!th) {
                return;
            }
            th.style.width = th.getAttribute('data-col-width') || '';
            th.style.minWidth = '';
            remember(tableId(th), th.getAttribute('data-col') || '', null);
            ns.measureTables();
        });
        doc.body.addEventListener('flute:admin.component.reloaded', enhance);
        doc.body.addEventListener('htmx:afterSettle', enhance);
        enhance();
    };
})(window);
