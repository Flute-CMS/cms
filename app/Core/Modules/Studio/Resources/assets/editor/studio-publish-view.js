// @ts-check
/**
 * Publish dialog rows in three groups: this page (checked when it has changes), other pages (never checked
 * by default) and what is shared by the whole site (checked only when this page has nothing of its own).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.publishView) return;

    var doc = global.document;

    /** @param {string} tag @param {string} cls @param {string} [text] */
    function make(tag, cls, text) {
        var node = doc.createElement(tag);

        node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** Kit checkbox state lives on the host label; a change from code has to set it too. @param {Element} host @param {boolean} on */
    function mark(host, on) {
        var box = /** @type {HTMLInputElement} */ (host.querySelector('input'));

        box.checked = on;
        host.setAttribute('data-selected', on ? 'true' : 'false');
    }

    /** @param {number} id */
    function address(id) {
        var page = (S.boot.pages || []).find(function (/** @type {any} */ p) { return p.id === id; });

        return page && page.url ? page.url : '';
    }

    /** @param {any} row */
    function note(row) {
        if (row.page) return [address(row.page), row.detail].filter(Boolean).join(' · ');

        return [row.detail, row.hint].filter(Boolean).join(' · ');
    }

    /** @param {any} row @param {boolean} on @param {() => void} change @returns {StudioPublishRow} */
    function line(row, on, change) {
        var host = S.pages.check(row.label, on, note(row));
        var box = /** @type {HTMLInputElement} */ (host.querySelector('input'));

        host.classList.add('studio-publish__row');
        box.setAttribute('data-studio-publish-row', row.key);
        box.addEventListener('change', change);

        return { key: row.key, layer: row.layer || '', page: row.page || 0, zone: row.zone || '', label: row.label, group: row.group, box: box };
    }

    /** @param {string} title @param {HTMLElement[]} items */
    function group(title, items) {
        var host = make('section', 'studio-publish__group');
        var list = make('div', 'studio-publish__list');

        list.append.apply(list, items);
        host.append(make('h3', 'studio-publish__heading', title), list);

        return host;
    }

    /**
     * @param {any[]} all server rows plus dirty zones @param {() => void} change
     * @returns {{ nodes: HTMLElement[], rows: StudioPublishRow[] }}
     */
    function build(all, change) {
        var current = S.boot.page ? S.boot.page.id : 0;
        /** @type {Record<string, any[]>} */
        var parts = { this: [], other: [], site: [] };

        all.forEach(function (row) {
            var name = row.page ? (row.page === current ? 'this' : 'other') : 'site';

            parts[name].push(Object.assign({}, row, { group: name }));
        });
        var own = parts.this.length > 0;
        /** @type {StudioPublishRow[]} */
        var rows = [];
        /** @type {HTMLElement[]} */
        var nodes = [];
        /** @param {string} name @param {boolean} on */
        var hosts = function (name, on) {
            return parts[name].map(function (row) {
                var made = line(row, on, change);

                rows.push(made);

                return /** @type {HTMLElement} */ (made.box.closest('.checkbox'));
            });
        };

        if (current) {
            var mine = hosts('this', true);

            nodes.push(group(S.t('publish.this_page'), mine.length ? mine : [make('p', 'studio-publish__empty', S.t('publish.this_clean'))]));
            nodes.push(make('p', 'studio-publish__depends'));
        }
        // Site-wide before other pages: the note above points at it, and a long page list would bury it.
        if (parts.site.length) nodes.push(group(S.t('publish.site_wide'), hosts('site', !own)));
        if (parts.other.length) nodes.push(group(S.t('publish.other_pages'), hosts('other', false)));

        return { nodes: nodes, rows: rows };
    }

    /**
     * Under «this page»: shared parts are changed too and left out, so the page on the site would not look like
     * the canvas. One click takes them along. @param {HTMLElement} body @param {StudioPublishRow[]} rows @param {() => void} change
     */
    function depends(body, rows, change) {
        var host = /** @type {HTMLElement | null} */ (body.querySelector('.studio-publish__depends'));
        var site = rows.filter(function (row) { return row.group === 'site'; });
        var show = rows.some(function (row) { return row.group === 'this' && row.box.checked; }) && site.length > 0 && !site.some(function (row) { return row.box.checked; });

        if (!host) return;
        host.hidden = !show;
        if (!show || host.childNodes.length) return;
        var add = make('button', 'studio-publish__add', S.t('publish.depends_add'));

        add.setAttribute('type', 'button');
        add.addEventListener('click', function () {
            site.forEach(function (row) { mark(/** @type {Element} */ (row.box.closest('.checkbox')), true); });
            change();
        });
        host.append(make('span', '', S.t('publish.depends')), add);
    }

    /** What the one primary button says for the checked rows. @param {StudioPublishRow[]} picked @param {boolean} switching */
    function label(picked, switching) {
        if (!picked.length) return S.t(switching ? 'publish.theme_only' : 'topbar.publish');
        if (picked.length === 1 && picked[0].group === 'this') return S.t('publish.page');

        return S.t('publish.selected', { count: picked.length });
    }

    /** «Опубликовано: Главная, Тема и ещё 2». @param {StudioPublishRow[]} picked */
    function done(picked) {
        var names = picked.map(function (row) { return row.label; });
        var list = names.slice(0, 2).join(', ');

        return S.t('publish.done_list', { list: names.length > 2 ? S.t('publish.done_more', { list: list, count: names.length - 2 }) : list });
    }

    S.publishView = { make: make, build: build, depends: depends, label: label, done: done, address: address };
})(window);
