// @ts-check
// Roles editor: rail, pane tabs and permission switches. Listeners are document-level so they survive pane swaps.
// Implied switches are shown on and disabled, so they are not posted: the implying permission already grants them.
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.__fluteRolesEditor) {
        return;
    }
    global.__fluteRolesEditor = true;

    /** @returns {HTMLElement|null} */
    function perms() {
        return doc.querySelector('[data-perms]');
    }

    function inputs(/** @type {ParentNode} */ scope) {
        return Array.prototype.slice.call(scope.querySelectorAll('input[data-perm]'));
    }

    function format(/** @type {string} */ template, /** @type {Record<string, string|number>} */ values) {
        return Object.keys(values).reduce(function (out, key) {
            return out.split(key).join(String(values[key]));
        }, template || '');
    }

    // Re-derive implied switches; never free one the admin cannot grant.
    function applyImplications() {
        var root = perms();
        if (!root) return;
        var all = inputs(root);
        /** @type {Record<string, HTMLInputElement>} */
        var impliedBy = {};
        all.forEach(function (input) {
            if (!input.checked) return;
            (input.getAttribute('data-implies') || '').split(' ').filter(Boolean).forEach(function (/** @type {string} */ name) {
                if (!impliedBy[name]) impliedBy[name] = input;
            });
        });
        var fmt = root.getAttribute('data-implied-format') || '%name%';
        all.forEach(function (input) {
            var name = input.getAttribute('data-perm') || '';
            var by = impliedBy[name];
            if (by) {
                input.checked = true;
                input.disabled = true;
                input.setAttribute('data-forced', '');
            } else if (input.hasAttribute('data-forced')) {
                input.removeAttribute('data-forced');
                input.disabled = input.hasAttribute('data-locked');
            }
            // Explain only a cross-row implication (View under Manage explains itself).
            var row = input.closest('[data-perm-row]');
            var note = row && row.querySelector('[data-perm-implied]');
            if (note && input === row.querySelector('input[data-perm]')) {
                var show = !!by && by.closest('[data-perm-row]') !== row;
                note.hidden = !show;
                note.textContent = show ? format(fmt, { '%name%': by.getAttribute('data-perm-label') || '' }) : '';
            }
        });
        refreshCounts();
    }

    function refreshCounts() {
        var root = perms();
        if (!root) return;
        var fmt = root.getAttribute('data-count-format') || '%granted%/%total%';
        root.querySelectorAll('[data-perm-group]').forEach(function (group) {
            var rows = Array.prototype.slice.call(group.querySelectorAll('[data-perm-row]'));
            var on = rows.filter(function (row) {
                return inputs(row).some(function (i) { return i.checked; });
            }).length;
            var label = group.querySelector('[data-group-count]');
            if (label) label.textContent = format(fmt, { '%granted%': on, '%total%': rows.length });
        });
        var boss = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-perm-boss]'));
        var on = !!(boss && boss.checked);
        root.classList.toggle('is-boss', on);
        // Dimmed, not removed: inert keeps the switches posting their values.
        var catalog = /** @type {HTMLElement|null} */ (root.querySelector('[data-perms-catalog]'));
        if (catalog) catalog.inert = on;
        // Granting full access to a role that has members asks before the save goes out.
        var form = boss && boss.form;
        if (boss && form) {
            var ask = on && !boss.defaultChecked ? boss.getAttribute('data-grant-confirm') : null;
            if (ask) {
                form.setAttribute('data-submit-confirm', ask);
                form.setAttribute('data-submit-confirm-ok', boss.getAttribute('data-grant-confirm-ok') || '');
            } else {
                form.removeAttribute('data-submit-confirm');
            }
        }
    }

    function filterPerms() {
        var root = perms();
        if (!root) return;
        var input = /** @type {HTMLInputElement|null} */ (root.querySelector('[data-perms-search]'));
        var q = ((input && input.value) || '').trim().toLowerCase();
        var any = false;
        root.querySelectorAll('[data-perm-group]').forEach(function (group) {
            var visible = 0;
            group.querySelectorAll('[data-perm-row]').forEach(function (row) {
                var hit = q === '' || (row.getAttribute('data-perm-search') || '').indexOf(q) !== -1;
                /** @type {HTMLElement} */ (row).hidden = !hit;
                hit && visible++;
            });
            /** @type {HTMLElement} */ (group).hidden = visible === 0;
            any = any || visible > 0;
        });
        var empty = /** @type {HTMLElement|null} */ (root.querySelector('[data-perms-empty]'));
        if (empty) empty.hidden = any;
    }

    // Set switches the admin may change; implied ones are re-derived afterwards.
    function setAll(/** @type {HTMLInputElement[]} */ list, /** @type {(i: HTMLInputElement) => boolean} */ want) {
        list.forEach(function (input) {
            if (input.hasAttribute('data-locked')) return;
            input.removeAttribute('data-forced');
            input.disabled = false;
            input.checked = want(input);
        });
        applyImplications();
        var form = doc.getElementById('roles-role-form');
        form && form.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function visibleInputs(/** @type {ParentNode} */ scope) {
        return inputs(scope).filter(function (i) {
            var row = i.closest('[data-perm-row]');
            return !row || !row.hidden;
        });
    }

    function showTab(/** @type {string} */ key) {
        var pane = doc.getElementById('roles-editor-pane');
        if (!pane) return;
        pane.setAttribute('data-tab', key);
        pane.querySelectorAll('[data-role-tab]').forEach(function (tab) {
            var on = tab.getAttribute('data-role-tab') === key;
            tab.classList.toggle('is-active', on);
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        pane.querySelectorAll('[role=tabpanel]').forEach(function (panel) {
            /** @type {HTMLElement} */ (panel).hidden = panel.id !== 'role-tab-' + key;
        });
        var url = new URL(global.location.href);
        url.searchParams.set('role', pane.getAttribute('data-role-id') || '');
        url.searchParams.set('tab', key);
        global.history.replaceState(global.history.state, '', url.toString());
    }

    doc.addEventListener('input', function (e) {
        var t = /** @type {HTMLInputElement} */ (e.target);
        if (!t || !t.matches) return;
        if (t.matches('[data-roles-search]')) {
            var q = t.value.trim().toLowerCase();
            var shown = 0;
            doc.querySelectorAll('.flute-roles-rail__item').forEach(function (li) {
                var hit = q === '' || (li.getAttribute('data-role-name') || '').indexOf(q) !== -1;
                /** @type {HTMLElement} */ (li).hidden = !hit;
                // A filtered list hides the neighbours a drop would be ranked against.
                li.classList.toggle('non-draggable', q !== '');
                hit && shown++;
            });
            var empty = /** @type {HTMLElement|null} */ (doc.querySelector('[data-roles-search-empty]'));
            if (empty) empty.hidden = shown > 0;
        } else if (t.matches('[data-perms-search]')) {
            filterPerms();
        } else if (t.matches('#roles-role-form [name=name]')) {
            var live = doc.querySelector('.flute-roles-rail__item.is-active .flute-roles-rail__name');
            if (live) live.textContent = t.value;
        }
    });

    doc.addEventListener('change', function (e) {
        var t = /** @type {HTMLElement} */ (e.target);
        if (t && t.matches && t.matches('input[data-perm], [data-perm-boss]')) applyImplications();
    });

    // Save-bar "Reset" restores `checked` but not `disabled`: re-derive both.
    doc.addEventListener('reset', function (e) {
        var form = /** @type {HTMLElement} */ (e.target);
        if (!form || form.id !== 'roles-role-form') return;
        global.setTimeout(function () {
            inputs(form).forEach(function (i) {
                if (i.hasAttribute('data-forced')) {
                    i.removeAttribute('data-forced');
                    i.disabled = i.hasAttribute('data-locked');
                }
            });
            applyImplications();
            filterPerms();
        }, 0);
    }, true);

    doc.addEventListener('click', function (e) {
        var t = /** @type {HTMLElement} */ (e.target);
        if (!t || !t.closest) return;

        if (t.closest('[data-roles-back]')) {
            var ed = doc.querySelector('.flute-roles-editor');
            ed && ed.classList.remove('is-detail');
            return;
        }

        if (t.closest('[data-role-color-jump]')) {
            showTab('display');
            var color = /** @type {HTMLElement|null} */ (doc.querySelector('#role-tab-display [name=color]'));
            color && color.focus();
            return;
        }

        var tab = t.closest('[data-role-tab]');
        if (tab) {
            showTab(tab.getAttribute('data-role-tab') || 'permissions');
            return;
        }

        var root = perms();
        if (!root) return;

        var groupSet = t.closest('[data-group-set]');
        if (groupSet) {
            var group = groupSet.closest('[data-perm-group]');
            var on = groupSet.getAttribute('data-group-set') === 'on';
            group && setAll(visibleInputs(group), function () { return on; });
            return;
        }

        var preset = t.closest('[data-roles-preset]');
        if (preset) {
            var key = preset.getAttribute('data-roles-preset') || '';
            setAll(inputs(root.querySelector('.flute-perms__catalog') || root), function (i) {
                return (i.getAttribute('data-presets') || '').split(' ').indexOf(key) !== -1;
            });
            var menu = preset.closest('details');
            menu && menu.removeAttribute('open');
            return;
        }

        if (t.closest('[data-perms-clear]')) {
            setAll(inputs(root.querySelector('.flute-perms__catalog') || root), function () { return false; });
        }
    });

    // On send, not on click: a role kept by the unsaved-changes prompt keeps its highlight.
    doc.addEventListener('htmx:beforeSend', function (e) {
        var elt = /** @type {CustomEvent<{ elt?: Element }>} */ (e).detail.elt;
        var li = elt && elt.matches('.flute-roles-rail__select') ? elt.closest('.flute-roles-rail__item') : null;
        if (!li) return;
        doc.querySelectorAll('.flute-roles-rail__item.is-active').forEach(function (x) { x.classList.remove('is-active'); });
        li.classList.add('is-active');
        var editor = doc.querySelector('.flute-roles-editor');
        editor && editor.classList.add('is-detail');
    });

    doc.addEventListener('pointerdown', function (e) {
        var open = doc.querySelector('[data-perms-presets][open]');
        if (open && !open.contains(/** @type {Node} */ (e.target))) open.removeAttribute('open');
    });

    /** @returns {string[]} */
    function railOrder() {
        return Array.prototype.slice.call(doc.querySelectorAll('.flute-roles-rail__item')).map(function (/** @type {Element} */ li) {
            return li.getAttribute('data-role-id') || '';
        });
    }

    // The order the server last agreed to: a refused move goes back to it.
    var savedOrder = railOrder();
    var saveTimer = 0;

    // Rank = position: post the new top-to-bottom order; the server permutes priorities.
    function saveOrder() {
        var ids = railOrder();
        var api = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
        if (ids.length < 2 || ids.join() === savedOrder.join() || !api || typeof api.postAction !== 'function') return;
        Promise.resolve(api.postAction('reorderRoles', { 'order[]': ids })).then(function (res) {
            var response = /** @type {Response|undefined} */ (res);
            var refused = !response || !response.ok || /"type":"error"/.test(response.headers.get('HX-Trigger') || '');
            if (!refused) {
                savedOrder = ids;
                return;
            }
            var list = doc.querySelector('.flute-roles-rail__list');
            savedOrder.forEach(function (id) {
                var li = list && list.querySelector('.flute-roles-rail__item[data-role-id="' + id + '"]');
                li && list && list.appendChild(li);
            });
        });
    }

    doc.addEventListener('sortEnd', function (e) {
        var t = /** @type {HTMLElement} */ (e.target);
        if (t && t.closest && t.closest('.flute-roles-rail')) saveOrder();
    });

    // The same move without a pointer: Alt+Up / Alt+Down on a focused role.
    doc.addEventListener('keydown', function (e) {
        var t = /** @type {HTMLElement} */ (e.target);
        if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') || !t || !t.closest) return;
        var li = t.closest('[data-sortable-row] > .flute-roles-rail__item:not(.non-draggable)');
        var list = li && li.parentElement;
        if (!li || !list) return;
        e.preventDefault();
        var other = e.key === 'ArrowUp' ? li.previousElementSibling : li.nextElementSibling;
        if (!other) return;
        list.insertBefore(li, e.key === 'ArrowUp' ? other : other.nextElementSibling);
        t.focus();
        global.clearTimeout(saveTimer);
        saveTimer = global.setTimeout(saveOrder, 500);
    });

    doc.addEventListener('roles:members-changed', function (e) {
        var d = /** @type {any} */ (e).detail || {};
        var sel = '#roles-editor-pane [data-members-total], .flute-roles-rail__item[data-role-id="' + d.role + '"] [data-members-total]';
        doc.querySelectorAll(sel).forEach(function (el) {
            el.textContent = String(d.total);
        });
        var label = doc.querySelector('#roles-editor-pane [data-members-label]');
        if (label && d.label) label.textContent = d.label;
        var host = doc.querySelector('#role-tab-members [data-picker]');
        // The instance is attached by picker.js.
        var picker = d.added && host && /** @type {{ flutePicker?: { selected: unknown[], sync(): void } }} */ (/** @type {unknown} */ (host)).flutePicker;
        if (picker) {
            picker.selected = [];
            picker.sync();
        }
    });

    function boot() {
        applyImplications();
        // Roles came or went: the rail the server drew is the agreed order.
        var now = railOrder();
        if (now.slice().sort().join() !== savedOrder.slice().sort().join()) savedOrder = now;
    }
    doc.addEventListener('htmx:afterSettle', boot);
    doc.readyState === 'loading' ? doc.addEventListener('DOMContentLoaded', boot) : boot();
})(window);
