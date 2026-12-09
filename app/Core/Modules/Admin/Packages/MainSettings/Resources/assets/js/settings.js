// @ts-check
/**
 * Main settings page: rail search and keyword chips. Changes are saved only through the unsaved-changes strip, never instantly.
 * Loaded by the page on every visit (htmx swap), so listeners install once.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    /** @param {string|null|undefined} text @returns {string} */
    function normalise(text) {
        return (text || '').toLowerCase().replace(/ё/g, 'е').replace(/\s+/g, ' ').trim();
    }

    // Each word matches by its stem, so «валюта» finds «валюты» and "currency" finds "currencies".
    /** @param {string} text @param {string} q */
    function matches(text, q) {
        return q.split(' ').every(function (word) {
            var stem = word.length > 4 ? word.replace(/[аеиоуыэюяйьaeiouy]+$/, '') : word;
            return text.indexOf(stem) !== -1;
        });
    }

    /** @param {Element} root @param {string} id */
    function panelOf(root, id) {
        return root.querySelector('[data-flute-tab-panel="' + (global.CSS ? CSS.escape(id) : id) + '"]');
    }

    /** @param {HTMLElement} item @param {Element} root */
    function haystack(item, root) {
        if (item.dataset.searchText === undefined) {
            var text = item.textContent || '';
            var panel = panelOf(root, item.getAttribute('data-flute-tab') || '');
            if (panel) {
                panel.querySelectorAll('.flute-field__label, .flute-settings-group__title, .flute-settings-group__summary')
                    .forEach(function (label) {
                        text += ' ' + label.textContent;
                    });
            }
            item.dataset.searchText = normalise(text);
        }
        return item.dataset.searchText;
    }

    /** @param {HTMLInputElement} input */
    function filter(input) {
        const root = input.closest('.flute-settings');
        if (!root) {
            return;
        }
        var q = normalise(input.value);
        /** @type {HTMLElement[]} */
        var visible = [];
        root.querySelectorAll('.flute-settings__navitem').forEach(function (node) {
            var item = /** @type {HTMLElement} */ (node);
            var match = q === '' || matches(haystack(item, root), q);
            item.hidden = !match;
            if (match) {
                visible.push(item);
            }
        });
        root.querySelectorAll('.flute-settings__navgroup').forEach(function (group) {
            /** @type {HTMLElement} */ (group).hidden = !group.querySelector('.flute-settings__navitem:not([hidden])');
        });
        root.querySelectorAll('[data-flute-settings-noresults]').forEach(function (empty) {
            /** @type {HTMLElement} */ (empty).hidden = visible.length > 0;
        });
        // The open tab no longer matches the query, so the content area shows the empty state instead.
        root.classList.toggle('is-search-empty', visible.length === 0);
        var active = /** @type {HTMLElement|null} */ (root.querySelector('.flute-settings__navitem.is-active'));
        // In the folded rail a pick closes the list and takes the focus out of the field mid-word.
        if (q !== '' && visible.length && (!active || active.hidden) && !root.classList.contains('is-picking')) {
            visible[0].click();
        }
        // The rail thumb follows its tab on resize; items just moved.
        global.dispatchEvent(new Event('resize'));
        return visible;
    }

    /** @param {HTMLInputElement} input */
    function jump(input) {
        var visible = filter(input) || [];
        var q = normalise(input.value);
        if (!visible.length || q === '') {
            return;
        }
        var root = /** @type {Element} */ (input.closest('.flute-settings'));
        for (var i = 0; i < visible.length; i++) {
            var id = visible[i].getAttribute('data-flute-tab') || '';
            var panel = panelOf(root, id);
            var fields = panel ? panel.querySelectorAll('.flute-field[data-field]') : [];
            for (var j = 0; j < fields.length; j++) {
                var label = fields[j].querySelector('.flute-field__label');
                if (label && matches(normalise(label.textContent), q)) {
                    global.location.hash = id + '~' + fields[j].getAttribute('data-field');
                    return;
                }
            }
            // A word that names a group ("captcha") lands on the group's first field.
            var titles = panel ? panel.querySelectorAll('.flute-settings-group__title') : [];
            for (var k = 0; k < titles.length; k++) {
                var group = titles[k].closest('.flute-settings-group');
                var first = group && matches(normalise(titles[k].textContent), q) ? group.querySelector('.flute-field[data-field]') : null;
                if (first) {
                    global.location.hash = id + '~' + first.getAttribute('data-field');
                    return;
                }
            }
        }
        visible[0].click();
    }

    var removeText = (doc.currentScript && doc.currentScript.getAttribute('data-remove')) || '';

    // An old link to a section that now lives on another screen opens that screen.
    try {
        var moved = JSON.parse((doc.currentScript && doc.currentScript.getAttribute('data-moved')) || '{}');
        var wanted = global.location.hash.slice(1).split('~')[0];
        var here = wanted && doc.querySelector('[data-flute-tab-panel="' + CSS.escape(wanted) + '"]');
        if (moved[wanted] && !here) global.location.replace(moved[wanted] + global.location.hash);
    } catch (e) { /* no redirect map */ }

    /** @param {string} value */
    function tagList(value) {
        return value.split(',').map(function (t) { return t.trim(); }).filter(Boolean);
    }

    /**
     * Keywords stay one comma-separated string per language in the real input;
     * the admin sees chips and adds a word with Enter.
     * @param {HTMLInputElement} input
     */
    function tags(input) {
        var wrap = doc.createElement('div');
        wrap.className = 'flute-picker';
        var field = doc.createElement('div');
        field.className = 'flute-picker__field flute-settings-tags';
        var entry = doc.createElement('input');
        entry.type = 'text';
        entry.className = 'flute-settings-tags__entry';
        entry.placeholder = input.placeholder;
        entry.autocomplete = 'off';
        var caption = input.closest('.flute-field');
        caption = caption && caption.querySelector('.flute-field__label');
        entry.setAttribute('aria-label', ((caption && caption.textContent) || '').replace(/\s+/g, ' ').trim());
        field.appendChild(entry);
        wrap.appendChild(field);

        function render() {
            field.querySelectorAll('.flute-picker__chip').forEach(function (chip) { chip.remove(); });
            tagList(input.value).forEach(function (tag) {
                var chip = doc.createElement('span');
                chip.className = 'flute-picker__chip';
                var label = doc.createElement('span');
                label.className = 'flute-picker__chip-label';
                label.textContent = tag;
                var x = doc.createElement('button');
                x.type = 'button';
                x.className = 'flute-picker__chip-x';
                x.textContent = '×';
                x.setAttribute('aria-label', (removeText + ' ' + tag).trim());
                x.addEventListener('click', function () {
                    write(tagList(input.value).filter(function (t) { return t !== tag; }));
                });
                chip.append(label, x);
                field.insertBefore(chip, entry);
            });
        }

        /** @param {string[]} list */
        function write(list) {
            input.value = list.join(', ');
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            render();
        }

        function add() {
            var list = tagList(input.value);
            tagList(entry.value).forEach(function (tag) {
                if (list.indexOf(tag) === -1) list.push(tag);
            });
            entry.value = '';
            write(list);
        }

        entry.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ',') {
                e.preventDefault();
                add();
            } else if (e.key === 'Backspace' && entry.value === '') {
                write(tagList(input.value).slice(0, -1));
            }
        });
        // A word typed but not confirmed is still saved.
        entry.addEventListener('blur', function () { if (entry.value.trim() !== '') add(); });
        field.addEventListener('click', function (e) { if (e.target === field) entry.focus(); });
        if (input.form) {
            input.form.addEventListener('reset', function () { setTimeout(render, 0); });
        }

        input.hidden = true;
        /** @type {HTMLElement} */ (input.parentNode).insertBefore(wrap, input);
        render();
    }

    function enhance() {
        doc.querySelectorAll('.flute-field[data-field="keywords"] input.flute-field__control:not([data-tags-ready])')
            .forEach(function (node) {
                node.setAttribute('data-tags-ready', '');
                tags(/** @type {HTMLInputElement} */ (node));
            });
    }

    enhance();

    if (!global.__fluteSettingsUi) {
        global.__fluteSettingsUi = true;
        var jumpTimer = 0;

        doc.addEventListener('DOMContentLoaded', enhance);
        doc.addEventListener('htmx:afterSettle', enhance);
        doc.addEventListener('flute:admin.component.reloaded', enhance);

        doc.addEventListener('input', function (e) {
            var t = /** @type {Element} */ (e.target);
            if (t instanceof HTMLInputElement && t.matches('[data-flute-settings-search]')) {
                filter(t);
                // Once typing pauses, the first matching field is scrolled to and flashed, as on Enter.
                global.clearTimeout(jumpTimer);
                var search = t;
                jumpTimer = global.setTimeout(function () {
                    if (doc.activeElement === search && search.value.trim().length > 2) {
                        jump(search);
                    }
                }, 700);
            }
        });

        doc.addEventListener('keydown', function (e) {
            var t = /** @type {Element} */ (e.target);
            if (!(t instanceof HTMLInputElement) || !t.matches('[data-flute-settings-search]')) {
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                jump(t);
            } else if (e.key === 'Escape' && t.value !== '') {
                t.value = '';
                filter(t);
            }
        });
    }
})(window);
