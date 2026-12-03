// @ts-check
/**
 * The picker's DOM in the left panel as `FluteStudio.paletteView`: header, rows grouped under sticky headings,
 * the group chips and the notices. State and filtering stay in studio-palette.js.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.paletteView) return;

    var doc = global.document;
    var SKELETON = 7;
    var view = /** @type {any} */ (null);

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {HTMLElement} root @param {string} selector */
    function one(root, selector) {
        return /** @type {HTMLElement} */ (root.querySelector(selector));
    }

    /**
     * @param {{ input: () => void, back: () => void, pick: (index: number, edit: boolean) => void, hover: (index: number) => void, leave: () => void, drag: (index: number, on: boolean) => void }} on
     */
    function build(on) {
        if (view) return view;
        var root = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-palette]'));

        if (!root) return null;
        var input = /** @type {HTMLInputElement} */ (one(root, '[data-slot="search-field-input"]'));
        var field = one(root, '.search-field');
        var head = h('header', 'studio-palette__head');
        var names = h('div', 'studio-palette__names');
        var back = S.controls.iconButton({ icon: 'back', tip: S.t('palette.back') + ' · Esc', onClick: function () { on.back(); } });

        names.append(h('h2', 'studio-palette__title', S.t('palette.title')), h('p', 'studio-palette__where'));
        head.append(back, names);
        root.prepend(head);

        view = {
            root: root, input: input, field: field, on: on, back: back,
            where: one(root, '.studio-palette__where'), chips: one(root, '.studio-palette__chips'),
            list: one(root, '.studio-palette__rows'), miss: one(root, '.studio-palette__miss'), empty: one(root, '.studio-palette__empty'),
            action: one(root, '[data-studio-palette-modules]'), keys: one(root, '.studio-palette__keys'),
            full: one(root, '.studio-palette__full'), fullText: one(root, '.studio-palette__full-text'),
            only: one(root, '.studio-palette__only'), onlyText: one(root, '.studio-palette__only-text'),
            /** @type {HTMLElement[]} */ heads: [],
        };

        one(root, '[data-slot="search-field-clear-button"]').setAttribute('aria-label', S.t('palette.clear_search'));
        one(root, '[data-studio-palette-clear]').addEventListener('click', function () {
            input.value = '';
            input.dispatchEvent(new Event('input'));
            input.focus();
        });
        field.dataset.empty = 'true';
        input.addEventListener('input', function () {
            field.dataset.empty = input.value ? 'false' : 'true';
            on.input();
        });
        view.chips.addEventListener('click', function (/** @type {Event} */ event) {
            var chip = /** @type {HTMLElement | null} */ (/** @type {HTMLElement} */ (event.target).closest('[data-group]'));
            var group = chip ? chip.dataset.group : '';
            var target = group ? view.heads.find(function (/** @type {HTMLElement} */ el) { return el.dataset.group === group; }) : null;

            if (target) view.list.scrollTo({ top: target.offsetTop - view.list.offsetTop, behavior: S.motion.reduced() ? 'auto' : 'smooth' });
        });
        view.list.addEventListener('scroll', lit, { passive: true });
        view.list.addEventListener('pointerleave', function () { on.leave(); });

        return view;
    }

    /** One element per palette item; ids are the item's index in boot.palette. `own`: a block the site made, with its menu. @param {Array<{type: string, label: string, hint: string, own?: boolean}>} items */
    function rows(items) {
        return items.map(function (item, index) {
            var el = h('div', 'studio-palette__row');
            var text = h('span', 'studio-palette__text');

            el.id = 'studio-palette-row-' + index;
            el.setAttribute('role', 'option');
            el.setAttribute('draggable', 'true');
            text.append(h('span', 'studio-palette__label', item.label), h('span', 'studio-palette__hint', item.hint));
            el.append(S.icon('type:' + item.type), text);
            if (item.own && S.paletteOwn) el.appendChild(S.paletteOwn.button(index, item.label));
            el.addEventListener('click', function (event) { view.on.pick(index, event.shiftKey); });
            // Not pointerenter: a list scrolled by the arrow keys slides rows under a pointer that did not move.
            el.addEventListener('pointermove', function () { view.on.hover(index); });
            el.addEventListener('dragstart', function (event) {
                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = 'copy';
                    event.dataTransfer.setData('application/x-flute-studio-block', String(index));
                }
                view.on.drag(index, true);
            });
            el.addEventListener('dragend', function () { view.on.drag(index, false); });

            return el;
        });
    }

    /**
     * Lays the list out: a heading per group, then its rows; '' heads a flat list (search results).
     * @param {Array<{key: string, label: string, rows: HTMLElement[]}>} groups @param {boolean} chips
     */
    function render(groups, chips) {
        view.list.textContent = '';
        view.chips.textContent = '';
        view.heads = [];
        groups.forEach(function (group) {
            if (group.label) {
                var head = h('p', 'studio-palette__group', group.label);

                head.dataset.group = group.key;
                head.setAttribute('role', 'presentation');
                view.list.appendChild(head);
                view.heads.push(head);
            }
            group.rows.forEach(function (row) { view.list.appendChild(row); });
        });
        view.chips.hidden = !chips || groups.length < 3;
        if (!view.chips.hidden) {
            groups.forEach(function (group) {
                var chip = h('button', 'studio-palette__chip', group.label);

                chip.setAttribute('type', 'button');
                chip.setAttribute('tabindex', '-1');
                chip.dataset.group = group.key;
                view.chips.appendChild(chip);
            });
        }
        view.list.scrollTop = 0;
        lit();
    }

    /** The chip of the group at the top of the list stays lit. */
    function lit() {
        var top = view.list.scrollTop + view.list.offsetTop + 8;
        // A hidden panel lays every heading at 0: the first one is current then.
        var laid = view.list.offsetParent ? view.heads.filter(function (/** @type {HTMLElement} */ el) { return el.offsetTop <= top; }) : [];
        var current = laid.pop() || view.heads[0];
        var key = current ? current.dataset.group : '';

        view.chips.querySelectorAll('[data-group]').forEach(function (/** @type {HTMLElement} */ chip) {
            var on = chip.dataset.group === key;

            if (on && chip.getAttribute('aria-pressed') !== 'true') chip.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    /** Grey rows in place of the list while the place's accepted blocks are asked. */
    function skeleton() {
        view.list.textContent = '';
        view.chips.hidden = true;
        for (var i = 0; i < SKELETON; i++) {
            var row = h('div', 'studio-palette__ghost');

            row.setAttribute('aria-hidden', 'true');
            row.append(h('span', 'studio-palette__ghost-icon'), h('span', 'studio-palette__ghost-text'));
            view.list.appendChild(row);
        }
    }

    /** `bare`: nothing can go here at all; `query`: what found nothing ('' = there is a match). @param {boolean} bare @param {string} query */
    function empty(bare, query) {
        view.root.dataset.empty = bare ? 'true' : 'false';
        view.field.hidden = bare;
        view.list.hidden = bare || !!query;
        view.keys.hidden = bare || !!query;
        view.empty.hidden = !bare;
        view.miss.hidden = bare || !query;
        one(view.miss, '.studio-palette__miss-title').textContent = query ? S.t('palette.no_match', { q: query }) : '';
    }

    /** @param {string} reason why nothing can be added here, '' hides it @param {string} only why only some blocks are listed */
    function notices(reason, only) {
        view.full.hidden = !reason;
        view.fullText.textContent = reason;
        view.root.toggleAttribute('data-full', !!reason);
        view.only.hidden = !only || !!reason;
        view.onlyText.textContent = only;
    }

    S.paletteView = { build: build, rows: rows, render: render, skeleton: skeleton, empty: empty, notices: notices };
})(window);
