// @ts-check
/**
 * The «?» menu in the topbar (first steps, shortcut sheet, hints again, the hints switch, documentation),
 * the shortcut sheet built from `S.keys.map()`, and the narrow-screen notice's copy button.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.hints || S.hintsHelp) return;

    var doc = global.document;
    var menu = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-help-menu]'));
    var sheetBox = /** @type {HTMLDialogElement | null} */ (doc.querySelector('dialog[data-studio-keysheet]'));
    var mac = /Mac|iP(hone|ad|od)/.test(global.navigator.platform || global.navigator.userAgent);
    /** @type {(() => void) | null} */
    var unanchor = null;
    /** @type {(HTMLElement & { setValue(on: boolean): void }) | null} */
    var toggle = null;

    /** @param {string} key */
    function glyph(key) {
        /** @type {Record<string, string>} */
        var names = mac ? { mod: '⌘', shift: '⇧', Alt: '⌥ Option', Delete: '⌦', Backspace: '⌫', Enter: '↵' } : { mod: 'Ctrl', shift: 'Shift', Alt: 'Alt', Delete: 'Delete', Backspace: 'Backspace', Enter: 'Enter' };

        return names[key] || key;
    }

    /** @param {string[]} combo */
    function chord(combo) {
        var box = doc.createElement('kbd');
        var text = doc.createElement('span');

        box.className = 'kbd';
        text.className = 'kbd__content';
        text.textContent = combo.map(glyph).join(mac ? '' : '+');
        box.appendChild(text);

        return box;
    }

    function sheet() {
        if (!sheetBox) return;
        var body = /** @type {HTMLElement} */ (sheetBox.querySelector('[data-studio-keysheet-body]'));
        /** @type {Record<string, HTMLElement>} */
        var groups = {};

        body.replaceChildren();
        S.keys.map().forEach(function (entry) {
            var list = groups[entry.group];
            var row = doc.createElement('div');
            var label = doc.createElement('span');
            var keys = doc.createElement('span');

            if (!list) {
                var head = doc.createElement('h3');

                head.className = 'studio-keysheet__group';
                head.textContent = S.t('help.groups.' + entry.group);
                list = groups[entry.group] = doc.createElement('div');
                list.className = 'studio-keysheet__list';
                body.append(head, list);
            }
            row.className = 'studio-keysheet__row';
            label.textContent = S.t('help.shortcuts.' + entry.name);
            keys.className = 'studio-keysheet__keys';
            entry.keys.forEach(function (combo, i) {
                if (i) keys.appendChild(doc.createTextNode(S.t('help.or')));
                keys.appendChild(chord(combo));
            });
            row.append(label, keys);
            list.appendChild(row);
        });
        if (menu && menu.matches(':popover-open')) menu.hidePopover();
        if (!sheetBox.open) sheetBox.showModal();
    }

    function openMenu() {
        var button = doc.querySelector('[data-studio-help-open]');

        if (menu && button && !menu.matches(':popover-open')) /** @type {any} */ (menu).showPopover({ source: button });
    }

    /** @param {string} item */
    function pick(item) {
        if (menu) menu.hidePopover();
        if (item === 'keys') sheet();
        else if (item === 'start' && S.hintsSteps) S.hintsSteps.open();
        else if (item === 'again') {
            S.hints.reset();
            if (toggle) toggle.setValue(true);
            S.island.say({ text: S.t('help.again_done'), glyph: 'bulb' });
        }
    }

    if (menu) {
        var host = menu.querySelector('[data-studio-help-switch]');

        menu.addEventListener('beforetoggle', function (event) {
            var open = /** @type {any} */ (event).newState === 'open';
            var button = doc.querySelector('[data-studio-help-open]');

            if (button) button.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (unanchor) unanchor();
            unanchor = null;
            if (!open) return;
            if (!toggle && host) {
                toggle = /** @type {any} */ (S.controls.toggle({ label: S.t('help.hints'), checked: S.hints.enabled(), onChange: function (on) { S.hints.setEnabled(on); } }));
                host.appendChild(/** @type {HTMLElement} */ (toggle));
            }
            if (toggle) toggle.setValue(S.hints.enabled());
            if (button && global.FlutePosition) unanchor = global.FlutePosition.anchor(button, menu, { placement: 'bottom-end', offset: 6 });
        });
        menu.addEventListener('toggle', function (event) {
            var first = /** @type {HTMLElement | null} */ (menu && menu.querySelector('[role="menuitem"]'));

            if (/** @type {any} */ (event).newState === 'open' && first) first.focus();
        });
        menu.addEventListener('click', function (event) {
            var item = /** @type {Element} */ (event.target).closest('[data-studio-help]');

            if (item) pick(String(item.getAttribute('data-studio-help')));
        });
        menu.addEventListener('keydown', function (event) {
            var items = /** @type {HTMLElement[]} */ (Array.prototype.slice.call(/** @type {HTMLElement} */ (menu).querySelectorAll('[role="menuitem"], input')));
            var at = items.indexOf(/** @type {HTMLElement} */ (doc.activeElement));

            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            items[(at + (event.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
        });
    }

    if (sheetBox) {
        var shut = sheetBox.querySelector('[data-studio-keysheet-close]');

        if (shut) shut.addEventListener('click', function () { /** @type {HTMLDialogElement} */ (sheetBox).close(); });
        sheetBox.addEventListener('click', function (event) {
            if (event.target === sheetBox) /** @type {HTMLDialogElement} */ (sheetBox).close();
        });
    }

    var copy = doc.querySelector('[data-studio-narrow-copy]');

    if (copy) copy.addEventListener('click', function () {
        var button = /** @type {HTMLElement} */ (copy);
        var label = button.querySelector('span');

        global.navigator.clipboard.writeText(global.location.href).then(function () {
            if (label) label.textContent = String(button.getAttribute('data-copied'));
        }, function () { /* no clipboard: the address bar still has it */ });
    });

    S.hintsHelp = { sheet: sheet, open: openMenu };
})(window);
