// @ts-check
/**
 * Translation mode of the shell (`?studio_lang=<locale>`, SiteKit\\SiteKitWiring): the canvas shows the page in that
 * language and only its texts change. The texts of the page and its zones come with their state (`studio.translate`
 * review); the canvas marks the ones AI wrote, the ones whose original changed and the missing ones, and a text edited
 * there is saved as the checked translation (`accept`). The language menu also accepts every translation of the page,
 * or has Flute AI translate what is missing, one batch per call. Content ops refuse while translating (studio-ops.js):
 * they would write this language's words into the original.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.translate) return;

    var doc = global.document;
    var SURFACE = 'studio.translate';
    var EVENT = 'studio:translate.state';
    var lang = S.boot.lang || null;
    /** @type {string | null} */
    var locale = (lang && lang.current) || null;
    var menu = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-lang-menu]'));
    var opener = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-lang-open]'));
    /** @type {{ unit: string, key: string, node: string, source: string, text: string, state: string, format: string }[]} */
    var rows = [];
    /** @type {StudioChannel | null} */
    var channel = null;
    var running = false;
    var stopped = false;
    /** @type {(() => void) | null} */
    var unanchor = null;

    /** Rows of what this canvas shows: the page and the zones around it. */
    function shown() {
        var order = S.store.get().order || [];

        return rows.filter(function (row) { return row.node !== '@meta' && order.indexOf(row.unit) !== -1; });
    }

    /** @param {string[]} states */
    function pick(states) {
        return shown().filter(function (row) { return states.indexOf(row.state) !== -1; });
    }

    /** @param {{ unit: string }[]} list */
    function units(list) {
        return list.map(function (row) { return row.unit; }).filter(function (unit, i, all) { return all.indexOf(unit) === i; });
    }

    /** Visible text of a stored value; markup is parsed in an inert document. @param {string} value @param {boolean} html */
    function plain(value, html) {
        var text = html ? new global.DOMParser().parseFromString(value, 'text/html').body.textContent : value;

        return String(text || '').replace(/\s+/g, ' ').trim();
    }

    function send() {
        if (!channel || !locale) return;
        channel.send('translations', {
            rows: shown().map(function (row) {
                var html = row.format === 'html';

                return { unit: row.unit, key: row.key, node: row.node, state: row.state, html: html, tip: row.state === 'ok' ? '' : S.t('lang.state_' + row.state), text: plain(row.state === 'missing' || !row.text ? row.source : row.text, html) };
            }),
        });
    }

    function paint() {
        var missing = pick(['missing', 'stale']).length;
        var check = pick(['ai', 'stale']).length;
        var badge = doc.querySelector('[data-studio-lang-count]');

        if (badge) {
            badge.textContent = String(pick(['ai', 'stale', 'missing']).length);
            badge.toggleAttribute('hidden', badge.textContent === '0');
        }
        [['fill', missing, 'lang.fill_tip'], ['accept', check, 'lang.accept_tip']].forEach(function (act) {
            var item = menu && menu.querySelector('[data-studio-lang-act="' + act[0] + '"]');
            var note = item && item.querySelector('[data-studio-lang-note]');

            if (!item) return;
            item.toggleAttribute('hidden', !act[1] || running);
            if (note) note.textContent = S.t(String(act[2]), { count: Number(act[1]) });
        });
    }

    /** @param {string} action @param {Record<string, unknown>} data @returns {Promise<any>} */
    function call(action, data) {
        return S.wire.call(SURFACE, action, Object.assign({ locale: locale }, data)).then(function (answer) {
            return answer.events[EVENT] || { status: answer.status };
        });
    }

    function load() {
        return call('review', { page: S.boot.page ? S.boot.page.id : 0 }).then(function (state) {
            if (state.status !== 'review') return;
            rows = Array.isArray(state.rows) ? state.rows : [];
            send();
            paint();
        });
    }

    /** The draft a translation was written into, fresh in the store and on the canvas. @param {string[]} list */
    function refresh(list) {
        return Promise.all(list.map(function (unit) {
            return S.ops.load(unit).then(function () { S.ops.repaint(unit); });
        })).then(load);
    }

    /** One text (or, with no key, every translation of the unit) accepted as checked; `text` replaces it. @param {string} unit @param {string} key @param {string | null} text */
    function accept(unit, key, text) {
        return S.sync.deliver(function () {
            return S.wire.call(SURFACE, 'accept', { unit: unit, locale: locale, key: key, text: text || '' });
        }).then(function (answer) {
            var state = answer.events[EVENT] || {};

            if (state.status !== 'accepted') S.wire.toast(String(state.message || S.t('lang.failed')), 'error');

            return state.status === 'accepted';
        });
    }

    function acceptAll() {
        var list = units(pick(['ai', 'stale']));

        list.reduce(function (/** @type {Promise<boolean>} */ chain, unit) {
            return chain.then(function (ok) { return accept(unit, '', null).then(function (one) { return ok && one; }); });
        }, Promise.resolve(true)).then(function (ok) {
            if (ok) S.island.say({ text: S.t('lang.accepted'), key: 'lang.edit' });
            refresh(list);
        });
    }

    /** Flute AI translates the missing and outdated texts of this page, batch after batch, until done or stopped. */
    function fill() {
        var list = units(pick(['missing', 'stale']));
        var total = pick(['missing', 'stale']).length;
        var done = 0;
        var name = ((lang && lang.list) || []).filter(function (/** @type {any} */ item) { return item.code === locale; }).map(function (/** @type {any} */ item) { return item.name; })[0] || locale;

        if (running || !list.length) return;
        running = true;
        stopped = false;
        paint();
        var act = S.island.say({
            text: S.t('lang.running', { lang: String(name) }),
            busy: true,
            key: 'lang.fill',
            meta: S.t('lang.progress', { done: 0, total: total }),
            action: { label: S.t('lang.stop'), run: function () { stopped = true; } },
        });

        /** @param {string} unit @param {number} offset @param {number} tries @returns {Promise<void>} */
        function batch(unit, offset, tries) {
            if (stopped) return Promise.resolve();

            return call('run', { unit: unit, targets: [locale], offset: offset }).then(function (state) {
                if (state.status === 'retry') return tries < 2 ? batch(unit, offset, tries + 1) : undefined;
                if (state.status !== 'batch') throw state;
                done += Number(state.written) || 0;
                act.update({ meta: S.t('lang.progress', { done: Math.min(done, total), total: total }) });
                if (state.remaining > 0 && (state.written > 0 || state.failed > 0)) return batch(unit, offset + (Number(state.failed) || 0), 0);
            });
        }

        call('begin', {}).then(function (state) {
            if (state.status !== 'begun') throw state;

            return list.reduce(function (/** @type {Promise<void>} */ chain, unit) {
                return chain.then(function () { return batch(unit, 0, 0); });
            }, Promise.resolve());
        }).then(function () {
            act.done({ text: S.t(stopped ? 'lang.stopped' : 'lang.done', { count: done }), tone: stopped ? 'default' : 'success', action: undefined, meta: '' });
        }, function (/** @type {any} */ state) {
            act.done({ text: String((state && state.message) || S.t('lang.failed')), tone: 'danger', action: undefined, meta: '' });
        }).then(function () {
            running = false;
            refresh(list);
        });
    }

    /** A text with markup: its translation as markup, in a dialog. @param {string} unit @param {string} key */
    function rich(unit, key) {
        var row = rows.filter(function (r) { return r.unit === unit && r.key === key; })[0];

        if (!row) return;
        var field = S.pages.field(S.t('lang.rich'), 'text', row.text || row.source, 'textarea', S.t('lang.rich_hint'));
        var input = /** @type {HTMLTextAreaElement | null} */ (field.querySelector('textarea'));

        S.dialog.ask({ title: S.t('lang.rich'), content: field, action: S.t('lang.save') }).then(function (yes) {
            var next = input ? input.value.trim() : '';

            if (yes && next) save(unit, key, next);
        });
        if (input) input.focus();
    }

    /** @param {string} unit @param {string} key @param {string} text */
    function save(unit, key, text) {
        accept(unit, key, text).then(function (ok) {
            if (ok) S.island.say({ text: S.t('lang.saved'), key: 'lang.edit' });
            refresh([unit]);
        });
    }

    /** @param {StudioChannel} ch */
    function connect(ch) {
        if (!locale) return;
        channel = ch;
        ch.on('ready', send);
        ch.on('translation', function (data) {
            if (typeof data.unit !== 'string' || typeof data.key !== 'string') return;
            if (typeof data.text === 'string' && data.text.trim()) save(data.unit, data.key, data.text.trim());
            else if (data.rich) rich(data.unit, data.key);
        });
    }

    if (menu && opener) {
        var button = opener;

        menu.addEventListener('beforetoggle', function (event) {
            var open = /** @type {any} */ (event).newState === 'open';

            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (unanchor) unanchor();
            unanchor = open && global.FlutePosition ? global.FlutePosition.anchor(button, /** @type {HTMLElement} */ (menu), { placement: 'bottom-end', offset: 6 }) : null;
        });
        menu.addEventListener('click', function (event) {
            var target = /** @type {Element} */ (event.target);
            var go = /** @type {HTMLAnchorElement | null} */ (target.closest('[data-studio-lang-go]'));
            var act = target.closest('[data-studio-lang-act]');

            if (menu) menu.hidePopover();
            if (go) {
                event.preventDefault();
                // Edits still on their way land in the language they were made in.
                var href = go.href;

                if (go.getAttribute('aria-checked') !== 'true') S.ops.idle().then(function () { global.location.assign(href); });
            } else if (act) {
                if (act.getAttribute('data-studio-lang-act') === 'fill') fill();
                else acceptAll();
            }
        });
    }

    if (locale) {
        S.store.on('docs', function () { send(); paint(); });
        load();
    }

    S.translate = { locale: locale, connect: connect };
})(window);
