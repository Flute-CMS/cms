// @ts-check
/**
 * Admin tables runtime — sticky-header guard and the phone filter sheet.
 *
 * A sticky thead needs the grid wrapper to not be a scroll container; a grid wider than its card gets [data-overflowing].
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    function measure() {
        doc.querySelectorAll('.flute-table__scroll').forEach(function (wrap) {
            var grid = /** @type {HTMLElement|null} */ (wrap.querySelector('.flute-table__grid'));
            wrap.toggleAttribute('data-overflowing', !!grid && grid.offsetWidth > wrap.clientWidth + 1);
        });
    }

    function initChrome() {
        var frame = 0;
        function schedule() {
            if (!frame) {
                frame = global.requestAnimationFrame(function () {
                    frame = 0;
                    measure();
                });
            }
        }
        // The content column resizes on window resize and on sidebar collapse alike.
        var main = doc.getElementById('admin-content');
        if (main && global.ResizeObserver) {
            new global.ResizeObserver(schedule).observe(main);
        } else {
            global.addEventListener('resize', schedule);
        }
        doc.body.addEventListener('flute:admin.component.reloaded', schedule);
        doc.body.addEventListener('htmx:afterSettle', schedule);
        schedule();
    }

    /**
     * Phone filter sheet. A filter change reloads the table fragment (new DOM),
     * so the sheet is re-opened on the fresh node — picking three filters must
     * not mean opening the sheet three times.
     */
    /** @type {string|null} */
    var sheetOpenFor = null;

    /** @param {Element} form @param {boolean} open */
    function setSheet(form, open) {
        form.classList.toggle('is-sheet-open', open);
        var btn = form.querySelector('[data-flute-filter-sheet-open]');
        if (btn) {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    function initFilterSheet() {
        doc.addEventListener('click', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var t = /** @type {Element} */ (hit && hit.closest && hit.closest('[data-flute-filter-sheet-open], [data-flute-filter-sheet-close]'));
            var form = t && t.closest('[data-flute-filter-form]');
            if (!form) {
                return;
            }
            setSheet(form, t.hasAttribute('data-flute-filter-sheet-open'));
        });
        doc.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') {
                return;
            }
            doc.querySelectorAll('[data-flute-filter-form].is-sheet-open').forEach(function (form) {
                setSheet(form, false);
            });
        });
        doc.addEventListener('change', function (e) {
            var hit = /** @type {Element|null} */ (e.target);
            var form = hit && hit.closest && hit.closest('[data-flute-filter-form].is-sheet-open');
            var comp = form && form.closest('[data-flute-component]');
            sheetOpenFor = comp ? comp.getAttribute('data-flute-component') : null;
        }, true);
        doc.body.addEventListener('flute:admin.component.reloaded', function (e) {
            var detail = /** @type {CustomEvent} */ (e).detail;
            var id = detail && detail.id;
            if (!id || id !== sheetOpenFor) {
                return;
            }
            sheetOpenFor = null;
            var form = doc.querySelector('[data-flute-component="' + id + '"] [data-flute-filter-form]');
            if (form) {
                form.classList.add('is-sheet-instant');
                setSheet(form, true);
            }
        });
    }

    ns.measureTables = measure;

    ns.initChrome = function () {
        initChrome();
        initFilterSheet();
    };
})(window);
