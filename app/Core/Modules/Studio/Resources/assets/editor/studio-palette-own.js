// @ts-check
/**
 * Blocks the site made (components in «Мои блоки»): a «…» on the picker row with «Переименовать» (in place:
 * Enter saves, Esc cancels) and «Удалить» (the server refuses while a page still places the block).
 * Each write is one undo step of the components layer.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.paletteOwn) return;

    var doc = global.document;
    var EVENT = 'studio:blocks.component';
    var menu = /** @type {HTMLElement | null} */ (null);
    var at = -1;
    var opener = /** @type {HTMLElement | null} */ (null);
    /** The components revision the list shows; rows this editor deleted, kept for an undo. */
    var seen = S.store.get().layers.components || 0;
    /** @type {Record<string, any>} */
    var gone = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {number} index */
    function item(index) {
        return (Array.isArray(S.boot.palette) ? S.boot.palette : [])[index] || null;
    }

    /** @param {number} index */
    function rowEl(index) {
        return doc.getElementById('studio-palette-row-' + index);
    }

    /** @param {string} action @param {Record<string, unknown>} data */
    function send(action, data) {
        var before = S.store.get().layers.components || 0;

        return S.wire.call('studio.blocks', action, Object.assign({ revision: before }, data), { hush: ['refused', 'invalid', 'stale'] }).then(function (answer) {
            return { answer: answer, state: answer.events[EVENT] || {}, before: before };
        });
    }

    /** A write landed: undo step, canvas and inspector show the new name, the list is rebuilt where it was. @param {number} before @param {number} after @param {any[]} rows @param {number} focus */
    function landed(before, after, rows, focus) {
        var list = /** @type {HTMLElement | null} */ (doc.getElementById('studio-palette-rows'));
        var top = list ? list.scrollTop : 0;

        seen = after;
        S.ops.layer('components', before, after);
        S.store.forget();
        S.ops.repaintAll();
        S.boot.palette = rows;
        S.palette.refresh();
        if (list) list.scrollTop = top;
        var next = focus >= 0 ? rowEl(focus) : null;
        var more = next && /** @type {HTMLElement | null} */ (next.querySelector('[data-studio-palette-own]'));

        if (more) more.focus({ preventScroll: true });
    }

    /** @param {any} row */
    function own(row) {
        return row.type === 'studio.component' && !!row.preset;
    }

    /** Undo, redo or the assistant moved the components layer: names and deletions follow what is stored. */
    function resync() {
        var now = S.store.get().layers.components || 0;

        if (now === seen || !(S.boot.can && S.boot.can.css)) return;
        seen = now;
        S.wire.call('studio.blocks', 'list').then(function (answer) {
            var labels = answer.events[EVENT] && answer.events[EVENT].labels;

            if (!labels || typeof labels !== 'object' || now !== seen) return;
            var rows = S.boot.palette.filter(function (/** @type {any} */ row) { return !own(row) || row.preset in labels; }).map(function (/** @type {any} */ row) {
                return own(row) && labels[row.preset] !== row.label ? Object.assign({}, row, { label: String(labels[row.preset]) }) : row;
            });

            Object.keys(gone).forEach(function (key) {
                if (!(key in labels)) return;
                rows.push(Object.assign({}, gone[key], { label: String(labels[key]) }));
                delete gone[key];
            });
            if (rows.length === S.boot.palette.length && rows.every(function (/** @type {any} */ row, /** @type {number} */ i) { return row === S.boot.palette[i]; })) return;
            S.boot.palette = rows;
            S.palette.refresh();
        });
    }

    /** @param {any} state */
    function failed(state) {
        return state.status === 'stale' ? S.t('palette.own.stale') : S.t('status.failed');
    }

    /** @param {number} index */
    function rename(index) {
        var row = rowEl(index);
        var entry = item(index);
        var label = row && /** @type {HTMLElement | null} */ (row.querySelector('.studio-palette__label'));

        if (!row || !entry || !label) return;
        var host = /** @type {HTMLElement} */ (row);
        var field = /** @type {HTMLInputElement} */ (h('input', 'input studio-palette__own-input'));
        var error = h('p', 'studio-palette__own-error');
        var done = false;

        /** @param {string} text */
        function say(text) {
            error.textContent = text;
            error.hidden = !text;
            field.setAttribute('aria-invalid', text ? 'true' : 'false');
        }

        function cancel() {
            done = true;
            field.replaceWith(/** @type {HTMLElement} */ (label));
            error.remove();
            host.draggable = true;
        }

        function save() {
            var name = field.value.trim();

            if (done) return;
            if (!name) {
                say(S.t('palette.own.name_empty'));
                return void host.scrollIntoView({ block: 'nearest' });
            }
            if (name === entry.label) return cancel();
            done = true;
            send('component-rename', { key: entry.preset, label: name }).then(function (r) {
                if (!r.answer.ok) {
                    done = false;
                    say(r.state.reason === 'label' ? S.t('palette.own.name_empty') : failed(r.state));
                    return void field.focus();
                }
                landed(r.before, r.state.revision, S.boot.palette.map(function (/** @type {any} */ x, /** @type {number} */ i) {
                    return i === index ? Object.assign({}, x, { label: String(r.state.label || name) }) : x;
                }), index);
                S.wire.toast(S.t('palette.own.renamed'), 'success');
            });
        }

        S.palettePreview.hide(0);
        host.draggable = false;
        field.type = 'text';
        field.value = entry.label;
        field.maxLength = 60;
        field.setAttribute('aria-label', S.t('palette.own.name'));
        error.id = 'studio-palette-own-error';
        error.setAttribute('role', 'alert');
        error.hidden = true;
        field.setAttribute('aria-describedby', error.id);
        label.replaceWith(field);
        field.after(error);
        ['click', 'pointerdown', 'dblclick'].forEach(function (name) { field.addEventListener(name, function (event) { event.stopPropagation(); }); });
        field.addEventListener('input', function () { say(''); });
        field.addEventListener('keydown', function (event) {
            event.stopPropagation();
            if (event.key === 'Enter') { event.preventDefault(); save(); }
            if (event.key === 'Escape') { event.preventDefault(); cancel(); }
        });
        field.addEventListener('blur', function () { if (!done && field.isConnected && field.value.trim() && !error.textContent) save(); });
        field.focus({ preventScroll: true });
        field.select();
        host.scrollIntoView({ block: 'nearest' });
    }

    /** @param {number} index */
    function remove(index) {
        var entry = item(index);

        if (!entry) return;
        S.dialog.ask({ title: S.t('palette.own.remove_title', { name: entry.label }), content: S.t('palette.own.remove_text'), action: S.t('palette.own.remove'), danger: true }).then(function (yes) {
            if (!yes) return;
            send('component-remove', { key: entry.preset }).then(function (r) {
                if (r.state.status === 'refused') {
                    return void S.wire.toast(S.t('palette.own.in_use', { name: entry.label, places: S.plural(Number(r.state.places) || 1, 'palette.own.places') }), 'error');
                }
                if (!r.answer.ok) return void S.wire.toast(failed(r.state), 'error');
                gone[entry.preset] = entry;
                landed(r.before, r.state.revision, S.boot.palette.filter(function (/** @type {any} */ _x, /** @type {number} */ i) { return i !== index; }), -1);
                S.wire.toast(S.t('palette.own.removed', { name: entry.label }), 'success');
            });
        });
    }

    function build() {
        var list = h('div', 'menu');

        menu = h('div', 'studio-popover studio-menu studio-palette__own-menu');
        menu.setAttribute('popover', 'auto');
        list.setAttribute('role', 'menu');
        [['rename', 'draft', false], ['remove', 'remove', true]].forEach(function (spec) {
            var name = /** @type {string} */ (spec[0]);
            var entry = h('button', 'menu-item menu-item--' + (spec[2] ? 'danger' : 'default'));
            var glyph = S.icon(/** @type {string} */ (spec[1]));
            var text = h('span', 'menu-item__content');

            /** @type {HTMLButtonElement} */ (entry).type = 'button';
            entry.setAttribute('role', 'menuitem');
            entry.setAttribute('data-studio-palette-own-act', name);
            glyph.classList.add('menu-item__icon');
            text.appendChild(h('span', '', S.t('palette.own.' + name))).setAttribute('data-slot', 'label');
            entry.append(glyph, text);
            entry.addEventListener('click', function () {
                // The pick takes focus itself (the name field, the dialog): closing must not hand it back to «…».
                if (opener) opener.setAttribute('aria-expanded', 'false');
                opener = null;
                /** @type {HTMLElement} */ (menu).hidePopover();
                if (name === 'rename') rename(at);
                else remove(at);
            });
            list.appendChild(entry);
        });
        menu.appendChild(list);
        menu.addEventListener('keydown', function (event) {
            var all = /** @type {HTMLElement[]} */ (Array.prototype.slice.call(list.querySelectorAll('[role="menuitem"]')));
            var now = all.indexOf(/** @type {HTMLElement} */ (doc.activeElement));

            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            all[(now + (event.key === 'ArrowDown' ? 1 : -1) + all.length) % all.length].focus();
        });
        menu.addEventListener('toggle', function (event) {
            if (/** @type {any} */ (event).newState === 'open' || !opener) return;
            opener.setAttribute('aria-expanded', 'false');
            if (/** @type {HTMLElement} */ (menu).contains(doc.activeElement) || doc.activeElement === doc.body) opener.focus({ preventScroll: true });
        });
        doc.body.appendChild(menu);

        return menu;
    }

    /** @param {number} index @param {string} label */
    function button(index, label) {
        var more = S.controls.iconButton({ icon: 'more', tip: S.t('palette.own.more', { name: label }), onClick: function () {} });

        more.classList.add('studio-palette__own');
        more.setAttribute('data-studio-palette-own', '');
        more.setAttribute('aria-haspopup', 'menu');
        more.removeAttribute('data-tooltip');
        // The row inserts its block on click and starts a drag on press: the menu button keeps both to itself.
        ['pointerdown', 'dragstart'].forEach(function (name) { more.addEventListener(name, function (event) { event.stopPropagation(); }); });
        more.addEventListener('click', function (event) {
            var pop = menu || build();
            var box = more.getBoundingClientRect();
            var first = /** @type {HTMLElement | null} */ (pop.querySelector('[role="menuitem"]'));

            event.stopPropagation();
            at = index;
            opener = more;
            more.setAttribute('aria-expanded', 'true');
            S.palettePreview.hide(0);
            pop.style.left = Math.max(0, box.left) + 'px';
            pop.style.top = box.bottom + 'px';
            pop.showPopover();
            // No room under a row at the bottom of the list: the menu opens above it.
            if (box.bottom + pop.offsetHeight > global.innerHeight) pop.style.top = Math.max(0, box.top - pop.offsetHeight) + 'px';
            if (first) first.focus();
        });

        return more;
    }

    S.store.on('layers', resync);
    S.paletteOwn = { button: button };
})(window);
