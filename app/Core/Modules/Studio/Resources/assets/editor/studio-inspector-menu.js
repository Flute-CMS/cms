// @ts-check
/**
 * The inspector head's «…» menu: the selected block's actions with their glyphs and shortcuts, delete
 * last. Filled as it opens; the button is its popover invoker, so a second press closes it.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.inspectorMenu) return;

    var doc = global.document;
    /** Label/tip key, glyph, `S.app.act` op; an empty name = hide or show. */
    var ACTIONS = [['duplicate', 'duplicate', 'duplicate'], ['', '', 'toggle'], ['up', 'up', 'up'], ['down', 'down', 'down'], ['remove', 'remove', 'remove']];
    var menu = /** @type {HTMLElement | null} */ (null);
    var more = /** @type {HTMLElement | null} */ (null);

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    function close() {
        if (menu && menu.matches(':popover-open')) menu.hidePopover();
    }

    /** @param {KeyboardEvent} event */
    function keys(event) {
        var all = /** @type {HTMLElement[]} */ (Array.prototype.slice.call(/** @type {HTMLElement} */ (menu).querySelectorAll('[role="menuitem"]')));
        var at = all.indexOf(/** @type {HTMLElement} */ (doc.activeElement));
        var to = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: all.length - 1 }[event.key];
        var char = event.key.length === 1 && !event.metaKey && !event.ctrlKey ? event.key.toLowerCase() : '';

        // Typeahead: the next item after the focused one whose label starts with the letter.
        if (char) to = all.findIndex(function (item, i) { return i > at && (item.textContent || '').trim().toLowerCase().indexOf(char) === 0; });
        if (char && to === -1) to = all.findIndex(function (item) { return (item.textContent || '').trim().toLowerCase().indexOf(char) === 0; });
        if (to === undefined || to === -1) return;
        event.preventDefault();
        all[(to + all.length) % all.length].focus();
    }

    /** @param {string} glyph @param {string} text @param {string} keys @param {boolean} danger @param {() => void} run */
    function entry(glyph, text, keys, danger, run) {
        var item = /** @type {HTMLButtonElement} */ (node('button', 'menu-item menu-item--' + (danger ? 'danger' : 'default')));
        var content = node('span', 'menu-item__content');
        var label = node('span', '', text);
        var icon = S.icon(glyph);

        item.type = 'button';
        item.tabIndex = -1;
        item.setAttribute('role', 'menuitem');
        icon.classList.add('menu-item__icon');
        label.setAttribute('data-slot', 'label');
        content.appendChild(label);
        item.append(icon, content);
        if (keys) {
            var kbd = node('kbd', 'kbd studio-inspector__keys');

            kbd.appendChild(node('span', 'kbd__content', S.controls.keys(keys)));
            item.appendChild(kbd);
        }
        item.addEventListener('click', function () {
            close();
            run();
        });

        return item;
    }

    /** @param {Event} event */
    function fill(event) {
        var sel = S.store.get().selection;
        var row = sel && S.store.block(sel.doc, sel.id);
        var list = node('div', 'menu');
        var box = /** @type {HTMLElement} */ (more).getBoundingClientRect();
        var pop = /** @type {HTMLElement} */ (menu);

        if (/** @type {any} */ (event).newState !== 'open') return;
        if (!sel || !row) return event.preventDefault();
        list.setAttribute('role', 'menu');
        list.setAttribute('aria-label', S.t('block.toolbar'));
        var mine = !!(S.foreignInserts && S.foreignInserts.mine(sel.doc));

        ACTIONS.filter(function (action) { return action[2] !== 'duplicate' || !mine; }).forEach(function (action) {
            var name = action[0] || (row.hidden ? 'show' : 'hide');

            // Template and styles are for the few who write code: an entry here, not a tab beside «Настройки».
            if (action[2] === 'remove' && !mine && S.boot.can && S.boot.can.css) {
                list.appendChild(entry('code', S.t('inspector.code_open'), '', false, function () { S.inspector.open('code'); })).setAttribute('data-studio-menu-code', '');
            }
            if (action[2] === 'remove') list.appendChild(node('div', 'separator')).setAttribute('role', 'separator');
            list.appendChild(entry(action[1] || name, S.t('block.' + name), S.t('tip.' + name).split(' · ')[1] || '', action[2] === 'remove', function () {
                S.app.act(sel.doc, sel.id, action[2]);
            }));
        });
        pop.replaceChildren(list);
        // Right edge on the button's right edge: no measuring before the first frame.
        pop.style.top = box.bottom + 'px';
        pop.style.left = 'auto';
        pop.style.right = Math.max(0, doc.documentElement.clientWidth - box.right) + 'px';
    }

    /** @param {Event} event */
    function toggled(event) {
        var open = /** @type {any} */ (event).newState === 'open';
        var first = /** @type {HTMLElement | null} */ (/** @type {HTMLElement} */ (menu).querySelector('[role="menuitem"]'));
        var button = /** @type {HTMLElement} */ (more);

        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!open) {
            if (/** @type {HTMLElement} */ (menu).contains(doc.activeElement) || doc.activeElement === doc.body) button.focus({ preventScroll: true });

            return;
        }
        if (first) first.focus();
    }

    /** @param {HTMLElement} button */
    function attach(button) {
        more = button;
        menu = node('div', 'studio-popover studio-menu studio-inspector__menu');
        menu.setAttribute('popover', 'auto');
        button.setAttribute('aria-haspopup', 'menu');
        button.setAttribute('aria-expanded', 'false');
        /** @type {HTMLButtonElement} */ (button).popoverTargetElement = menu;
        menu.addEventListener('keydown', keys);
        menu.addEventListener('beforetoggle', fill);
        menu.addEventListener('toggle', toggled);
        // A click into the canvas iframe never reaches this document; the shell only loses focus.
        global.addEventListener('blur', close);
        doc.body.appendChild(menu);
    }

    S.inspectorMenu = { attach: attach, close: close };
})(window);
