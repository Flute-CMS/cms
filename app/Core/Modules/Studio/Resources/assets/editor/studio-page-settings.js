// @ts-check
/**
 * Page settings: «Основное» (name, address, delete) and «Поиск и соцсети» (search title, description, social image,
 * hidden from search) with a live picture of the search result. Values and limits come from `studio.pages/settings`;
 * saving is one `meta` op, so undo and publish treat it like any edit.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.pageSettings) return;

    var doc = global.document;

    /** @param {HTMLFormElement} form @param {string} name */
    function value(form, name) {
        var input = /** @type {HTMLInputElement | null} */ (form.querySelector('[name="' + name + '"]'));

        return input ? input.value.trim() : '';
    }

    /** @param {string} name */
    function rename(name) {
        doc.querySelectorAll('[data-studio-page-name]').forEach(function (node) { node.textContent = name; });
        (S.boot.pages || []).forEach(function (/** @type {any} */ page) { if (page.current) page.name = name; });
        S.boot.page.name = name;
    }

    /** The browser tab / search title the layout prints (SeoHead::title). @param {any} state @param {string} title @param {string} seo */
    function searchTitle(state, title, seo) {
        var site = String(state.site || '').trim();

        if (seo) return seo;
        if (!title) return site;
        if (state.template.indexOf(':title') === -1 || !site || title.toLowerCase().indexOf(site.toLowerCase()) !== -1) return title;

        return state.template.split(':title').join(title).split(':site').join(site);
    }

    /** @param {string} text */
    function group(text) {
        return S.pages.make('h3', 'studio-form__group', text);
    }

    /** @param {HTMLFormElement} form @param {any} state */
    function snippet(form, state) {
        var P = S.pages;
        var box = P.make('div', 'studio-snippet');
        var head = P.make('p', 'studio-form__title', S.t('pages.snippet'));
        var link = P.make('span', 'studio-snippet__url');
        var title = P.make('span', 'studio-snippet__title');
        var text = P.make('span', 'studio-snippet__text');

        box.setAttribute('aria-hidden', 'true');
        box.append(link, title, text);
        function paint() {
            var slug = value(form, 'slug');
            var description = value(form, 'description');

            link.textContent = global.location.host + (state.home || !slug ? '' : ' › ' + slug);
            title.textContent = searchTitle(state, value(form, 'title'), value(form, 'seo_title'));
            text.textContent = description || S.t('pages.snippet_empty');
            text.toggleAttribute('data-empty', !description);
        }
        form.addEventListener('input', paint);
        paint();

        return [head, box];
    }

    /** @param {HTMLDialogElement} dialog @param {any} state @param {{ id: number, name: string }} page */
    function fill(dialog, state, page) {
        var P = S.pages;
        var meta = state.values;
        var limits = state.limits;
        var form = /** @type {HTMLFormElement} */ (dialog.querySelector('form'));
        var body = /** @type {HTMLElement} */ (dialog.querySelector('[data-studio-dialog-body]'));
        var name = P.field(S.t('pages.name'), 'title', meta.title || page.name, undefined, S.t('pages.name_hint'));
        var slug = P.field(S.t('pages.slug'), 'slug', state.home ? '' : meta.slug, undefined, '');
        var seoTitle = P.field(S.t('pages.seo_title'), 'seo_title', meta.seo_title, undefined, S.t('pages.seo_title_hint'));
        var description = P.field(S.t('pages.description'), 'description', meta.description, 'textarea', S.t('pages.description_hint'));
        var image = meta.image;
        var noindex = !!meta.noindex;
        var hidden = S.controls.toggle({ label: S.t('pages.noindex'), checked: noindex, onChange: function (on) { noindex = on; } });
        var hiddenRow = P.make('div', 'studio-form__switch');
        var picture = S.picked.control({ key: 'og_image', label: S.t('pages.image'), type: 'image' }, image, function (v) { image = String(v || ''); }, 'image');
        var key = /** @type {StudioDocKey} */ ('page:' + page.id);
        var current = page === S.boot.page;
        var tail = P.make('div', 'studio-form__danger');

        hiddenRow.append(hidden, P.make('span', 'description', S.t('pages.noindex_hint')));
        picture.append(P.make('span', 'description', S.t('pages.image_hint')));
        if (state.home) {
            tail.append(P.make('span', 'description', S.t('pages.errors.home')));
        } else if (current && !S.pageDelete.refusal()) {
            var drop = /** @type {HTMLButtonElement} */ (P.make('button', 'button button--ghost button--sm studio-form__delete'));

            drop.type = 'button';
            drop.setAttribute('data-studio-page-delete', '');
            drop.append(S.icon('remove'), P.make('span', '', S.t('pages.delete')));
            drop.addEventListener('click', function () { dialog.close(); S.pageDelete.ask(); });
            tail.append(drop);
        }
        body.replaceChildren(group(S.t('pages.group_main')), name, slug, group(S.t('pages.group_search')), seoTitle, description, picture, hiddenRow);
        body.append.apply(body, snippet(form, state));
        if (tail.childNodes.length) body.append(tail);

        var slugInput = /** @type {HTMLInputElement} */ (form.querySelector('[name="slug"]'));
        var where = state.home ? null : P.address(form, slugInput, page.id);

        if (state.home) {
            slugInput.value = '/';
            slugInput.readOnly = true;
            /** @type {HTMLElement} */ (slug.querySelector('[data-studio-hint]')).textContent = S.t('pages.home_slug');
        }
        P.counter(/** @type {HTMLInputElement} */ (name.querySelector('input')), limits.name);
        P.counter(/** @type {HTMLInputElement} */ (seoTitle.querySelector('input')), limits.seo_title, limits.seo_title_advised);
        P.counter(/** @type {HTMLTextAreaElement} */ (description.querySelector('textarea')), limits.description, limits.description_advised);

        P.onConfirm(dialog, function () {
            var title = value(form, 'title');

            P.invalid(form, 'title', '');
            if (!title) {
                P.invalid(form, 'title', S.t('pages.errors.name'));
                return false;
            }

            return (where ? where.ok() : Promise.resolve(true)).then(function (ok) {
                return ok ? save(page, form, meta, title, state.home ? meta.slug : value(form, 'slug'), { image: image, noindex: noindex }) : false;
            });
        });
        dialog.showModal();
        /** @type {HTMLElement} */ (form.querySelector(current ? '[name="title"]' : '[name="slug"]')).focus();
    }

    /**
     * @param {{ id: number, name: string }} page @param {HTMLFormElement} form @param {any} meta @param {string} title @param {string} slug
     * @param {{ image: string, noindex: boolean }} extra
     */
    function save(page, form, meta, title, slug, extra) {
        var P = S.pages;

        return S.ops.apply(/** @type {StudioDocKey} */ ('page:' + page.id), 'meta', {
            title: title,
            slug: slug,
            seo_title: value(form, 'seo_title'),
            description: value(form, 'description'),
            og_image: extra.image,
            noindex: extra.noindex ? '1' : '0',
        }).then(function (result) {
            if (!result.ok) {
                if (result.status === 'stale') return false;
                // The content surface only knows "not found"; the page surface can say the page was deleted.
                return S.wire.call('studio.pages', 'settings', { page: page.id }, { hush: ['gone'] }).then(function (answer) {
                    var state = answer.events['studio:pages.state'];
                    var gone = state && state.status === 'gone';

                    P.invalid(form, 'slug', gone ? state.message : result.message || S.t('pages.errors.save_failed'));
                    return false;
                });
            }
            S.wire.toast(S.t('pages.saved'), 'success');
            if (slug !== meta.slug) P.go(P.url(slug));
            else if (page === S.boot.page) rename(result.name || title);

            return true;
        });
    }

    /**
     * The open page's settings, or another page's (`other`: a page the editor is not on, e.g. one whose address a
     * section of the site took): its document is read first, so the save goes on its current revision.
     * @param {{ id: number, name: string }} [other]
     */
    function open(other) {
        var dialog = /** @type {HTMLDialogElement | null} */ (doc.querySelector('dialog[data-studio-dialog="page-settings"]'));
        var page = other || S.boot.page;

        if (!dialog || !page || dialog.open) return;
        var shown = dialog;
        var target = page;
        var ready = other ? S.ops.load(/** @type {StudioDocKey} */ ('page:' + page.id)) : Promise.resolve(null);

        // Read fresh so the dialog never shows a stale draft.
        ready.then(function () { return S.wire.call('studio.pages', 'settings', { page: target.id }); }).then(function (answer) {
            var state = answer.events['studio:pages.state'];

            if (answer.ok && state && state.status === 'settings') fill(shown, state, target);
        });
    }

    S.pageSettings = { open: open };
})(window);
