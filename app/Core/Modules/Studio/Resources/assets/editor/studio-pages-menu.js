// @ts-check
/**
 * Page card inside the expanded island: the open page with its state, settings and delete, the save line, Preview /
 * Publish, then «Новая страница» and the search over the site's pages (home first, the open one checked).
 * Arrows rove, a letter jumps, ↓ from the search enters the list; the island owns Esc and closing.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.pagesMenu) return;

    var doc = global.document;
    var SEARCH_FROM = 9;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function make(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text !== undefined) node.textContent = text;

        return node;
    }

    function close() {
        S.island.expand(false);
    }

    /** @param {string} name @param {string} text */
    function slot(name, text) {
        var span = make('span', '', text);

        span.setAttribute('data-slot', name);

        return span;
    }

    /** @param {string} state */
    function dot(state) {
        var node = make('span', 'studio-dot');

        node.setAttribute('data-studio-page-state', state);

        return node;
    }

    /**
     * Kit menu-item for one page: glyph, name (wraps, never cut) over its address, a chip for a state that needs
     * attention (not published, unpublished edits), the check on the open one.
     * @param {any} page
     */
    function row(page) {
        var button = /** @type {HTMLButtonElement} */ (make('button', 'menu-item menu-item--default'));
        var content = make('span', 'menu-item__content');
        var indicator = make('span', 'menu-item__indicator');
        var glyph = S.icon(page.home ? 'home' : 'page');
        var mark = S.icon('check');

        button.type = 'button';
        button.setAttribute('role', 'menuitem');
        button.setAttribute('data-studio-page-row', '');
        button.tabIndex = -1;
        button.setAttribute('data-selected', page.current ? 'true' : 'false');
        if (page.current) button.setAttribute('aria-current', 'page');
        glyph.classList.add('menu-item__icon');
        content.append(slot('label', page.name), slot('description', page.url || S.t('pages.no_slug')));
        mark.setAttribute('data-slot', 'menu-item-indicator--checkmark');
        indicator.setAttribute('aria-hidden', 'true');
        indicator.append(mark);
        button.append(glyph, content);
        if (page.shadowed) {
            content.append(slot('description', S.t('pages.shadowed')));
            button.append(make('span', 'studio-page-chip', S.t('pages.shadowed_chip')));
        } else if (!page.published) button.append(make('span', 'studio-page-chip', S.t('pages.unpublished')));
        else if (page.edited) button.append(make('span', 'studio-page-chip', S.t('pages.edited')));
        button.append(indicator);
        if (!page.url) {
            button.disabled = true;
            button.setAttribute('data-disabled', 'true');
        }
        button.addEventListener('click', function () { close(); S.pages.go(page.url); });

        return button;
    }

    /** @param {HTMLElement} host */
    function rows(host) {
        return /** @type {HTMLElement[]} */ (Array.from(host.querySelectorAll('[role="menuitem"]:not(:disabled)'))).filter(function (node) { return !node.hidden; });
    }

    /** @param {HTMLElement} host @param {HTMLInputElement | null} search */
    function rove(host, search) {
        host.addEventListener('keydown', function (event) {
            var list = rows(host);
            var at = list.indexOf(/** @type {HTMLElement} */ (doc.activeElement));
            var next = -1;

            if (event.key === 'ArrowUp' && at === 0 && search) {
                event.preventDefault();
                search.focus();
                return;
            }
            if (event.key === 'ArrowDown') next = at + 1;
            else if (event.key === 'ArrowUp') next = at - 1 + list.length;
            else if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = list.length - 1;
            else if (event.key.length === 1 && !event.metaKey && !event.ctrlKey) {
                var letter = event.key.toLocaleLowerCase();
                /** @param {HTMLElement} node */
                var starts = function (node) { return (node.textContent || '').trim().toLocaleLowerCase().indexOf(letter) === 0; };

                next = list.findIndex(function (node, i) { return i > at && starts(node); });
                if (next === -1) next = list.findIndex(starts);
            }
            if (next < 0 || !list.length) return;
            event.preventDefault();
            list[next % list.length].focus();
        });
    }

    /** Kit search field (prototype in dialogs.blade.php); kit controls.js clears it on the X. */
    function find() {
        var proto = /** @type {HTMLTemplateElement} */ (doc.querySelector('template[data-studio-search]'));
        var field = /** @type {HTMLElement} */ (/** @type {Element} */ (proto.content.firstElementChild).cloneNode(true));
        var input = /** @type {HTMLInputElement} */ (field.querySelector('input'));

        field.querySelectorAll('[data-slot="field-error"], [data-slot="description"]').forEach(function (n) { n.remove(); });
        ['id', 'name', 'data-field', 'aria-describedby'].forEach(function (a) { input.removeAttribute(a); });
        field.classList.add('studio-pages__search');
        input.setAttribute('aria-label', S.t('pages.search'));
        input.placeholder = S.t('pages.search');

        return field;
    }

    /**
     * The search (past a handful of pages) and «Новая страница» sit above the list and stay put while it scrolls.
     * @param {HTMLInputElement} input @param {HTMLElement} menu @param {HTMLElement} none @param {HTMLElement} host
     */
    function filter(input, menu, none, host) {
        input.addEventListener('input', function () {
            var needle = input.value.trim().toLocaleLowerCase();
            var shown = 0;

            menu.querySelectorAll('[data-studio-page-row]').forEach(function (node) {
                var hide = needle !== '' && (node.textContent || '').toLocaleLowerCase().indexOf(needle) === -1;

                /** @type {HTMLElement} */ (node).hidden = hide;
                if (!hide) shown++;
            });
            none.hidden = shown > 0;
            none.textContent = S.t('pages.nothing', { q: input.value.trim() });
        });
        input.addEventListener('keydown', function (event) {
            var first = rows(host)[0];

            if (event.key === 'ArrowDown' && first) {
                event.preventDefault();
                first.focus();
            } else if (event.key === 'Enter' && first && input.value.trim()) {
                event.preventDefault();
                first.click();
            }
        });
    }

    /** @param {HTMLElement} bar @param {HTMLElement} host @returns {HTMLElement | null} what takes focus */
    function list(bar, host) {
        var pages = S.boot.pages || [];
        var menu = make('div', 'menu');
        var none = make('p', 'studio-pages__none');
        /** @type {HTMLInputElement | null} */
        var search = null;

        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', S.t('pages.title'));
        pages.forEach(function (/** @type {any} */ page) { menu.append(row(page)); });
        none.hidden = true;
        host.replaceChildren(menu, none);
        if (pages.length >= SEARCH_FROM) {
            var field = find();

            search = /** @type {HTMLInputElement} */ (field.querySelector('input'));
            filter(search, menu, none, host);
            bar.append(field);
        }
        if (S.boot.can.edit) {
            var add = /** @type {HTMLButtonElement} */ (make('button', 'studio-island__btn studio-pages__new'));

            add.type = 'button';
            add.setAttribute('data-studio-pages-new', '');
            add.append(S.icon('new-page'), make('span', '', S.t('pages.new')));
            add.addEventListener('click', function () { close(); S.pages.create(); });
            bar.append(add);
        }
        rove(host, search);
        var current = /** @type {HTMLElement | null} */ (menu.querySelector('[aria-current]'));

        if (current) {
            var shown = current;

            // Centred in the list: at its edge the current page would sit under the scroll fade.
            global.requestAnimationFrame(function () {
                var box = shown.closest('.studio-island__pages');
                if (!box) return shown.scrollIntoView({ block: 'nearest' });
                var row = shown.getBoundingClientRect();
                var frame = box.getBoundingClientRect();
                box.scrollTop += row.top - frame.top - (frame.height - row.height) / 2;
            });
        }

        return search || current || /** @type {HTMLElement | null} */ (menu.querySelector('[role="menuitem"]:not(:disabled)'));
    }

    /** The card closes before `fn` runs. @param {string} hook @param {string} icon @param {string} label @param {() => void} fn */
    function action(hook, icon, label, fn) {
        var button = /** @type {HTMLButtonElement} */ (make('button', 'studio-island__btn'));

        button.type = 'button';
        button.setAttribute(hook, '');
        button.append(S.icon(icon), make('span', '', label));
        button.addEventListener('click', function () { close(); fn(); });

        return button;
    }

    /** Round icon-only island button; the tip is its name. @param {string} hook @param {string} icon @param {string} tip @param {() => void} fn */
    function glyph(hook, icon, tip, fn) {
        var button = action(hook, icon, '', fn);

        button.classList.add('studio-island__icon');
        button.setAttribute('aria-label', tip);
        button.setAttribute('data-tooltip', tip);
        /** @type {Element} */ (button.lastElementChild).remove();

        return button;
    }

    /** Settings and delete of the open page, beside its state. @param {any} page */
    function tools(page) {
        var box = make('div', 'studio-island__tools');
        var can = S.boot.can || {};

        if (!can.edit || !S.boot.page) return box;
        if (S.pageSettings) box.append(glyph('data-studio-island-settings', 'gear', S.t('pages.settings'), function () { S.pageSettings.open(); }));
        if (S.pageDelete && page && !page.home) box.append(glyph('data-studio-island-delete', 'remove', S.t('pages.delete'), function () { S.pageDelete.ask(); }));

        return box;
    }

    /** @param {HTMLElement} card @returns {HTMLElement | null} what takes focus */
    function card(card) {
        var line = note();
        var page = (S.boot.pages || []).find(function (/** @type {any} */ p) { return p.current; });
        var state = page && page.published ? 'published' : 'draft';
        var name = doc.querySelector('[data-studio-page-name]');
        var head = make('div', 'studio-island__head');
        var title = make('div', 'studio-island__title');
        var chip = make('span', 'studio-island__chip');
        var side = tools(page);
        var actions = make('div', 'studio-island__actions');
        var bar = make('div', 'studio-pages__bar');
        var host = make('div', 'studio-island__pages studio-menu');
        var preview = make('a', 'studio-island__btn');
        var can = S.boot.can || {};

        title.append(make('strong', 'studio-island__heading', name ? String(name.textContent) : ''));
        var path = S.boot.page ? S.boot.page.path : S.boot.foreign ? S.boot.foreign.path : '';

        if (path) title.append(make('span', 'studio-island__path', String(path)));
        // A page Studio does not own has no draft of its own to publish.
        if (S.boot.foreign && !S.boot.page) chip.append(make('span', '', S.t(S.boot.foreign.missing ? 'pages.absent.chip' : 'foreign.chip')));
        else chip.append(dot(state), make('span', '', S.t('pages.' + state)));
        side.prepend(chip);
        head.append(title, side);
        preview.setAttribute('href', S.boot.urls.preview);
        preview.setAttribute('target', '_blank');
        preview.setAttribute('rel', 'noopener');
        preview.setAttribute('data-studio-island-preview', '');
        preview.append(S.icon('preview'), make('span', '', S.t('topbar.preview')));
        preview.addEventListener('click', close);
        // No page here yet: its preview would be the 404.
        if (!(S.boot.foreign && S.boot.foreign.missing)) actions.append(preview);
        if (can.publish && S.publish) actions.append(action('data-studio-island-publish', 'published', S.t('topbar.publish'), function () { S.publish.open(); }));
        host.setAttribute('data-studio-pages-menu', '');
        card.replaceChildren(head);
        if (line) card.append(make('p', 'studio-island__note', line));
        card.append(actions, bar, host);

        return list(bar, host);
    }

    var savedAt = '';

    /** One line under the card head: when the draft was last saved and what is still unpublished. */
    function note() {
        var n = (S.store.get().pending || { count: 0 }).count;

        return [savedAt ? S.t('island.saved', { time: savedAt }) : '', n ? S.t('island.pending', { count: n }) : ''].filter(Boolean).join(' · ');
    }

    /** Remembers when a save last landed (store loads after this file). */
    function watch() {
        var was = S.store.get().status;

        S.store.on('status', function (/** @type {any} */ state) {
            if (was === 'saving' && state.status === 'idle') savedAt = new Date().toLocaleTimeString(doc.documentElement.lang || 'en', { hour: '2-digit', minute: '2-digit' });
            was = state.status;
        });
    }

    function isOpen() {
        return !!S.island && doc.querySelector('[data-studio-island]')?.getAttribute('data-form') === 'expanded';
    }

    /**
     * Light dismiss: Esc (before the editor sees it), a press outside, focus leaving, the window losing focus
     * (a click into the canvas iframe). ⌘/ toggles the card from anywhere in the shell except text editing.
     * Focus is not trapped: the card is a non-modal disclosure.
     */
    function dismiss() {
        var shape = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-island-shape]'));

        if (!shape) return;
        var box = shape;

        doc.addEventListener('keydown', function (event) {
            var target = /** @type {HTMLElement} */ (event.target);

            if (isOpen() && event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close();
            } else if (S.island && (event.metaKey || event.ctrlKey) && event.key === '/' && !target.closest('input, textarea, [contenteditable], .cm-editor') && !doc.querySelector('dialog[open]')) {
                event.preventDefault();
                S.island.expand();
            }
        }, true);
        doc.addEventListener('pointerdown', function (event) {
            if (isOpen() && !box.contains(/** @type {Node} */ (event.target))) close();
        });
        box.addEventListener('focusout', function (event) {
            var to = /** @type {Node | null} */ (event.relatedTarget);

            if (isOpen() && to && !box.contains(to)) close();
        });
        global.addEventListener('blur', function () { if (isOpen()) close(); });
    }

    dismiss();
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', watch);
    else global.setTimeout(watch);

    S.pagesMenu = {
        /** The topbar's page button (and S.pages.open) toggle the island card. */
        open: function () { S.island.expand(); },
        card: card,
    };
})(window);
