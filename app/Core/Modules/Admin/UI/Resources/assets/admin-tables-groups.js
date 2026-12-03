// @ts-check
/**
 * Admin tables runtime — grouped rows (Table::groupBy()).
 *
 * - [data-flute-group-toggle] collapses/expands its [data-flute-group]; the
 *   collapsed keys go to the `flute_tg_<table id>` cookie, which the server
 *   reads so the next paint (and every fragment reload) starts right.
 * - [data-flute-drag] rows/cards can be dropped on another group; the drop
 *   posts the table's `data-flute-group-drop` action with {id, group, from}.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /** @param {Element} el */
    function tableOf(el) {
        return el.closest('[data-flute-component]');
    }

    /** @param {Element} table */
    function saveCollapsed(table) {
        /** @type {(string|null)[]} */
        var keys = [];
        table.querySelectorAll('[data-flute-group][data-collapsed]').forEach(function (g) {
            keys.push(g.getAttribute('data-flute-group'));
        });
        doc.cookie = 'flute_tg_' + table.getAttribute('data-flute-component') + '=' + encodeURIComponent(keys.join(','))
            + '; path=/admin; max-age=31536000; SameSite=Lax';
    }

    /** @param {Element} toggle */
    function toggleGroup(toggle) {
        var group = toggle.closest('[data-flute-group]');
        var table = group && tableOf(group);
        if (!group || !table) {
            return;
        }
        var collapse = !group.hasAttribute('data-collapsed');
        group.toggleAttribute('data-collapsed', collapse);
        toggle.setAttribute('aria-expanded', collapse ? 'false' : 'true');
        saveCollapsed(table);
    }

    /** @type {{id: string, from: string, table: Element} | null} */
    var dragging = null;

    /** @param {Element} el */
    function dropTarget(el) {
        var group = el.closest('[data-flute-group]');
        if (!dragging || !group || tableOf(group) !== dragging.table) {
            return null;
        }
        return group.getAttribute('data-flute-group') === dragging.from ? null : group;
    }

    function clearTargets() {
        doc.querySelectorAll('[data-flute-group].is-drop-target').forEach(function (g) {
            g.classList.remove('is-drop-target');
        });
    }

    function initGroups() {
        doc.addEventListener('click', function (e) {
            var t = /** @type {Element} */ (e.target);
            var toggle = t.closest && t.closest('[data-flute-group-toggle]');
            if (toggle) {
                e.preventDefault();
                toggleGroup(toggle);
            }
        });

        doc.addEventListener('dragstart', function (e) {
            var t = /** @type {Element} */ (e.target);
            var row = t.closest && t.closest('[data-flute-drag]');
            var table = row && tableOf(row);
            if (!row || !table || !e.dataTransfer) {
                return;
            }
            dragging = {
                id: row.getAttribute('data-row-id') || '',
                from: row.getAttribute('data-flute-drag') || '_',
                table: table,
            };
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', dragging.id);
            row.classList.add('is-dragging');
        });

        doc.addEventListener('dragend', function (e) {
            var t = /** @type {Element} */ (e.target);
            var row = t.closest && t.closest('[data-flute-drag]');
            if (row) {
                row.classList.remove('is-dragging');
            }
            clearTargets();
            dragging = null;
        });

        doc.addEventListener('dragover', function (e) {
            var target = dropTarget(/** @type {Element} */ (e.target));
            if (!target) {
                return;
            }
            e.preventDefault();
            if (!target.classList.contains('is-drop-target')) {
                clearTargets();
                target.classList.add('is-drop-target');
            }
        });

        doc.addEventListener('drop', function (e) {
            var target = dropTarget(/** @type {Element} */ (e.target));
            var drag = dragging;
            clearTargets();
            if (!target || !drag) {
                return;
            }
            e.preventDefault();
            var name = drag.table.getAttribute('data-flute-group-drop');
            if (!name) {
                return;
            }
            var to = target.getAttribute('data-flute-group') || '_';
            ns.postAction(name, {
                id: drag.id,
                group: to === '_' ? '' : to,
                from: drag.from === '_' ? '' : drag.from,
            });
        });
    }

    ns.initGroups = initGroups;
})(window);
