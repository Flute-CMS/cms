// @ts-check
/**
 * Link field: a text box with a suggestion list under it — site pages, menu items and the blocks of the
 * page being edited (`#<block id>`). Typing filters the list; anything else typed is kept as is, so an
 * address of another site goes in whole. The value is checked at the field before it is sent.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.linkField) return;

    var doc = global.document;
    // UrlSupport::isLink on the server: a path, #anchor, ?query, http(s), mailto, tel, steam, or a bare domain.
    var SAFE = /^(?:\/(?![\/\\])|#|\?|https?:\/\/\S|mailto:\S|tel:\S|steam:\/\/\S)/i;
    var DOMAIN = /^[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:\/|$)/i;
    var SCHEME = /^([a-z][a-z0-9+.\-]*):/;
    var seq = 0;
    /** @type {Promise<Array<{key: string, items: Array<{label: string, url: string}>}>> | null} */
    var site = null;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** Browsers drop tabs, newlines and controls before reading a scheme, so the rules look past them. @param {string} value */
    function bare(value) {
        return value.replace(/[\x00-\x20\x7f]+/g, '');
    }

    /** '' = a link the server keeps, else why not. @param {string} value */
    function check(value) {
        var v = bare(value.trim());

        return v === '' || (value.trim().length <= 255 && (SAFE.test(v) || DOMAIN.test(v))) ? '' : S.t('fields.link_invalid');
    }

    /** The address as stored: a bare domain gets `https://`, as the server does. @param {string} value */
    function href(value) {
        var v = value.trim();

        return !SAFE.test(bare(v)) && DOMAIN.test(bare(v)) ? 'https://' + v : v;
    }

    /**
     * The rich text sanitizer's address rule (HtmlSanitizer::safeUrl): no `//host`; a scheme only http(s) or
     * mailto, and a picture may also be an inline data image. @param {string} url @param {boolean} [image]
     */
    function safeUrl(url, image) {
        var probe = bare(url).toLowerCase();
        var scheme = SCHEME.exec(probe);

        if (!probe || /^[\/\\]{2}/.test(probe)) return false;
        if (!scheme) return true;

        return ['http', 'https', 'mailto'].indexOf(scheme[1]) !== -1 || (!!image && /^data:image\/(?:png|jpe?g|gif|webp);base64,/.test(probe));
    }

    /** '' = a link inside rich text keeps, else why not: text links take fewer schemes than a link field. @param {string} value */
    function checkText(value) {
        return check(value) || (!value.trim() || safeUrl(href(value)) ? '' : S.t('fields.link_text_invalid'));
    }

    /** Pages and menu items, asked once per session. */
    function pages() {
        if (!site) {
            site = S.wire.call('studio.pickers', 'links', {}).then(function (answer) {
                return (answer.events['studio:pickers.result'] || {}).groups || [];
            }).catch(function () { site = null; return []; });
        }

        return site;
    }

    /** Top-level blocks of the edited page, by their titles; the canvas renders each with `id="<block id>"`. */
    function anchors() {
        var sel = S.store.get().selection;
        var key = sel && sel.doc.indexOf('page:') === 0 ? sel.doc : '';
        var record = key ? S.store.doc(key) : null;
        var labels = S.store.get().labels || {};
        var types = (S.boot && S.boot.types) || {};

        return ((record && record.blocks) || []).filter(function (/** @type {any} */ b) { return !b.parent && !b.hidden; }).map(function (/** @type {any} */ b) {
            return { label: labels[b.id] || (types[b.type] && types[b.type].label) || b.type, url: '#' + b.id };
        });
    }

    /** @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @returns {HTMLElement} */
    function control(field, value, onChange) {
        var input = /** @type {HTMLInputElement} */ (node('input', 'input'));
        var list = node('div', 'studio-popover studio-menu studio-link__list');
        var listId = 'studio-link-' + ++seq;
        /** @type {HTMLElement[]} */
        var options = [];
        var at = -1;

        input.type = 'text';
        input.value = value === null || value === undefined ? '' : String(value);
        input.placeholder = S.t('fields.link_placeholder');
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.setAttribute('data-slot', 'input');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', listId);
        if (field.required) input.required = true;
        list.id = listId;
        list.setAttribute('popover', 'manual');
        list.setAttribute('role', 'listbox');

        /** The list is placed once under the box: a scrolled panel would leave it hanging elsewhere. @param {Event} e */
        function scrolled(e) {
            if (!list.contains(/** @type {Node} */ (e.target))) close();
        }

        function close() {
            doc.removeEventListener('scroll', scrolled, true);
            if (list.matches(':popover-open')) list.hidePopover();
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            at = -1;
        }

        /** @param {number} to */
        function move(to) {
            if (!options.length) return;
            at = (to + options.length) % options.length;
            options.forEach(function (o, i) { o.toggleAttribute('data-focused', i === at); });
            input.setAttribute('aria-activedescendant', options[at].id);
            options[at].scrollIntoView({ block: 'nearest' });
        }

        /** @param {string} url */
        function pick(url) {
            input.value = url;
            close();
            input.dispatchEvent(new Event('change'));
        }

        /** @param {string} title @param {Array<{label: string, url: string}>} items @param {string} q */
        function group(title, items, q) {
            var hits = items.filter(function (i) { return !q || (i.label + ' ' + i.url).toLowerCase().indexOf(q) !== -1; });

            if (!hits.length) return;
            list.appendChild(node('p', 'studio-link__group', title));
            hits.slice(0, 30).forEach(function (item) {
                var opt = node('div', 'menu-item menu-item--default');
                var content = node('span', 'menu-item__content');

                opt.id = listId + '-' + options.length;
                opt.setAttribute('role', 'option');
                content.append(node('span', '', item.label), node('span', 'studio-link__url', item.url));
                opt.appendChild(content);
                // Keeps focus in the box: a click must not blur it before the pick lands.
                opt.addEventListener('pointerdown', function (e) { e.preventDefault(); });
                opt.addEventListener('click', function () { pick(item.url); });
                options.push(opt);
                list.appendChild(opt);
            });
        }

        /** @param {Event} [e] Only typing narrows the list; focusing shows every target. */
        function open(e) {
            var q = e && e.type === 'input' ? input.value.trim().toLowerCase() : '';

            pages().then(function (groups) {
                if (doc.activeElement !== input) return;
                list.replaceChildren();
                options = [];
                at = -1;
                groups.forEach(function (g) { group(S.t('fields.link_group_' + (g.key === 'menu' ? 'menu' : 'pages')), g.items || [], q); });
                group(S.t('fields.link_group_blocks'), anchors(), q);
                list.appendChild(node('p', 'studio-link__hint', S.t('fields.link_hint')));
                // Outside an open modal dialog everything is inert, so a click on the list would not land.
                if (!list.isConnected) (input.closest('dialog[open]') || doc.body).appendChild(list);
                var box = input.getBoundingClientRect();

                list.style.top = box.bottom + 4 + 'px';
                list.style.left = box.left + 'px';
                list.style.width = box.width + 'px';
                if (!list.matches(':popover-open')) list.showPopover();
                doc.addEventListener('scroll', scrolled, true);
                input.setAttribute('aria-expanded', 'true');
            });
        }

        input.addEventListener('focus', open);
        input.addEventListener('input', open);
        input.addEventListener('blur', function () { close(); list.remove(); });
        input.addEventListener('keydown', function (e) {
            var shown = list.matches(':popover-open');

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!shown) return open(e);
                move(at + (e.key === 'ArrowDown' ? 1 : -1));
            } else if (e.key === 'Enter' && shown && at !== -1) {
                e.preventDefault();
                options[at].click();
            } else if (e.key === 'Escape' && shown) {
                // The list closes first; a second Esc goes to the editor.
                e.preventDefault();
                e.stopPropagation();
                close();
            }
        });

        var el = S.fields.shell(field, input);

        // Sent as checked: an address copied from a page often starts with a no-break space the server refuses.
        S.fields.typed(input, field, function (v) { onChange(typeof v === 'string' ? v.trim() : v); });

        return el;
    }

    S.linkField = { control: control, check: check, checkText: checkText, href: href, safeUrl: safeUrl };
})(window);
