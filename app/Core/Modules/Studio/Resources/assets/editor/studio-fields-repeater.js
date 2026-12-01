// @ts-check
/**
 * Repeater field: rows as kit disclosures named by their own text («Как подключиться?») or by the
 * field's noun and place («Вопрос 3»), sub-fields through `fields.control`, a grip to drag (Alt+↑/↓ from
 * the row's head), a «more» menu per row, add at the end with the cap said when it is reached. A change
 * reports the complete rows only: a row still missing a required sub-field stays on screen (marked)
 * until it is filled, and a row left empty is taken away with a line in the island. While such a row
 * exists the element carries `data-studio-pending`, so the inspector does not rebuild it from the server.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.repeater) return;

    var doc = global.document;
    // The sub-field that names a row, when it has one of these; else its first text.
    var TITLES = ['title', 'question', 'name', 'label', 'caption'];
    var seq = 0;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /**
     * The row noun as `name|genitive one|genitive many` (field `item`, else the generic one): `name`, or the
     * form that follows «не больше N». @param {any} field @param {number} [count]
     */
    function noun(field, count) {
        var forms = String(field.item || S.t('fields.item')).split('|');

        if (count === undefined) return forms[0];
        var one = count % 10 === 1 && count % 100 !== 11;

        return (one ? forms[1] : forms[2]) || forms[0];
    }

    /**
     * Kit menu (controls.js opens, navigates and closes it) behind a «more» icon button.
     * @param {{value: string, label: string, icon: string, disabled?: boolean, danger?: boolean}[]} items @param {(value: string) => void} pick
     */
    function menu(items, pick) {
        var root = node('div', 'ui-menu studio-repeater__menu');
        var pop = node('div', 'menu__popover popover');
        var list = node('div', 'menu');
        var input = /** @type {HTMLInputElement} */ (node('input'));
        var trigger = S.controls.iconButton({ icon: 'more', tip: S.t('tip.more'), onClick: function () {} });

        pop.id = 'studio-repeater-menu-' + ++seq;
        pop.hidden = true;
        pop.setAttribute('role', 'menu');
        pop.setAttribute('data-placement', 'bottom');
        root.setAttribute('data-ui-menu', '');
        trigger.setAttribute('data-menu-trigger', '');
        trigger.setAttribute('aria-haspopup', 'menu');
        trigger.setAttribute('aria-controls', pop.id);
        trigger.setAttribute('aria-expanded', 'false');
        items.forEach(function (item) {
            var el = /** @type {HTMLButtonElement} */ (node('button', 'menu-item menu-item--' + (item.danger ? 'danger' : 'default')));
            var content = node('span', 'menu-item__content');
            var glyph = S.icon(item.icon);

            el.type = 'button';
            el.tabIndex = -1;
            el.disabled = !!item.disabled;
            el.setAttribute('role', 'menuitem');
            el.setAttribute('data-menu-value', item.value);
            if (item.disabled) el.setAttribute('aria-disabled', 'true');
            glyph.classList.add('menu-item__icon');
            content.appendChild(node('span', '', item.label)).setAttribute('data-slot', 'label');
            el.append(glyph, content);
            list.appendChild(el);
        });
        pop.appendChild(list);
        // The kit writes the chosen item here and fires `change`, for a click and for Enter/Space alike.
        input.type = 'hidden';
        input.setAttribute('data-menu-input', '');
        input.addEventListener('change', function () { if (input.value) pick(input.value); });
        root.append(trigger, pop, input);

        return root;
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @returns {HTMLElement} */
    function control(field, value, onChange) {
        var subs = Array.isArray(field.fields) ? field.fields : [];
        var texts = subs.filter(function (/** @type {any} */ f) { return f.type === 'text'; });
        var titleKey = (TITLES.map(function (k) { return texts.find(function (/** @type {any} */ f) { return f.key === k; }); }).find(Boolean) || texts[0] || {}).key;
        /** @type {Record<string, unknown>[]} */
        var rows = (Array.isArray(value) ? value : []).map(function (row) { return Object.assign({}, row); });
        // Stable row keys: FLIP, the open state and the drag follow a row through moves.
        var ids = rows.map(function () { return ++seq; });
        var root = node('div', 'studio-field studio-repeater');
        var label = node('p', 'label', field.label || field.key);
        var list = node('div', 'studio-repeater__rows');
        var foot = node('div', 'studio-repeater__foot');
        var add = /** @type {HTMLButtonElement} */ (node('button', 'button button--sm button--ghost'));
        var full = node('p', 'description studio-repeater__full');
        var lock = !!field.readonly;
        var cap = field.max || 50;
        var sent = JSON.stringify(rows);
        /** @type {number[]} */
        var open = [];

        /** @param {Record<string, unknown>} row */
        function missing(row) {
            return subs.filter(function (/** @type {any} */ f) { return f.required && (row[f.key] === undefined || row[f.key] === ''); });
        }

        /** @param {Record<string, unknown>} row */
        function empty(row) {
            return Object.keys(row).every(function (k) { return row[k] === undefined || row[k] === '' || (Array.isArray(row[k]) && !(/** @type {unknown[]} */ (row[k])).length); });
        }

        function emit() {
            var complete = rows.filter(function (row) { return !missing(row).length && !empty(row); });
            var next = JSON.stringify(complete);

            root.toggleAttribute('data-studio-pending', complete.length !== rows.length);
            if (next === sent) return;
            sent = next;
            onChange(JSON.parse(next));
        }

        /** @param {number} index */
        function title(index) {
            var text = titleKey ? String(rows[index][titleKey] || '').trim() : '';

            return text || noun(field) + ' ' + (index + 1);
        }

        /** @param {() => void} change */
        function reshape(change) {
            S.motion.flip(list, '[data-row]', function (el) { return String(el.getAttribute('data-row')); }, function () {
                change();
                render();
            });
            emit();
        }

        /** @param {number | undefined} key @param {string} [part] */
        function refocus(key, part) {
            var row = key === undefined ? null : list.querySelector('[data-row="' + key + '"] ' + (part || '[data-menu-trigger]'));

            /** @type {HTMLElement} */ (row || add).focus();
        }

        /** @param {number} index @param {number} to */
        function move(index, to) {
            if (to < 0 || to >= rows.length || to === index) return;
            reshape(function () {
                rows.splice(to, 0, rows.splice(index, 1)[0]);
                ids.splice(to, 0, ids.splice(index, 1)[0]);
            });
        }

        /** @param {number} index */
        function remove(index) {
            var row = rows[index];
            var key = ids[index];
            var name = title(index);
            var gone = empty(row);

            reshape(function () {
                rows.splice(index, 1);
                ids.splice(index, 1);
            });
            if (gone) return;
            S.wire.toast(S.t('fields.row_removed', { name: name }), 'default', {
                label: S.t('block.undo'),
                run: function () {
                    if (!root.isConnected || ids.indexOf(key) !== -1 || rows.length >= cap) return;
                    var at = Math.min(index, rows.length);

                    reshape(function () {
                        rows.splice(at, 0, row);
                        ids.splice(at, 0, key);
                    });
                },
            });
        }

        /** @param {number} index @param {string} action */
        function act(index, action) {
            var key = ids[index];

            if (action === 'remove') {
                remove(index);
                key = ids[Math.min(index, ids.length - 1)];
            } else if (action === 'duplicate') {
                reshape(function () {
                    rows.splice(index + 1, 0, Object.assign({}, rows[index]));
                    ids.splice(index + 1, 0, ++seq);
                    open = [ids[index + 1]];
                });
                key = ids[index + 1];
            } else move(index, action === 'up' ? index - 1 : index + 1);
            refocus(key);
        }

        /** @param {HTMLElement} body @param {number} index */
        function flag(body, index) {
            var lacking = missing(rows[index]).map(function (/** @type {any} */ f) { return f.key; });

            subs.forEach(function (/** @type {any} */ f) {
                var el = body.querySelector(':scope > [data-studio-field="' + CSS.escape(f.key) + '"]');

                S.fields.invalid(el, lacking.indexOf(f.key) !== -1 ? S.t('fields.required') : '');
            });
        }

        /** A row left with nothing in it goes, and the island says so (the server would drop it silently). @param {number} key */
        function leave(key) {
            var index = ids.indexOf(key);

            if (index === -1 || !empty(rows[index])) return;
            var name = title(index);

            reshape(function () {
                rows.splice(index, 1);
                ids.splice(index, 1);
            });
            S.island.say({ text: S.t('fields.row_empty', { name: name }) });
        }

        /**
         * A last row still missing a required value is not saved: «Add» takes the person there instead of piling up
         * another one, opens it and marks what to fill.
         */
        function unfinished() {
            var index = rows.length - 1;
            var lacking = index < 0 ? [] : missing(rows[index]);
            var item = lacking.length ? list.querySelector('[data-row="' + ids[index] + '"]') : null;
            var details = item && item.querySelector('details');
            var body = item && /** @type {HTMLElement | null} */ (item.querySelector('.studio-repeater__body'));

            if (!item || !details || !body) return false;
            details.open = true;
            flag(body, index);
            var first = body.querySelector(':scope > [data-studio-field="' + CSS.escape(lacking[0].key) + '"]');
            var target = first && first.querySelector('input:not([type=hidden]), textarea, [contenteditable="true"], [data-choice-trigger], button.studio-field__pick');

            /** @type {HTMLElement} */ (target || details).focus();
            S.island.say({ text: S.t('fields.row_unfinished', { name: title(index) }) });

            return true;
        }

        /** @param {number} index */
        function rowEl(index) {
            var key = ids[index];
            var item = node('div', 'studio-repeater__item');
            var part = S.controls.section({ title: title(index), collapsible: true, open: open.indexOf(key) !== -1 });
            var details = /** @type {HTMLDetailsElement} */ (part.root);
            var name = /** @type {HTMLElement} */ (details.querySelector('.studio-sec__title'));

            item.setAttribute('data-row', String(key));
            details.classList.add('studio-repeater__row');
            details.addEventListener('toggle', function () {
                open = open.filter(function (i) { return i !== key; }).concat(details.open ? [key] : []);
            });
            part.body.classList.add('studio-repeater__body');
            subs.forEach(function (/** @type {any} */ sub) {
                part.body.appendChild(S.fields.control(lock ? Object.assign({}, sub, { readonly: true }) : sub, rows[index][sub.key], function (v) {
                    var at = ids.indexOf(key);

                    rows[at][sub.key] = v;
                    if (sub.key === titleKey) name.textContent = title(at);
                    flag(part.body, at);
                    emit();
                }));
            });
            item.appendChild(details);
            if (lock) return item;
            item.addEventListener('focusout', function (e) {
                if (item.contains(/** @type {Node | null} */ (e.relatedTarget))) return;
                global.setTimeout(function () {
                    var now = doc.activeElement;

                    // A picker or dialog opened from the row is still filling it in.
                    if (item.isConnected && !item.contains(now) && !(now && now.closest('dialog, [popover]'))) leave(key);
                });
            });
            item.addEventListener('keydown', function (e) {
                var t = /** @type {HTMLElement} */ (e.target);

                if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') || /^(INPUT|TEXTAREA)$/.test(t.tagName) || t.isContentEditable) return;
                e.preventDefault();
                move(ids.indexOf(key), ids.indexOf(key) + (e.key === 'ArrowUp' ? -1 : 1));
                refocus(key, '[data-studio-grip]');
            });
            if (rows.length > 1) item.appendChild(S.rowDrag.grip(list, item, function (to) { move(ids.indexOf(key), to); }));
            // Outside the summary: the kit folds an open disclosure on any click inside its trigger.
            item.appendChild(menu([
                { value: 'duplicate', label: S.t('block.duplicate'), icon: 'duplicate', disabled: rows.length >= cap },
                { value: 'up', label: S.t('block.up'), icon: 'up', disabled: index === 0 },
                { value: 'down', label: S.t('block.down'), icon: 'down', disabled: index === rows.length - 1 },
                { value: 'remove', label: S.t('block.remove'), icon: 'remove', danger: true },
            ], function (action) { act(ids.indexOf(key), action); }));

            return item;
        }

        function render() {
            var atCap = rows.length >= cap;

            list.replaceChildren.apply(list, rows.map(function (_row, index) { return rowEl(index); }));
            add.disabled = lock || atCap;
            full.hidden = lock || !atCap;
            full.textContent = S.t('fields.cap', { max: cap, items: noun(field, cap) });
            root.toggleAttribute('data-sortable', rows.length > 1 && !lock);
        }

        add.type = 'button';
        add.append(S.icon('plus'), node('span', '', S.t('fields.add_row')));
        full.id = 'studio-repeater-full-' + ++seq;
        add.setAttribute('aria-describedby', full.id);
        // Pressing «Add» keeps the field from being rebuilt under the pointer before the click lands.
        add.addEventListener('pointerdown', function () { root.setAttribute('data-studio-pending', ''); });
        add.addEventListener('click', function () {
            if (rows.length >= cap || unfinished()) return;
            rows.push({});
            ids.push(++seq);
            open = [ids[ids.length - 1]];
            render();
            root.toggleAttribute('data-studio-pending', true);
            var last = /** @type {HTMLElement} */ (list.lastElementChild);
            var first = last && last.querySelector('input:not([type=hidden]), textarea, [contenteditable="true"], [data-choice-trigger], button.studio-field__pick');

            S.motion.toggle(last, true);
            if (first) /** @type {HTMLElement} */ (first).focus();
        });
        label.id = 'studio-repeater-' + ++seq;
        root.setAttribute('role', 'group');
        root.setAttribute('aria-labelledby', label.id);
        foot.append(add, full);
        root.append(label, list, foot);
        render();

        return root;
    }

    S.repeater = { control: control };
})(window);
