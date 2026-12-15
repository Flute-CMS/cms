// @ts-check
/**
 * Menu and footer editor, the rows: reorder, nest, add, duplicate and delete, then write the hidden tree values.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var ns = (global.__fluteStructure = global.__fluteStructure || /** @type {FluteStructureNs} */ ({ parts: {}, openKey: {} }));
    if (ns.parts.tree) return;

    var seq = 0;

    /** @param {string} tag @param {string=} cls @param {string=} text */
    function el(tag, cls, text) {
        var node = doc.createElement(tag);
        if (cls) node.className = cls;
        if (text != null) node.textContent = text;
        return node;
    }

    /** @param {Element} node @returns {HTMLFormElement|null} */
    function formOf(node) {
        return /** @type {HTMLFormElement|null} */ (node.closest('form[data-flute-form]'));
    }

    /** @param {Element} li */
    function prefixOf(li) {
        return li.closest('[data-structure-socials]') ? 's' : 'i';
    }

    /** @param {Element} li */
    function keyOf(li) {
        return li.getAttribute('data-id') || '';
    }

    /** @param {Element} list @returns {Element[]} */
    function rows(list) {
        return Array.prototype.slice.call(list.querySelectorAll(':scope > li[data-structure-item]'));
    }

    /** @param {Element} li @returns {Element|null} */
    function nested(li) {
        return li.querySelector(':scope > ol');
    }

    /** @param {Element} list @returns {Array<{id: string, children: Array<any>}>} */
    function serialize(list) {
        return rows(list).map(function (li) {
            var ol = nested(li);
            return { id: keyOf(li), children: ol ? serialize(ol) : [] };
        });
    }

    /** @param {Element} zone */
    function maxLevels(zone) {
        return parseInt(zone.getAttribute('data-max-levels') || '1', 10) || 1;
    }

    /** @param {Element} li */
    function levelOf(li) {
        var level = 1;
        var node = li.parentElement && li.parentElement.closest('li[data-structure-item]');
        while (node) {
            level++;
            node = node.parentElement && node.parentElement.closest('li[data-structure-item]');
        }
        return level;
    }

    /** @param {Element} li @returns {number} levels below the row */
    function depthBelow(li) {
        var ol = nested(li);
        var max = 0;
        if (ol) {
            rows(ol).forEach(function (kid) { max = Math.max(max, 1 + depthBelow(kid)); });
        }
        return max;
    }

    /**
     * Keep every row's nested <ol> right for its level: rows above the limit get
     * a drop target list, rows at the limit lose an empty one.
     * @param {Element} zone
     */
    function normalizeLevels(zone) {
        var max = maxLevels(zone);
        zone.querySelectorAll('li[data-structure-item]').forEach(function (li) {
            var level = levelOf(li);
            li.setAttribute('data-level', String(level));
            var ol = nested(li);
            if (level >= max && ol && !rows(ol).length) {
                ol.remove();
            } else if (level < max && !ol) {
                ol = el('ol', 'stree__branch');
                li.appendChild(ol);
            }
        });
    }

    /** @param {HTMLFormElement} form @param {string} name @param {string} value */
    function setHidden(form, name, value) {
        var input = /** @type {HTMLInputElement|null} */ (form.querySelector('input[type=hidden][name="' + name + '"]'));
        if (input) input.value = value;
    }

    /** @param {Element} section @param {Element|null} list */
    function toggleEmpty(section, list) {
        var empty = /** @type {HTMLElement|null} */ (section.querySelector(':scope > [data-structure-empty]'));
        var tip = /** @type {HTMLElement|null} */ (section.querySelector('[data-structure-tip]'));
        if (!list) return;
        var filled = rows(list).length > 0;
        if (empty) empty.hidden = filled;
        if (tip) tip.hidden = !filled;
    }

    /** @param {HTMLFormElement} form */
    function commit(form) {
        var zone = form.querySelector('[data-structure-zone]');
        if (zone) {
            normalizeLevels(zone);
            var root = zone.querySelector('.stree__branch--root');
            if (root) {
                setHidden(form, 'tree', JSON.stringify(serialize(root)));
                toggleEmpty(zone, root);
            }
        }
        var socials = form.querySelector('[data-structure-socials]');
        if (socials) {
            var list = socials.querySelector('.stree__branch--root');
            if (list) {
                setHidden(form, 'socials', rows(list).map(keyOf).join(','));
                toggleEmpty(socials, list);
            }
        }
        form.dispatchEvent(new Event('change', { bubbles: true }));
        ns.schedule();
    }

    /**
     * @param {Element} root @param {string} prefix @param {string} from @param {string} to
     */
    function rekey(root, prefix, from, to) {
        var a = prefix + from + '_';
        var b = prefix + to + '_';
        var attrs = ['name', 'id', 'for', 'data-field', 'data-field-error', 'data-name', 'aria-labelledby'];
        [root].concat(Array.prototype.slice.call(root.querySelectorAll('*'))).forEach(function (node) {
            attrs.forEach(function (attr) {
                var v = node.getAttribute(attr);
                if (v && v.indexOf(a) !== -1) node.setAttribute(attr, v.split(a).join(b));
            });
        });
        if (root.getAttribute('data-id') === from) root.setAttribute('data-id', to);
    }

    /** @param {HTMLFormElement} form */
    function freshKey(form) {
        do { seq++; } while (form.querySelector('li[data-id="n' + seq + '"]'));
        return 'n' + seq;
    }

    /** @param {Element} li */
    function wake(li) {
        li.querySelectorAll('[data-picker-ready]').forEach(function (n) { n.removeAttribute('data-picker-ready'); });
        li.querySelectorAll('[data-button-group-init]').forEach(function (n) { n.removeAttribute('data-button-group-init'); });
        li.querySelectorAll('details.flute-more[open]').forEach(function (n) { n.removeAttribute('open'); });
        if (global.FlutePicker) global.FlutePicker.init(li);
        if (typeof global.initButtonGroups === 'function') global.initButtonGroups(li);
        // Show the language the form is on, not the default the server rendered.
        var form = formOf(li);
        var bar = form && form.querySelector('[data-i18n-bar]');
        var locale = bar && bar.getAttribute('data-current');
        if (locale) {
            li.querySelectorAll('[data-i18n-pane]').forEach(function (pane) {
                /** @type {HTMLElement} */ (pane).hidden = pane.getAttribute('data-i18n-pane') !== locale;
            });
        }
    }

    /** @param {Element} section @param {string} key @returns {Element|null} */
    function fromTemplate(section, key) {
        var tpl = /** @type {HTMLTemplateElement|null} */ (section.querySelector(':scope > template[data-structure-template]'));
        if (!tpl) return null;
        var li = /** @type {Element|null} */ (tpl.content.firstElementChild && tpl.content.firstElementChild.cloneNode(true));
        if (li) rekey(li, section.hasAttribute('data-structure-socials') ? 's' : 'i', '__KEY__', key);
        return li;
    }

    /** @param {Element} li */
    function focusTitle(li) {
        /** @type {HTMLInputElement|null} */
        var input = null;
        var panes = li.querySelectorAll(':scope > .stree__row .stree__fields .flute-field:first-child input:not([type=hidden])');
        for (var i = 0; i < panes.length; i++) {
            var pane = panes[i].closest('[data-i18n-pane]');
            if (!pane || !(/** @type {HTMLElement} */ (pane).hidden)) { input = /** @type {HTMLInputElement} */ (panes[i]); break; }
        }
        li.scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (input) input.focus({ preventScroll: true });
    }

    /** @param {Element} section @param {Element} list */
    function addRow(section, list) {
        var form = formOf(section);
        if (!form) return;
        var li = fromTemplate(section, freshKey(form));
        if (!li) return;
        list.appendChild(li);
        wake(li);
        commit(form);
        focusTitle(li);
    }

    /** @param {Element} li */
    function duplicate(li) {
        const form = formOf(li);
        if (!form) return;
        var copy = /** @type {Element} */ (li.cloneNode(true));
        // cloneNode keeps attributes, not what was typed: copy live values over.
        var from = li.querySelectorAll('input, textarea, select');
        var to = copy.querySelectorAll('input, textarea, select');
        for (var i = 0; i < from.length && i < to.length; i++) {
            var src = /** @type {HTMLInputElement} */ (from[i]);
            var dst = /** @type {HTMLInputElement} */ (to[i]);
            if (src.type === 'checkbox' || src.type === 'radio') dst.checked = src.checked; else dst.value = src.value;
        }
        var prefix = prefixOf(li);
        [copy].concat(Array.prototype.slice.call(copy.querySelectorAll('li[data-structure-item]'))).forEach(function (row) {
            rekey(row, prefix, keyOf(row), freshKey(form));
        });
        li.after(copy);
        wake(copy);
        commit(form);
        focusTitle(copy);
    }

    /** @param {Element} li @param {string} op */
    function run(li, op) {
        var form = formOf(li);
        var zone = li.closest('[data-structure-zone]');
        if (!form) return;
        var max = zone ? maxLevels(zone) : 1;
        var prev = li.previousElementSibling;
        var next = li.nextElementSibling;
        var parent = li.parentElement && li.parentElement.closest('li[data-structure-item]');

        if (op === 'settings') {
            togglePanel(li);
            return;
        }
        if (op === 'child' && zone) {
            normalizeLevels(zone);
            var ol = nested(li);
            if (ol) addRow(zone, ol);
            return;
        }
        if (op === 'duplicate') { duplicate(li); return; }
        if (op === 'delete') {
            remove(li);
            return;
        }
        if (op === 'up' && prev) prev.before(li);
        else if (op === 'down' && next) next.after(li);
        else if (op === 'indent' && prev && levelOf(li) + 1 + depthBelow(li) <= max && zone) {
            normalizeLevels(zone);
            var target = nested(prev);
            if (!target) return;
            target.appendChild(li);
        } else if (op === 'outdent' && parent) parent.after(li);
        else return;

        commit(form);
        li.classList.add('just-changed');
        global.setTimeout(function () { li.classList.remove('just-changed'); }, 900);
    }

    /** @param {Element} li */
    function togglePanel(li) {
        const panel = /** @type {HTMLElement|null} */ (li.querySelector(':scope > [data-structure-panel]'));
        if (!panel) return;
        var open = !!panel.hidden;
        var toggle = li.querySelector(':scope > .stree__row .stree__toggle');
        if (toggle) toggle.setAttribute('aria-expanded', String(open));
        li.classList.toggle('is-open', open);
        var dur = parseFloat(getComputedStyle(doc.documentElement).getPropertyValue('--dur-3')) || 0;
        if (open) panel.hidden = false;
        var full = panel.scrollHeight;
        if (!dur || typeof panel.animate !== 'function') {
            panel.hidden = !open;
            return;
        }
        panel.style.overflow = 'hidden';
        var anim = panel.animate(
            open ? [{ height: '0px', opacity: 0 }, { height: full + 'px', opacity: 1 }] : [{ height: full + 'px', opacity: 1 }, { height: '0px', opacity: 0 }],
            { duration: open ? dur : dur * 0.75, easing: 'cubic-bezier(.2, .8, .3, 1)' }
        );
        anim.onfinish = function () {
            panel.style.overflow = '';
            if (!open) panel.hidden = true;
        };
    }

    /**
     * Children go with it; Reset or the toast's Undo restores the row.
     * @param {Element} li
     */
    function remove(li) {
        const form = formOf(li);
        var section = li.closest('[data-structure-zone], [data-structure-socials]');
        if (!form || !section) return;
        var home = /** @type {Element} */ (li.parentElement);
        var after = li.nextElementSibling;
        var focusTo = after || li.previousElementSibling || (home.closest('li[data-structure-item]'));
        li.remove();
        commit(form);
        if (focusTo) focusTitle(focusTo);
        var kit = global.ToastKit;
        if (!kit) return;
        var card = kit.show({
            message: section.getAttribute('data-deleted') || '',
            type: 'info',
            duration: 6000,
            action: {
                label: section.getAttribute('data-undo') || 'Undo',
                dismiss: true,
                callback: function () {
                    if (!home.isConnected) return;
                    home.insertBefore(li, after && after.parentElement === home ? after : null);
                    commit(form);
                    focusTitle(li);
                },
            },
        });
        void card;
    }

    /** @param {HTMLDetailsElement} menu */
    function prepareMenu(menu) {
        var li = menu.closest('li[data-structure-item]');
        var zone = li && li.closest('[data-structure-zone]');
        if (!li || !zone) return;
        var max = maxLevels(zone);
        var level = levelOf(li);
        var can = {
            up: !!li.previousElementSibling,
            down: !!li.nextElementSibling,
            indent: !!li.previousElementSibling && level + 1 + depthBelow(li) <= max,
            outdent: level > 1,
            child: level < max,
        };
        menu.querySelectorAll('[data-op]').forEach(function (btn) {
            var op = btn.getAttribute('data-op') || '';
            if (op in can) /** @type {HTMLButtonElement} */ (btn).disabled = !can[/** @type {keyof typeof can} */ (op)];
        });
    }

    ns.el = el;
    ns.formOf = formOf;
    ns.prefixOf = prefixOf;
    ns.keyOf = keyOf;
    ns.rows = rows;
    ns.nested = nested;
    ns.serialize = serialize;
    ns.maxLevels = maxLevels;
    ns.levelOf = levelOf;
    ns.depthBelow = depthBelow;
    ns.normalizeLevels = normalizeLevels;
    ns.setHidden = setHidden;
    ns.toggleEmpty = toggleEmpty;
    ns.commit = commit;
    ns.rekey = rekey;
    ns.freshKey = freshKey;
    ns.wake = wake;
    ns.fromTemplate = fromTemplate;
    ns.focusTitle = focusTitle;
    ns.addRow = addRow;
    ns.duplicate = duplicate;
    ns.run = run;
    ns.togglePanel = togglePanel;
    ns.remove = remove;
    ns.prepareMenu = prepareMenu;
    ns.parts.tree = true;
    if (ns.boot) ns.boot();
})(window);
