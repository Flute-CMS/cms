// @ts-check
/** The «Новая страница» dialog: a blank page (name, address) or the pages of a starter (`S.pageStarters`). */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.pageCreate) return;

    var doc = global.document;
    var P = S.pages;

    /** @param {{ slug?: string }} [opts] `slug`: the address is given (a free address opened in Studio), the name does not rewrite it. */
    function open(opts) {
        var dialog = /** @type {HTMLDialogElement | null} */ (doc.querySelector('dialog[data-studio-dialog="new-page"]'));

        if (!dialog) return;
        var shown = dialog;
        var body = /** @type {HTMLElement} */ (dialog.querySelector('[data-studio-dialog-body]'));
        var form = /** @type {HTMLFormElement} */ (dialog.querySelector('form'));
        var submit = /** @type {HTMLButtonElement} */ (dialog.querySelector('[data-studio-dialog-submit]'));
        var starters = S.boot.starters || [];
        var mode = 'blank';
        var blank = P.make('div', 'studio-form');
        var name = P.field(S.t('pages.name'), 'name', '', undefined, S.t('pages.name_hint'));
        var slug = P.field(S.t('pages.slug'), 'slug', '', undefined, '');
        var nameInput = /** @type {HTMLInputElement} */ (name.querySelector('input'));
        var slugInput = /** @type {HTMLInputElement} */ (slug.querySelector('input'));
        var given = (opts && opts.slug) || '';
        var typed = given !== '';
        var pane = S.pageStarters ? S.pageStarters.pane(sync) : null;

        var modes = S.controls.segment({
            value: 'blank',
            options: [{ value: 'blank', label: S.t('pages.blank') }, { value: 'starter', label: S.t('pages.starter') }],
            onChange: function (v) { switchTo(v); },
        });

        modes.classList.add('studio-form__modes');
        modes.querySelectorAll('[data-value]').forEach(function (button) {
            var key = String(button.getAttribute('data-value'));

            button.setAttribute('data-studio-mode', key);
            /** @type {HTMLButtonElement} */ (button).disabled = key === 'starter' && !(starters.length && pane);
        });
        blank.append(name, slug);
        body.replaceChildren(modes, blank);
        if (pane) body.append(pane.root);
        var where = P.address(form, slugInput, 0);

        if (given) where.set(given);

        P.counter(nameInput, P.limits().name);
        P.list().then(function (got) { nameInput.maxLength = got.limits.name; });
        nameInput.addEventListener('input', function () {
            P.invalid(form, 'name', '', true);
            if (!typed) where.set(P.slugify(nameInput.value));
        });
        slugInput.addEventListener('input', function () { typed = slugInput.value !== ''; });

        function sync() {
            submit.textContent = mode === 'blank' || !pane ? S.t('pages.create') : pane.label();
            submit.disabled = mode === 'starter' && !(pane && pane.ready());
        }

        /** @param {string} next */
        function switchTo(next) {
            mode = next;
            blank.hidden = next !== 'blank';
            if (pane) pane.root.hidden = next !== 'starter';
            shown.toggleAttribute('data-wide', next === 'starter');
            if (next === 'starter' && pane) pane.show();
            sync();
        }

        function createBlank() {
            var title = nameInput.value.trim();

            P.invalid(form, 'name', '');
            if (!title) {
                P.invalid(form, 'name', S.t('pages.errors.name'));
                return false;
            }

            return where.ok().then(function (free) {
                if (!free) return false;

                return S.wire.call('studio.pages', 'create', { name: title, slug: slugInput.value }).then(function (answer) {
                    var state = answer.events['studio:pages.state'] || {};

                    if (state.status === 'created') {
                        P.go(state.url, S.t('pages.created', { name: title }));
                        return true;
                    }
                    if (state.status === 'invalid') P.invalid(form, state.field, state.message);

                    return false;
                });
            });
        }

        switchTo('blank');
        P.onConfirm(dialog, function () { return mode === 'blank' ? createBlank() : (pane ? pane.apply() : false); });
        dialog.showModal();
        nameInput.focus();
    }

    S.pageCreate = { open: open };
})(window);
