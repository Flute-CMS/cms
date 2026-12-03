// @ts-check
/* global htmx */
/**
 * ⌘K palette over the one admin search endpoint (/admin/search).
 * Scope prefixes: "@" players, ">" actions, "/" screens, "#" invoices; Tab hands the text to Flute AI.
 * data-search-tip remembers an intent the next picked record runs ("Give balance…" → "@ " → a player).
 */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.FluteAdminPalette) {
        return;
    }

    var SCOPES = '@>/#';
    var links = /** @type {NonNullable<Window['__fluteAdminPalette']>} */ (global.__fluteAdminPalette);

    /** @type {HTMLElement|null} */ var overlay = null;
    /** @type {HTMLElement|null} */ var boxEl = null;
    /** @type {HTMLInputElement|null} */ var input = null;
    /** @type {HTMLElement|null} */ var listEl = null;
    /** @type {HTMLElement|null} */ var previewEl = null;
    /** @type {HTMLElement[]} */ var items = [];
    var selected = 0;
    var timer = 0;
    /** @type {AbortController|null} */ var inflight = null;
    /** @type {any} */ var cfg = null;
    /** Pending "pick a record for this action" intent (e.g. surface:players.balance). */
    var intent = '';

    function config() {
        const el = doc.querySelector('[data-flute-palette]');
        if (!el) {
            return null;
        }
        /** @param {string} n */
        var a = function (n) { return el.getAttribute(n) || ''; };
        return {
            url: a('data-search-url'),
            placeholder: a('data-placeholder'),
            hintNav: a('data-hint-nav'),
            hintOpen: a('data-hint-open'),
            hintClose: a('data-hint-close'),
            labelRecent: a('data-label-recent'),
            askAi: a('data-ask-ai'),
            hintAi: a('data-hint-ai'),
        };
    }

    /** @param {string} path */
    function base(path) {
        if (/^(?:[a-z][a-z0-9+.-]*:)?\/\//i.test(path)) {
            return path;
        }
        var g = /** @type {any} */ (global);
        if (g.FluteBridge && typeof g.FluteBridge.url === 'function') {
            return g.FluteBridge.url(path);
        }
        return typeof g.u === 'function' ? g.u(path) : path;
    }

    /**
     * @param {string} tag
     * @param {string|null} [cls]
     * @param {string|null} [text]
     */
    function el(tag, cls, text) {
        var n = doc.createElement(tag);
        if (cls) { n.className = cls; }
        if (text != null) { n.textContent = text; }
        return n;
    }

    function syncTheme() {
        const ov = overlay;
        if (!ov) { return; }
        var host = doc.querySelector('.flute-shell') || doc.documentElement;
        ['data-theme', 'data-color-scheme'].forEach(function (attr) {
            var v = host.getAttribute(attr) || (attr === 'data-theme' ? doc.documentElement.getAttribute(attr) : null);
            if (v) { ov.setAttribute(attr, v); } else { ov.removeAttribute(attr); }
        });
    }

    function ensureOverlay() {
        if (overlay) { return; }
        // `flute-ui` puts the overlay inside the token scope (portalled to <body>).
        overlay = el('div', 'flute-cb flute-ui');
        overlay.setAttribute('data-flute-palette-overlay', '');

        boxEl = el('div', 'flute-cmdk');
        boxEl.setAttribute('role', 'dialog');
        boxEl.setAttribute('aria-modal', 'true');
        boxEl.setAttribute('aria-label', cfg.placeholder || 'Search');

        var inWrap = el('div', 'flute-cmdk__in');
        input = /** @type {HTMLInputElement} */ (el('input'));
        input.type = 'text';
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.placeholder = cfg.placeholder || '';
        input.setAttribute('aria-label', cfg.placeholder || 'Search');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-controls', 'flute-cmdk-list');
        input.setAttribute('aria-expanded', 'true');
        var icon = doc.querySelector('.flute-shell__tsearch-icon');
        if (icon) { inWrap.appendChild(icon.cloneNode(true)); }
        inWrap.appendChild(input);

        var body = el('div', 'flute-cmdk__body');
        listEl = el('div', 'flute-cmdk__list');
        listEl.id = 'flute-cmdk-list';
        listEl.setAttribute('role', 'listbox');
        previewEl = el('aside', 'flute-cmdk__preview');
        body.appendChild(listEl);
        body.appendChild(previewEl);

        var foot = el('div', 'flute-cmdk__foot');
        [['↑↓', cfg.hintNav], ['↵', cfg.hintOpen], ['Tab', canAsk() ? cfg.hintAi : ''], ['Esc', cfg.hintClose]].forEach(function (p) {
            if (!p[1]) { return; }
            var s = el('span');
            s.appendChild(el('kbd', null, p[0]));
            s.appendChild(doc.createTextNode(p[1]));
            foot.appendChild(s);
        });

        boxEl.appendChild(inWrap);
        boxEl.appendChild(body);
        boxEl.appendChild(foot);
        overlay.appendChild(boxEl);
        doc.body.appendChild(overlay);

        overlay.addEventListener('mousedown', function (e) {
            if (e.target === overlay) { close(); }
        });
        input.addEventListener('input', function () {
            if (input && input.value === '') { intent = ''; }
            schedule();
        });
        listEl.addEventListener('mousemove', function (e) {
            var it = /** @type {HTMLElement} */ (e.target).closest('[data-palette-item]');
            var idx = it ? items.indexOf(/** @type {HTMLElement} */ (it)) : -1;
            if (idx !== -1 && idx !== selected) {
                selected = idx;
                paint(false);
            }
        });
        listEl.addEventListener('click', function (e) {
            var it = /** @type {HTMLElement} */ (e.target).closest('[data-palette-item]');
            if (!it) { return; }
            e.preventDefault();
            selected = items.indexOf(/** @type {HTMLElement} */ (it));
            activate(/** @type {MouseEvent} */ (e).metaKey || /** @type {MouseEvent} */ (e).ctrlKey);
        });
    }

    /** "Recent" group built from this browser's history, icons borrowed from the sidebar row. */
    function recentGroup() {
        var recents = links.readRecents();
        if (!recents.length) { return null; }
        var group = el('div', 'search-group');
        group.setAttribute('data-group', 'recent');
        var head = el('div', 'search-group__header');
        head.appendChild(el('span', 'search-group__title', cfg.labelRecent));
        group.appendChild(head);
        var ul = el('ul', 'search-group__list');
        recents.forEach(function (r) {
            var li = el('li', 'search-result-item');
            var a = /** @type {HTMLAnchorElement} */ (el('a'));
            a.href = r.href;
            var ic = el('span', 'search-result-item__icon');
            var row = doc.querySelector('.flute-shell__nav a[href="' + r.href.replace(/"/g, '') + '"] .flute-shell__menu-icon');
            if (row) { ic.appendChild(row.cloneNode(true)); }
            var content = el('span', 'search-result-item__content');
            content.appendChild(el('span', 'search-result-item__title', r.label));
            a.appendChild(ic);
            a.appendChild(content);
            li.appendChild(a);
            ul.appendChild(li);
        });
        group.appendChild(ul);
        return group;
    }

    /** @param {string} q */
    function askRow(q) {
        var group = el('div', 'search-group flute-cmdk__ask');
        var ul = el('ul', 'search-group__list');
        var li = el('li', 'search-result-item');
        var a = el('a');
        a.setAttribute('data-ai-handoff', '');
        a.setAttribute('role', 'button');
        var ic = el('span', 'search-result-item__icon');
        var glyph = doc.querySelector('.flute-shell__tbtn--ai .flute-shell__tbtn-icon');
        if (glyph) { ic.appendChild(glyph.cloneNode(true)); }
        var content = el('span', 'search-result-item__content');
        content.appendChild(el('span', 'search-result-item__title', cfg.askAi + ': “' + q + '”'));
        a.appendChild(ic);
        a.appendChild(content);
        a.appendChild(el('kbd', 'search-result-item__hint', 'Tab'));
        li.appendChild(a);
        ul.appendChild(li);
        group.appendChild(ul);
        return group;
    }

    function collect() {
        if (!listEl) { return; }
        items = Array.prototype.slice.call(listEl.querySelectorAll('.search-result-item > a'));
        items.forEach(function (it, i) {
            it.setAttribute('data-palette-item', '');
            it.setAttribute('role', 'option');
            it.id = 'flute-cmdk-opt-' + i;
        });
        selected = 0;
        paint(false);
    }

    /** @param {boolean} scroll */
    function paint(scroll) {
        items.forEach(function (it, i) {
            var on = i === selected;
            it.classList.toggle('is-selected', on);
            it.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on && scroll) { it.scrollIntoView({ block: 'nearest' }); }
        });
        if (input) {
            if (items[selected]) { input.setAttribute('aria-activedescendant', items[selected].id); }
            else { input.removeAttribute('aria-activedescendant'); }
        }
        preview(items[selected]);
    }

    /** Right-hand preview, only for rows that ship detail (players). */
    /** @param {HTMLElement} it */
    function preview(it) {
        if (!previewEl || !boxEl) { return; }
        var title = it && it.getAttribute('data-preview-title');
        if (!title) {
            boxEl.classList.remove('has-preview');
            return;
        }
        previewEl.replaceChildren();
        var img = it.getAttribute('data-preview-image');
        if (img) {
            var im = /** @type {HTMLImageElement} */ (el('img', 'flute-cmdk__preview-img'));
            im.src = img;
            im.alt = '';
            previewEl.appendChild(im);
        }
        previewEl.appendChild(el('div', 'flute-cmdk__preview-title', title));
        var sub = it.getAttribute('data-preview-sub');
        if (sub) { previewEl.appendChild(el('div', 'flute-cmdk__preview-sub', sub)); }
        /** @type {{ label: unknown, value: unknown }[]} */
        var rows = [];
        try { rows = JSON.parse(it.getAttribute('data-preview-meta') || '[]'); } catch (err) { rows = []; }
        if (rows.length) {
            var dl = el('dl', 'flute-cmdk__preview-meta');
            rows.forEach(function (r) {
                dl.appendChild(el('dt', null, String(r.label)));
                dl.appendChild(el('dd', null, String(r.value)));
            });
            previewEl.appendChild(dl);
        }
        boxEl.classList.add('has-preview');
    }

    function schedule() {
        global.clearTimeout(timer);
        timer = global.setTimeout(fetchResults, 110);
    }

    function fetchResults() {
        if (!cfg || !input || !listEl) { return; }
        var value = input.value;
        var q = value.trim();
        if (inflight) { inflight.abort(); }
        inflight = typeof AbortController === 'function' ? new AbortController() : null;
        var recent = links.readRecents().map(function (r) { return r.href; }).join(',');
        var url = base(cfg.url) + '?query=' + encodeURIComponent(value) + '&recent=' + encodeURIComponent(recent);
        if (boxEl) { boxEl.classList.add('is-loading'); }

        global.fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            signal: inflight ? inflight.signal : undefined,
        })
            .then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (html) {
                if (!listEl || !input || input.value !== value) { return; }
                if (boxEl) { boxEl.classList.remove('is-loading'); }
                var tpl = doc.createElement('template');
                tpl.innerHTML = html;
                listEl.replaceChildren(tpl.content);
                if (q === '') {
                    var rg = recentGroup();
                    if (rg) { listEl.insertBefore(rg, listEl.firstChild); }
                }
                if (canAsk() && q !== '' && SCOPES.indexOf(q.charAt(0)) === -1) {
                    listEl.appendChild(askRow(q));
                }
                collect();
                listEl.scrollTop = 0;
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') { return; }
                if (boxEl) { boxEl.classList.remove('is-loading'); }
            });
    }

    function canAsk() {
        return !!(cfg && cfg.askAi && /** @type {any} */ (global).FluteAIDock);
    }

    function handoff() {
        var q = input ? input.value.trim() : '';
        if (!canAsk() || q === '' || SCOPES.indexOf(q.charAt(0)) !== -1) {
            return false;
        }
        close();
        /** @type {any} */ (global).FluteAIDock.open({ text: q, send: true, fresh: true });
        return true;
    }

    /** @param {boolean} [newTab] */
    function activate(newTab) {
        var it = items[selected];
        if (!it || !input) { return; }

        if (it.hasAttribute('data-ai-handoff')) {
            handoff();
            return;
        }

        var tip = it.getAttribute('data-search-tip');
        if (tip != null && tip !== '') {
            intent = it.getAttribute('data-intent') || '';
            input.value = tip;
            input.focus();
            fetchResults();
            return;
        }

        var record = it.getAttribute('data-record');
        if (intent.indexOf('surface:') === 0 && record) {
            var id = intent.slice(8);
            close();
            links.openSurface(id, record);
            return;
        }

        var action = it.getAttribute('data-action');
        if (action) {
            close();
            if (action.indexOf('surface:') === 0) {
                links.openSurface(action.slice(8), null);
            } else {
                doc.body.dispatchEvent(new CustomEvent('flute:palette.action', { detail: { action: action, node: null } }));
            }
            return;
        }

        var href = it.getAttribute('href');
        if (href && links.isWebLink(href)) {
            close();
            if (newTab) {
                global.open(href, '_blank', 'noopener');
            } else if (!links.navigate(href)) {
                global.location.assign(href);
            }
        }
    }

    /** @param {string} [prefill] */
    function open(prefill) {
        cfg = cfg || config();
        if (!cfg || !cfg.url) { return; }
        ensureOverlay();
        syncTheme();
        if (!overlay || !input) { return; }
        overlay.classList.add('is-open');
        intent = '';
        input.value = prefill || '';
        input.focus();
        fetchResults();
    }

    function close() {
        if (!overlay) { return; }
        overlay.classList.remove('is-open');
        global.clearTimeout(timer);
        if (inflight) { inflight.abort(); }
        intent = '';
    }

    function isOpen() {
        return !!(overlay && overlay.classList.contains('is-open'));
    }

    /** @param {number} delta */
    function move(delta) {
        if (!items.length) { return; }
        selected = (selected + delta + items.length) % items.length;
        paint(true);
    }

    function boot() {
        // Capture phase on window so editors that stopPropagation cannot swallow
        // it; e.code is layout-independent (RU layout Ctrl+K has a Cyrillic key).
        global.addEventListener('keydown', function (e) {
            if ((e.metaKey || e.ctrlKey) && !e.altKey && !e.shiftKey && e.code === 'KeyK') {
                e.preventDefault();
                e.stopPropagation();
                if (isOpen()) { close(); } else { open(''); }
                return;
            }
            if (!isOpen() || !input) { return; }
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                // First Esc clears the query (and any pending intent), second closes.
                if (input.value !== '') {
                    input.value = '';
                    intent = '';
                    fetchResults();
                } else {
                    close();
                }
            } else if (e.key === 'ArrowDown' || (e.ctrlKey && e.key === 'n')) {
                e.preventDefault();
                move(1);
            } else if (e.key === 'ArrowUp' || (e.ctrlKey && e.key === 'p')) {
                e.preventDefault();
                move(-1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                activate(e.metaKey || e.ctrlKey);
            } else if (e.key === 'Tab' && !e.shiftKey) {
                e.preventDefault();
                handoff();
            }
        }, true);

        doc.body.addEventListener('flute:palette.open', function (e) {
            var d = /** @type {CustomEvent} */ (e).detail;
            open((d && d.query) || '');
        });

        // Any [data-flute-palette-open] opens it (sidebar field, top-bar icon),
        // optionally seeded with data-flute-palette-query.
        doc.body.addEventListener('click', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            var trigger = t.closest && t.closest('[data-flute-palette-open]');
            if (!trigger) { return; }
            e.preventDefault();
            open(trigger.getAttribute('data-flute-palette-query') || '');
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    global.FluteAdminPalette = { __version: 3, open: open, close: close, isOpen: isOpen };
})(window);
