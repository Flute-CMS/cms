// @ts-check
/**
 * Page helpers shared by the page card, the «Новая страница» dialog and page settings: form fields with their own
 * error line, the address field (cleaned as typed, the link under it, checked by the server as typed), counters,
 * and moving the editor to another page with a line said once it has loaded.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.pages) return;

    var doc = global.document;
    var SLUG = /^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/;
    var LATIN = ['a', 'b', 'v', 'g', 'd', 'e', 'zh', 'z', 'i', 'y', 'k', 'l', 'm', 'n', 'o', 'p', 'r', 's', 't', 'u', 'f', 'h', 'ts', 'ch', 'sh', 'sch', '', 'y', '', 'e', 'yu', 'ya'];
    /** @type {Record<string, string>} */
    var EXTRA = { 'ё': 'e', 'і': 'i', 'ї': 'yi', 'є': 'ye', 'ґ': 'g' };
    var SAID = 'flute.studio.said';
    /** Until `studio.pages/list` answers. */
    var limits = { name: 190 };
    var seq = 0;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function make(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text !== undefined) node.textContent = text;

        return node;
    }

    /** HOME is the site root. @param {string} slug */
    function url(slug) {
        return slug === 'home' ? '/' : '/' + slug;
    }

    /** `line` is said in the island once the editor has loaded there. @param {string} path @param {string} [line] */
    function go(path, line) {
        try {
            if (line) global.sessionStorage.setItem(SAID, line);
        } catch (e) { /* storage off: the line is lost, the move still happens */ }
        S.history.clear();
        global.location.assign(path + (path.indexOf('?') === -1 ? '?' : '&') + 'studio=1' + (S.markup ? S.markup.tail() : ''));
    }

    function said() {
        var line = '';

        try {
            line = global.sessionStorage.getItem(SAID) || '';
            global.sessionStorage.removeItem(SAID);
        } catch (e) { line = ''; }
        if (line && S.island) S.island.say({ text: line, tone: 'success' });
    }

    /** @param {string} ch */
    function latin(ch) {
        return EXTRA[ch] !== undefined ? EXTRA[ch] : LATIN[ch.charCodeAt(0) - 0x430] || '';
    }

    /** An address made from a page name: tags dropped, Cyrillic in Latin, anything else a hyphen. @param {string} name */
    function slugify(name) {
        return name.replace(/<[^>]*>/g, ' ').toLowerCase().replace(/[а-яёіїєґ]/g, latin)
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 64).replace(/-+$/, '');
    }

    /** As it is typed: slashes, capitals, spaces and Cyrillic are fixed in place. @param {string} value */
    function tidy(value) {
        return value.toLowerCase().replace(/^[\s/]+/, '').replace(/[а-яёіїєґ]/g, latin).replace(/[\s_/]+/g, '-');
    }

    /**
     * Labelled control with a muted description and its own error line.
     * @param {string} label @param {string} name @param {string} value @param {string} [tag] @param {string} [hint]
     */
    function field(label, name, value, tag, hint) {
        var id = 'studio-field-' + name + '-' + ++seq;
        var root = make('div', 'textfield studio-form__field');
        var input = /** @type {HTMLInputElement} */ (make(tag || 'input', tag === 'textarea' ? 'textarea' : 'input'));
        var labelEl = /** @type {HTMLLabelElement} */ (make('label', 'label', label));
        var error = make('span', 'field-error');

        root.setAttribute('data-field-root', '');
        labelEl.htmlFor = id;
        input.id = id;
        input.name = name;
        input.value = value;
        error.id = id + '-error';
        error.setAttribute('data-studio-error', name);
        root.append(labelEl, input);
        if (hint !== undefined) {
            var note = make('span', 'description', hint);

            note.id = id + '-hint';
            note.setAttribute('data-studio-hint', name);
            input.setAttribute('aria-describedby', note.id);
            root.append(note);
        }
        root.append(error);

        return root;
    }

    /** @param {string} label @param {boolean} checked @param {string} [hint] */
    function check(label, checked, hint) {
        var proto = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('template[data-studio-checkbox]'));
        var row = /** @type {HTMLElement} */ (/** @type {Element} */ (proto && proto.content.firstElementChild).cloneNode(true));
        var box = /** @type {HTMLInputElement} */ (row.querySelector('input'));
        var note = /** @type {HTMLElement} */ (row.querySelector('[data-slot="description"]'));
        var id = 'studio-check-' + ++seq;
        var error = row.querySelector('[data-slot="field-error"]');
        var content = make('span', 'checkbox__content');
        var text = make('span', 'label', label);

        if (error) error.remove();
        box.id = id;
        box.removeAttribute('name');
        box.removeAttribute('data-field');
        box.checked = checked;
        row.setAttribute('data-selected', checked ? 'true' : 'false');
        text.setAttribute('data-slot', 'label');
        content.append(text);
        /** @type {HTMLElement} */ (row.querySelector('.checkbox__row')).append(content);
        note.id = id + '-note';
        if (hint) {
            note.textContent = hint;
            box.setAttribute('aria-describedby', note.id);
        } else {
            note.remove();
            box.removeAttribute('aria-describedby');
        }

        return row;
    }

    /** `quiet` keeps focus where it is (a check while typing). @param {Element} form @param {string} name @param {string} message @param {boolean} [quiet] */
    function invalid(form, name, message, quiet) {
        var error = form.querySelector('[data-studio-error="' + name + '"]');
        var input = form.querySelector('[name="' + name + '"]');
        var root = error && error.closest('[data-field-root]');

        if (!error || !input || !root) return;
        error.textContent = message;
        error.toggleAttribute('data-visible', !!message);
        root.toggleAttribute('data-invalid', !!message);
        if (message) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-errormessage', error.id);
            if (!quiet) /** @type {HTMLElement} */ (input).focus();
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-errormessage');
        }
    }

    /** The inspector's counter, placed above the field's error line. @param {HTMLInputElement | HTMLTextAreaElement} input @param {number} max @param {number} [advised] */
    function counter(input, max, advised) {
        var root = /** @type {HTMLElement} */ (input.closest('[data-field-root]'));

        S.fields.counter(input, max, root, { advised: advised, before: root.querySelector('[data-studio-error]') });
    }

    /**
     * The address field's behaviour: cleaned as typed (caret kept), the full link under it, the format checked at once
     * and the server asked (taken, reserved) after a pause. `page` = the page that may keep its own address.
     * @param {HTMLFormElement} form @param {HTMLInputElement} input @param {number} page
     * @returns {{ ok(): Promise<boolean>, set(value: string): void }}
     */
    function address(form, input, page) {
        var hint = /** @type {HTMLElement} */ (form.querySelector('[data-studio-hint="' + input.name + '"]'));
        /** @type {ReturnType<typeof setTimeout> | null} */
        var timer = null;
        var asked = '';
        /** @type {Promise<boolean>} */
        var pending = Promise.resolve(true);

        input.spellcheck = false;
        input.autocomplete = 'off';
        function paint() {
            var slug = input.value.replace(/-+$/, '');

            hint.replaceChildren();
            if (!slug) {
                hint.textContent = S.t('pages.slug_hint');
                return;
            }
            var host = make('span', 'studio-form__host', global.location.host + '/');

            hint.append(S.t('pages.url', { url: '' }), host, make('strong', 'studio-form__slug', slug === 'home' ? '' : slug));
        }
        /** @param {boolean} quiet */
        function local(quiet) {
            var slug = input.value.replace(/-+$/, '');
            var message = !slug ? S.t('pages.errors.slug_empty') : SLUG.test(slug) ? '' : S.t('pages.errors.slug');

            invalid(form, input.name, message, quiet);

            return !message;
        }
        function ask() {
            var slug = input.value.replace(/-+$/, '');

            if (slug === asked) return pending;
            asked = slug;
            pending = S.wire.call('studio.pages', 'check', { slug: slug, page: page }).then(function (answer) {
                var state = answer.events['studio:pages.state'];

                if (!state || state.slug !== input.value.replace(/-+$/, '')) return true;
                if (!state.free) invalid(form, input.name, state.message, true);

                return !!state.free;
            });

            return pending;
        }
        input.addEventListener('input', function () {
            var at = input.selectionStart === null ? input.value.length : input.selectionStart;
            var next = tidy(input.value);

            if (next !== input.value) {
                var caret = tidy(input.value.slice(0, at)).length;

                input.value = next;
                input.setSelectionRange(caret, caret);
            }
            paint();
            if (timer) clearTimeout(timer);
            if (!input.value) return invalid(form, input.name, '', true);
            if (local(true)) timer = setTimeout(ask, 350);
        });
        input.addEventListener('blur', function () {
            input.value = input.value.replace(/-+$/, '');
            paint();
        });
        paint();

        return {
            ok: function () {
                input.value = input.value.replace(/-+$/, '');

                return local(false) ? ask() : Promise.resolve(false);
            },
            set: function (value) {
                input.value = value;
                paint();
                if (value && local(true)) {
                    if (timer) clearTimeout(timer);
                    timer = setTimeout(ask, 350);
                } else invalid(form, input.name, '', true);
            },
        };
    }

    /**
     * Wire a dialog's confirm button to `run` once; `run` keeps the dialog open by resolving false.
     * @param {HTMLDialogElement} dialog @param {() => Promise<boolean> | boolean} run
     */
    function onConfirm(dialog, run) {
        var form = /** @type {HTMLFormElement} */ (dialog.querySelector('form'));
        var submit = /** @type {HTMLButtonElement} */ (dialog.querySelector('[data-studio-dialog-submit]'));

        /** @type {any} */ (dialog).studioRun = run;
        if (form.hasAttribute('data-studio-bound')) return;
        form.setAttribute('data-studio-bound', '');
        form.addEventListener('submit', function (event) {
            var submitter = /** @type {HTMLButtonElement | null} */ (/** @type {SubmitEvent} */ (event).submitter);

            if (!submitter || submitter.value !== 'confirm') return;
            event.preventDefault();
            submit.disabled = true;
            Promise.resolve(/** @type {any} */ (dialog).studioRun()).then(function (done) {
                if (done) dialog.close();
            }).finally(function () { submit.disabled = false; });
        });
    }

    /** @param {Element} anchor */
    function open(anchor) {
        S.pagesMenu.open(anchor);
    }

    /** The site's pages and the limits, fresh. @returns {Promise<{ pages: any[], limits: any }>} */
    function list() {
        return S.wire.call('studio.pages', 'list').then(function (answer) {
            var state = answer.events['studio:pages.state'] || {};

            if (state.limits) limits = state.limits;

            return { pages: state.pages || S.boot.pages || [], limits: limits };
        });
    }

    function create() {
        if (S.pageCreate) S.pageCreate.open();
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', function () { global.setTimeout(said, 300); });
    else global.setTimeout(said, 300);

    S.pages = {
        open: open, create: create, url: url, go: go, list: list, field: field, check: check, invalid: invalid,
        onConfirm: onConfirm, counter: counter, limits: function () { return limits; }, address: address, slugify: slugify, make: make, SLUG: SLUG,
    };
})(window);
