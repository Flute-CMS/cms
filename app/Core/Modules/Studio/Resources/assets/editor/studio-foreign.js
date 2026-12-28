// @ts-check
/**
 * A page Studio does not own (boot `page` null, boot `foreign` set): a module or the site renders it from its own
 * views. The Page tab keeps it: one line on what the page is and rows for what can be done here, then the module
 * zones and the owner's own blocks. The canvas reports the page title and the content area; clicking that area
 * selects it and brings this panel up.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.foreign) return;

    var doc = global.document;
    var info = S.boot.foreign || null;
    var title = '';
    /** @type {HTMLElement | null} */
    var panel = null;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /**
     * Listed under the Page tab: the page itself, the owner's inserts on it and the zones its module declares.
     * The theme's zones (header, footer) belong to the whole site. @param {StudioDocKey} key
     */
    function pageScoped(key) {
        if (key.indexOf('page:') === 0 || key.indexOf('insert:') === 0) return true;
        if (key.indexOf('zone:') !== 0 || !info) return false;
        var zone = (S.boot.zones || []).find(function (/** @type {any} */ z) { return 'zone:' + z.key === key; });

        return !!zone && zone.owner !== 'theme';
    }

    /** @param {string} icon @param {string} label @param {string} tip @param {() => void} run */
    function row(icon, label, tip, run) {
        var button = /** @type {HTMLButtonElement} */ (h('button', 'studio-tree__site'));

        button.type = 'button';
        button.setAttribute('data-tooltip', tip);
        button.setAttribute('data-tooltip-placement', 'right');
        button.appendChild(S.icon(icon)).classList.add('studio-tree__icon');
        button.appendChild(h('span', 'studio-tree__title', label));
        button.addEventListener('click', run);

        return button;
    }

    function addBlock() {
        var points = S.foreignInserts.points();

        if (!points.length || !S.palette) return;
        S.palette.open(S.foreignInserts.place(points.length - 1));
    }

    function editTexts() {
        var channel = S.app.canvas();

        S.island.say({ text: S.t('foreign.pick_text'), key: 'foreign.texts' });
        if (channel) channel.send('foreign-texts', {});
    }

    /** The explainer: what this page is and what can be done on it. */
    function explainer() {
        if (S.pageMissing) return panel = S.pageMissing.explainer();
        var can = S.boot.can || {};
        var section = h('section', 'studio-tree__group studio-foreign');
        var head = h('header', 'studio-foreign__head');
        var chip = h('span', 'chip chip--soft chip--default chip--sm');
        var rows = [];

        chip.appendChild(h('span', 'chip__label', S.t('foreign.chip')));
        head.append(h('h3', 'studio-foreign__title', title || String((info && info.path) || '')), chip);
        section.append(head, h('p', 'studio-tree__note studio-foreign__lead', info && info.section ? S.t('foreign.lead_section', { section: info.section }) : S.t('foreign.lead')));
        if (can.edit) {
            rows.push(row('fonts', S.t('foreign.texts'), S.t('foreign.texts_hint'), editTexts));
            if (S.foreignInserts.points().length) rows.push(row('plus', S.t('foreign.block'), S.t('foreign.block_hint'), addBlock));
        }
        rows.push(row('frame', S.t('foreign.frame'), S.t('foreign.frame_hint'), function () { S.store.set({ selection: null, panel: 'site' }); }));
        if (can.theme) rows.push(row('theme', S.t('foreign.style'), S.t('foreign.style_hint'), function () { S.store.set({ selection: null, panel: 'style' }); }));
        if (info && info.settings) {
            var link = /** @type {HTMLAnchorElement} */ (h('a', 'studio-tree__site'));

            link.href = info.settings;
            link.target = '_blank';
            link.rel = 'noopener';
            link.setAttribute('data-tooltip', S.t('foreign.settings_hint'));
            link.setAttribute('data-tooltip-placement', 'right');
            link.appendChild(S.icon('settings')).classList.add('studio-tree__icon');
            link.appendChild(h('span', 'studio-tree__title', S.t('foreign.settings')));
            link.appendChild(S.icon('external')).classList.add('studio-tree__more');
            rows.push(link);
        }
        if (info && info.shadowed && can.edit) {
            var hidden = info.shadowed;

            section.append(
                h('p', 'studio-tree__note', S.t('foreign.shadowed', { name: hidden.name })),
                row('link', S.t('foreign.shadowed_action'), S.t('foreign.shadowed_hint'), function () { S.pageSettings.open(hidden); }),
            );
        }
        section.appendChild(h('h4', 'studio-tree__region', S.t('foreign.can')));
        section.append.apply(section, rows);
        section.setAttribute('data-studio-foreign', '');
        panel = section;

        return section;
    }

    /** The topbar names the page by its title, with the same quiet chip. */
    function name() {
        var node = doc.querySelector('[data-studio-page-name]');

        if (!node || !title) return;
        node.textContent = title;
        if (!node.parentElement || node.parentElement.querySelector('[data-studio-foreign-chip]')) return;
        var chip = h('span', 'chip chip--soft chip--default chip--sm studio-foreign__chip');

        chip.setAttribute('data-studio-foreign-chip', '');
        chip.appendChild(h('span', 'chip__label', S.t('foreign.chip')));
        node.after(chip);
    }

    /** The content area was clicked on the canvas: the explainer is what it has to say. */
    function selected() {
        // In AI mode the panel stays the conversation.
        if (S.store.get().mode === 'ai') return;
        S.store.set({ selection: null, panel: 'structure' });
        global.requestAnimationFrame(function () {
            if (!panel || !panel.isConnected) return;
            panel.scrollIntoView({ block: 'nearest' });
            S.motion.enter(panel, 'rise');
        });
    }

    function home() {
        var state = S.store.get();

        if (state.panel === 'site' && !state.selection) S.store.set({ panel: 'structure' });
    }

    /** @param {StudioChannel} channel */
    function connect(channel) {
        if (!info) return;
        var first = true;

        // The edit-mode switch lands on the Site tab when Studio has no page; this page still has its own tab.
        S.store.on('mode', function (state) { if (state.mode === 'manual') home(); });
        channel.on('foreign', function (data) {
            if (S.pageMissing) return;
            var was = title + '|' + S.foreignInserts.points().length;

            if (first) home();
            first = false;

            title = typeof data.title === 'string' ? data.title : '';
            S.foreignInserts.take(data);
            name();
            if (was !== title + '|' + S.foreignInserts.points().length) S.store.set({ order: S.store.get().order.slice() });
        });
        channel.on('foreign-select', selected);
        S.foreignTexts.connect(channel);
    }

    S.foreign = {
        active: !!info,
        pageScoped: pageScoped,
        explainer: explainer,
        connect: connect,
        title: function () { return title; },
    };
})(window);
