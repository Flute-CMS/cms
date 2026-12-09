// @ts-check
/**
 * Menu and footer editor, the preview: redraws the header or footer from the form, unsaved edits included.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var ns = (global.__fluteStructure = global.__fluteStructure || /** @type {FluteStructureNs} */ ({ parts: {}, openKey: {} }));
    if (ns.parts.preview) return;

    var frame = 0;
    var openKey = ns.openKey;

    /** @param {Element} scope @param {string} field */
    function text(scope, field) {
        var wrap = scope.querySelector('[data-field="' + field + '"]');
        if (!wrap) return '';
        var controls = wrap.querySelectorAll('input:not([type=hidden]), textarea');
        var first = '';
        for (var i = 0; i < controls.length; i++) {
            var c = /** @type {HTMLInputElement} */ (controls[i]);
            var pane = c.closest('[data-i18n-pane]');
            if (i === 0) first = c.value;
            if (!pane || !(/** @type {HTMLElement} */ (pane).hidden)) return c.value.trim() || first.trim();
        }
        return first.trim();
    }

    /** @param {Element} scope @param {string} name */
    function value(scope, name) {
        var input = /** @type {HTMLInputElement|null} */ (scope.querySelector('[name="' + name + '"]:not([type=checkbox]):not([type=radio])'));
        return input ? input.value.trim() : '';
    }

    /** @param {Element} scope @param {string} name */
    function checked(scope, name) {
        var input = /** @type {HTMLInputElement|null} */ (scope.querySelector('[name="' + name + '"]:checked'));
        return input ? input.value : '';
    }

    /** @typedef {{key: string, title: string, url: string, description: string, icon: Node|null, chips: string[], children: Row[]}} Row */

    /** @param {Element} li @returns {Row} */
    function readRow(li) {
        var p = ns.prefixOf(li) + ns.keyOf(li) + '_';
        var ol = ns.nested(li);
        var icon = null;
        if (value(li, p + 'icon') !== '') {
            var svg = li.querySelector(':scope > .stree__row [data-flute-icon-preview] svg');
            icon = svg ? svg.cloneNode(true) : null;
        }
        return {
            key: ns.keyOf(li),
            title: text(li, p + (p.charAt(0) === 's' ? 'name' : 'title')),
            url: value(li, p + 'url'),
            description: text(li, p + 'description'),
            icon: icon,
            chips: [],
            children: ol ? ns.rows(ol).map(readRow) : [],
        };
    }

    /** @param {Element} li */
    function chips(li) {
        const box = li.querySelector(':scope > .stree__row [data-structure-chips]');
        var zone = li.closest('[data-structure-zone]');
        if (!box || !zone) return;
        /** @type {Record<string, string>} */
        var t = {};
        try { t = JSON.parse(zone.getAttribute('data-chips') || '{}'); } catch (e) { t = {}; }
        var p = 'i' + ns.keyOf(li) + '_';
        var list = [];
        var audience = checked(li, p + 'audience');
        var device = checked(li, p + 'visibility');
        var roles = li.querySelectorAll('input[type=hidden][name="' + p + 'roles[]"]').length;
        if (audience === 'guests' || audience === 'logged_in') list.push(t[audience]);
        if (device === 'desktop' || device === 'mobile') list.push(t[device]);
        if (roles > 0) list.push(String(t.roles || '').replace(':count', String(roles)));
        if (checked(li, p + 'new_tab') === '1') list.push(t.new_tab);
        var ol = ns.nested(li);
        if (value(li, p + 'url') === '' && !(ol && ns.rows(ol).length) && !(zone.getAttribute('data-structure-zone') === 'foot' && ns.levelOf(li) === 1)) {
            list.push(t.no_link);
        }
        box.replaceChildren();
        list.filter(Boolean).forEach(function (label) {
            var chip = ns.el('button', 'stree__chip', label);
            /** @type {HTMLButtonElement} */ (chip).type = 'button';
            chip.setAttribute('data-op', 'settings');
            box.appendChild(chip);
        });
    }

    /** @param {Row} row @param {string} cls @param {string} untitled */
    function link(row, cls, untitled) {
        var a = ns.el('span', cls);
        a.setAttribute('data-preview-key', row.key);
        if (row.icon) a.appendChild(row.icon);
        a.appendChild(ns.el('span', '', row.title || untitled));
        if (!row.title) a.classList.add('is-untitled');
        return a;
    }

    /** @param {HTMLElement} preview @param {HTMLFormElement} form @param {HTMLElement} body */
    function drawHeader(preview, form, body) {
        var root = form.querySelector('[data-structure-zone] .stree__branch--root');
        var items = root ? ns.rows(root).map(readRow) : [];
        var untitled = preview.getAttribute('data-untitled') || '';
        var site = ns.el('div', 'spreview__site');
        var bar = ns.el('div', 'spreview__bar');
        bar.appendChild(brand(preview));
        var nav = ns.el('nav', 'spreview__nav');
        bar.appendChild(nav);
        site.appendChild(bar);

        var open = openKey.nav;
        if (!items.some(function (r) { return r.key === open && r.children.length; })) {
            var firstParent = items.filter(function (r) { return r.children.length; })[0];
            open = firstParent ? firstParent.key : '';
        }

        items.forEach(function (row) {
            var a = link(row, 'spreview__link', untitled);
            a.setAttribute('role', 'button');
            a.tabIndex = 0;
            if (row.children.length) {
                a.classList.add('has-kids');
                a.appendChild(ns.el('span', 'spreview__caret'));
            }
            if (row.key === open) a.classList.add('is-open');
            nav.appendChild(a);
        });

        var current = items.filter(function (r) { return r.key === open; })[0];
        if (current && current.children.length) {
            var drop = ns.el('div', 'spreview__drop');
            var grouped = current.children.some(function (c) { return c.children.length; });
            if (grouped) {
                current.children.forEach(function (group) {
                    var col = ns.el('div', 'spreview__group');
                    col.appendChild(link(group, 'spreview__group-title', untitled));
                    group.children.forEach(function (c) { col.appendChild(dropItem(c, untitled)); });
                    drop.appendChild(col);
                });
            } else {
                current.children.forEach(function (c) { drop.appendChild(dropItem(c, untitled)); });
            }
            site.appendChild(drop);
        }

        body.replaceChildren(site);
        fold(nav, preview.getAttribute('data-more') || '…');
    }

    /** @param {Row} row @param {string} untitled */
    function dropItem(row, untitled) {
        var item = link(row, 'spreview__item', untitled);
        if (row.description) item.appendChild(ns.el('small', 'spreview__desc', row.description));
        return item;
    }

    /** @param {Element} nav @param {string} label */
    function fold(nav, label) {
        if (nav.scrollWidth <= nav.clientWidth + 1) return;
        var more = ns.el('span', 'spreview__link spreview__link--more', label);
        more.appendChild(ns.el('span', 'spreview__caret'));
        nav.appendChild(more);
        var links = nav.querySelectorAll('[data-preview-key]');
        for (var i = links.length - 1; i > 0 && nav.scrollWidth > nav.clientWidth + 1; i--) {
            links[i].remove();
        }
    }

    /** @param {HTMLElement} preview */
    function brand(preview) {
        var box = ns.el('span', 'spreview__brand');
        var logo = preview.getAttribute('data-brand-logo');
        if (logo) {
            var img = /** @type {HTMLImageElement} */ (ns.el('img'));
            img.src = logo;
            img.alt = '';
            box.appendChild(img);
        }
        box.appendChild(ns.el('span', '', preview.getAttribute('data-brand-name') || ''));
        return box;
    }

    /** @param {HTMLElement} preview @param {HTMLFormElement} form @param {HTMLElement} body */
    function drawFooter(preview, form, body) {
        var root = form.querySelector('[data-structure-zone] .stree__branch--root');
        var socialList = form.querySelector('[data-structure-socials] .stree__branch--root');
        var columns = root ? ns.rows(root).map(readRow) : [];
        var socials = socialList ? ns.rows(socialList).map(readRow) : [];
        var untitled = preview.getAttribute('data-untitled') || '';
        var texts = doc.querySelector('form[data-flute-form="settings-footer-form"]');
        var description = texts ? text(texts, 'footer_description') : (preview.getAttribute('data-description') || '');
        var copyright = texts ? text(texts, 'copyright') : (preview.getAttribute('data-copyright') || '');

        var site = ns.el('div', 'spreview__site spreview__site--foot');
        var top = ns.el('div', 'spreview__ftop');
        var aside = ns.el('div', 'spreview__fbrand');
        aside.appendChild(brand(preview));
        if (description) aside.appendChild(ns.el('p', 'spreview__ftext', description));
        if (socials.length) {
            var chipsRow = ns.el('div', 'spreview__socials');
            socials.forEach(function (s) {
                var chip = link(s, 'spreview__social', untitled);
                // The site footer draws a social link as its icon alone; the name stays as the tooltip.
                if (s.icon) {
                    chip.classList.add('is-icon');
                    chip.setAttribute('data-tooltip', s.title || untitled);
                }
                chipsRow.appendChild(chip);
            });
            aside.appendChild(chipsRow);
        }
        top.appendChild(aside);

        var cols = ns.el('div', 'spreview__fcols');
        columns.forEach(function (col) {
            var box = ns.el('div', 'spreview__fcol');
            box.appendChild(link(col, 'spreview__ftitle', untitled));
            col.children.forEach(function (c) { box.appendChild(link(c, 'spreview__flink', untitled)); });
            cols.appendChild(box);
        });
        top.appendChild(cols);
        site.appendChild(top);
        var bottom = ns.el('div', 'spreview__fbottom');
        bottom.appendChild(ns.el('span', '', '© ' + new Date().getFullYear() + ' ' + (copyright || preview.getAttribute('data-brand-name') || '')));
        /** @type {string[]} */
        var legal = [];
        try { legal = JSON.parse(preview.getAttribute('data-legal') || '[]'); } catch (e) { legal = []; }
        if (legal.length) {
            var legalRow = ns.el('span', 'spreview__flegal');
            legal.forEach(function (title) { legalRow.appendChild(ns.el('span', '', title)); });
            bottom.appendChild(legalRow);
        }
        site.appendChild(bottom);
        body.replaceChildren(site);
    }

    function draw() {
        frame = 0;
        doc.querySelectorAll('[data-structure-preview]').forEach(function (node) {
            var preview = /** @type {HTMLElement} */ (node);
            var body = /** @type {HTMLElement|null} */ (preview.querySelector('[data-structure-preview-body]'));
            var formId = (preview.getAttribute('data-forms') || '').split(',')[0];
            var form = /** @type {HTMLFormElement|null} */ (doc.querySelector('form[data-flute-form="' + formId + '"]'));
            if (!body || !form) return;
            if (preview.getAttribute('data-structure-preview') === 'nav') drawHeader(preview, form, body);
            else drawFooter(preview, form, body);
        });
        doc.querySelectorAll('[data-structure-zone] li[data-structure-item]').forEach(chips);
    }

    function schedule() {
        if (!frame) frame = global.requestAnimationFrame(draw);
    }

    /** @param {Element} target @param {boolean} jump */
    function fromPreview(target, jump) {
        var hit = target.closest('[data-preview-key]');
        var preview = target.closest('[data-structure-preview]');
        if (!hit || !preview) return;
        var key = hit.getAttribute('data-preview-key') || '';
        // Without hover the first tap on a closed item opens its dropdown, the next one goes to the item.
        var hover = global.matchMedia('(hover: hover)').matches;
        if (hit.classList.contains('spreview__link') && hit.classList.contains('has-kids') && (jump ? !hover && openKey.nav !== key : hover)) {
            if (openKey.nav !== key) { openKey.nav = key; schedule(); }
            return;
        }
        if (!jump) return;
        var formId = (preview.getAttribute('data-forms') || '').split(',')[0];
        var li = doc.querySelector('form[data-flute-form="' + formId + '"] li[data-id="' + key + '"]');
        if (li) ns.focusTitle(li);
    }

    ns.draw = draw;
    ns.schedule = schedule;
    ns.fromPreview = fromPreview;
    ns.parts.preview = true;
    if (ns.boot) ns.boot();
})(window);
