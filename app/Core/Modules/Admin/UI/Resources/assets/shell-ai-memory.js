// @ts-check
/**
 * Memory screen: durable notes the assistant reads before every answer, so the admin can edit and forget them.
 * Every change goes through the same endpoints (CSRF + admin.ai). Shared notes need admin.system, enforced server-side: the UI only hides what would 403.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIMemory) {
        return;
    }

    /**
     * @param {{ app: HTMLElement, on: (t: EventTarget, type: string, h: (e: any) => void) => void }} deps
     */
    function create(deps) {
        var app = deps.app;
        var on = deps.on;
        var rootEl = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-memory]'));

        if (!rootEl) {
            return { open: function () {}, close: function () {} };
        }
        var root = rootEl;

        /** @type {Record<string, string>} */
        var T = {};
        try { T = JSON.parse(root.getAttribute('data-ai-memory-t') || '{}') || {}; } catch (e) { T = {}; }

        var q = function (/** @type {string} */ sel) { return /** @type {any} */ (root.querySelector(sel)); };
        var list = q('[data-ai-memory-list]');
        var empty = q('[data-ai-memory-empty]');
        var search = q('[data-ai-memory-search]');
        var form = q('[data-ai-memory-form]');
        var formError = q('[data-ai-memory-error]');
        var siteOption = q('[data-ai-memory-site]');
        var count = q('[data-ai-memory-count]');
        var clearBtn = q('[data-ai-memory-clear]');
        var badge = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-memory-badge]'));
        var icons = /** @type {HTMLTemplateElement|null} */ (root.querySelector('template[data-ai-memory-icons]'));

        var state = { rows: /** @type {any[]} */ ([]), canSite: false, loaded: false, editing: 0 };

        function base() {
            return ((global.FluteAIBackend || {}).base || '/admin/ai') + '/memory';
        }

        /** @param {string} path @param {string} method @param {Record<string, unknown>} [body] @returns {Promise<{ ok: boolean, data: any }>} */
        function api(path, method, body) {
            /** @type {RequestInit & { headers: Record<string, string> }} */
            var init = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
            if (method && method !== 'GET') {
                init.headers['X-CSRF-Token'] = global.Flute && typeof global.Flute.csrf === 'function' ? global.Flute.csrf() : '';
                init.headers['Content-Type'] = 'application/json';
                init.body = JSON.stringify(body || {});
            }
            return global.fetch(base() + (path || ''), init)
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (/** @type {any} */ d) { return { ok: r.ok, data: d || {} }; }); })
                .catch(function () { return { ok: false, data: { error: T.error || '' } }; });
        }

        /** @template {keyof HTMLElementTagNameMap} K @param {K} tag @param {string|null} [cls] @param {unknown} [text] @returns {HTMLElementTagNameMap[K]} */
        function el(tag, cls, text) {
            var node = doc.createElement(tag);
            if (cls) { node.className = cls; }
            if (text != null) { node.textContent = String(text); }
            return node;
        }

        /** @param {string} name */
        function icon(name) {
            var src = icons && icons.content.querySelector('[data-i="' + name + '"]');
            var span = el('span');
            span.setAttribute('aria-hidden', 'true');
            if (src) { span.innerHTML = src.innerHTML; }
            return span;
        }

        /** @param {string} name @param {string} label @param {string} [cls] */
        function iconButton(name, label, cls) {
            var b = el('button', 'flute-aip__mem-act' + (cls ? ' ' + cls : ''));
            b.type = 'button';
            b.setAttribute('aria-label', label);
            b.setAttribute('data-tooltip', label);
            b.appendChild(icon(name));
            return b;
        }

        var rtf = typeof Intl !== 'undefined' && Intl.RelativeTimeFormat
            ? new Intl.RelativeTimeFormat(doc.documentElement.lang || undefined, { numeric: 'auto' })
            : null;
        /** @param {string} iso */
        function ago(iso) {
            var then = Date.parse(iso);
            if (!rtf || isNaN(then)) { return ''; }
            var s = Math.round((then - Date.now()) / 1000);
            /** @type {Array<[number, string]>} */
            var steps = [[60, 'second'], [60, 'minute'], [24, 'hour'], [30, 'day'], [12, 'month'], [Infinity, 'year']];
            for (var i = 0; i < steps.length; i++) {
                if (Math.abs(s) < steps[i][0]) { return rtf.format(s, /** @type {any} */ (steps[i][1])); }
                s = Math.round(s / /** @type {number} */ (steps[i][0]));
            }
            return '';
        }

        /** @param {HTMLElement} area */
        function autosize(area) {
            area.style.height = 'auto';
            area.style.height = area.scrollHeight + 'px';
        }

        function render() {
            list.textContent = '';
            var query = search ? search.value.trim().toLowerCase() : '';
            var shown = state.rows.filter(function (r) {
                return !query || (r.name + ' ' + r.content).toLowerCase().indexOf(query) >= 0;
            });

            [['site', T.groupSite], ['admin', T.groupAdmin]].forEach(function (group) {
                var rows = shown.filter(function (r) { return r.scope === group[0]; });
                if (!rows.length) { return; }
                var section = el('section', 'flute-aip__mem-group');
                var h = el('h3', 'flute-aip__mem-group-title', group[1]);
                h.appendChild(el('span', 'flute-aip__mem-group-n', String(rows.length)));
                section.appendChild(h);
                rows.forEach(function (row) { section.appendChild(rowNode(row)); });
                list.appendChild(section);
            });

            empty.hidden = shown.length > 0;
            empty.textContent = query && state.rows.length ? (T.noMatch || '') : (T.empty || '');
            if (count) { count.textContent = state.rows.length ? (T.count || '').replace(':n', String(state.rows.length)) : ''; }
            if (clearBtn) { clearBtn.hidden = !state.rows.some(function (r) { return r.canEdit; }); }
            if (badge) {
                badge.hidden = state.rows.length === 0;
                badge.textContent = String(state.rows.length);
            }
        }

        /** @param {FluteAIMemoryRow} row */
        function rowNode(row) {
            var item = el('article', 'flute-aip__mem-row');
            item.setAttribute('data-id', String(row.id));

            var body = el('div', 'flute-aip__mem-body');
            body.appendChild(el('p', 'flute-aip__mem-text', row.content));
            var meta = el('p', 'flute-aip__mem-meta');
            meta.appendChild(el('span', 'flute-aip__mem-key', row.name));
            var when = ago(row.updated);
            if (when) {
                var time = el('time', null, when);
                time.setAttribute('datetime', row.updated);
                meta.appendChild(time);
            }
            body.appendChild(meta);
            item.appendChild(body);

            if (row.canEdit) {
                var acts = el('div', 'flute-aip__mem-acts');
                var edit = iconButton('edit', T.edit || '');
                // Rows are rebuilt on every render: plain listeners die with them, on() would pin them until unmount.
                edit.addEventListener('click', function () { startEdit(item, row); });
                var forget = iconButton('trash', T.forget || '', 'is-danger');
                forget.addEventListener('click', function () { forgetRow(item, row, forget); });
                acts.appendChild(edit);
                acts.appendChild(forget);
                item.appendChild(acts);
            }
            if (state.editing === row.id) { startEdit(item, row); }
            return item;
        }

        /** @param {HTMLElement} item @param {FluteAIMemoryRow} row */
        function startEdit(item, row) {
            state.editing = row.id;
            item.classList.add('is-editing');
            var body = /** @type {HTMLElement} */ (item.querySelector('.flute-aip__mem-body'));
            var acts = /** @type {HTMLElement|null} */ (item.querySelector('.flute-aip__mem-acts'));
            if (acts) { acts.hidden = true; }
            body.textContent = '';

            var area = el('textarea', 'flute-aip__mem-input');
            area.value = row.content;
            area.maxLength = 500;
            area.rows = 1;
            area.setAttribute('aria-label', T.fact || '');
            var error = el('span', 'flute-aip__mem-error');
            error.hidden = true;
            var bar = el('div', 'flute-aip__mem-editbar');
            var cancel = el('button', 'flute-ui-button flute-ui-button--ghost flute-ui-button--small', T.cancel || '');
            cancel.type = 'button';
            var save = el('button', 'flute-ui-button flute-ui-button--primary flute-ui-button--small', T.save || '');
            save.type = 'button';
            bar.appendChild(error);
            bar.appendChild(cancel);
            bar.appendChild(save);
            body.appendChild(area);
            body.appendChild(bar);

            function done() { state.editing = 0; render(); }
            function commit() {
                var value = area.value.trim();
                if (value === '' || value === row.content) { done(); return; }
                save.disabled = true;
                api('/' + row.id, 'POST', { content: value }).then(function (res) {
                    save.disabled = false;
                    if (!res.ok || !res.data.ok) {
                        error.hidden = false;
                        error.textContent = res.data.error || T.error || '';
                        return;
                    }
                    replace(res.data.memory);
                    done();
                });
            }
            cancel.addEventListener('click', done);
            save.addEventListener('click', commit);
            area.addEventListener('input', function () { autosize(area); });
            area.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') { e.stopPropagation(); done(); }
                if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); commit(); }
            });
            global.requestAnimationFrame(function () {
                autosize(area);
                area.focus();
                area.setSelectionRange(area.value.length, area.value.length);
            });
        }

        /** @param {HTMLElement} item @param {FluteAIMemoryRow} row @param {HTMLButtonElement} btn */
        function forgetRow(item, row, btn) {
            btn.disabled = true;
            api('/' + row.id, 'DELETE').then(function (res) {
                if (!res.ok || !res.data.ok) { btn.disabled = false; return; }
                item.classList.add('is-leaving');
                // Let the row fold away before the list re-renders under it.
                global.setTimeout(function () {
                    state.rows = state.rows.filter(function (r) { return r.id !== row.id; });
                    render();
                }, 180);
            });
        }

        /** @param {FluteAIMemoryRow|null|undefined} memory */
        function replace(memory) {
            if (!memory) { return; }
            var at = -1;
            var id = memory.id;
            state.rows.forEach(function (r, i) { if (r.id === id) { at = i; } });
            if (at >= 0) { state.rows[at] = memory; } else { state.rows.unshift(memory); }
        }

        function load() {
            if (!(global.FluteAIBackend || {}).enabled) {
                state.loaded = true;
                root.classList.remove('is-loading');
                render();
                return Promise.resolve();
            }
            return api('', 'GET').then(function (res) {
                state.loaded = true;
                state.rows = (res.data && res.data.memories) || [];
                state.canSite = !!(res.data && res.data.canSite);
                if (siteOption) { siteOption.hidden = !state.canSite; }
                root.classList.remove('is-loading');
                render();
            });
        }

        /** @param {boolean} show */
        function showForm(show) {
            form.hidden = !show;
            if (show) {
                var area = form.querySelector('textarea');
                area.focus();
            } else {
                form.reset();
                formError.hidden = true;
            }
        }

        on(q('[data-ai-memory-add]'), 'click', function () { showForm(form.hidden); });
        on(q('[data-ai-memory-cancel]'), 'click', function () { showForm(false); });
        on(form, 'keydown', function (e) {
            if (e.key === 'Escape') { e.stopPropagation(); showForm(false); }
            if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); form.requestSubmit(); }
        });
        on(form.querySelector('textarea'), 'input', function (e) { autosize(e.target); });
        on(form, 'submit', function (e) {
            e.preventDefault();
            var data = new FormData(form);
            var content = String(data.get('content') || '').trim();
            if (content === '') { form.querySelector('textarea').focus(); return; }
            var submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            api('', 'POST', { content: content, scope: String(data.get('scope') || 'admin') }).then(function (res) {
                submit.disabled = false;
                if (!res.ok || !res.data.ok) {
                    formError.hidden = false;
                    formError.textContent = res.data.error || T.error || '';
                    return;
                }
                replace(res.data.memory);
                showForm(false);
                render();
            });
        });

        on(clearBtn, 'click', function () {
            var tables = /** @type {{ confirm?: (message: string) => Promise<boolean> } | undefined} */ (global.FluteAdminTables);
            var ask = tables && typeof tables.confirm === 'function'
                ? tables.confirm(T.clearConfirm || '')
                : Promise.resolve(global.confirm(T.clearConfirm || ''));
            ask.then(function (/** @type {boolean} */ yes) {
                if (!yes) { return; }
                clearBtn.disabled = true;
                api('/clear', 'POST', {}).then(function () {
                    clearBtn.disabled = false;
                    load();
                });
            });
        });

        if (search) { on(search, 'input', render); }

        function open() {
            root.hidden = false;
            app.classList.add('is-memory');
            load();
        }
        function close() {
            if (root.hidden) { return; }
            root.hidden = true;
            app.classList.remove('is-memory');
            showForm(false);
            state.editing = 0;
        }

        app.querySelectorAll('[data-ai-memory-open]').forEach(function (btn) {
            on(btn, 'click', function () {
                // The schedules screen shares the main column.
                app.classList.remove('is-sched');
                var sched = app.querySelector('[data-ai-sched]');
                if (sched) { /** @type {HTMLElement} */ (sched).hidden = true; }
                open();
            });
        });
        // Any other destination in the rail (a dialog, a new chat, schedules)
        // is a way out of this view.
        on(app, 'click', function (e) {
            var t = e.target && e.target.closest
                ? e.target.closest('[data-ai-new], [data-ai-sched-open], [data-ai-suggest], .flute-aip__item')
                : null;
            if (t) { close(); }
        });
        on(doc, 'keydown', function (e) {
            if (e.key === 'Escape' && !root.hidden && form.hidden && !state.editing) { close(); }
        });

        // The rail badge counts notes without opening the screen.
        load();

        return { open: open, close: close };
    }

    global.FluteAIMemory = { create: create };
})(window);
