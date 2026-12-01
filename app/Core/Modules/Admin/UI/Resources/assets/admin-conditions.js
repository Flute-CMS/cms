// @ts-check

/**
 * Condition builder: groups are OR, rows inside a group are AND; names are re-derived from DOM order after each add/remove.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminConditions) {
        return;
    }

    /** @param {Element} node */
    function rootOf(node) {
        return node && node.closest ? node.closest('[data-flute-conditions]') : null;
    }

    /** @param {Element} root */
    function namedKinds(root) {
        return String(root.getAttribute('data-cond-named') || '')
            .split(',')
            .filter(Boolean);
    }

    /**
     * Slot-name input only for kinds that read a named part of the request.
     * `required` must follow `hidden`: a required control in a hidden cell cannot be focused, so submit is refused silently.
     * @param {Element} row @param {string[]} kinds
     */
    function syncNameCell(row, kinds) {
        var kind = /** @type {HTMLSelectElement|null} */ (row.querySelector('[data-cond-kind]'));
        var cell = /** @type {HTMLElement|null} */ (row.querySelector('[data-cond-name]'));
        if (!kind || !cell) {
            return;
        }

        var needed = kinds.indexOf(String(kind.value || '')) !== -1;
        cell.hidden = !needed;

        var input = cell.querySelector('input');
        if (input) {
            needed ? input.setAttribute('required', '') : input.removeAttribute('required');
        }
    }

    /** @param {Element|null} root */
    function sync(root) {
        if (!root) {
            return;
        }

        var kinds = namedKinds(root);

        Array.prototype.forEach.call(root.querySelectorAll('[data-cond-group]'), function (/** @type {Element} */ group) {
            if (!group.querySelector('[data-cond-row]')) {
                group.remove();
            }
        });

        var groups = root.querySelectorAll('[data-cond-group]');

        Array.prototype.forEach.call(groups, function (/** @type {Element} */ group, /** @type {number} */ g) {
            Array.prototype.forEach.call(group.querySelectorAll('[data-cond-row]'), function (/** @type {Element} */ row, /** @type {number} */ c) {
                Array.prototype.forEach.call(row.querySelectorAll('[data-name]'), function (/** @type {Element} */ control) {
                    var template = control.getAttribute('data-name') || '';
                    control.setAttribute('name', template.replace('__G__', String(g)).replace('__C__', String(c)));
                });
                syncNameCell(row, kinds);
            });
        });

        var box = /** @type {HTMLElement|null} */ (root.querySelector('[data-cond-groups]'));
        if (box) {
            box.hidden = groups.length === 0;
        }

        var empty = /** @type {HTMLElement|null} */ (root.querySelector('[data-cond-empty]'));
        if (empty) {
            empty.hidden = groups.length > 0;
        }
    }

    /** @param {Element} root @param {string} selector @param {Element} parent */
    function insert(root, selector, parent) {
        var template = /** @type {HTMLTemplateElement|null} */ (root.querySelector(selector));
        if (!template || !template.content) {
            return null;
        }

        var node = doc.importNode(template.content, true).firstElementChild;
        if (!node) {
            return null;
        }

        parent.appendChild(node);
        sync(root);

        var tables = /** @type {FluteAdminTablesApi|undefined} */ (global.FluteAdminTables);
        if (tables && typeof tables.enhance === 'function') {
            tables.enhance(node);
        } else if (global.Select && typeof global.Select.init === 'function') {
            global.Select.init(node);
        }

        return node;
    }

    doc.addEventListener('click', function (e) {
        var target = /** @type {Element|null} */ (e.target);
        if (!target || !target.closest) {
            return;
        }

        var button = target.closest('[data-cond-add-group], [data-cond-add-row], [data-cond-remove-row], [data-cond-remove-group]');
        if (!button) {
            return;
        }

        var root = rootOf(button);
        if (!root) {
            return;
        }

        e.preventDefault();

        if (button.hasAttribute('data-cond-add-group')) {
            var box = /** @type {HTMLElement|null} */ (root.querySelector('[data-cond-groups]'));
            if (box) {
                box.hidden = false;
                insert(root, '[data-cond-group-template]', box);
            }
            return;
        }

        if (button.hasAttribute('data-cond-add-row')) {
            var rows = button.closest('[data-cond-group]');
            rows = rows && rows.querySelector('[data-cond-rows]');
            if (rows) {
                insert(root, '[data-cond-row-template]', rows);
            }
            return;
        }

        var doomed = button.hasAttribute('data-cond-remove-group')
            ? button.closest('[data-cond-group]')
            : button.closest('[data-cond-row]');

        if (doomed) {
            var form = doomed.closest('form');
            doomed.remove();
            sync(root);
            // Removal fires no input event: the unsaved-changes guard and the savebar would miss it.
            if (form) form.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    doc.addEventListener('change', function (e) {
        var target = /** @type {Element|null} */ (e.target);
        if (!target || !target.closest || !target.matches('[data-cond-kind]')) {
            return;
        }

        var root = rootOf(target);
        var row = target.closest('[data-cond-row]');
        if (root && row) {
            syncNameCell(row, namedKinds(root));
        }
    });

    global.FluteAdminConditions = { sync: sync };
})(window);
