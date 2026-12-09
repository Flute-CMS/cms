// @ts-check
/**
 * Versions menu (topbar popover): save a named version, list the history, bring one back
 * into the draft. A restore reloads the shell, which also empties the undo stack.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.versions) return;

    var doc = global.document;
    /** @type {HTMLElement | null} */
    var opener = null;

    function menu() {
        return /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-versions-menu]'));
    }

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function make(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {string} type @param {string} label */
    function button(type, label) {
        var node = /** @type {HTMLButtonElement} */ (make('button', 'button button--' + type + ' button--sm', label));

        node.type = 'button';

        return node;
    }

    /** A server `reason` wins over its message. @param {StudioWireAnswer} answer */
    function refusal(answer) {
        var state = answer.events['studio:versions.state'] || {};

        if (state.reason) S.wire.toast(String(state.reason), 'error');
    }

    function lang() {
        return doc.documentElement.lang || 'en';
    }

    /** @param {string} at ISO time @param {Intl.DateTimeFormatOptions} opts */
    function local(at, opts) {
        var date = new Date(at);

        return isNaN(date.getTime()) ? '' : date.toLocaleString(lang(), opts);
    }

    /** «5 минут назад», «вчера». @param {string} at */
    function ago(at) {
        var sec = (new Date(at).getTime() - Date.now()) / 1000;
        /** @type {Array<[Intl.RelativeTimeFormatUnit, number]>} */
        var steps = [['second', 60], ['minute', 60], ['hour', 24], ['day', 7], ['week', 4.35], ['month', 12], ['year', Infinity]];

        if (isNaN(sec)) return '';
        for (var i = 0; i < steps.length; i++) {
            if (Math.abs(sec) < steps[i][1]) return new Intl.RelativeTimeFormat(lang(), { numeric: 'auto' }).format(Math.round(sec), steps[i][0]);
            sec /= steps[i][1];
        }

        return '';
    }

    /** @param {string} text */
    function chip(text) {
        var proto = /** @type {HTMLTemplateElement} */ (doc.querySelector('template[data-studio-chip]'));
        var node = /** @type {HTMLElement} */ (/** @type {Element} */ (proto.content.firstElementChild).cloneNode(true));

        /** @type {HTMLElement} */ (node.querySelector('.chip__label')).textContent = text;

        return node;
    }

    /** Where to look at a version: the open page when the site has it, else the home page. @param {any} row */
    function viewUrl(row) {
        var page = (S.boot.pages || []).find(function (/** @type {any} */ p) { return p.current; });
        var path = page && page.published && page.url ? page.url : '/';

        return path + (path.indexOf('?') === -1 ? '?' : '&') + 'studio_version=' + encodeURIComponent(String(row.id));
    }

    /** @param {any} row */
    function restore(row) {
        var when = local(row.at, { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }) || row.title;

        close();
        S.dialog.ask({ title: S.t('versions.restore_title'), content: S.t('versions.restore_confirm', { when: when }), action: S.t('versions.restore_short') }).then(function (yes) {
            if (!yes) return null;

            return S.wire.call('studio.versions', 'restore', { id: row.id }).then(function (answer) {
                var state = answer.events['studio:versions.state'] || {};
                var notes = Array.isArray(state.notes) ? state.notes : [];

                if (state.status !== 'restored') return refusal(answer);
                S.history.clear();
                // What stayed as it was is said before the reload wipes the page.
                if (!notes.length) return global.location.reload();
                var list = make('ul', 'studio-versions__notes');

                notes.forEach(function (/** @type {string} */ note) { list.appendChild(make('li', '', note)); });

                return S.dialog.ask({ content: [make('p', 'studio-versions__lead', S.t('versions.skipped')), list] }).then(function () { global.location.reload(); });
            });
        });
    }

    /** @param {any} row */
    function item(row) {
        var li = make('li', 'studio-versions__row');
        var text = make('div', 'studio-versions__text');
        var head = make('div', 'studio-versions__line');
        var meta = make('span', 'studio-versions__meta', [ago(row.at), local(row.at, { hour: '2-digit', minute: '2-digit' }), row.author].filter(Boolean).join(' · ') || row.meta);
        var brief = make('span', 'studio-versions__brief', row.brief || '');
        var actions = make('div', 'studio-versions__actions');
        var view = /** @type {HTMLAnchorElement} */ (make('a', 'button button--ghost button--sm button--icon-only studio-icon-btn'));
        var back = S.controls.iconButton({ icon: 'reset', tip: S.t('versions.restore'), onClick: function () { restore(row); } });

        head.appendChild(make('span', 'studio-versions__title', row.title));
        if (row.live) head.appendChild(chip(S.t('versions.live')));
        else if (row.named) head.appendChild(chip(S.t('versions.named')));
        meta.setAttribute('data-tooltip', local(row.at, { dateStyle: 'full', timeStyle: 'short' }));
        if (row.changes && row.changes !== row.brief) brief.setAttribute('data-tooltip', row.changes);
        text.append(head, meta);
        if (row.brief) text.appendChild(brief);
        view.appendChild(S.icon('preview'));
        view.setAttribute('aria-label', S.t('versions.view'));
        view.href = viewUrl(row);
        view.target = '_blank';
        view.rel = 'noopener';
        view.setAttribute('data-tooltip', S.t('versions.view_tip'));
        view.setAttribute('data-studio-version-view', String(row.id));
        back.setAttribute('aria-label', S.t('versions.restore') + ': ' + row.title);
        back.setAttribute('data-studio-version-restore', String(row.id));
        actions.append(view, back);
        li.append(text, actions);

        return li;
    }

    /** The draft being edited: always first, always current. */
    function now() {
        var li = make('li', 'studio-versions__now');
        var mark = S.icon('check');

        li.setAttribute('aria-current', 'true');
        li.appendChild(make('span', 'studio-versions__title', S.t('versions.now')));
        mark.setAttribute('aria-hidden', 'true');
        li.appendChild(mark);

        return li;
    }

    /** @param {HTMLElement} list @param {boolean} [enter] the menu just opened: rows arrive in turn */
    function load(list, enter) {
        list.setAttribute('aria-busy', 'true');
        // The draft row needs no answer: the menu is never a bare form while the history loads.
        if (!list.firstChild) list.replaceChildren(now());

        return S.wire.call('studio.versions', 'history', {}, { hush: ['error', 'failed'] }).then(function (answer) {
            var state = answer.events['studio:versions.state'] || {};
            var rows = Array.isArray(state.versions) ? state.versions : [];

            list.removeAttribute('aria-busy');
            if (!answer.ok) return list.replaceChildren(now(), failed(list));
            list.replaceChildren.apply(list, [now()].concat(rows.length ? rows.map(item) : [empty()]));
            // The draft row was already on screen while the history loaded: only the rows after it arrive.
            if (enter) S.motion.stagger(Array.prototype.slice.call(list.children, 1));
        });
    }

    function empty() {
        var li = make('li', 'studio-versions__empty');

        li.append(make('span', 'studio-versions__title', S.t('versions.empty')), make('span', 'studio-versions__meta', S.t('versions.empty_hint')));

        return li;
    }

    /** @param {HTMLElement} list */
    function failed(list) {
        var li = make('li', 'studio-versions__empty');
        var again = button('ghost', S.t('status.retry'));

        again.addEventListener('click', function () { load(list); });
        li.append(make('span', 'studio-versions__meta', S.t('versions.failed')), again);

        return li;
    }

    /** @param {HTMLElement} list */
    function saver(list) {
        var form = make('form', 'studio-versions__save');
        var head = make('div', 'studio-versions__head');
        var input = /** @type {HTMLInputElement} */ (make('input', 'input studio-versions__name'));
        var save = button('secondary', '');

        input.type = 'text';
        input.maxLength = 120;
        input.placeholder = S.t('versions.name');
        input.setAttribute('aria-label', S.t('versions.name'));
        input.setAttribute('data-studio-version-name', '');
        save.type = 'submit';
        save.setAttribute('data-studio-version-save', '');
        save.append(S.icon('save'), S.t('versions.save'));
        head.append(make('h2', 'studio-versions__heading', S.t('versions.title')), save);
        form.append(head, input);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            save.disabled = true;
            S.wire.call('studio.versions', 'checkpoint', { name: input.value.trim() }).then(function (answer) {
                save.disabled = false;
                if (!answer.ok) return null;
                input.value = '';

                return load(list);
            });
        });

        return form;
    }

    /** @param {HTMLElement} box @param {Element} anchor */
    function place(box, anchor) {
        var at = anchor.getBoundingClientRect();
        var width = box.getBoundingClientRect().width;

        box.style.top = at.bottom + 'px';
        box.style.left = Math.max(0, Math.min(at.right - width, global.innerWidth - width)) + 'px';
    }

    function isOpen() {
        var box = menu();

        return !!box && box.matches(':popover-open');
    }

    /** Closes the menu; focus that was inside it goes back to the topbar button. */
    function close() {
        var box = menu();

        if (!box || !isOpen()) return;
        var inside = box.contains(doc.activeElement);

        box.hidePopover();
        if (inside && opener) opener.focus();
    }

    /** @param {Element} anchor */
    function open(anchor) {
        var box = menu();

        if (!box) return;
        if (isOpen()) return close();

        var list = make('ul', 'studio-versions__list');

        opener = /** @type {HTMLElement} */ (anchor);
        box.replaceChildren(saver(list), list);
        box.showPopover();
        place(box, anchor);
        /** @type {HTMLElement} */ (box.querySelector('[data-studio-version-name]')).focus();
        load(list, true);
    }

    // Manual popover: Esc, a press outside and leaving the window (a click into the canvas) close it.
    // Esc is taken before the editor's own Esc (select parent / deselect) sees it.
    doc.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !isOpen()) return;
        event.stopImmediatePropagation();
        close();
    }, true);
    doc.addEventListener('pointerdown', function (event) {
        var box = menu();
        var target = /** @type {Node} */ (event.target);

        if (isOpen() && box && !box.contains(target) && !(opener && opener.contains(target))) close();
    }, true);
    global.addEventListener('blur', close);

    S.versions = { open: open };
})(window);
