// @ts-check
/**
 * Studio opened at an address nothing answers yet (boot `foreign.missing`): the stage says so and offers the
 * «Новая страница» dialog with that address, or the page list. The canvas behind it is the site's 404 and stays out of reach.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;
    var slug = S && S.boot.foreign ? String(S.boot.foreign.missing || '') : '';

    if (!S || S.pageMissing || !slug) return;

    var doc = global.document;
    var home = slug === 'home';
    var path = home ? '/' : '/' + slug;
    var label = home ? S.t('pages.home') : path;
    var lead = S.t(home ? 'pages.absent.home_lead' : 'pages.absent.lead');

    S.store.set({ order: S.store.get().order.filter(function (/** @type {StudioDocKey} */ key) { return key !== S.foreignInserts.key; }) });

    /** @param {string} tag @param {string} cls @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {string} cls @param {string} label @param {() => void} run */
    function button(cls, label, run) {
        var node = /** @type {HTMLButtonElement} */ (h('button', 'button ' + cls, label));

        node.type = 'button';
        node.addEventListener('click', run);

        return node;
    }

    function create() { S.pageCreate.open({ slug: slug }); }

    function pages() { S.pagesMenu.open(); }

    /** The stage's start: one line on what is here, the way to create it, the way to the other pages. */
    function start() {
        var stage = doc.querySelector('[data-studio-stage]');
        var frame = doc.querySelector('[data-studio-frame]');

        if (!stage || stage.querySelector('[data-studio-missing]')) return;
        var box = h('section', 'studio-missing');
        var actions = h('div', 'studio-missing__actions');
        var primary = button('button--primary', S.t('pages.absent.create'), create);

        box.setAttribute('data-studio-missing', '');
        box.setAttribute('aria-labelledby', 'studio-missing-title');
        actions.append(primary, button('button--ghost', S.t('pages.absent.list'), pages));
        box.append(h('h2', 'studio-missing__title', home ? S.t('pages.absent.home_title') : S.t('pages.absent.title', { path: path.replace(/-/g, '‑') })), h('p', 'studio-missing__lead', lead), actions);
        box.firstElementChild?.setAttribute('id', 'studio-missing-title');
        if (frame) frame.setAttribute('inert', '');
        stage.setAttribute('data-missing', '');
        stage.appendChild(box);
        S.motion.enter(box, 'rise');
        var name = doc.querySelector('[data-studio-page-name]');

        if (name) name.textContent = label;
        primary.focus({ preventScroll: true });
    }

    /** The Page tab says the same and offers the same two ways. */
    function explainer() {
        var section = h('section', 'studio-tree__group studio-foreign');
        var head = h('header', 'studio-foreign__head');
        var rows = [];

        head.append(h('h3', 'studio-foreign__title', label));
        section.append(head, h('p', 'studio-tree__note studio-foreign__lead', lead));
        if ((S.boot.can || {}).edit) rows.push(row('new-page', S.t('pages.absent.create'), create));
        rows.push(row('page', S.t('pages.absent.list'), pages));
        section.append.apply(section, rows);
        section.setAttribute('data-studio-foreign', '');

        return section;
    }

    /** @param {string} icon @param {string} label @param {() => void} run */
    function row(icon, label, run) {
        var node = /** @type {HTMLButtonElement} */ (h('button', 'studio-tree__site'));

        node.type = 'button';
        node.addEventListener('click', run);
        node.appendChild(S.icon(icon)).classList.add('studio-tree__icon');
        node.appendChild(h('span', 'studio-tree__title', label));

        return node;
    }

    S.pageMissing = { slug: slug, explainer: explainer };

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start);
    else start();
})(window);
